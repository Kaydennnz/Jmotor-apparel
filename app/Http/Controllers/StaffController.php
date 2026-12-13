<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\StaffAttendance;
use App\Models\StockLog;
use App\Services\OrderMailer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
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
            'lowStockThreshold' => (int) Setting::current()->low_stock_threshold,
        ]);
    }

    public function receipt(Order $order): View
    {
        $order->load(['user', 'items.variant.product', 'payments' => fn ($q) => $q->orderByDesc('id')]);

        return view('panel.receipt', [
            'order' => $order,
            'settings' => Setting::current(),
        ]);
    }

    public function logs(Request $request): View
    {
        $isAdmin = Auth::user()?->role === 'admin';
        $allowedTabs = $isAdmin ? ['orders', 'stock', 'audit'] : ['orders', 'stock'];
        $tab = $request->query('tab', 'orders');
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = 'orders';
        }

        $q = trim((string) $request->query('q', ''));
        $range = (string) $request->query('range', 'all');
        if (! in_array($range, ['all', 'today', '7d'], true)) {
            $range = 'all';
        }

        $rangeStartUtc = match ($range) {
            'today' => Carbon::now('Asia/Manila')->startOfDay()->utc(),
            '7d' => Carbon::now('Asia/Manila')->subDays(6)->startOfDay()->utc(),
            default => null,
        };

        $orderLogsQuery = OrderStatusLog::query()
            ->with(['order', 'changedByUser'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        if ($rangeStartUtc) {
            $orderLogsQuery->where('created_at', '>=', $rangeStartUtc);
        }
        if ($q !== '') {
            $orderLogsQuery->where(function (Builder $sub) use ($q) {
                $sub->where('reason', 'like', '%'.$q.'%')
                    ->orWhere('order_id', ltrim($q, '#'))
                    ->orWhereHas('changedByUser', fn (Builder $uq) => $uq->where('display_name', 'like', '%'.$q.'%'));
            });
        }
        $orderLogs = $orderLogsQuery->paginate(15, ['*'], 'order_page')->withQueryString();

        $stockLogsQuery = StockLog::query()
            ->with(['variant.product', 'changedByUser'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');
        if ($rangeStartUtc) {
            $stockLogsQuery->where('created_at', '>=', $rangeStartUtc);
        }
        if ($q !== '') {
            $stockLogsQuery->where(function (Builder $sub) use ($q) {
                $sub->where('reason', 'like', '%'.$q.'%')
                    ->orWhereHas('variant.product', fn (Builder $pq) => $pq->where('name', 'like', '%'.$q.'%'))
                    ->orWhereHas('changedByUser', fn (Builder $uq) => $uq->where('display_name', 'like', '%'.$q.'%'));
            });
        }
        $stockLogs = $stockLogsQuery->paginate(15, ['*'], 'stock_page')->withQueryString();

        $auditLogs = null;
        if ($isAdmin) {
            $auditLogsQuery = AuditLog::query()
                ->with('user')
                ->orderByDesc('created_at')
                ->orderByDesc('id');
            if ($rangeStartUtc) {
                $auditLogsQuery->where('created_at', '>=', $rangeStartUtc);
            }
            if ($q !== '') {
                $auditLogsQuery->where(function (Builder $sub) use ($q) {
                    $sub->where('action', 'like', '%'.$q.'%')
                        ->orWhere('summary', 'like', '%'.$q.'%')
                        ->orWhere('entity_type', 'like', '%'.$q.'%')
                        ->orWhereHas('user', fn (Builder $uq) => $uq->where('display_name', 'like', '%'.$q.'%'));
                });
            }
            $auditLogs = $auditLogsQuery->paginate(15, ['*'], 'audit_page')->withQueryString();
        }

        return view('panel.logs', [
            'tab' => $tab,
            'q' => $q,
            'range' => $range,
            'orderLogs' => $orderLogs,
            'stockLogs' => $stockLogs,
            'auditLogs' => $auditLogs,
            'panelRole' => $isAdmin ? 'admin' : 'staff',
        ]);
    }

    public function account(): View
    {
        return view('panel.account', [
            'user' => Auth::user(),
            'panelRole' => Auth::user()?->role === 'admin' ? 'admin' : 'staff',
        ]);
    }

    public function updateAccountProfile(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'display_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $email = isset($validated['email']) && trim($validated['email']) !== ''
            ? strtolower(trim($validated['email']))
            : null;

        $updates = [
            'email' => $email,
        ];
        $displayName = trim($validated['display_name']);
        if ($displayName !== $user->display_name) {
            $updates['display_name'] = $displayName;
            $updates['first_name'] = null;
            $updates['middle_name'] = null;
            $updates['last_name'] = null;
        }

        $user->update($updates);

        return redirect()->route('panel.account')->with('status', 'Account profile updated.');
    }

    public function updateAccountPassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = Auth::user();
        if (! $user->password_hash || ! Hash::check($validated['current_password'], $user->password_hash)) {
            return back()->withErrors([
                'current_password' => 'Your current password is incorrect.',
            ]);
        }

        $user->update([
            'password_hash' => $validated['password'],
        ]);

        return redirect()->route('panel.account')->with('status', 'Password updated.');
    }

    public function showFirstSetup(Request $request): View|RedirectResponse
    {
        $user = Auth::user();
        if (! $user->must_change_password) {
            return redirect()->route($user->role === 'admin' ? 'admin.dashboard' : 'staff.orders');
        }

        return view('panel.first-setup', [
            'user' => $user,
            'pendingEmail' => $request->session()->get('pending_staff_setup_email'),
            'demoCode' => $request->session()->get('demo_staff_setup_code'),
        ]);
    }

    public function sendFirstSetupCode(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $email = strtolower(trim($validated['email']));
        if (Cache::has("staff_setup_cooldown:{$user->id}")) {
            return back()->withInput()->withErrors([
                'email' => 'Please wait 60 seconds before requesting another verification code.',
            ]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        Cache::put("staff_setup_otp:{$user->id}", [
            'email' => $email,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
        ], now()->addMinutes(10));
        Cache::put("staff_setup_cooldown:{$user->id}", true, now()->addSeconds(60));

        $sentReal = false;
        try {
            if (config('mail.default') !== 'log') {
                Mail::raw(
                    "Hello {$user->display_name},\n\nYour Jmotor Apparel staff verification code is: {$code}\n\nThis code expires in 10 minutes.",
                    function ($message) use ($email, $user) {
                        $message->to($email, $user->display_name)
                            ->subject('Jmotor Apparel — Staff Email Verification Code');
                    }
                );
                $sentReal = true;
            }
        } catch (\Throwable $e) {
            Log::warning('Staff first-setup email OTP failed; using fallback.', [
                'user_id' => $user->id,
                'email' => $email,
                'error' => $e->getMessage(),
            ]);
        }

        $request->session()->put('pending_staff_setup_email', $email);
        if (! $sentReal && config('jmotor.otp_mode') === 'demo') {
            $request->session()->put('demo_staff_setup_code', $code);
        } else {
            $request->session()->forget('demo_staff_setup_code');
        }

        return redirect()->route('panel.first-setup')->with('status', 'Verification code sent to '.$email.'.');
    }

    public function completeFirstSetup(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $pendingEmail = $request->session()->get('pending_staff_setup_email');
        if (! $pendingEmail) {
            return redirect()->route('panel.first-setup')->withErrors([
                'email' => 'Please verify your email address first.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'code.regex' => 'Enter a valid six-digit verification code.',
        ]);

        $record = Cache::get("staff_setup_otp:{$user->id}");
        if (! is_array($record) || ($record['email'] ?? '') !== $pendingEmail || empty($record['code_hash'])) {
            return back()->withErrors(['code' => 'Verification code is invalid or expired.']);
        }

        if (($record['attempts'] ?? 0) >= 5) {
            return back()->withErrors(['code' => 'Too many verification attempts. Request a new code.']);
        }

        if (! Hash::check($validated['code'], $record['code_hash'])) {
            $record['attempts'] = ($record['attempts'] ?? 0) + 1;
            Cache::put("staff_setup_otp:{$user->id}", $record, now()->addMinutes(10));

            return back()->withErrors(['code' => 'Verification code is incorrect.']);
        }

        $user->update([
            'email' => $pendingEmail,
            'password_hash' => $validated['password'],
            'must_change_password' => false,
        ]);

        Cache::forget("staff_setup_otp:{$user->id}");
        Cache::forget("staff_setup_cooldown:{$user->id}");
        $request->session()->forget(['pending_staff_setup_email', 'demo_staff_setup_code']);

        return redirect()->route('staff.orders')->with('status', 'Account setup complete! Welcome to Jmotor Apparel.');
    }

    public function resetFirstSetupEmail(Request $request): RedirectResponse
    {
        $request->session()->forget(['pending_staff_setup_email', 'demo_staff_setup_code']);

        return redirect()->route('panel.first-setup');
    }

    public function attendance(): View
    {
        $user = Auth::user();
        $nowManila = Carbon::now('Asia/Manila');
        $today = $nowManila->toDateString();

        $todayRecord = StaffAttendance::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->first();

        $history = StaffAttendance::query()
            ->where('user_id', $user->id)
            ->orderByDesc('work_date')
            ->orderByDesc('id')
            ->limit(14)
            ->get();

        return view('staff.attendance', [
            'user' => $user,
            'nowManila' => $nowManila,
            'todayRecord' => $todayRecord,
            'history' => $history,
            'panelRole' => $user->role === 'admin' ? 'admin' : 'staff',
        ]);
    }

    public function timeIn(): RedirectResponse
    {
        $user = Auth::user();
        $nowManila = Carbon::now('Asia/Manila');
        $today = $nowManila->toDateString();

        $existing = StaffAttendance::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->first();

        if ($existing) {
            return back()->withErrors(['attendance' => 'You have already timed in today.']);
        }

        $shiftStartStr = substr((string) ($user->shift_start ?: '08:00:00'), 0, 8);
        $shiftStartToday = Carbon::createFromFormat('Y-m-d H:i:s', "{$today} {$shiftStartStr}", 'Asia/Manila');
        $status = $nowManila->gt($shiftStartToday->copy()->addMinutes(5)) ? 'late' : 'on_time';

        StaffAttendance::query()->create([
            'user_id' => $user->id,
            'work_date' => $today,
            'time_in' => $nowManila->copy()->utc(),
            'status' => $status,
            'created_at' => $nowManila->copy()->utc(),
        ]);

        return back()->with('status', 'Timed in at '.$nowManila->format('g:i A').' (PH Time).');
    }

    public function timeOut(): RedirectResponse
    {
        $user = Auth::user();
        $nowManila = Carbon::now('Asia/Manila');
        $today = $nowManila->toDateString();

        $record = StaffAttendance::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $today)
            ->whereNull('time_out')
            ->first();

        if (! $record) {
            return back()->withErrors(['attendance' => 'No active shift found to time out from today.']);
        }

        $record->update([
            'time_out' => $nowManila->copy()->utc(),
        ]);

        return back()->with('status', 'Timed out at '.$nowManila->format('g:i A').' (PH Time).');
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
