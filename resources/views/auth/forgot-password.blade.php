@extends('layouts.store')

@section('title', 'Forgot Password | Jmotor Apparel')

@section('content')
@php
    $pendingResetPhone = session('pending_reset_phone');
    $selectedMethod = request()->query('method', ($pendingResetPhone || old('phone')) ? 'phone' : 'phone');
    if (session('demo_reset_url') || old('email')) {
        $selectedMethod = 'email';
    }
@endphp
<main class="auth-page">
    <section class="auth-card" aria-labelledby="forgot-title">
        <p class="eyebrow">Account recovery</p>
        <h1 id="forgot-title">Forgot password</h1>
        <p class="auth-intro">Reset your password using your registered Philippine mobile number or email address.</p>

        @if (! $pendingResetPhone)
            <div class="auth-seg" role="tablist" aria-label="Recovery method" style="margin-bottom: 14px;">
                <button type="button" role="tab" id="forgot-tab-phone"
                        aria-selected="{{ $selectedMethod === 'phone' ? 'true' : 'false' }}"
                        class="auth-seg-btn {{ $selectedMethod === 'phone' ? 'is-active' : '' }}"
                        onclick="switchForgotMethod('phone')">
                    Phone (+63)
                </button>
                <button type="button" role="tab" id="forgot-tab-email"
                        aria-selected="{{ $selectedMethod === 'email' ? 'true' : 'false' }}"
                        class="auth-seg-btn {{ $selectedMethod === 'email' ? 'is-active' : '' }}"
                        onclick="switchForgotMethod('email')">
                    Email
                </button>
            </div>
        @endif

        <div id="forgot-phone-wrap" {{ $selectedMethod === 'phone' ? '' : 'hidden' }}>
            @if ($pendingResetPhone)
                @if (session('demo_reset_otp_code'))
                    <div class="sms-demo-card" role="status" aria-label="SMS preview">
                        <div class="sms-demo-header">
                            <span>SMS Preview (Demo Mode)</span>
                            <span>To: +63 {{ \App\Support\PhoneHelper::toTenDigits($pendingResetPhone) }}</span>
                        </div>
                        <p class="sms-demo-body">
                            Your Jmotor Apparel password reset code is
                            <strong id="demo-reset-otp-value">{{ session('demo_reset_otp_code') }}</strong>.
                            Valid for 5 minutes.
                        </p>
                        <button type="button" class="sms-autofill-btn" onclick="document.getElementById('reset-phone-code').value = document.getElementById('demo-reset-otp-value').textContent.trim();">
                            Auto-fill code
                        </button>
                    </div>
                @endif

                <form method="POST" action="{{ route('password.phone.reset') }}">
                    @csrf
                    <p class="step-label">Resetting password for <strong>+63 {{ \App\Support\PhoneHelper::toTenDigits($pendingResetPhone) }}</strong></p>

                    <label for="reset-phone-code">6-digit verification code</label>
                    <input id="reset-phone-code" name="code" type="text" inputmode="numeric" pattern="\d{6}" maxlength="6"
                           placeholder="000000" required>

                    <label for="reset-phone-password">New password</label>
                    <span class="password-toggle-wrap">
                        <input id="reset-phone-password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'reset-phone-password'])
                    </span>

                    <label for="reset-phone-password-conf">Confirm new password</label>
                    <span class="password-toggle-wrap">
                        <input id="reset-phone-password-conf" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'reset-phone-password-conf'])
                    </span>

                    @if ($errors->any())
                        <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                    @endif

                    <button class="add-button" type="submit">Reset password</button>
                </form>

                <form method="POST" action="{{ route('password.phone.clear') }}" style="margin-top: 10px;">
                    @csrf
                    <button type="submit" class="link-button">Use a different mobile number</button>
                </form>
            @else
                <form method="POST" action="{{ route('password.phone.request') }}">
                    @csrf
                    <label for="forgot-phone">Mobile number</label>
                    <div class="phone-input-wrap">
                        <span class="phone-prefix">+63</span>
                        <input id="forgot-phone" name="phone" type="tel" inputmode="numeric"
                               autocomplete="tel" pattern="9[0-9]{9}" maxlength="10"
                               placeholder="9XXXXXXXXX"
                               value="{{ \App\Support\PhoneHelper::toTenDigits(old('phone')) }}" required>
                    </div>

                    @if ($errors->any())
                        <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                    @endif

                    <button class="add-button" type="submit" style="margin-top: 12px;">Send reset code</button>
                </form>
            @endif
        </div>

        <div id="forgot-email-wrap" {{ $selectedMethod === 'email' ? '' : 'hidden' }}>
            @if (session('demo_reset_url'))
                <div class="demo-otp-box" role="status" style="margin-bottom: 14px;">
                    <p class="demo-otp-title">Demo / Offline Reset Link</p>
                    <p style="font-size: 0.85rem; word-break: break-all; margin: 6px 0 0;">
                        <a href="{{ session('demo_reset_url') }}">Click here to reset your password</a>
                    </p>
                </div>
            @endif

            <form method="POST" action="{{ route('password.email') }}">
                @csrf

                <label for="forgot-email">Email address</label>
                <input id="forgot-email" name="email" type="email" autocomplete="email"
                       placeholder="you@example.com" value="{{ old('email') }}" required>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Send reset link</button>
            </form>
        </div>

        <p class="auth-switch"><a href="{{ route('login') }}">Back to login</a></p>
    </section>
</main>

@if (! $pendingResetPhone)
<script>
function switchForgotMethod(method) {
    const isEmail = method === 'email';
    document.getElementById('forgot-phone-wrap').hidden = isEmail;
    document.getElementById('forgot-email-wrap').hidden = !isEmail;
    const tabPhone = document.getElementById('forgot-tab-phone');
    const tabEmail = document.getElementById('forgot-tab-email');
    tabPhone.classList.toggle('is-active', !isEmail);
    tabEmail.classList.toggle('is-active', isEmail);
    tabPhone.setAttribute('aria-selected', !isEmail ? 'true' : 'false');
    tabEmail.setAttribute('aria-selected', isEmail ? 'true' : 'false');
}
</script>
@endif
@endsection
