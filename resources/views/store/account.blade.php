@extends('layouts.store')

@section('title', 'Account Settings | Jmotor Apparel')

@section('content')
<main class="order-page">
    <div class="order-page-heading">
        <p class="eyebrow">Your account</p>
        <h1>Account Settings</h1>
    </div>

    @if (session('status'))
        <p class="success-banner" role="status">{{ session('status') }}</p>
    @endif

    @if ($errors->any())
        <p class="page-message" role="alert">{{ $errors->first() }}</p>
    @endif

    <div class="account-settings-grid">
        <section class="checkout-section">
            <h2>Profile</h2>
            <form method="POST" action="{{ route('account.profile') }}" class="panel-form" data-confirm="Save profile name changes?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="acc-phone">Phone number</label>
                    <input id="acc-phone" type="text" value="{{ $user->phone }}" disabled>
                </div>
                <div class="ui-field">
                    <label for="acc-name">Full name</label>
                    <input id="acc-name" name="display_name" type="text" maxlength="100"
                           value="{{ old('display_name', $user->display_name) }}" required>
                </div>
                <div class="ui-field">
                    <label for="acc-email">Email (optional)</label>
                    <input id="acc-email" name="email" type="email" maxlength="255"
                           placeholder="you@example.com"
                           value="{{ old('email', $user->email) }}">
                </div>
                <button type="submit" class="add-button">Save profile</button>
            </form>
        </section>

        <section class="checkout-section">
            <h2>Change Password</h2>
            <form method="POST" action="{{ route('account.password') }}" class="panel-form" data-confirm="Update your account password?">
                @csrf
                @method('PATCH')
                <div class="ui-field">
                    <label for="acc-cur-pw">Current password</label>
                    <input id="acc-cur-pw" name="current_password" type="password" autocomplete="current-password" required>
                </div>
                <div class="ui-field">
                    <label for="acc-new-pw">New password</label>
                    <input id="acc-new-pw" name="password" type="password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="ui-field">
                    <label for="acc-conf-pw">Confirm new password</label>
                    <input id="acc-conf-pw" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" required>
                </div>
                <button type="submit" class="add-button">Update password</button>
            </form>
        </section>

        <section class="checkout-section" style="grid-column: 1 / -1;">
            <h2>Default Shipping Address</h2>
            <form method="POST" action="{{ route('account.address') }}" class="panel-form" data-confirm="Save your default shipping address?">
                @csrf
                @method('PUT')
                @include('partials.ph-address-fields', ['prefix' => 'acc', 'savedAddress' => $address])
                <button type="submit" class="add-button" style="margin-top: 10px;">Save address</button>
            </form>
        </section>
    </div>
</main>
@endsection
