@extends('layouts.store')

@section('title', 'Account Settings | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Your account</p>
        <h1>Account Settings</h1>
    </div>

    @if (session('status'))
        <p class="success-banner" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="account-settings-grid">
        <section class="checkout-section">
            <h2>Profile</h2>
            <form method="POST" action="{{ route('account.profile') }}" class="panel-form" data-confirm="Save profile name changes?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="acc-phone">Phone number</label>
                    <input id="acc-phone" type="text" value="{{ $user->phone }}" disabled>
                </div>
                <div class="ui-field">
                    <label for="acc-name">Display name</label>
                    <input id="acc-name" name="display_name" type="text" maxlength="100"
                           value="{{ old('display_name', $user->display_name) }}" required>
                </div>
                <button type="submit" class="add-button">Save profile</button>
            </form>
        </section>

        <section class="checkout-section">
            <h2>Change Password</h2>
            <form method="POST" action="{{ route('account.password') }}" class="panel-form" data-confirm="Update your account password?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="acc-cur-pw">Current password</label>
                    <input id="acc-cur-pw" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <div class="ui-field">
                    <label for="acc-new-pw">New password</label>
                    <input id="acc-new-pw" name="password" type="password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="ui-field">
                    <label for="acc-conf-pw">Confirm new password</label>
                    <input id="acc-conf-pw" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
                </div>
                <button type="submit" class="add-button">Update password</button>
            </form>
        </section>

        <section class="checkout-section" style="grid-column: 1 / -1;">
            <h2>Default Shipping Address</h2>
            <form method="POST" action="{{ route('account.address') }}" class="panel-form" data-confirm="Save your default shipping address?">
                @csrf
                @method('PUT')
                <div class="admin-form-grid">
                    <div class="ui-field">
                        <label for="acc-rec-name">Recipient name</label>
                        <input id="acc-rec-name" name="recipient_name" type="text" maxlength="100"
                               value="{{ old('recipient_name', $address?->recipient_name ?? $user->display_name) }}" required>
                    </div>
                    <div class="ui-field">
                        <label for="acc-rec-phone">Recipient phone</label>
                        <input id="acc-rec-phone" name="recipient_phone" type="tel" inputmode="numeric"
                               pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX"
                               value="{{ old('recipient_phone', $address?->recipient_phone ?? $user->phone) }}" required>
                    </div>
                </div>
                <div class="ui-field">
                    <label for="acc-street">Street address</label>
                    <input id="acc-street" name="street_address" type="text" maxlength="255"
                           value="{{ old('street_address', $address?->street_address) }}" required>
                </div>
                <div class="admin-form-grid">
                    <div class="ui-field">
                        <label for="acc-brgy">Barangay</label>
                        <input id="acc-brgy" name="barangay" type="text" maxlength="100"
                               value="{{ old('barangay', $address?->barangay) }}" required>
                    </div>
                    <div class="ui-field">
                        <label for="acc-city">City</label>
                        <input id="acc-city" name="city" type="text" maxlength="100"
                               value="{{ old('city', $address?->city) }}" required>
                    </div>
                    <div class="ui-field">
                        <label for="acc-prov">Province</label>
                        <input id="acc-prov" name="province" type="text" maxlength="100"
                               value="{{ old('province', $address?->province) }}" required>
                    </div>
                    <div class="ui-field">
                        <label for="acc-zip">Postal code</label>
                        <input id="acc-zip" name="postal_code" type="text" maxlength="20"
                               value="{{ old('postal_code', $address?->postal_code) }}" required>
                    </div>
                </div>
                <button type="submit" class="add-button">Save address</button>
            </form>
        </section>
    </div>
</main>
@endsection
