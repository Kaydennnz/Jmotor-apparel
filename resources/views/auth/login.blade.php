@extends('layouts.store')

@section('title', 'Login | Jmotor Apparel')

@section('content')
<main class="auth-page">
    <section class="auth-card" aria-labelledby="login-title">
        <p class="eyebrow">Welcome to Jmotor</p>
        <h1 id="login-title">Login</h1>
        <p class="auth-intro">Sign in to your Jmotor Apparel account.</p>

        @if (session('status'))
            <p class="success-banner" role="status">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('login.submit') }}">
            @csrf

            <label for="login-phone">Phone number (+63) or email</label>
            <input id="login-phone" name="phone" type="text"
                   autocomplete="username" maxlength="255"
                   placeholder="+63 9XXXXXXXXX or you@example.com" value="{{ old('phone') }}" required>

            <label for="login-password">Password</label>
            <input id="login-password" name="password" type="password"
                   autocomplete="current-password" required>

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
@endsection
