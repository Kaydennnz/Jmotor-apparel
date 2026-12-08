<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Motorcycle apparel and accessories for every ride.">
    <title>@yield('title', 'Jmotor Apparel')</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
</head>
<body>
    @php
        $shopSettings = \App\Models\Setting::current();
        $cartCount = auth()->check() && auth()->user()->role === 'customer'
            ? (int) auth()->user()->cartItems()->sum('quantity')
            : 0;
    @endphp
    <header class="topbar">
        <a class="brand" href="{{ route('catalog') }}">Jmotor <span>Apparel</span></a>
        <nav class="account-links" aria-label="Account" style="align-items: center;">
            @auth
                @if (auth()->user()->role === 'customer')
                    <a href="{{ route('cart.index') }}">Cart{{ $cartCount > 0 ? " ($cartCount)" : '' }}</a>
                    <a href="{{ route('orders.index') }}">My orders</a>
                @elseif (auth()->user()->role === 'staff')
                    <a href="{{ route('staff.orders') }}">Staff panel</a>
                @elseif (auth()->user()->role === 'admin')
                    <a href="{{ route('admin.dashboard') }}">Admin panel</a>
                @endif
                <span class="account-greeting">Hi, {{ auth()->user()->display_name }}</span>
                <form method="POST" action="{{ route('logout') }}" style="display: inline; margin: 0;">
                    @csrf
                    <button type="submit" class="nav-button">Logout</button>
                </form>
            @else
                <a href="{{ route('login') }}">Login</a>
                <a href="{{ route('register') }}">Register</a>
            @endauth
        </nav>
    </header>

    @yield('content')

    <footer class="footer">
        <p>{{ $shopSettings->shop_name }} · {{ $shopSettings->contact_phone }} · {{ $shopSettings->address }}</p>
    </footer>

    @stack('scripts')
</body>
</html>
