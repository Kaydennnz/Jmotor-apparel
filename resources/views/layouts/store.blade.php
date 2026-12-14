<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Motorcycle apparel and accessories for every ride.">
    <title>@yield('title', 'Jmotor Apparel')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
</head>
<body>
    @php
        $shopSettings = \App\Models\Setting::current();
        $isCustomer = auth()->check() && auth()->user()->role === 'customer';
        $cartCount = $isCustomer ? (int) auth()->user()->cartItems()->sum('quantity') : 0;
    @endphp
    <header class="topbar">
        <div class="topbar-left">
            @if ($isCustomer)
                <button type="button"
                        id="customer-menu-btn"
                        class="hamburger-btn"
                        aria-controls="customer-drawer"
                        aria-expanded="false"
                        aria-label="Open account menu">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                        <line x1="3" y1="6" x2="21" y2="6"></line>
                        <line x1="3" y1="12" x2="21" y2="12"></line>
                        <line x1="3" y1="18" x2="21" y2="18"></line>
                    </svg>
                </button>
            @endif
            <a class="brand" href="{{ route('catalog') }}">Jmotor <span>Apparel</span></a>
        </div>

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
                @if ($isCustomer)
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
                @elseif (auth()->user()->role === 'staff')
                    <a href="{{ route('staff.orders') }}">Staff panel</a>
                @elseif (auth()->user()->role === 'admin')
                    <a href="{{ route('admin.dashboard') }}">Admin panel</a>
                @endif
            @else
                <a href="{{ route('login') }}">Login</a>
                <a href="{{ route('register') }}">Register</a>
            @endauth
        </nav>
    </header>

    @if ($isCustomer)
        <div id="customer-drawer-backdrop" class="customer-drawer-backdrop" hidden></div>
        <aside id="customer-drawer" class="customer-drawer" aria-label="Customer menu" hidden>
            <div class="customer-drawer-header">
                <div>
                    <strong class="drawer-user-name">{{ auth()->user()->display_name }}</strong>
                    <span class="drawer-user-phone">{{ auth()->user()->phone }}</span>
                </div>
                <button type="button" id="customer-drawer-close" class="ui-dialog-close" aria-label="Close menu" style="color: #fff;">×</button>
            </div>

            <nav class="customer-drawer-nav">
                <a href="{{ route('catalog') }}" class="drawer-nav-item {{ request()->routeIs('catalog') ? 'is-active' : '' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                        <polyline points="9 22 9 12 15 12 15 22"></polyline>
                    </svg>
                    <span>Shop</span>
                </a>

                <a href="{{ route('cart.index') }}" class="drawer-nav-item {{ request()->routeIs('cart.index') ? 'is-active' : '' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="9" cy="21" r="1"></circle>
                        <circle cx="20" cy="21" r="1"></circle>
                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                    </svg>
                    <span>Cart</span>
                    @if ($cartCount > 0)
                        <span class="drawer-badge">{{ $cartCount }}</span>
                    @endif
                </a>

                <a href="{{ route('orders.index') }}" class="drawer-nav-item {{ request()->routeIs('orders.index') ? 'is-active' : '' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>My orders</span>
                </a>

                <a href="{{ route('account.show') }}" class="drawer-nav-item {{ request()->routeIs('account.show') ? 'is-active' : '' }}">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="3"></circle>
                        <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                    </svg>
                    <span>Settings</span>
                </a>
            </nav>

            <div class="customer-drawer-footer">
                <form method="POST" action="{{ route('logout') }}" data-confirm="Are you sure you want to log out?">
                    @csrf
                    <button type="submit" class="drawer-logout-btn">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                            <polyline points="16 17 21 12 16 7"></polyline>
                            <line x1="21" y1="12" x2="9" y2="12"></line>
                        </svg>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </aside>
    @endif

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
                    @if ($isCustomer)
                        <li><a href="{{ route('cart.index') }}">Your Cart</a></li>
                        <li><a href="{{ route('orders.index') }}">Track My Orders</a></li>
                        <li><a href="{{ route('account.show') }}">Account Settings</a></li>
                    @else
                        <li><a href="{{ route('login') }}">Customer Login</a></li>
                        <li><a href="{{ route('register') }}">Create Account</a></li>
                    @endif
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
            <p id="confirm-dialog-message" style="margin: 0; color: #354239; line-height: 1.5; white-space: pre-line;"></p>
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" id="confirm-dialog-cancel">Cancel</button>
            <button type="button" class="add-button ui-btn" id="confirm-dialog-ok">Confirm</button>
        </div>
    </dialog>

    <script>
    (() => {
        const menuBtn = document.getElementById('customer-menu-btn');
        const drawer = document.getElementById('customer-drawer');
        const backdrop = document.getElementById('customer-drawer-backdrop');
        const drawerClose = document.getElementById('customer-drawer-close');
        if (menuBtn && drawer && backdrop) {
            function setDrawer(open) {
                drawer.hidden = !open;
                backdrop.hidden = !open;
                menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            menuBtn.addEventListener('click', () => setDrawer(drawer.hidden));
            backdrop.addEventListener('click', () => setDrawer(false));
            if (drawerClose) drawerClose.addEventListener('click', () => setDrawer(false));
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && !drawer.hidden) setDrawer(false);
            });
        }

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
            if (!message || form.dataset.confirmed === 'true') {
                if (form.method.toUpperCase() === 'POST') {
                    form.querySelectorAll('button[type="submit"]').forEach(btn => {
                        btn.disabled = true;
                    });
                }
                return;
            }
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
    @include('partials.toast')
</body>
</html>
