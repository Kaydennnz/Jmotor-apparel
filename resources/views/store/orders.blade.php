@extends('layouts.store')

@section('title', 'My Orders | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Your account</p>
        <h1>My orders</h1>
    </div>

    @if (session('status'))
        <p class="success-banner" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    @if ($orders->isEmpty())
        <section class="empty-message">
            <p>You have not placed any orders yet.</p>
            <p style="margin-top: 12px;"><a class="continue-shopping" href="{{ route('catalog') }}">Start shopping</a></p>
        </section>
    @else
        <div class="orders-layout">
            <section aria-label="Order history">
                <div class="orders-list">
                    @foreach ($orders as $order)
                        <a href="{{ route('orders.index', ['order' => $order->id]) }}"
                           class="order-list-item"
                           style="text-decoration: none; {{ $selectedOrder && $selectedOrder->id === $order->id ? 'border-color: #263f30; box-shadow: 0 0 0 1px #263f30;' : '' }}">
                            <div>
                                <span class="order-list-heading">Order #{{ $order->id }}</span>
                                <span class="order-list-status"> · {{ $order->status }}</span>
                            </div>
                            <strong>₱{{ number_format((float) $order->total_amount, 2) }}</strong>
                            <div class="order-list-date">
                                {{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                                @if ($order->latestPayment)
                                    · {{ strtoupper($order->latestPayment->method) }} ({{ $order->latestPayment->status }})
                                @endif
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>

            @if ($selectedOrder)
                <section class="order-detail" aria-live="polite">
                    <h2>Order #{{ $selectedOrder->id }}</h2>
                    <p class="order-detail-status">
                        Status: {{ $selectedOrder->status }}
                        @if ($selectedOrder->latestPayment)
                            · Payment: {{ strtoupper($selectedOrder->latestPayment->method) }} ({{ $selectedOrder->latestPayment->status }})
                        @endif
                    </p>
                    <p style="margin: 4px 0 0; color: #68736c; font-size: 0.86rem;">
                        Placed {{ $selectedOrder->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                    </p>

                    <h3>Shipping address</h3>
                    <p class="order-detail-address">{{ $selectedOrder->recipient_name }} · {{ $selectedOrder->recipient_phone }}
{{ $selectedOrder->shipping_address }}</p>

                    <h3>Items</h3>
                    <div class="order-detail-items">
                        @foreach ($selectedOrder->items as $item)
                            <div class="order-detail-item">
                                <p>
                                    <strong>{{ $item->variant?->product?->name ?? 'Product' }}</strong><br>
                                    {{ $item->variant?->size ?: 'Default size' }} · {{ $item->variant?->color ?: 'Default color' }}
                                    × {{ $item->quantity }} (₱{{ number_format((float) $item->unit_price, 2) }} each)
                                </p>
                                <strong>₱{{ number_format((float) $item->unit_price * $item->quantity, 2) }}</strong>
                            </div>
                        @endforeach
                    </div>

                    <p class="order-detail-total">Total: ₱{{ number_format((float) $selectedOrder->total_amount, 2) }}</p>

                    @if (in_array($selectedOrder->status, ['pending', 'confirmed'], true))
                        <form method="POST"
                              action="{{ route('orders.cancel', $selectedOrder) }}"
                              data-confirm="Are you sure you want to cancel Order #{{ $selectedOrder->id }}?"
                              data-confirm-danger="true">
                            @csrf
                            <label for="cancel-reason" style="display: block; margin: 12px 0 6px; font-size: 0.85rem; font-weight: 700; color: #354239;">
                                Reason for cancellation (optional)
                            </label>
                            <input id="cancel-reason"
                                   name="reason"
                                   type="text"
                                   maxlength="500"
                                   placeholder="Changed my mind, wrong size, etc."
                                   style="width: 100%; min-height: 40px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px;">
                            <button type="submit" class="cancel-order-button">Cancel order</button>
                        </form>
                    @endif
                </section>
            @endif
        </div>
    @endif
</main>
@endsection
