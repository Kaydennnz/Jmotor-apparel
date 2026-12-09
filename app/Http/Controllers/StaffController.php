<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLog;
use App\Services\OrderMailer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffController extends Controller
{
    private const TRANSITIONS = [
        'pending' => 'confirmed',
        'confirmed' => 'shipped',
        'shipped' => 'out_for_delivery',
        'out_for_delivery' => 'delivered',
    ];

    public function orders(Request $request): View
    {
        return $this->renderOrdersView($request, 'staff');
    }

    public function renderOrdersView(Request $request, string $panelRole): View
    {
        $status = (string) $request->query('status', '');
        $payment = (string) $request->query('payment', '');
        $range = (string) $request->query('range', 'all');
        $q = trim((string) $request->query('q', ''));

        $query = Order::query()
            ->with(['user', 'latestPayment'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (in_array($status, ['pending', 'confirmed', 'shipped', 'out_for_delivery', 'delivered', 'cancelled'], true)) {
            $query->where('status', $status);
        }

        if (in_array($payment, ['unpaid', 'paid', 'rejected', 'refund_pending', 'refunded'], true)) {
            $query->whereExists(function ($sub) use ($payment) {
                $sub->selectRaw('1')
                    ->from('payments as p1')
                    ->whereColumn('p1.order_id', 'orders.id')
                    ->whereRaw('p1.id = (SELECT MAX(p2.id) FROM payments as p2 WHERE p2.order_id = orders.id)')
                    ->where('p1.status', $payment);
            });
        }

        $nowManila = Carbon::now('Asia/Manila');
        if ($range === 'today') {
            $query->whereBetween('created_at', [
                $nowManila->copy()->startOfDay(),
                $nowManila->copy()->endOfDay(),
            ]);
        } elseif ($range === '7d') {
            $query->where('created_at', '>=', $nowManila->copy()->subDays(6)->startOfDay());
        }

        if ($q !== '') {
            $numericId = ltrim($q, '#');
            $query->where(function (Builder $sub) use ($q, $numericId) {
                if (ctype_digit($numericId) && (int) $numericId > 0) {
                    $sub->orWhere('id', (int) $numericId);
                }
                $sub->orWhere('recipient_name', 'like', '%'.$q.'%')
                    ->orWhereHas('user', fn (Builder $u) => $u->where('display_name', 'like', '%'.$q.'%'));
            });
        }

        $orders = $query->paginate(10)->withQueryString();

        $selectedOrder = null;
        if ($request->filled('view') && ctype_digit((string) $request->query('view'))) {
            $selectedOrder = Order::query()
                ->with([
                    'user',
                    'items.variant.product',
                    'payments' => fn ($q) => $q->orderByDesc('id'),
                    'statusLogs' => fn ($q) => $q->with('changedByUser')->orderBy('created_at')->orderBy('id'),
                ])
                ->find((int) $request->query('view'));
        }

        return view('panel.orders', [
            'panelRole' => $panelRole,
            'orders' => $orders,
            'selectedOrder' => $selectedOrder,
            'filters' => [
                'q' => $q,
                'status' => $status,
                'payment' => $payment,
                'range' => $range,
            ],
        ]);
    }

    public function stock(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $variantsQuery = ProductVariant::query()
            ->with('product')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->select('product_variants.*')
            ->orderBy('products.name')
            ->orderBy('product_variants.id');

        if ($q !== '') {
            $variantsQuery->where(function (Builder $sub) use ($q) {
                $sub->where('products.name', 'like', '%'.$q.'%')
                    ->orWhere('product_variants.sku', 'like', '%'.$q.'%');
            });
        }

        $variants = $variantsQuery->paginate(12)->withQueryString();

        $recentLogs = StockLog::query()
            ->with(['variant.product', 'changedByUser'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        return view('staff.stock', [
            'variants' => $variants,
            'recentLogs' => $recentLogs,
            'q' => $q,
        ]);
    }

    public function receipt(Order $order): View
    {
        $order->load(['user', 'items.variant.product', 'payments' => fn ($q) => $q->orderByDesc('id')]);

        return view('panel.receipt', [
            'order' => $order,
            'settings' => \App\Models\Setting::current(),
        ]);
    }

    public function logs(Request $request): View
    {
        $tab = $request->query('tab', 'orders');
        if (! in_array($tab, ['orders', 'stock'], true)) {
            $tab = 'orders';
        }

        $orderLogs = OrderStatusLog::query()
            ->with(['order', 'changedByUser'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'order_page')
            ->withQueryString();

        $stockLogs = StockLog::query()
            ->with(['variant.product', 'changedByUser'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(15, ['*'], 'stock_page')
            ->withQueryString();

        return view('panel.logs', [
            'tab' => $tab,
            'orderLogs' => $orderLogs,
            'stockLogs' => $stockLogs,
            'panelRole' => Auth::user()?->role === 'admin' ? 'admin' : 'staff',
        ]);
    }

    public function updateVariantStock(Request $request, ProductVariant $variant): RedirectResponse
    {
        if ($request->has('price')) {
            return back()->withErrors(['stock' => 'Price cannot be changed through staff stock updates.']);
        }

        $validated = $request->validate([
            'stock' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $newStock = (int) $validated['stock'];
        $reason = trim($validated['reason']);
        $userId = Auth::id();

        DB::transaction(function () use ($variant, $newStock, $reason, $userId) {
            $locked = ProductVariant::query()
                ->where('id', $variant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $oldStock = (int) $locked->stock;
            $locked->update(['stock' => $newStock]);

            StockLog::query()->create([
                'variant_id' => $locked->id,
                'changed_by' => $userId,
                'old_stock' => $oldStock,
                'new_stock' => $newStock,
                'reason' => $reason,
                'created_at' => now(),
            ]);
        });

        return back()->with('status', 'Stock updated to '.$newStock.'.');
    }

    public function updateOrderStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_values(self::TRANSITIONS))],
        ]);

        $nextStatus = $validated['status'];
        $userId = Auth::id();

        DB::transaction(function () use ($order, $nextStatus, $userId) {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();

            $expectedNext = self::TRANSITIONS[$lockedOrder->status] ?? null;
            if ($expectedNext !== $nextStatus) {
                throw ValidationException::withMessages([
                    'order' => "Cannot change order status from {$lockedOrder->status} to {$nextStatus}.",
                ]);
            }

            if ($nextStatus === 'shipped' && $payments->contains(fn (Payment $p) => $p->method === 'gcash' && $p->status === 'unpaid')) {
                throw ValidationException::withMessages([
                    'order' => 'GCash payment must be verified and marked paid before shipping.',
                ]);
            }

            $oldStatus = $lockedOrder->status;
            $lockedOrder->update(['status' => $nextStatus]);

            if ($nextStatus === 'delivered') {
                foreach ($payments as $payment) {
                    if ($payment->method === 'cod' && $payment->status === 'unpaid') {
                        $payment->update(['status' => 'paid']);
                    }
                }
            }

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => $oldStatus,
                'new_status' => $nextStatus,
                'reason' => null,
                'created_at' => now(),
            ]);
        });

        $order->refresh();
        $headline = match ($nextStatus) {
            'confirmed' => 'Order confirmed',
            'shipped' => 'Order shipped',
            'out_for_delivery' => 'Out for delivery today',
            'delivered' => 'Order delivered',
            default => 'Order status updated',
        };
        OrderMailer::sendOrderUpdate($order, $headline);

        return back()->with('status', "Order #{$order->id} updated to ".str_replace('_', ' ', $nextStatus).'.');
    }

    public function markPaid(Order $order): RedirectResponse
    {
        $userId = Auth::id();

        DB::transaction(function () use ($order, $userId) {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();

            $unpaidGcash = $payments->filter(fn (Payment $p) => $p->method === 'gcash' && $p->status === 'unpaid');
            if ($unpaidGcash->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'No unpaid GCash payment exists for this order.',
                ]);
            }

            foreach ($unpaidGcash as $payment) {
                $payment->update(['status' => 'paid']);
            }

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => $lockedOrder->status,
                'new_status' => $lockedOrder->status,
                'reason' => 'Payment marked paid after reference verification',
                'created_at' => now(),
            ]);
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'GCash payment verified');

        return back()->with('status', "Order #{$order->id} payment marked as paid.");
    }

    public function rejectPayment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reason = trim($validated['reason']);
        $userId = Auth::id();

        DB::transaction(function () use ($order, $reason, $userId) {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();

            if (! in_array($lockedOrder->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Only pending or confirmed orders can have payments rejected.',
                ]);
            }

            $unpaidGcash = $payments->filter(fn (Payment $p) => $p->method === 'gcash' && $p->status === 'unpaid');
            if ($unpaidGcash->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'No unpaid GCash payment exists for this order.',
                ]);
            }

            $items = OrderItem::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();
            foreach ($items as $item) {
                ProductVariant::query()->where('id', $item->variant_id)->increment('stock', $item->quantity);
            }

            foreach ($unpaidGcash as $payment) {
                $payment->update(['status' => 'rejected']);
            }

            $oldStatus = $lockedOrder->status;
            $lockedOrder->update(['status' => 'cancelled']);

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => $oldStatus,
                'new_status' => 'cancelled',
                'reason' => $reason,
                'created_at' => now(),
            ]);
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'Payment rejected & order cancelled', $reason);

        return back()->with('status', "Order #{$order->id} payment rejected and order cancelled.");
    }

    public function markRefunded(Order $order): RedirectResponse
    {
        $userId = Auth::id();

        DB::transaction(function () use ($order, $userId) {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();

            $pendingRefunds = $payments->filter(fn (Payment $p) => $p->status === 'refund_pending');
            if ($pendingRefunds->isEmpty()) {
                throw ValidationException::withMessages([
                    'order' => 'No pending refund exists for this order.',
                ]);
            }

            foreach ($pendingRefunds as $payment) {
                $payment->update(['status' => 'refunded']);
            }

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => $lockedOrder->status,
                'new_status' => $lockedOrder->status,
                'reason' => 'Payment marked as refunded',
                'created_at' => now(),
            ]);
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'Refund processed');

        return back()->with('status', "Order #{$order->id} marked as refunded.");
    }

    public function cancelOrder(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reason = trim($validated['reason']);
        $userId = Auth::id();

        DB::transaction(function () use ($order, $reason, $userId) {
            $lockedOrder = Order::query()->where('id', $order->id)->lockForUpdate()->firstOrFail();
            $payments = Payment::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();

            if (! in_array($lockedOrder->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages([
                    'order' => "An order with status {$lockedOrder->status} cannot be cancelled.",
                ]);
            }

            $items = OrderItem::query()->where('order_id', $lockedOrder->id)->lockForUpdate()->get();
            foreach ($items as $item) {
                ProductVariant::query()->where('id', $item->variant_id)->increment('stock', $item->quantity);
            }

            $oldStatus = $lockedOrder->status;
            $lockedOrder->update(['status' => 'cancelled']);

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => $oldStatus,
                'new_status' => 'cancelled',
                'reason' => $reason,
                'created_at' => now(),
            ]);

            foreach ($payments as $payment) {
                if ($payment->status === 'paid') {
                    $payment->update(['status' => 'refund_pending']);
                }
            }
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'Order cancelled', $reason);

        return back()->with('status', "Order #{$order->id} cancelled.");
    }
}
