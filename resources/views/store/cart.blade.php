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
        <div class="cart-items" aria-live="polite">
            @foreach ($items as $item)
                <article class="cart-item">
                    <div>
                        <h2 class="cart-item-name">{{ $item['product_name'] }}</h2>
                        <p class="cart-item-options">{{ $item['size'] }} · {{ $item['color'] }} ({{ $item['stock'] }} available)</p>
                        <p class="cart-item-unit-price">₱{{ number_format($item['unit_price'], 2) }} each</p>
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

        <section class="cart-summary">
            <p class="cart-total-label">
                Cart total
                <strong>₱{{ number_format($total, 2) }}</strong>
            </p>
            <a class="checkout-button" href="{{ route('checkout.show') }}">Proceed to checkout</a>
        </section>
    @endif
</main>
@endsection
