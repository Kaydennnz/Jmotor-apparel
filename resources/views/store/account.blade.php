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
    @if (session('status'))
        <p class="page-message" role="status">{{ session('status') }}</p>
    @endif

    <div class="account-settings-grid">
        <section class="checkout-section">
            <h2>Profile</h2>
            <form method="POST" action="{{ route('account.profile') }}" class="panel-form" data-confirm="Save profile changes?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="acc-phone">Phone number</label>
                    <input id="acc-phone" type="text" value="{{ $user->phone ? '+63 '.\App\Support\PhoneHelper::toTenDigits($user->phone) : 'Not set' }}" disabled>
                </div>
                @if (! $user->first_name && ! $user->middle_name && ! $user->last_name)
                    <p>Current name: <strong>{{ $user->display_name }}</strong>. Leave all name fields blank to keep it unchanged.</p>
                @endif
                <div class="ui-field">
                    <label for="acc-first-name">First name</label>
                    <input id="acc-first-name" name="first_name" type="text" maxlength="40"
                           autocomplete="given-name" value="{{ old('first_name', $user->first_name) }}">
                </div>
                <div class="ui-field">
                    <label for="acc-middle-name">Middle name (optional)</label>
                    <input id="acc-middle-name" name="middle_name" type="text" maxlength="30"
                           autocomplete="additional-name" value="{{ old('middle_name', $user->middle_name) }}">
                </div>
                <div class="ui-field">
                    <label for="acc-last-name">Last name</label>
                    <input id="acc-last-name" name="last_name" type="text" maxlength="40"
                           autocomplete="family-name" value="{{ old('last_name', $user->last_name) }}">
                </div>
                <div class="ui-field">
                    <label for="acc-email">Email (optional)</label>
                    <input id="acc-email" name="email" type="email" maxlength="255"
                           placeholder="you@example.com"
                           value="{{ old('email', $user->email) }}">
                </div>
                <div class="ui-field">
                    <label for="acc-email-current-password">Current password (required to change or remove email)</label>
                    <span class="password-toggle-wrap">
                        <input id="acc-email-current-password" name="current_password" type="password" autocomplete="current-password">
                        @include('partials.password-toggle', ['id' => 'acc-email-current-password'])
                    </span>
                </div>
                <button type="submit" class="add-button">Save changes</button>
            </form>
        </section>

        @if ($pendingEmailChange)
            <section class="checkout-section" aria-labelledby="email-change-heading">
                <h2 id="email-change-heading">Verify new email</h2>
                <p>A verification code was requested for <strong>{{ $pendingEmailChange }}</strong>. Your current email stays on your account until the code is verified.</p>
                @if ($demoEmailChangeCode)
                    <div class="demo-otp-box" role="status" style="margin-bottom: 12px;">
                        <p class="demo-otp-title">Email Preview (Demo Mode)</p>
                        <p class="demo-otp-text">Your email change code is <strong>{{ $demoEmailChangeCode }}</strong></p>
                    </div>
                @endif
                <form method="POST" action="{{ route('account.email.verify') }}" class="panel-form">
                    @csrf
                    <div class="ui-field">
                        <label for="acc-email-code">Enter the 6-digit verification code</label>
                        <input id="acc-email-code" name="code" type="text" inputmode="numeric"
                               pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>
                    </div>
                    <button type="submit" class="add-button" style="width: auto;">Verify new email</button>
                </form>
                <form method="POST" action="{{ route('account.email.request-code') }}" class="panel-form" style="margin-top: 10px;">
                    @csrf
                    <div class="ui-field">
                        <label for="acc-email-resend-password">Current password to resend the code</label>
                        <span class="password-toggle-wrap">
                            <input id="acc-email-resend-password" name="current_password" type="password"
                                   autocomplete="current-password" required>
                            @include('partials.password-toggle', ['id' => 'acc-email-resend-password'])
                        </span>
                    </div>
                    <button type="submit" class="secondary-button" style="width: auto;">Resend code</button>
                </form>
            </section>
        @endif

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
                        <label for="acc-phone-current-password">Current password (required)</label>
                        <span class="password-toggle-wrap">
                            <input id="acc-phone-current-password" name="current_password" type="password"
                                   autocomplete="current-password" required>
                            @include('partials.password-toggle', ['id' => 'acc-phone-current-password'])
                        </span>
                    </div>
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
                <button type="submit" class="add-button" style="margin-top: 10px;">{{ $address ? 'Save changes' : 'Save address' }}</button>
            </form>
        </section>
    </div>
</main>
@endsection
