@extends('layouts.store')

@section('title', 'Reset Password | Jmotor Apparel')

@section('content')
<main class="auth-page">
    <section class="auth-card" aria-labelledby="reset-title">
        <p class="eyebrow">Account recovery</p>
        <h1 id="reset-title">Reset password</h1>
        <p class="auth-intro">Choose a new password for your Jmotor account.</p>

        <form method="POST" action="{{ route('password.update') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <label for="reset-email">Email address</label>
            <input id="reset-email" name="email" type="email" autocomplete="email"
                   value="{{ old('email', $email) }}" required>

            <label for="reset-password">New password</label>
            <span class="password-toggle-wrap">
                <input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="8" required>
                @include('partials.password-toggle', ['id' => 'reset-password'])
            </span>

            <label for="reset-password-confirm">Confirm new password</label>
            <span class="password-toggle-wrap">
                <input id="reset-password-confirm" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
                @include('partials.password-toggle', ['id' => 'reset-password-confirm'])
            </span>

            @if ($errors->any())
                <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <button class="add-button" type="submit">Reset password</button>
        </form>

        <p class="auth-switch"><a href="{{ route('login') }}">Back to login</a></p>
    </section>
</main>
@endsection
