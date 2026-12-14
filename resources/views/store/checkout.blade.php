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
            $canUseCod = $settings->payment_cod_enabled && auth()->user()->phone_verified;
            $anyPaymentEnabled = $canUseCod || $settings->payment_gcash_enabled || $settings->payment_card_enabled;
            $defaultMethod = old('payment_method');
            if ($defaultMethod === 'cod' && ! $canUseCod) {
                $defaultMethod = null;
            }
            if (! $defaultMethod) {
                if ($canUseCod) {
                    $defaultMethod = 'cod';
                } elseif ($settings->payment_gcash_enabled) {
                    $defaultMethod = 'gcash';
                } elseif ($settings->payment_card_enabled) {
                    $defaultMethod = 'card';
                }
            }
            $confirmationItems = $items->map(fn ($item) => $item['product_name']
                .' — Size: '.$item['size']
                .' · Color: '.$item['color']
                .' · Quantity: '.$item['quantity']
                .' · Line price: ₱'.number_format((float) $item['line_total'], 2)
            )->implode("\n");
            $confirmationMessage = "Place this order?\n{$confirmationItems}\nTotal: ₱".number_format($total, 2);
        @endphp

        <div class="checkout-layout">
            <section class="checkout-section">
                <h2>Shipping address</h2>

                <form id="checkout-form" method="POST" action="{{ route('checkout.place') }}"
                      enctype="multipart/form-data"
                      data-confirm="{{ $confirmationMessage }}">
                    @csrf
                    @if (! empty($isBuyNow))
                        <input type="hidden" name="buy_now" value="1">
                    @endif
                    @include('partials.ph-address-fields', ['prefix' => 'chk', 'savedAddress' => $savedAddress])

                    <fieldset class="payment-methods">
                        <legend>Payment method</legend>

                        @if ($settings->payment_cod_enabled)
                            <label>
                                <input type="radio" name="payment_method" value="cod"
                                       {{ $canUseCod ? '' : 'disabled' }}
                                       {{ $defaultMethod === 'cod' ? 'checked' : '' }} required>
                                Cash on delivery (COD)
                            </label>
                            @unless (auth()->user()->phone_verified)
                                <p class="field-error">
                                    Verify your phone number to use Cash on Delivery.
                                    <a href="{{ route('account.show') }}">Go to account settings</a>
                                </p>
                            @endunless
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
                            <p class="field-error">No payment methods are currently available.</p>
                        @endif

                        @if ($settings->payment_gcash_enabled)
                            @php($payMongoEnabled = config('jmotor.paymongo.enabled') && config('jmotor.paymongo.secret_key'))
                            <div id="gcash-fields" class="payment-subbox" {{ $defaultMethod === 'gcash' ? '' : 'hidden' }}>
                                <p class="payment-info-note">
                                    @if ($payMongoEnabled)
                                        Leave the reference number blank to pay via <strong>PayMongo GCash</strong>, or send <strong>₱{{ number_format($total, 2) }}</strong> manually to GCash <strong>{{ $settings->gcash_name }}</strong> ({{ $settings->gcash_number }}) and enter your reference number below.
                                    @else
                                        Send <strong>₱{{ number_format($total, 2) }}</strong> to GCash
                                        <strong>{{ $settings->gcash_name }}</strong> ({{ $settings->gcash_number }}), then enter your reference number below.
                                    @endif
                                </p>
                                @if ($settings->gcash_qr_image)
                                    <div style="margin: 10px 0 12px; text-align: center; background: #ffffff; border: 1px solid rgba(0,0,0,0.08); border-radius: 10px; padding: 12px;">
                                        <img src="{{ $settings->gcash_qr_image }}" alt="Store GCash QR code"
                                             style="max-width: 180px; max-height: 180px; object-fit: contain; display: block; margin: 0 auto 6px;">
                                        <span style="font-size: 0.8rem; color: rgba(0,0,0,0.6);">Scan to pay via GCash</span>
                                    </div>
                                @endif
                                <label for="reference-number">GCash reference number</label>
                                <input id="reference-number" name="reference_number" type="text" maxlength="255"
                                       value="{{ old('reference_number') }}">

                                <label for="gcash-proof-image" style="margin-top: 8px; display: block;">Receipt screenshot (optional, max 3MB)</label>
                                <input id="gcash-proof-image" name="proof_image" type="file" accept="image/*">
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
                                        <span class="password-toggle-wrap">
                                            <input id="card-cvv" type="password" inputmode="numeric" autocomplete="off"
                                                   placeholder="123" maxlength="4">
                                            @include('partials.password-toggle', ['id' => 'card-cvv'])
                                        </span>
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
        if (refInput) refInput.required = selected === 'gcash' && !@json((bool) (config('jmotor.paymongo.enabled') && config('jmotor.paymongo.secret_key')));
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
