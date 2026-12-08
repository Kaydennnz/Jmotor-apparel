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
            @auth
                @if (auth()->user()->role === 'customer')
                    <a href="{{ route('cart.index') }}" class="cart-icon-link" aria-label="Shopping cart ({{ $cartCount }} items)" title="Your Cart">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="9" cy="21" r="1"></circle>
                            <circle cx="20" cy="21" r="1"></circle>
                            <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                        </svg>
                        @if ($cartCount > 0)
                            <span class="cart-badge">{{ $cartCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('orders.index') }}">My orders</a>
                @elseif (auth()->user()->role === 'staff')
                    <a href="{{ route('staff.orders') }}">Staff panel</a>
                @elseif (auth()->user()->role === 'admin')
                    <a href="{{ route('admin.dashboard') }}">Admin panel</a>
                @endif
                <form method="POST" action="{{ route('logout') }}" class="inline-form" data-confirm="Are you sure you want to log out?">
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

    <dialog id="global-confirm-dialog" class="ui-dialog" aria-labelledby="confirm-dialog-title">
        <div class="ui-dialog-header">
            <h2 id="confirm-dialog-title" class="ui-dialog-title">Please confirm</h2>
            <button type="button" class="ui-dialog-close" id="confirm-dialog-close" aria-label="Close">×</button>
        </div>
        <div class="ui-dialog-body">
            <p id="confirm-dialog-message" style="margin: 0; color: #354239; line-height: 1.5;"></p>
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" id="confirm-dialog-cancel">Cancel</button>
            <button type="button" class="add-button ui-btn" id="confirm-dialog-ok">Confirm</button>
        </div>
    </dialog>

    <script>
    (() => {
        const dialog = document.getElementById('global-confirm-dialog');
        if (!dialog) return;
        const msgEl = document.getElementById('confirm-dialog-message');
        const okBtn = document.getElementById('confirm-dialog-ok');
        const cancelBtn = document.getElementById('confirm-dialog-cancel');
        const closeBtn = document.getElementById('confirm-dialog-close');
        let pendingForm = null;

        document.addEventListener('submit', (e) => {
            const form = e.target;
            if (!(form instanceof HTMLFormElement)) return;
            const message = form.dataset.confirm;
            if (!message || form.dataset.confirmed === 'true') return;
            e.preventDefault();
            pendingForm = form;
            msgEl.textContent = message;
            okBtn.className = form.dataset.confirmDanger === 'true' ? 'danger-button ui-btn' : 'add-button ui-btn';
            dialog.showModal();
        });

        function closeModal() {
            pendingForm = null;
            dialog.close();
        }

        okBtn.addEventListener('click', () => {
            if (!pendingForm) return closeModal();
            const form = pendingForm;
            form.dataset.confirmed = 'true';
            pendingForm = null;
            dialog.close();
            form.requestSubmit ? form.requestSubmit() : form.submit();
        });

        cancelBtn.addEventListener('click', closeModal);
        closeBtn.addEventListener('click', closeModal);
    })();
    </script>
    @stack('scripts')
</body>
</html>
