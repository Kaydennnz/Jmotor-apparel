@extends('layouts.store')

@section('title', 'Register | Jmotor Apparel')

@section('content')
<main class="auth-page">
    <section class="auth-card" aria-labelledby="register-title">
        <p class="eyebrow">Join the ride</p>
        <h1 id="register-title">Create your account</h1>
        <p class="auth-intro">Verify your phone number to get started.</p>

        @if ($step === 1)
            <form method="POST" action="{{ route('register.request-code') }}" class="register-step">
                @csrf
                <p class="step-label">Step 1 of 3 · Phone number</p>
                <label for="register-phone">Philippine mobile number</label>
                <input id="register-phone" name="phone" type="tel" inputmode="numeric"
                       autocomplete="tel" pattern="09[0-9]{9}" maxlength="11"
                       placeholder="09XXXXXXXXX" value="{{ old('phone') }}" required>

                @error('phone')
                    <p class="form-message is-error" role="alert">{{ $message }}</p>
                @enderror

                <button class="add-button" type="submit">Send verification code</button>
            </form>
        @elseif ($step === 2)
            @if ($demoCode)
                <aside class="sms-demo-card" role="status" aria-label="Simulated SMS preview">
                    <div class="sms-demo-header">
                        <span>SMS Preview (Demo Mode)</span>
                        <span>Just now</span>
                    </div>
                    <p class="sms-demo-body">
                        <strong>JmotorAuth:</strong> Your verification code for {{ $pendingPhone }} is
                        <strong>{{ $demoCode }}</strong>. Valid for 5 minutes.
                    </p>
                    <button type="button"
                            class="sms-autofill-btn"
                            onclick="document.getElementById('register-code').value='{{ $demoCode }}'">
                        Auto-fill code
                    </button>
                </aside>
            @endif

            <form method="POST" action="{{ route('register.verify-code') }}" class="register-step">
                @csrf
                <input type="hidden" name="phone" value="{{ $pendingPhone }}">
                <p class="step-label">Step 2 of 3 · Verify phone ({{ $pendingPhone }})</p>
                <label for="register-code">Six-digit verification code</label>
                <input id="register-code" name="code" type="text" inputmode="numeric"
                       autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6"
                       placeholder="000000" required>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Verify code</button>
            </form>

            <form method="POST" action="{{ route('register.reset') }}" style="margin-top: 0.75rem;">
                @csrf
                <button class="secondary-button" type="submit" style="width: 100%;">Change phone or request a new code</button>
            </form>
        @else
            <form method="POST" action="{{ route('register.submit') }}" class="register-step">
                @csrf
                <p class="step-label">Step 3 of 3 · Account details ({{ $verifiedPhone }})</p>

                <label for="register-first-name">First name</label>
                <input id="register-first-name" name="first_name" type="text"
                       autocomplete="given-name" maxlength="40" value="{{ old('first_name') }}" required>

                <label for="register-middle-name">Middle name (optional)</label>
                <input id="register-middle-name" name="middle_name" type="text"
                       autocomplete="additional-name" maxlength="30" value="{{ old('middle_name') }}">

                <label for="register-last-name">Last name</label>
                <input id="register-last-name" name="last_name" type="text"
                       autocomplete="family-name" maxlength="40" value="{{ old('last_name') }}" required>

                <label for="register-email">Email (optional — for order updates &amp; password reset)</label>
                <input id="register-email" name="email" type="email"
                       autocomplete="email" maxlength="255" placeholder="you@example.com" value="{{ old('email') }}">

                <label for="register-password">Password</label>
                <input id="register-password" name="password" type="password"
                       autocomplete="new-password" minlength="8" required>

                <label for="confirm-password">Confirm password</label>
                <input id="confirm-password" name="password_confirmation" type="password"
                       autocomplete="new-password" minlength="8" required>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Create account</button>
            </form>

            <form method="POST" action="{{ route('register.reset') }}" style="margin-top: 0.75rem;">
                @csrf
                <button class="secondary-button" type="submit" style="width: 100%;">Start over with a different phone</button>
            </form>
        @endif

        <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Login</a></p>
    </section>
</main>
@endsection
