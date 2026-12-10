@extends('layouts.store')

@section('title', 'Your Cart | Jmotor Apparel')

@section('content')
<main class="cart-page">
    <div class="cart-heading">
        <div>
            <p class="eyebrow">Your selection</p>
            <h1>Your cart</h1>
        </div>
        <a class="continue-shopping" href="{{ route('catalog') }}">Continue shopping</a>
    </div>

    @if (session('status'))
        <p class="success-banner" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="cart-page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    @if ($items->isEmpty())
        <section class="empty-message">
            <p>Your cart is empty.</p>
            <p style="margin-top: 12px;"><a class="continue-shopping" href="{{ route('catalog') }}">Browse gear</a></p>
        </section>
    @else
        @php
            $hasCartIssue = $items->contains(fn ($i) => ! $i['is_available'] || $i['stock'] < $i['quantity'] || $i['stock'] < 1);
        @endphp
        <div class="figma-cart-layout">
            <div class="figma-cart-card" aria-live="polite">
                @foreach ($items as $item)
                    @php
                        $itemUnavailable = ! $item['is_available'];
                        $itemInsufficient = $item['is_available'] && ($item['stock'] < $item['quantity'] || $item['stock'] < 1);
                    @endphp
                    <article class="cart-item figma-cart-row">
                        <div>
                            <h2 class="cart-item-name">{{ $item['product_name'] }}</h2>
                            <p class="cart-item-options">{{ $item['size'] }} · {{ $item['color'] }} ({{ $item['stock'] }} available)</p>
                            <p class="cart-item-unit-price">₱{{ number_format($item['unit_price'], 2) }} each</p>
                            @if ($itemUnavailable)
                                <p class="field-error" style="margin: 4px 0 0;">No longer available — please remove this item.</p>
                            @elseif ($itemInsufficient)
                                <p class="field-error" style="margin: 4px 0 0;">
                                    {{ $item['stock'] < 1 ? 'Out of stock — please remove this item.' : 'Only '.$item['stock'].' left in stock — please lower quantity.' }}
                                </p>
                            @endif
                        </div>

                        <form method="POST" action="{{ route('cart.items.update', $item['variant_id']) }}" style="display: flex; align-items: end; gap: 6px;">
                            @csrf
                            @method('PATCH')
                            <label class="cart-quantity-label">
                                Qty
                                <input class="cart-quantity-input"
                                       type="number"
                                       name="quantity"
                                       min="1"
                                       max="{{ min(99, max(1, $item['stock'])) }}"
                                       value="{{ $item['quantity'] }}"
                                       onchange="this.form.submit()">
                            </label>
                        </form>

                        <p class="cart-line-total">₱{{ number_format($item['line_total'], 2) }}</p>

                        <form method="POST" action="{{ route('cart.items.destroy', $item['variant_id']) }}"
                              data-confirm="Remove {{ $item['product_name'] }} from your cart?" data-confirm-danger="true">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="cart-remove-button">Remove</button>
                        </form>
                    </article>
                @endforeach
            </div>

            <section class="figma-cart-summary">
                <h2>Order Summary</h2>
                <div class="figma-summary-row">
                    <span>Subtotal</span>
                    <strong>₱{{ number_format($total, 2) }}</strong>
                </div>
                <div class="figma-summary-row figma-summary-total">
                    <span>Total</span>
                    <strong>₱{{ number_format($total, 2) }}</strong>
                </div>
                @if ($hasCartIssue)
                    <button type="button" class="checkout-button figma-pill-btn" disabled style="width: 100%; opacity: 0.5; cursor: not-allowed;">
                        Resolve cart issues to checkout
                    </button>
                @else
                    <a class="checkout-button figma-pill-btn" href="{{ route('checkout.show') }}" style="width: 100%; text-align: center;">
                        Go to Checkout &rarr;
                    </a>
                @endif
            </section>
        </div>
    @endif
</main>
@endsection
