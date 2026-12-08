@extends('layouts.store')

@section('title', 'Checkout | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Almost there</p>
        <h1>Checkout</h1>
    </div>

    @if ($errors->any())
        <p class="page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    @if ($items->isEmpty())
        <section class="empty-message">
            <p>Your cart is empty.</p>
            <p style="margin-top: 12px;"><a class="continue-shopping" href="{{ route('catalog') }}">Continue shopping</a></p>
        </section>
    @else
        @php
            $anyPaymentEnabled = $settings->payment_cod_enabled || $settings->payment_gcash_enabled || $settings->payment_card_enabled;
            $defaultMethod = old('payment_method');
            if (! $defaultMethod) {
                if ($settings->payment_cod_enabled) $defaultMethod = 'cod';
                elseif ($settings->payment_gcash_enabled) $defaultMethod = 'gcash';
                elseif ($settings->payment_card_enabled) $defaultMethod = 'card';
            }
        @endphp

        <div class="checkout-layout">
            <section class="checkout-section">
                <h2>Shipping address</h2>

                <form id="checkout-form" method="POST" action="{{ route('checkout.place') }}"
                      data-confirm="Place this order for ₱{{ number_format($total, 2) }}?">
                    @csrf
                    <div class="address-fields">
                        <label for="recipient-name">Recipient name</label>
                        <input id="recipient-name" name="recipient_name" type="text" maxlength="100"
                               value="{{ old('recipient_name', $savedAddress?->recipient_name ?? auth()->user()->display_name) }}" required>

                        <label for="recipient-phone">Phone number</label>
                        <input id="recipient-phone" name="recipient_phone" type="tel" inputmode="numeric"
                               pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX"
                               value="{{ old('recipient_phone', $savedAddress?->recipient_phone ?? auth()->user()->phone) }}" required>

                        <label for="street">Street address</label>
                        <input id="street" name="street_address" type="text" maxlength="255"
                               value="{{ old('street_address', $savedAddress?->street_address) }}" required>

                        <label for="barangay">Barangay</label>
                        <input id="barangay" name="barangay" type="text" maxlength="100"
                               value="{{ old('barangay', $savedAddress?->barangay) }}" required>

                        <label for="city">City</label>
                        <input id="city" name="city" type="text" maxlength="100"
                               value="{{ old('city', $savedAddress?->city) }}" required>

                        <label for="province">Province</label>
                        <input id="province" name="province" type="text" maxlength="100"
                               value="{{ old('province', $savedAddress?->province) }}" required>

                        <label for="postal-code">Postal code</label>
                        <input id="postal-code" name="postal_code" type="text" maxlength="20"
                               value="{{ old('postal_code', $savedAddress?->postal_code) }}" required>
                    </div>

                    <fieldset class="payment-methods">
                        <legend>Payment method</legend>

                        @if ($settings->payment_cod_enabled)
                            <label>
                                <input type="radio" name="payment_method" value="cod" {{ $defaultMethod === 'cod' ? 'checked' : '' }} required>
                                Cash on delivery (COD)
                            </label>
                        @endif

                        @if ($settings->payment_gcash_enabled)
                            <label>
                                <input type="radio" name="payment_method" value="gcash" {{ $defaultMethod === 'gcash' ? 'checked' : '' }} required>
                                GCash
                            </label>
                        @endif

                        @if ($settings->payment_card_enabled)
                            <label>
                                <input type="radio" name="payment_method" value="card" {{ $defaultMethod === 'card' ? 'checked' : '' }} required>
                                Card (Simulated Demo)
                            </label>
                        @endif

                        @if (! $anyPaymentEnabled)
                            <p class="field-error">No payment methods are currently enabled by the shop.</p>
                        @endif

                        @if ($settings->payment_gcash_enabled)
                            <div id="gcash-fields" class="payment-subbox" {{ $defaultMethod === 'gcash' ? '' : 'hidden' }}>
                                <p class="payment-info-note">
                                    Send <strong>₱{{ number_format($total, 2) }}</strong> to GCash
                                    <strong>{{ $settings->gcash_name }}</strong> ({{ $settings->gcash_number }}), then enter your reference number below.
                                </p>
                                <label for="reference-number">GCash reference number</label>
                                <input id="reference-number" name="reference_number" type="text" maxlength="255"
                                       value="{{ old('reference_number') }}">
                            </div>
                        @endif

                        @if ($settings->payment_card_enabled)
                            <div id="card-fields" class="payment-subbox" {{ $defaultMethod === 'card' ? '' : 'hidden' }}>
                                <p class="payment-demo-note">
                                    SIMULATED DEMO ONLY: No real payment is processed and card details are never sent to or stored on the server.
                                </p>
                                <label for="card-number">Card number</label>
                                <input id="card-number" type="text" inputmode="numeric" autocomplete="off"
                                       placeholder="4111 1111 1111 1111" maxlength="23">

                                <div class="admin-form-grid">
                                    <div>
                                        <label for="card-expiry">Expiry (MM/YY)</label>
                                        <input id="card-expiry" type="text" inputmode="numeric" autocomplete="off"
                                               placeholder="MM/YY" maxlength="5">
                                    </div>
                                    <div>
                                        <label for="card-cvv">CVV</label>
                                        <input id="card-cvv" type="password" inputmode="numeric" autocomplete="off"
                                               placeholder="123" maxlength="4">
                                    </div>
                                </div>
                                <p id="card-error" class="field-error" aria-live="polite"></p>
                            </div>
                        @endif
                    </fieldset>

                    <button class="add-button" type="submit" {{ $anyPaymentEnabled ? '' : 'disabled' }}>Place order</button>
                </form>
            </section>

            <section class="checkout-section" aria-labelledby="summary-title">
                <h2 id="summary-title">Order summary</h2>
                <div class="checkout-items">
                    @foreach ($items as $item)
                        <div class="checkout-item">
                            <div>
                                <p class="checkout-item-name">{{ $item['product_name'] }}</p>
                                <p class="checkout-item-options">{{ $item['size'] }} · {{ $item['color'] }} × {{ $item['quantity'] }}</p>
                            </div>
                            <strong>₱{{ number_format($item['line_total'], 2) }}</strong>
                        </div>
                    @endforeach
                </div>
                <p class="checkout-total">Total <strong>₱{{ number_format($total, 2) }}</strong></p>
            </section>
        </div>
    @endif
</main>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('checkout-form');
    if (!form) return;
    const gcashFields = document.getElementById('gcash-fields');
    const cardFields = document.getElementById('card-fields');
    const refInput = document.getElementById('reference-number');
    const cardError = document.getElementById('card-error');

    function syncPaymentBoxes() {
        const selected = form.querySelector('input[name="payment_method"]:checked')?.value;
        if (gcashFields) gcashFields.hidden = selected !== 'gcash';
        if (cardFields) cardFields.hidden = selected !== 'card';
        if (refInput) refInput.required = selected === 'gcash';
        if (cardError) cardError.textContent = '';
    }

    form.querySelectorAll('input[name="payment_method"]').forEach(radio => {
        radio.addEventListener('change', syncPaymentBoxes);
    });
    syncPaymentBoxes();

    form.addEventListener('submit', (e) => {
        const selected = form.querySelector('input[name="payment_method"]:checked')?.value;
        if (selected === 'card') {
            const digits = (document.getElementById('card-number')?.value || '').replace(/\D/g, '');
            const expiry = (document.getElementById('card-expiry')?.value || '').trim();
            const cvv = (document.getElementById('card-cvv')?.value || '').trim();
            if (digits.length < 13 || digits.length > 19 || !/^\d{2}\/\d{2}$/.test(expiry) || !/^\d{3,4}$/.test(cvv)) {
                e.preventDefault();
                if (cardError) cardError.textContent = 'Enter a valid demo card number (13–19 digits), MM/YY expiry, and 3–4 digit CVV.';
            }
        }
    });
})();
</script>
@endpush
