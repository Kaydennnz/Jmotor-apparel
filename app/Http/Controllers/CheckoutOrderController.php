<?php

namespace App\Http\Controllers;

use App\Models\Address;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusLog;
use App\Models\Payment;
use App\Models\ProductReview;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Services\OrderMailer;
use App\Services\PayMongoService;
use App\Support\PhoneHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CheckoutOrderController extends Controller
{
    public function buyNow(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
        ]);

        $variant = ProductVariant::query()
            ->where('id', $validated['variant_id'])
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->first();

        if (! $variant) {
            return back()->withErrors(['checkout' => 'Product variant is unavailable.']);
        }

        if ((int) $validated['quantity'] > $variant->stock) {
            return back()->withErrors(['checkout' => 'Requested quantity exceeds available stock ('.$variant->stock.' left).']);
        }

        $request->session()->put('buy_now_item', [
            'variant_id' => $variant->id,
            'quantity' => (int) $validated['quantity'],
        ]);

        return redirect()->route('checkout.show', ['buy_now' => 1]);
    }

    public function showCheckout(Request $request): View
    {
        $userId = Auth::id();
        $isBuyNow = $request->boolean('buy_now') && $request->session()->has('buy_now_item');

        if ($isBuyNow) {
            $buyNow = $request->session()->get('buy_now_item');
            $variant = ProductVariant::query()->with('product')->find($buyNow['variant_id']);
            $items = collect();
            if ($variant) {
                $unitPrice = (float) $variant->price;
                $qty = (int) $buyNow['quantity'];
                $items = collect([[
                    'variant_id' => $variant->id,
                    'product_name' => $variant->product?->name ?? 'Unavailable product',
                    'size' => $variant->size ?: 'Default size',
                    'color' => $variant->color ?: 'Default color',
                    'unit_price' => $unitPrice,
                    'quantity' => $qty,
                    'line_total' => round($unitPrice * $qty, 2),
                ]]);
            }
        } else {
            $cartItems = CartItem::query()
                ->with(['variant.product'])
                ->where('user_id', $userId)
                ->orderBy('id')
                ->get();

            $items = $cartItems->map(function (CartItem $item) {
                $unitPrice = (float) ($item->variant?->price ?? 0);
                $lineTotal = round($unitPrice * $item->quantity, 2);

                return [
                    'variant_id' => $item->variant_id,
                    'product_name' => $item->variant?->product?->name ?? 'Unavailable product',
                    'size' => $item->variant?->size ?: 'Default size',
                    'color' => $item->variant?->color ?: 'Default color',
                    'unit_price' => $unitPrice,
                    'quantity' => $item->quantity,
                    'line_total' => $lineTotal,
                ];
            });
        }

        $savedAddress = Address::query()
            ->where('user_id', $userId)
            ->orderByDesc('is_default')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();

        $settings = Setting::current();

        return view('store.checkout', [
            'items' => $items,
            'total' => round((float) $items->sum('line_total'), 2),
            'savedAddress' => $savedAddress,
            'settings' => $settings,
            'isBuyNow' => $isBuyNow,
        ]);
    }

    public function placeOrder(Request $request): RedirectResponse
    {
        if (! $request->filled('street_address') && $request->filled('street_name')) {
            $house = trim((string) $request->input('house_lot', ''));
            $street = trim((string) $request->input('street_name', ''));
            $request->merge(['street_address' => $house !== '' ? "{$house}, {$street}" : $street]);
        }

        if ($request->filled('recipient_phone')) {
            $request->merge(['recipient_phone' => PhoneHelper::normalize((string) $request->input('recipient_phone'))]);
        }

        $validated = $request->validate([
            'recipient_name' => ['required', 'string', 'max:100'],
            'recipient_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'street_address' => ['required', 'string', 'max:255'],
            'barangay' => ['required', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'province' => ['required', 'string', 'max:100'],
            'postal_code' => ['required', 'string', 'max:20'],
            'delivery_note' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', Rule::in(['cod', 'gcash', 'card'])],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'proof_image' => ['nullable', 'image', 'max:3072'],
        ], [
            'recipient_phone.regex' => 'Enter a valid Philippine mobile number (+63 9XXXXXXXXX).',
        ]);

        $paymentMethod = $validated['payment_method'];
        if ($paymentMethod === 'cod' && ! Auth::user()->phone_verified) {
            throw ValidationException::withMessages([
                'payment_method' => 'Verify your phone number to use Cash on Delivery.',
            ]);
        }

        $referenceNumber = isset($validated['reference_number']) ? trim($validated['reference_number']) : null;
        $paymentStatus = 'unpaid';
        $proofImagePath = null;

        $payMongo = app(PayMongoService::class);
        $usePayMongo = $paymentMethod === 'gcash' && ! $referenceNumber && $payMongo->isEnabled();

        if ($paymentMethod === 'gcash') {
            if (! $referenceNumber && ! $usePayMongo) {
                return back()->withInput()->withErrors([
                    'reference_number' => 'A GCash reference number is required.',
                ]);
            }

            if ($usePayMongo) {
                $referenceNumber = 'PAYMONGO_PENDING';
            }

            if ($request->hasFile('proof_image')) {
                $dir = public_path('images/payments');
                if (! is_dir($dir)) {
                    mkdir($dir, 0755, true);
                }
                $file = $request->file('proof_image');
                $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
                $filename = 'gcash-'.Str::lower(Str::random(14)).'.'.$ext;
                $file->move($dir, $filename);
                $proofImagePath = '/images/payments/'.$filename;
            }
        } elseif ($paymentMethod === 'card') {
            $paymentStatus = 'paid';
            $referenceNumber = 'SIMULATED';
        } else {
            $referenceNumber = null;
        }

        $userId = Auth::id();
        $isBuyNow = $request->boolean('buy_now') && $request->session()->has('buy_now_item');
        $buyNowItem = $isBuyNow ? $request->session()->get('buy_now_item') : null;

        $order = DB::transaction(function () use ($validated, $paymentMethod, $paymentStatus, $referenceNumber, $proofImagePath, $userId, $isBuyNow, $buyNowItem) {
            $settings = Setting::current();
            $enabledMap = [
                'cod' => (bool) $settings->payment_cod_enabled,
                'gcash' => (bool) $settings->payment_gcash_enabled,
                'card' => (bool) $settings->payment_card_enabled,
            ];

            if (! ($enabledMap[$paymentMethod] ?? false)) {
                throw ValidationException::withMessages([
                    'payment_method' => 'The selected payment method is currently disabled.',
                ]);
            }

            if ($isBuyNow && $buyNowItem) {
                $cartItems = collect([
                    (object) [
                        'variant_id' => (int) $buyNowItem['variant_id'],
                        'quantity' => (int) $buyNowItem['quantity'],
                    ],
                ]);
            } else {
                $cartItems = CartItem::query()
                    ->where('user_id', $userId)
                    ->lockForUpdate()
                    ->get();

                if ($cartItems->isEmpty()) {
                    throw ValidationException::withMessages([
                        'checkout' => 'Your cart is empty.',
                    ]);
                }
            }

            $existingDefault = Address::query()
                ->where('user_id', $userId)
                ->orderByDesc('is_default')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $addressPayload = [
                'recipient_name' => trim($validated['recipient_name']),
                'recipient_phone' => trim($validated['recipient_phone']),
                'street_address' => trim($validated['street_address']),
                'barangay' => trim($validated['barangay']),
                'city' => trim($validated['city']),
                'province' => trim($validated['province']),
                'postal_code' => trim($validated['postal_code']),
                'delivery_note' => isset($validated['delivery_note']) && trim($validated['delivery_note']) !== ''
                    ? trim($validated['delivery_note'])
                    : null,
            ];

            if ($existingDefault) {
                $existingDefault->update($addressPayload);
            } else {
                Address::query()->create(array_merge($addressPayload, [
                    'user_id' => $userId,
                    'is_default' => true,
                    'created_at' => now(),
                ]));
            }

            $lineItems = [];
            $totalCents = 0;

            foreach ($cartItems as $cartItem) {
                $variant = ProductVariant::query()
                    ->where('id', $cartItem->variant_id)
                    ->where('is_active', true)
                    ->whereHas('product', fn ($q) => $q->where('is_active', true))
                    ->lockForUpdate()
                    ->first();

                if (! $variant) {
                    throw ValidationException::withMessages([
                        'checkout' => 'A cart item is no longer available. Please review your cart.',
                    ]);
                }

                if ($variant->stock < $cartItem->quantity) {
                    throw ValidationException::withMessages([
                        'checkout' => 'A cart item has insufficient stock. Update your cart and try again.',
                    ]);
                }

                $unitCents = (int) round(((float) $variant->price) * 100);
                $totalCents += $unitCents * $cartItem->quantity;

                $lineItems[] = [
                    'variant' => $variant,
                    'quantity' => $cartItem->quantity,
                    'unit_price' => $variant->price,
                ];
            }

            $totalAmount = round($totalCents / 100, 2);
            $shippingAddress = implode(', ', [
                $addressPayload['street_address'],
                $addressPayload['barangay'],
                $addressPayload['city'],
                $addressPayload['province'],
                $addressPayload['postal_code'],
            ]);

            $order = Order::query()->create([
                'user_id' => $userId,
                'recipient_name' => $addressPayload['recipient_name'],
                'recipient_phone' => $addressPayload['recipient_phone'],
                'shipping_address' => $shippingAddress,
                'delivery_note' => $addressPayload['delivery_note'],
                'status' => 'pending',
                'total_amount' => $totalAmount,
            ]);

            foreach ($lineItems as $line) {
                OrderItem::query()->create([
                    'order_id' => $order->id,
                    'variant_id' => $line['variant']->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                ]);

                $line['variant']->decrement('stock', $line['quantity']);
            }

            Payment::query()->create([
                'order_id' => $order->id,
                'method' => $paymentMethod,
                'status' => $paymentStatus,
                'reference_number' => $referenceNumber,
                'proof_image' => $proofImagePath,
                'amount' => $totalAmount,
            ]);

            OrderStatusLog::query()->create([
                'order_id' => $order->id,
                'changed_by' => $userId,
                'old_status' => null,
                'new_status' => 'pending',
                'reason' => 'Order placed',
                'created_at' => now(),
            ]);

            if (! $isBuyNow) {
                CartItem::query()->where('user_id', $userId)->delete();
            }

            return $order;
        });

        if ($isBuyNow) {
            $request->session()->forget('buy_now_item');
        }

        if ($usePayMongo) {
            $session = $payMongo->createGcashCheckoutSession(
                $order,
                route('orders.index', ['payment' => 'success']),
                route('orders.index', ['payment' => 'cancelled']),
            );

            if ($session !== null) {
                $order->latestPayment?->update(['reference_number' => $session['id']]);
                OrderMailer::sendOrderUpdate($order, 'Order placed (Awaiting PayMongo GCash payment)');

                return redirect()->away($session['checkout_url']);
            }
        }

        OrderMailer::sendOrderUpdate($order, 'Order placed (Pending confirmation)');

        return redirect()
            ->route('orders.index')
            ->with('status', 'Order placed! Total: ₱'.number_format((float) $order->total_amount, 2));
    }

    public function orders(Request $request): View
    {
        $orders = Order::query()
            ->with(['latestPayment', 'items.variant.product', 'items.review', 'statusLogs.changedByUser'])
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('store.orders', [
            'orders' => $orders,
        ]);
    }

    public function cancelOrder(Request $request, Order $order): RedirectResponse
    {
        if ($order->user_id !== Auth::id()) {
            abort(404);
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $reason = ! empty(trim((string) ($validated['reason'] ?? '')))
            ? trim((string) $validated['reason'])
            : 'Cancelled by customer';

        $userId = Auth::id();

        DB::transaction(function () use ($order, $reason, $userId) {
            $lockedOrder = Order::query()
                ->where('id', $order->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedOrder->status, ['pending', 'confirmed'], true)) {
                throw ValidationException::withMessages([
                    'cancel' => 'Only pending or confirmed orders can be cancelled.',
                ]);
            }

            $items = OrderItem::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->get();

            foreach ($items as $item) {
                ProductVariant::query()
                    ->where('id', $item->variant_id)
                    ->increment('stock', $item->quantity);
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

            Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->where('status', 'paid')
                ->update(['status' => 'refund_pending']);
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'Order cancelled', $reason);

        return redirect()
            ->route('orders.index', ['order' => $order->id])
            ->with('status', 'Order #'.$order->id.' has been cancelled.');
    }

    public function requestReturn(Request $request, Order $order): RedirectResponse
    {
        if ($order->user_id !== Auth::id()) {
            abort(404);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $reason = trim($validated['reason']);
        $userId = Auth::id();

        DB::transaction(function () use ($order, $reason, $userId): void {
            $lockedOrder = Order::query()
                ->with('latestPayment')
                ->where('id', $order->id)
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status !== 'delivered') {
                throw ValidationException::withMessages([
                    'return' => 'Return or refund requests are only available for delivered orders.',
                ]);
            }

            $payment = $lockedOrder->latestPayment;
            if (! $payment || in_array($payment->status, ['refund_pending', 'refunded'], true)) {
                throw ValidationException::withMessages([
                    'return' => 'A return or refund request is already active or completed for this order.',
                ]);
            }

            $payment->update(['status' => 'refund_pending']);

            OrderStatusLog::query()->create([
                'order_id' => $lockedOrder->id,
                'changed_by' => $userId,
                'old_status' => 'delivered',
                'new_status' => 'delivered',
                'reason' => 'Return/refund requested: '.$reason,
                'created_at' => now(),
            ]);
        });

        $order->refresh();
        OrderMailer::sendOrderUpdate($order, 'Return / Refund Requested', $reason);

        return redirect()
            ->route('orders.index', ['order' => $order->id])
            ->with('status', 'Return / refund request submitted for Order #'.$order->id.'.');
    }

    public function storeReview(Request $request, OrderItem $orderItem): RedirectResponse
    {
        $order = $orderItem->order()->firstOrFail();
        if ($order->user_id !== Auth::id()) {
            abort(404);
        }

        if ($order->status !== 'delivered') {
            return back()->withErrors([
                'review' => 'You can only review items from delivered orders.',
            ]);
        }

        if ($orderItem->review()->exists()) {
            return back()->withErrors([
                'review' => 'You have already reviewed this item.',
            ]);
        }

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', Rule::in(['Good quality', 'Looks great', 'Fits well', 'Delivered safely', 'Fast delivery'])],
            'comment' => ['nullable', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:3072'],
        ]);

        $imagePath = null;
        if ($request->hasFile('image')) {
            $dir = public_path('images/reviews');
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $file = $request->file('image');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
            $filename = 'rev-'.Str::lower(Str::random(14)).'.'.$ext;
            $file->move($dir, $filename);
            $imagePath = '/images/reviews/'.$filename;
        }

        ProductReview::query()->create([
            'order_item_id' => $orderItem->id,
            'rating' => (int) $validated['rating'],
            'tags' => array_values($validated['tags'] ?? []),
            'comment' => isset($validated['comment']) && trim($validated['comment']) !== '' ? trim($validated['comment']) : null,
            'image_path' => $imagePath,
        ]);

        return redirect()
            ->route('orders.index')
            ->with('status', 'Thank you! Your review has been posted.');
    }
}
