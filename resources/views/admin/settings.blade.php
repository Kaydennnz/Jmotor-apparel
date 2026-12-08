@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Settings | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-settings-heading">
    <div class="panel-section-header">
        <h1 id="admin-settings-heading">Settings</h1>
    </div>

    <div class="panel-card">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="panel-form"
              data-confirm="Save shop, payment method, and threshold settings?">
            @csrf
            @method('PUT')

            <div class="ui-field">
                <label for="setting-shop-name">Shop name</label>
                <input id="setting-shop-name" name="shop_name" type="text" maxlength="150"
                       value="{{ old('shop_name', $settings->shop_name) }}" required>
            </div>

            <div class="ui-field">
                <label for="setting-contact-phone">Contact phone</label>
                <input id="setting-contact-phone" name="contact_phone" type="tel" inputmode="numeric"
                       pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX"
                       value="{{ old('contact_phone', $settings->contact_phone) }}" required>
            </div>

            <div class="ui-field">
                <label for="setting-address">Shop address</label>
                <input id="setting-address" name="address" type="text" maxlength="255"
                       value="{{ old('address', $settings->address) }}" required>
            </div>

            <div class="ui-field">
                <label for="setting-gcash-name">GCash account name</label>
                <input id="setting-gcash-name" name="gcash_name" type="text" maxlength="100"
                       value="{{ old('gcash_name', $settings->gcash_name) }}" required>
            </div>

            <div class="ui-field">
                <label for="setting-gcash-number">GCash number</label>
                <input id="setting-gcash-number" name="gcash_number" type="tel" inputmode="numeric"
                       pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX"
                       value="{{ old('gcash_number', $settings->gcash_number) }}" required>
            </div>

            <div class="ui-field">
                <label for="setting-low-stock-threshold">Low-stock threshold</label>
                <input id="setting-low-stock-threshold" name="low_stock_threshold" type="number" min="0" step="1"
                       value="{{ old('low_stock_threshold', $settings->low_stock_threshold) }}" required>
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

            <button class="add-button admin-action-button" type="submit">Save settings</button>
        </form>
    </div>
</section>
@endsection
