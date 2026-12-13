@extends('layouts.store')

@section('title', 'Login | Jmotor Apparel')

@section('content')
@php
    $oldIdentifier = (string) old('phone', '');
    $loginMethod = old('login_method', str_contains($oldIdentifier, '@') ? 'email' : 'phone');
@endphp
<main class="auth-page">
    <section class="auth-card" aria-labelledby="login-title">
        <p class="eyebrow">Welcome to Jmotor</p>
        <h1 id="login-title">Login</h1>
        <p class="auth-intro">Sign in to your Jmotor Apparel account.</p>

        <div class="auth-seg" role="tablist" aria-label="Login method" style="margin-bottom: 14px;">
            <button type="button" role="tab" id="login-tab-phone"
                    aria-selected="{{ $loginMethod === 'phone' ? 'true' : 'false' }}"
                    class="auth-seg-btn {{ $loginMethod === 'phone' ? 'is-active' : '' }}"
                    onclick="switchLoginMethod('phone')">
                Phone (+63)
            </button>
            <button type="button" role="tab" id="login-tab-email"
                    aria-selected="{{ $loginMethod === 'email' ? 'true' : 'false' }}"
                    class="auth-seg-btn {{ $loginMethod === 'email' ? 'is-active' : '' }}"
                    onclick="switchLoginMethod('email')">
                Email
            </button>
        </div>

        <form method="POST" action="{{ route('login.submit') }}" id="login-form">
            @csrf
            <input type="hidden" name="login_method" id="login-method-input" value="{{ $loginMethod }}">

            <div id="login-phone-wrap" {{ $loginMethod === 'phone' ? '' : 'hidden' }}>
                <label for="login-phone-input">Mobile number</label>
                <div class="phone-input-wrap">
                    <span class="phone-prefix">+63</span>
                    <input id="login-phone-input" name="phone" type="tel" inputmode="numeric"
                           autocomplete="tel" pattern="9[0-9]{9}" maxlength="10"
                           placeholder="9XXXXXXXXX"
                           value="{{ $loginMethod === 'phone' ? \App\Support\PhoneHelper::toTenDigits($oldIdentifier) : '' }}"
                           {{ $loginMethod === 'phone' ? 'required' : 'disabled' }}>
                </div>
            </div>

            <div id="login-email-wrap" {{ $loginMethod === 'email' ? '' : 'hidden' }}>
                <label for="login-email-input">Email address</label>
                <input id="login-email-input" name="phone" type="email"
                       autocomplete="username" maxlength="255"
                       placeholder="you@example.com"
                       value="{{ $loginMethod === 'email' ? $oldIdentifier : '' }}"
                       {{ $loginMethod === 'email' ? 'required' : 'disabled' }}>
            </div>

            <label for="login-password">Password</label>
            <span class="password-toggle-wrap">
                <input id="login-password" name="password" type="password"
                       autocomplete="current-password" required>
                @include('partials.password-toggle', ['id' => 'login-password'])
            </span>

            @if ($errors->any())
                <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <button class="add-button" type="submit">Login</button>
        </form>

        <p class="auth-switch" style="margin-bottom: 6px;">
            <a href="{{ route('password.request') }}">Forgot your password?</a>
        </p>
        <p class="auth-switch" style="margin-top: 6px;">New here? <a href="{{ route('register') }}">Create an account</a></p>
    </section>
</main>

<script>
function switchLoginMethod(method) {
    const isEmail = method === 'email';
    document.getElementById('login-method-input').value = method;
    document.getElementById('login-phone-wrap').hidden = isEmail;
    document.getElementById('login-email-wrap').hidden = !isEmail;

    const phoneInput = document.getElementById('login-phone-input');
    const emailInput = document.getElementById('login-email-input');
    phoneInput.disabled = isEmail;
    phoneInput.required = !isEmail;
    emailInput.disabled = !isEmail;
    emailInput.required = isEmail;

    const tabPhone = document.getElementById('login-tab-phone');
    const tabEmail = document.getElementById('login-tab-email');
    tabPhone.classList.toggle('is-active', !isEmail);
    tabEmail.classList.toggle('is-active', isEmail);
    tabPhone.setAttribute('aria-selected', !isEmail ? 'true' : 'false');
    tabEmail.setAttribute('aria-selected', isEmail ? 'true' : 'false');
}
</script>
@endsection
