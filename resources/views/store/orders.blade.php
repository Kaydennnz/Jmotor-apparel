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
                    @php
                        $statusLabels = [
                            'pending' => 'Pending',
                            'confirmed' => 'Confirmed',
                            'shipped' => 'Shipped',
                            'out_for_delivery' => 'Out for delivery today',
                            'delivered' => 'Delivered',
                            'cancelled' => 'Cancelled',
                        ];
                        $statusDisplay = $statusLabels[$order->status] ?? ucfirst($order->status);
                    @endphp
                    <div>
                        <span class="order-list-heading">{{ $title }}</span>
                        <span class="order-list-status"> · {{ $statusDisplay }}</span>
                        @if ($order->latestPayment?->status === 'refund_pending')
                            <span class="status-badge status-refund_pending" style="margin-left: 6px; font-size: 0.72rem;">Refund pending</span>
                        @endif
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
                            Status: {{ $statusDisplay }}
                            @if ($order->latestPayment)
                                · Payment: {{ strtoupper($order->latestPayment->method) }} ({{ str_replace('_', ' ', $order->latestPayment->status) }})
                            @endif
                        </p>
                        <p style="margin: 4px 0 14px; color: #68736c; font-size: 0.86rem;">
                            Placed {{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                        </p>

                        @if ($order->status === 'out_for_delivery')
                            <p class="success-banner" style="margin: 0 0 14px;">
                                Your parcel is out for delivery and expected to arrive today.
                            </p>
                        @endif

                        @if ($order->latestPayment?->status === 'refund_pending')
                            <p class="page-message" style="margin: 0 0 14px;">
                                Refund pending staff processing. Our team will process your GCash refund shortly.
                            </p>
                        @endif

                        @if ($order->status !== 'cancelled')
                            @php
                                $steps = [
                                    'pending' => 'Pending',
                                    'confirmed' => 'Confirmed',
                                    'shipped' => 'Shipped',
                                    'out_for_delivery' => 'Out for Delivery',
                                    'delivered' => 'Delivered',
                                ];
                                $stepKeys = array_keys($steps);
                                $currentIdx = array_search($order->status, $stepKeys, true);
                            @endphp
                            <div style="display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; margin: 0 0 16px;">
                                @foreach ($steps as $key => $label)
                                    @php
                                        $idx = array_search($key, $stepKeys, true);
                                        $done = $currentIdx !== false && $idx <= $currentIdx;
                                    @endphp
                                    <div style="text-align: center; padding: 6px 4px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; border: 1px solid {{ $done ? '#263f30' : '#d8dfd9' }}; background: {{ $done ? '#eaf3dc' : '#f7f8f7' }}; color: {{ $done ? '#263f30' : '#68736c' }};">
                                        {{ $label }}
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <h3 style="margin: 14px 0 6px; font-size: 0.95rem;">Shipping address</h3>
                        <p class="order-detail-address" style="margin: 0 0 14px;">{{ $order->recipient_name }} · {{ $order->recipient_phone }}
{{ $order->shipping_address }}</p>
                        @if ($order->delivery_note)
                            <p class="order-detail-address" style="margin: 0 0 14px; white-space: pre-line;">
                                <strong>Delivery note:</strong> {{ $order->delivery_note }}
                            </p>
                        @endif

                        <h3 style="margin: 14px 0 8px; font-size: 0.95rem;">Items</h3>
                        <div class="order-detail-items">
                            @foreach ($order->items as $item)
                                <div class="order-detail-item" style="flex-wrap: wrap; gap: 8px;">
                                    <p style="flex: 1 1 220px;">
                                        <strong>{{ $item->variant?->product?->name ?? 'Product' }}</strong><br>
                                        {{ $item->variant?->size ?: 'Default size' }} · {{ $item->variant?->color ?: 'Default color' }}
                                        × {{ $item->quantity }} (₱{{ number_format((float) $item->unit_price, 2) }} each)
                                    </p>
                                    <div style="display: flex; align-items: center; gap: 10px;">
                                        <strong>₱{{ number_format((float) $item->unit_price * $item->quantity, 2) }}</strong>
                                        @if ($order->status === 'delivered')
                                            @if ($item->review)
                                                <span class="status-badge status-delivered" style="font-size: 0.76rem;">
                                                    Reviewed ★ {{ $item->review->rating }}/5
                                                </span>
                                            @else
                                                <button type="button"
                                                        class="secondary-button admin-small-button"
                                                        style="width: auto; margin: 0;"
                                                        data-open-review="{{ $item->id }}"
                                                        data-review-action="{{ route('orders.items.review', $item) }}"
                                                        data-review-item="{{ ($item->variant?->product?->name ?? 'Product').' ('.($item->variant?->size ?: 'Default').' · '.($item->variant?->color ?: 'Default').')' }}">
                                                    Rate &amp; Review
                                                </button>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <p class="order-detail-total">Total: ₱{{ number_format((float) $order->total_amount, 2) }}</p>

                        @if ($order->statusLogs->isNotEmpty())
                            <h3 style="margin: 14px 0 6px; font-size: 0.95rem;">Tracking history</h3>
                            <ol class="detail-status-log" style="margin: 0 0 12px; padding-left: 18px; font-size: 0.84rem; color: #354239;">
                                @foreach ($order->statusLogs as $log)
                                    <li>
                                        {{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                                        · {{ ucfirst(str_replace('_', ' ', $log->new_status)) }}
                                        @if ($log->reason)
                                            — {{ $log->reason }}
                                        @endif
                                    </li>
                                @endforeach
                            </ol>
                        @endif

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
                        @elseif ($order->status === 'delivered' && ! in_array($order->latestPayment?->status, ['refund_pending', 'refunded'], true))
                            <form method="POST"
                                  action="{{ route('orders.return-request', $order) }}"
                                  data-confirm="Submit a return/refund request for Order #{{ $order->id }}?"
                                  style="margin-top: 14px; padding-top: 12px; border-top: 1px solid #e5e7eb;">
                                @csrf
                                <label for="return-reason-{{ $order->id }}" style="display: block; margin: 0 0 6px; font-size: 0.85rem; font-weight: 700; color: #354239;">
                                    Need a return or refund?
                                </label>
                                <input id="return-reason-{{ $order->id }}"
                                       name="reason"
                                       type="text"
                                       maxlength="500"
                                       required
                                       placeholder="Wrong size, damaged item, defective, etc."
                                       style="width: 100%; min-height: 40px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 8px 10px; margin-bottom: 10px;">
                                <button type="submit" class="secondary-button ui-btn" style="width: auto;">Request return / refund</button>
                            </form>
                        @endif
                    </div>
                    <div class="ui-dialog-footer">
                        <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Close</button>
                    </div>
                </dialog>
            @endforeach
        </div>

        <div style="margin-top: 16px;">
            {{ $orders->links('partials.pagination') }}
        </div>
    @endif
</main>

<dialog id="review-modal" class="ui-dialog" aria-labelledby="review-modal-title">
    <div class="ui-dialog-header">
        <h2 id="review-modal-title" class="ui-dialog-title">Rate &amp; Review Item</h2>
        <button type="button" class="ui-dialog-close" onclick="this.closest('dialog').close()" aria-label="Close">×</button>
    </div>
    <form id="review-modal-form" method="POST" action="" enctype="multipart/form-data">
        @csrf
        <div class="ui-dialog-body">
            <p id="review-item-label" style="margin: 0 0 12px; font-weight: 700; color: #1e2d26;"></p>

            <label style="display: block; margin-bottom: 6px; font-weight: 700;">Rating</label>
            <input type="hidden" name="rating" id="review-rating-input" value="5">
            <div id="review-stars" style="display: flex; gap: 6px; margin-bottom: 14px;">
                @for ($s = 1; $s <= 5; $s++)
                    <button type="button" class="review-star-btn" data-star="{{ $s }}"
                            style="font-size: 1.5rem; background: none; border: 1px solid #d5ddd6; border-radius: 6px; padding: 4px 10px; cursor: pointer; color: #d97706;">
                        ★
                    </button>
                @endfor
            </div>

            <label style="display: block; margin-bottom: 6px; font-weight: 700;">Quick tags (optional)</label>
            <div style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 14px;">
                @foreach (['Good quality', 'Looks great', 'Fits well', 'Delivered safely', 'Fast delivery'] as $tag)
                    <label style="display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border: 1px solid #cdd4ce; border-radius: 999px; font-size: 0.82rem; cursor: pointer; background: #f7f9f7;">
                        <input type="checkbox" name="tags[]" value="{{ $tag }}">
                        <span>{{ $tag }}</span>
                    </label>
                @endforeach
            </div>

            <label for="review-comment" style="display: block; margin-bottom: 6px; font-weight: 700;">Comment (optional)</label>
            <textarea id="review-comment" name="comment" rows="3" maxlength="1000"
                      placeholder="How was the fit, material, look, and delivery?"
                      style="width: 100%; border: 1px solid #cdd4ce; border-radius: 6px; padding: 8px 10px; margin-bottom: 12px;"></textarea>

            <label for="review-image" style="display: block; margin-bottom: 6px; font-weight: 700;">Upload photo (optional, max 3MB)</label>
            <input id="review-image" name="image" type="file" accept="image/*">
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="add-button ui-btn">Submit review</button>
        </div>
    </form>
</dialog>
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

    const reviewModal = document.getElementById('review-modal');
    const reviewForm = document.getElementById('review-modal-form');
    const reviewItemLabel = document.getElementById('review-item-label');
    const ratingInput = document.getElementById('review-rating-input');
    const starBtns = document.querySelectorAll('.review-star-btn');

    function paintStars(val) {
        ratingInput.value = String(val);
        starBtns.forEach(btn => {
            const s = Number(btn.dataset.star);
            btn.style.color = s <= val ? '#d97706' : '#cbd5e1';
            btn.style.background = s <= val ? '#fef3c7' : '#ffffff';
        });
    }

    starBtns.forEach(btn => {
        btn.addEventListener('click', () => paintStars(Number(btn.dataset.star)));
    });

    document.querySelectorAll('[data-open-review]').forEach(btn => {
        btn.addEventListener('click', () => {
            const parentModal = btn.closest('dialog');
            if (parentModal) parentModal.close();
            reviewForm.action = btn.dataset.reviewAction;
            reviewItemLabel.textContent = btn.dataset.reviewItem || 'Product';
            reviewForm.reset();
            paintStars(5);
            reviewModal.showModal();
        });
    });
})();
</script>
@endpush
