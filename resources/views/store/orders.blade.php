@extends('layouts.store')

@section('title', 'My Orders | Jmotor Apparel')

@section('content')
<main class="cart-page">
    <div class="cart-heading">
        <div>
            <p class="eyebrow">Your account</p>
            <h1>My orders</h1>
        </div>
        <a class="continue-shopping" href="{{ route('catalog') }}">Continue shopping &rarr;</a>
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
            <p style="margin-top: 12px;"><a class="continue-shopping" href="{{ route('catalog') }}">Start shopping &rarr;</a></p>
        </section>
    @else
        <div class="orders-list" aria-label="Order history">
            @foreach ($orders as $order)
                @php
                    $firstItem = $order->items->first();
                    $extraCount = $order->items->count() - 1;
                    $title = $firstItem?->variant?->product?->name ?? 'Order item';
                    if ($extraCount > 0) {
                        $title .= " (+{$extraCount} more)";
                    }
                    $subtitle = $firstItem
                        ? ($firstItem->variant?->size ?: 'Default').' · '.($firstItem->variant?->color ?: 'Default').' × '.$firstItem->quantity
                        : '';
                @endphp

                <button type="button"
                        class="order-list-item"
                        data-open-order="{{ $order->id }}">
                    <div>
                        <span class="order-list-heading">{{ $title }}</span>
                        <span class="order-list-status"> · {{ $order->status }}</span>
                        @if ($subtitle)
                            <div class="order-list-date" style="margin-top: 3px;">{{ $subtitle }}</div>
                        @endif
                        <div class="order-list-date" style="margin-top: 3px;">
                            {{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                            @if ($order->latestPayment)
                                · {{ strtoupper($order->latestPayment->method) }} ({{ $order->latestPayment->status }})
                            @endif
                        </div>
                    </div>
                    <strong>₱{{ number_format((float) $order->total_amount, 2) }}</strong>
                </button>

                <dialog id="order-modal-{{ $order->id }}" class="ui-dialog ui-detail-dialog" aria-labelledby="order-modal-title-{{ $order->id }}">
                    <div class="ui-dialog-header">
                        <h2 id="order-modal-title-{{ $order->id }}" class="ui-dialog-title">{{ $title }}</h2>
                        <button type="button" class="ui-dialog-close" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
                    </div>
                    <div class="ui-dialog-body">
                        <p class="order-detail-status" style="margin-top: 0;">
                            Status: {{ ucfirst($order->status) }}
                            @if ($order->latestPayment)
                                · Payment: {{ strtoupper($order->latestPayment->method) }} ({{ $order->latestPayment->status }})
                            @endif
                        </p>
                        <p style="margin: 4px 0 14px; color: #68736c; font-size: 0.86rem;">
                            Placed {{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                        </p>

                        <h3 style="margin: 14px 0 6px; font-size: 0.95rem;">Shipping address</h3>
                        <p class="order-detail-address" style="margin: 0 0 14px;">{{ $order->recipient_name }} · {{ $order->recipient_phone }}
{{ $order->shipping_address }}</p>

                        <h3 style="margin: 14px 0 8px; font-size: 0.95rem;">Items</h3>
                        <div class="order-detail-items">
                            @foreach ($order->items as $item)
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

                        <p class="order-detail-total">Total: ₱{{ number_format((float) $order->total_amount, 2) }}</p>

                        @if (in_array($order->status, ['pending', 'confirmed'], true))
                            <form method="POST"
                                  action="{{ route('orders.cancel', $order) }}"
                                  data-confirm="Are you sure you want to cancel this order?"
                                  data-confirm-danger="true">
                                @csrf
                                <label for="cancel-reason-{{ $order->id }}" style="display: block; margin: 12px 0 6px; font-size: 0.85rem; font-weight: 700; color: #354239;">
                                    Reason for cancellation (optional)
                                </label>
                                <input id="cancel-reason-{{ $order->id }}"
                                       name="reason"
                                       type="text"
                                       maxlength="500"
                                       placeholder="Changed my mind, wrong size, etc."
                                       style="width: 100%; min-height: 40px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px;">
                                <button type="submit" class="cancel-order-button">Cancel order</button>
                            </form>
                        @endif
                    </div>
                    <div class="ui-dialog-footer">
                        <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Close</button>
                    </div>
                </dialog>
            @endforeach
        </div>
    @endif
</main>
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-open-order]').forEach(btn => {
        btn.addEventListener('click', () => {
            const modal = document.getElementById('order-modal-' + btn.dataset.openOrder);
            if (modal) modal.showModal();
        });
    });
})();
</script>
@endpush
