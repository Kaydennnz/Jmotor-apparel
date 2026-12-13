<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>First-Time Staff Setup | Jmotor Apparel</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body class="panel-auth-body">
    <main class="panel-auth-wrap">
        <div class="panel-auth-brand">
            <span class="brand">Jmotor <span>Apparel</span></span>
            <span class="panel-auth-tag">Staff Onboarding</span>
        </div>

        <section class="auth-card panel-auth-card" aria-labelledby="first-setup-title">
            <h1 id="first-setup-title" style="margin-top: 0;">Complete Your Account Setup</h1>
            <p class="auth-intro">
                Hi <strong>{{ $user->display_name }}</strong>, please verify your recovery email and set a private password before accessing the panel.
            </p>

            @include('partials.toast')

            @if (! $pendingEmail)
                <form method="POST" action="{{ route('panel.first-setup.send-code') }}">
                    @csrf
                    <label for="setup-email">Recovery email address</label>
                    <input id="setup-email" name="email" type="email" autocomplete="email"
                           maxlength="255" placeholder="you@example.com"
                           value="{{ old('email', $user->email) }}" required>

                    @if ($errors->any())
                        <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                    @endif

                    <button class="add-button" type="submit">Send 6-digit verification code</button>
                </form>
            @else
                @if ($demoCode)
                    <aside class="sms-demo-card" role="status" style="margin-bottom: 14px;">
                        <div class="sms-demo-header">
                            <span>Email Preview (Demo Fallback)</span>
                            <span>Just now</span>
                        </div>
                        <p class="sms-demo-body">
                            Verification code for {{ $pendingEmail }}: <strong>{{ $demoCode }}</strong>
                        </p>
                        <button type="button" class="sms-autofill-btn"
                                onclick="document.getElementById('setup-code').value='{{ $demoCode }}'">
                            Auto-fill code
                        </button>
                    </aside>
                @endif

                <form method="POST" action="{{ route('panel.first-setup.complete') }}">
                    @csrf
                    <p class="step-label">Email: {{ $pendingEmail }}</p>

                    <label for="setup-code">Six-digit email verification code</label>
                    <input id="setup-code" name="code" type="text" inputmode="numeric"
                           pattern="[0-9]{6}" maxlength="6" placeholder="000000" required>

                    <label for="setup-password">New private password</label>
                    <span class="password-toggle-wrap">
                        <input id="setup-password" name="password" type="password"
                               autocomplete="new-password" minlength="8" required>
                        @include('partials.password-toggle', ['id' => 'setup-password'])
                    </span>

                    <label for="setup-password-confirm">Confirm new password</label>
                    <span class="password-toggle-wrap">
                        <input id="setup-password-confirm" name="password_confirmation" type="password"
                               autocomplete="new-password" minlength="8" required>
                        @include('partials.password-toggle', ['id' => 'setup-password-confirm'])
                    </span>

                    @if ($errors->any())
                        <p class="form-message is-error" role="alert">{{ $errors->first() }}</p>
                    @endif

                    <button class="add-button" type="submit">Verify Email &amp; Save Password</button>
                </form>

                <form method="POST" action="{{ route('panel.first-setup.reset') }}" style="margin-top: 8px;">
                    @csrf
                    <button type="submit" class="secondary-button" style="width: 100%;">Use a different email</button>
                </form>
            @endif

            <form method="POST" action="{{ route('logout') }}" style="margin-top: 14px; text-align: center;">
                @csrf
                <button type="submit" class="secondary-button" style="font-size: 0.85rem;">Sign out</button>
            </form>
        </section>
    </main>
</body>
</html>
