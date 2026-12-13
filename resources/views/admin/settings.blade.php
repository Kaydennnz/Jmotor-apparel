@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Settings | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-settings-heading">
    <div class="panel-section-header">
        <h1 id="admin-settings-heading">Settings</h1>
    </div>

    <form method="POST" action="{{ route('admin.settings.update') }}"
          enctype="multipart/form-data"
          data-confirm="Save shop, payment method, and threshold settings?">
        @csrf
        @method('PUT')

        <div class="account-settings-grid">
            <section class="admin-card panel-form">
                <h2 style="margin-top: 0;">Store &amp; Inventory</h2>

                <div class="ui-field">
                    <label for="setting-shop-name">Shop name</label>
                    <input id="setting-shop-name" name="shop_name" type="text" maxlength="150"
                           value="{{ old('shop_name', $settings->shop_name) }}" required>
                </div>

                <div class="ui-field">
                    <label for="setting-contact-phone">Contact phone</label>
                    <div class="phone-input-wrap">
                        <span class="phone-prefix">+63</span>
                        <input id="setting-contact-phone" name="contact_phone" type="tel" inputmode="numeric"
                               pattern="9[0-9]{9}" maxlength="10" placeholder="9XXXXXXXXX"
                               value="{{ \App\Support\PhoneHelper::toTenDigits(old('contact_phone', $settings->contact_phone)) }}" required>
                    </div>
                </div>

                <div class="ui-field">
                    <label for="setting-address">Shop address</label>
                    <input id="setting-address" name="address" type="text" maxlength="255"
                           value="{{ old('address', $settings->address) }}" required>
                </div>

                <div class="ui-field">
                    <label for="setting-low-stock-threshold">Low-stock threshold</label>
                    <input id="setting-low-stock-threshold" name="low_stock_threshold" type="number" min="0" step="1"
                           value="{{ old('low_stock_threshold', $settings->low_stock_threshold) }}" required>
                </div>
            </section>

            <section class="admin-card panel-form">
                <h2 style="margin-top: 0;">Payments &amp; GCash</h2>

                <div class="ui-field">
                    <label for="setting-gcash-name">GCash account name</label>
                    <input id="setting-gcash-name" name="gcash_name" type="text" maxlength="100"
                           value="{{ old('gcash_name', $settings->gcash_name) }}" required>
                </div>

                <div class="ui-field">
                    <label for="setting-gcash-number">GCash number</label>
                    <div class="phone-input-wrap">
                        <span class="phone-prefix">+63</span>
                        <input id="setting-gcash-number" name="gcash_number" type="tel" inputmode="numeric"
                               pattern="9[0-9]{9}" maxlength="10" placeholder="9XXXXXXXXX"
                               value="{{ \App\Support\PhoneHelper::toTenDigits(old('gcash_number', $settings->gcash_number)) }}" required>
                    </div>
                </div>

                <div class="ui-field">
                    <label for="setting-gcash-qr">GCash QR code image (optional, max 3MB)</label>
                    <input id="setting-gcash-qr" name="gcash_qr_image" type="file" accept="image/*">
                    @if ($settings->gcash_qr_image)
                        <div style="margin-top: 8px; display: flex; align-items: center; gap: 12px;">
                            <img src="{{ $settings->gcash_qr_image }}" alt="Current GCash QR code"
                                 style="width: 72px; height: 72px; object-fit: contain; border: 1px solid rgba(0,0,0,0.12); border-radius: 8px; background: #fff; padding: 4px;">
                            <label class="admin-active-field" style="margin: 0; font-size: 0.84rem;">
                                <input type="checkbox" name="remove_gcash_qr" value="1" style="width: 16px; height: 16px;">
                                <span>Remove current QR</span>
                            </label>
                        </div>
                    @endif
                </div>

                <div class="ui-field">
                    <label for="setting-current-password">Admin password <span style="font-weight: 400; color: rgba(0,0,0,0.55);">(required if changing GCash details)</span></label>
                    <span class="password-toggle-wrap">
                        <input id="setting-current-password" name="current_password" type="password"
                               autocomplete="current-password" placeholder="Only needed when changing GCash name/number">
                        @include('partials.password-toggle', ['id' => 'setting-current-password'])
                    </span>
                </div>

                <fieldset class="ui-field settings-toggles">
                    <legend>Payment methods</legend>
                    <label class="admin-active-field">
                        <input type="checkbox" name="payment_cod_enabled" value="1"
                               {{ old('payment_cod_enabled', $settings->payment_cod_enabled) ? 'checked' : '' }}>
                        <span>Enable Cash on Delivery (COD)</span>
                    </label>
                    <label class="admin-active-field">
                        <input type="checkbox" name="payment_gcash_enabled" value="1"
                               {{ old('payment_gcash_enabled', $settings->payment_gcash_enabled) ? 'checked' : '' }}>
                        <span>Enable GCash</span>
                    </label>
                    <label class="admin-active-field">
                        <input type="checkbox" name="payment_card_enabled" value="1"
                               {{ old('payment_card_enabled', $settings->payment_card_enabled) ? 'checked' : '' }}>
                        <span>Enable Card (Simulated Demo)</span>
                    </label>
                </fieldset>

                <button class="add-button admin-action-button" type="submit" style="width: auto;">Save settings</button>
            </section>
        </div>
    </form>
</section>
@endsection
