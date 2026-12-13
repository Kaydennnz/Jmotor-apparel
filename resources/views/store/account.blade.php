@extends('layouts.store')

@section('title', 'Account Settings | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Your account</p>
        <h1>Account Settings</h1>
    </div>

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
                    <input id="acc-phone" type="text" value="{{ $user->phone ? '+63 '.\App\Support\PhoneHelper::toTenDigits($user->phone) : 'Not set' }}" disabled>
                </div>
                <div class="ui-field">
                    <label for="acc-name">Full name</label>
                    <input id="acc-name" name="display_name" type="text" maxlength="100"
                           value="{{ old('display_name', $user->display_name) }}" required>
                </div>
                <div class="ui-field">
                    <label for="acc-email">Email (optional)</label>
                    <input id="acc-email" name="email" type="email" maxlength="255"
                           placeholder="you@example.com"
                           value="{{ old('email', $user->email) }}">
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
                    <span class="password-toggle-wrap">
                        <input id="acc-cur-pw" name="current_password" type="password" autocomplete="current-password" required>
                        @include('partials.password-toggle', ['id' => 'acc-cur-pw'])
                    </span>
                </div>
                <div class="ui-field">
                    <label for="acc-new-pw">New password</label>
                    <span class="password-toggle-wrap">
                        <input id="acc-new-pw" name="password" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'acc-new-pw'])
                    </span>
                </div>
                <div class="ui-field">
                    <label for="acc-conf-pw">Confirm new password</label>
                    <span class="password-toggle-wrap">
                        <input id="acc-conf-pw" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'acc-conf-pw'])
                    </span>
                </div>
                <button type="submit" class="add-button">Update password</button>
            </form>
        </section>

        <section class="checkout-section" style="grid-column: 1 / -1;">
            <h2>Change Login Phone Number</h2>
            @if ($pendingNewPhone)
                @if ($demoPhoneCode)
                    <div class="demo-otp-box" role="status" style="margin-bottom: 12px;">
                        <p class="demo-otp-title">Simulated SMS Preview ({{ $pendingNewPhone }})</p>
                        <p class="demo-otp-text">Your Jmotor Apparel phone change code is <strong>{{ $demoPhoneCode }}</strong></p>
                    </div>
                @endif
                <form method="POST" action="{{ route('account.phone.verify') }}" class="panel-form" data-confirm="Change your login phone number to {{ $pendingNewPhone }}?">
                    @csrf
                    <div class="ui-field">
                        <label for="acc-phone-code">Enter 6-digit verification code sent to {{ $pendingNewPhone }}</label>
                        <input id="acc-phone-code" name="code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                    </div>
                    <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                        <button type="submit" class="add-button" style="width: auto;">Verify &amp; update phone</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('account.phone.reset') }}" style="margin-top: 8px;">
                    @csrf
                    <button type="submit" class="secondary-button" style="width: auto;">Cancel phone change</button>
                </form>
            @else
                <form method="POST" action="{{ route('account.phone.request-code') }}" class="panel-form">
                    @csrf
                    <div class="ui-field">
                        <label for="acc-new-phone">New login phone number (requires OTP verification)</label>
                        <div class="phone-input-wrap">
                            <span class="phone-prefix">+63</span>
                            <input id="acc-new-phone" name="new_phone" type="tel" inputmode="numeric"
                                   pattern="9[0-9]{9}" maxlength="10" placeholder="9XXXXXXXXX" required>
                        </div>
                    </div>
                    <button type="submit" class="secondary-button" style="width: auto;">Send verification code</button>
                </form>
            @endif
        </section>

        <section class="checkout-section" style="grid-column: 1 / -1;">
            <h2>Default Shipping Address</h2>
            <form method="POST" action="{{ route('account.address') }}" class="panel-form" data-confirm="Save your default shipping address?">
                @csrf
                @method('PUT')
                @include('partials.ph-address-fields', ['prefix' => 'acc', 'savedAddress' => $address])
                <button type="submit" class="add-button" style="margin-top: 10px;">Save address</button>
            </form>
        </section>
    </div>
</main>
@endsection
