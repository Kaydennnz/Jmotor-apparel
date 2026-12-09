@extends('layouts.store')

@section('title', 'Forgot Password | Jmotor Apparel')

@section('content')
<main class="auth-page">
    <section class="auth-card" aria-labelledby="forgot-title">
        <p class="eyebrow">Account recovery</p>
        <h1 id="forgot-title">Forgot password</h1>
        <p class="auth-intro">Enter the email address saved on your account and we will send a password reset link.</p>

        @if (session('status'))
            <p class="success-banner" role="status">{{ session('status') }}</p>
        @endif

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

        <p class="auth-switch"><a href="{{ route('login') }}">Back to login</a></p>
    </section>
</main>
@endsection
