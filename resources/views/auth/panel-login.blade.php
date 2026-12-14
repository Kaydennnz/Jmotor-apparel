<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Staff &amp; Admin Portal | Jmotor Apparel</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body class="panel-auth-body">
    <main class="panel-auth-wrap">
        <div class="panel-auth-brand">
            <span class="brand">Jmotor <span>Apparel</span></span>
            <span class="panel-auth-tag">Operations Portal</span>
        </div>

        <section class="auth-card panel-auth-card" aria-labelledby="panel-login-title">
            <h1 id="panel-login-title" style="margin-top: 0;">Staff &amp; Admin Sign In</h1>
            <p class="auth-intro">Enter your assigned username, email, or phone number.</p>

            @include('partials.toast')

            <form method="POST" action="{{ route('panel.login.submit') }}">
                @csrf

                <label for="panel-identifier">Username, email, or phone</label>
                <input id="panel-identifier" name="identifier" type="text"
                       autocomplete="username" maxlength="255"
                       placeholder="staff_juan or you@example.com" value="{{ old('identifier') }}" required>

                <label for="panel-password">Password</label>
                <span class="password-toggle-wrap">
                    <input id="panel-password" name="password" type="password"
                           autocomplete="current-password" required>
                    @include('partials.password-toggle', ['id' => 'panel-password'])
                </span>

                @if ($errors->any())
                    <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                @endif

                <button class="add-button" type="submit">Sign in</button>
            </form>

            <p class="auth-switch" style="margin-top: 14px;">
                <a href="{{ route('password.request') }}">Forgot your password?</a>
            </p>
        </section>
    </main>
    @stack('scripts')
</body>
</html>
