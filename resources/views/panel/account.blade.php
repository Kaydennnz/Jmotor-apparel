@extends('layouts.panel')

@section('title', 'My Account | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="panel-account-heading">
    <div class="panel-section-header">
        <h1 id="panel-account-heading">My Account</h1>
    </div>

    <div class="account-settings-grid">
        <section class="admin-card">
            <h2 style="margin-top: 0;">Profile</h2>
            <form method="POST" action="{{ route('panel.account.profile') }}" class="panel-form" data-confirm="Save account profile changes?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="panel-acc-username">Username</label>
                    <input id="panel-acc-username" type="text" value="{{ $user->username ?: '—' }}" disabled>
                </div>
                <div class="ui-field">
                    <label for="panel-acc-name">Display name</label>
                    <input id="panel-acc-name" name="display_name" type="text" maxlength="100"
                           value="{{ old('display_name', $user->display_name) }}" required>
                </div>
                <div class="ui-field">
                    <label for="panel-acc-email">Email (optional)</label>
                    <input id="panel-acc-email" name="email" type="email" maxlength="255"
                           placeholder="you@example.com" value="{{ old('email', $user->email) }}">
                </div>
                <button type="submit" class="add-button" style="width: auto;">Save profile</button>
            </form>
        </section>

        <section class="admin-card">
            <h2 style="margin-top: 0;">Change Password</h2>
            <form method="POST" action="{{ route('panel.account.password') }}" class="panel-form" data-confirm="Update your password?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="panel-cur-pw">Current password</label>
                    <span class="password-toggle-wrap">
                        <input id="panel-cur-pw" name="current_password" type="password" autocomplete="current-password" required>
                        @include('partials.password-toggle', ['id' => 'panel-cur-pw'])
                    </span>
                </div>
                <div class="ui-field">
                    <label for="panel-new-pw">New password</label>
                    <span class="password-toggle-wrap">
                        <input id="panel-new-pw" name="password" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'panel-new-pw'])
                    </span>
                </div>
                <div class="ui-field">
                    <label for="panel-conf-pw">Confirm new password</label>
                    <span class="password-toggle-wrap">
                        <input id="panel-conf-pw" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
                        @include('partials.password-toggle', ['id' => 'panel-conf-pw'])
                    </span>
                </div>
                <button type="submit" class="add-button" style="width: auto;">Update password</button>
            </form>
        </section>
    </div>
</section>
@endsection
