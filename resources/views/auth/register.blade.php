@extends('layouts.store')

@section('title', 'Register | Jmotor Apparel')

@section('content')
<main class="auth-page">
    <section class="auth-card" aria-labelledby="register-title">
        <p class="eyebrow">Join the ride</p>
        <h1 id="register-title">Create your account</h1>
        <p class="auth-intro">Verify your Philippine mobile number or email to get started.</p>

        @if ($step === 1)
            @php
                $selectedMethod = old('method', 'phone') === 'email' ? 'email' : 'phone';
            @endphp
            <div class="auth-segmented" role="tablist" aria-label="Registration method">
                <button type="button" id="reg-tab-phone"
                        role="tab" aria-selected="{{ $selectedMethod === 'phone' ? 'true' : 'false' }}"
                        class="auth-seg-btn {{ $selectedMethod === 'phone' ? 'is-active' : '' }}"
                        onclick="switchRegMethod('phone')">
                    Phone (+63)
                </button>
                <button type="button" id="reg-tab-email"
                        role="tab" aria-selected="{{ $selectedMethod === 'email' ? 'true' : 'false' }}"
                        class="auth-seg-btn {{ $selectedMethod === 'email' ? 'is-active' : '' }}"
                        onclick="switchRegMethod('email')">
                    Email
                </button>
            </div>

            <form method="POST" action="{{ route('register.request-code') }}" class="register-step">
                @csrf
                <input type="hidden" name="method" id="reg-method-input" value="{{ $selectedMethod }}">

                <div id="reg-phone-wrap" {{ $selectedMethod === 'phone' ? '' : 'hidden' }}>
                    <p class="step-label">Step 1 of 3 · Philippine mobile number</p>
                    <label for="register-phone">Mobile number</label>
                    <div class="phone-input-wrap">
                        <span class="phone-prefix">+63</span>
                        <input id="register-phone" name="phone" type="tel" inputmode="numeric"
                               autocomplete="tel" pattern="9[0-9]{9}" maxlength="10"
                               placeholder="9XXXXXXXXX"
                               value="{{ \App\Support\PhoneHelper::toTenDigits(old('phone')) }}"
                               {{ $selectedMethod === 'phone' ? 'required' : '' }}>
                    </div>
                    @error('phone')
                        <p class="form-message is-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div id="reg-email-wrap" {{ $selectedMethod === 'email' ? '' : 'hidden' }}>
                    <p class="step-label">Step 1 of 3 · Email address</p>
                    <label for="register-email-step1">Email address</label>
                    <input id="register-email-step1" name="email" type="email"
                           autocomplete="email" maxlength="255"
                           placeholder="you@example.com" value="{{ old('email') }}"
                           {{ $selectedMethod === 'email' ? 'required' : '' }}>
                    @error('email')
                        <p class="form-message is-error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <button class="add-button" type="submit" style="margin-top: 12px;">Send verification code</button>
            </form>

            <script>
            function switchRegMethod(method) {
                const isEmail = method === 'email';
                document.getElementById('reg-method-input').value = method;
                document.getElementById('reg-phone-wrap').hidden = isEmail;
                document.getElementById('reg-email-wrap').hidden = !isEmail;
                document.getElementById('register-phone').required = !isEmail;
                document.getElementById('register-email-step1').required = isEmail;
                const tabPhone = document.getElementById('reg-tab-phone');
                const tabEmail = document.getElementById('reg-tab-email');
                tabPhone.classList.toggle('is-active', !isEmail);
                tabEmail.classList.toggle('is-active', isEmail);
                tabPhone.setAttribute('aria-selected', !isEmail ? 'true' : 'false');
                tabEmail.setAttribute('aria-selected', isEmail ? 'true' : 'false');
            }
            </script>
        @elseif ($step === 2)
            @if ($demoCode)
                <aside class="sms-demo-card" role="status" aria-label="Verification code preview">
                    <div class="sms-demo-header">
                        <span>{{ $regMethod === 'email' ? 'Email Preview (Demo Fallback)' : 'SMS Preview (Demo Mode)' }}</span>
                        <span>Just now</span>
                    </div>
                    <p class="sms-demo-body">
                        <strong>JmotorAuth:</strong> Your verification code for {{ $pendingEmail ?: $pendingPhone }} is
                        <strong>{{ $demoCode }}</strong>. Valid for 5 minutes.
                    </p>
                    <button type="button"
                            class="sms-autofill-btn"
                            onclick="document.getElementById('register-code').value='{{ $demoCode }}'">
                        Auto-fill code
                    </button>
                </aside>
            @endif

            <div style="display: flex; align-items: baseline; justify-content: space-between; gap: 0.75rem; margin-bottom: 18px;">
                <p class="step-label" style="margin: 0;">
                    Step 2 of 3 · Verify {{ $regMethod === 'email' ? 'email' : 'phone' }} ({{ $pendingEmail ?: $pendingPhone }})
                </p>
                <form method="POST" action="{{ route('register.reset') }}">
                    @csrf
                    <button class="secondary-button" type="submit" style="width: auto; margin: 0; padding: 0;">Change</button>
                </form>
            </div>

            <form method="POST" action="{{ route('register.verify-code') }}" class="register-step">
                @csrf
                @if ($pendingPhone)
                    <input type="hidden" name="phone" value="{{ $pendingPhone }}">
                @endif
                <label for="register-code">Six-digit verification code</label>
                <input id="register-code" name="code" type="text" inputmode="numeric"
                       autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"
                       placeholder="000000" required>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Verify code</button>
            </form>

            <form method="POST" action="{{ route('register.request-code') }}" style="margin-top: 0.75rem;">
                @csrf
                <input type="hidden" name="method" value="{{ $regMethod }}">
                @if ($pendingEmail)
                    <input type="hidden" name="email" value="{{ $pendingEmail }}">
                @else
                    <input type="hidden" name="phone" value="{{ $pendingPhone }}">
                @endif
                <button class="secondary-button" type="submit">Resend code</button>
            </form>
        @else
            <form method="POST" action="{{ route('register.submit') }}" class="register-step">
                @csrf
                <p class="step-label">Step 3 of 3 · Account details ({{ $verifiedEmail ?: $verifiedPhone }})</p>

                <label for="register-first-name">First name</label>
                <input id="register-first-name" name="first_name" type="text"
                       autocomplete="given-name" maxlength="40" value="{{ old('first_name') }}" required>

                <label for="register-middle-name">Middle name (optional)</label>
                <input id="register-middle-name" name="middle_name" type="text"
                       autocomplete="additional-name" maxlength="30" value="{{ old('middle_name') }}">

                <label for="register-last-name">Last name</label>
                <input id="register-last-name" name="last_name" type="text"
                       autocomplete="family-name" maxlength="40" value="{{ old('last_name') }}" required>

                @if ($verifiedPhone)
                    <label for="register-email">Email (optional)</label>
                    <input id="register-email" name="email" type="email"
                           autocomplete="email" maxlength="255" placeholder="you@example.com" value="{{ old('email') }}">
                @else
                    <label for="register-opt-phone">Mobile number (optional — can also be added at checkout)</label>
                    <div class="phone-input-wrap">
                        <span class="phone-prefix">+63</span>
                        <input id="register-opt-phone" name="phone" type="tel" inputmode="numeric"
                               autocomplete="tel" pattern="9[0-9]{9}" maxlength="10"
                               placeholder="9XXXXXXXXX"
                               value="{{ \App\Support\PhoneHelper::toTenDigits(old('phone')) }}">
                    </div>
                @endif

                <label for="register-password">Password</label>
                <span class="password-toggle-wrap">
                    <input id="register-password" name="password" type="password"
                           autocomplete="new-password" minlength="8" required>
                    @include('partials.password-toggle', ['id' => 'register-password'])
                </span>

                <label for="confirm-password">Confirm password</label>
                <span class="password-toggle-wrap">
                    <input id="confirm-password" name="password_confirmation" type="password"
                           autocomplete="new-password" minlength="8" required>
                    @include('partials.password-toggle', ['id' => 'confirm-password'])
                </span>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Create account</button>
            </form>

            <form method="POST" action="{{ route('register.reset') }}" style="margin-top: 0.75rem;">
                @csrf
                <button class="secondary-button" type="submit" style="width: 100%;">Start over with a different phone or email</button>
            </form>
        @endif

        <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Login</a></p>
    </section>
</main>
@endsection
