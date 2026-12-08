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

        <form method="GET" action="{{ route('catalog') }}" class="topbar-search" role="search">
            @if (request()->filled('category'))
                <input type="hidden" name="category" value="{{ request()->query('category') }}">
            @endif
            @if (request()->filled('sort'))
                <input type="hidden" name="sort" value="{{ request()->query('sort') }}">
            @endif
            <input type="search"
                   name="q"
                   value="{{ request()->query('q', '') }}"
                   placeholder="Search riding gear, gloves, tees..."
                   aria-label="Search products">
            <button type="submit" class="topbar-search-btn">Search</button>
        </form>

        <nav class="account-links" aria-label="Account">
            <a href="{{ route('faq') }}">FAQ</a>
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
                <form method="POST" action="{{ route('logout') }}" class="inline-form">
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

    <footer class="site-footer" id="about-contact">
        <div class="site-footer-inner">
            <div class="site-footer-col">
                <p class="brand">Jmotor <span>Apparel</span></p>
                <p class="footer-copy">
                    Built for everyday riders and weekend trail runs. Quality gloves, riding shirts, protective guards, and decals at honest local prices.
                </p>
            </div>

            <div class="site-footer-col">
                <h3>Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="{{ route('catalog') }}">Shop All Gear</a></li>
                    <li><a href="{{ route('faq') }}">Frequently Asked Questions</a></li>
                    @auth
                        @if (auth()->user()->role === 'customer')
                            <li><a href="{{ route('cart.index') }}">Your Cart</a></li>
                            <li><a href="{{ route('orders.index') }}">Track My Orders</a></li>
                        @endif
                    @else
                        <li><a href="{{ route('login') }}">Customer Login</a></li>
                        <li><a href="{{ route('register') }}">Create Account</a></li>
                    @endauth
                </ul>
            </div>

            <div class="site-footer-col">
                <h3>Contact &amp; Store Info</h3>
                <ul class="footer-contact">
                    <li><strong>Shop:</strong> {{ $shopSettings->shop_name }}</li>
                    <li><strong>Phone:</strong> {{ $shopSettings->contact_phone }}</li>
                    <li><strong>Address:</strong> {{ $shopSettings->address }}</li>
                </ul>
            </div>
        </div>

        <div class="site-footer-bottom">
            <p>&copy; {{ date('Y') }} {{ $shopSettings->shop_name }}. All rights reserved.</p>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
