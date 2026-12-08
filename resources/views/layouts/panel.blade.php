<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Panel | Jmotor Apparel')</title>
    <link rel="stylesheet" href="{{ asset('css/style.css') }}">
    @stack('head')
</head>
<body class="panel-body">
    <div id="panel-backdrop" class="panel-backdrop" hidden></div>

    @php
        $isAdminPanel = ($panelRole ?? (request()->is('admin*') ? 'admin' : 'staff')) === 'admin';
    @endphp

    <div class="panel-shell">
        <aside id="panel-sidebar" class="panel-sidebar" aria-label="{{ $isAdminPanel ? 'Admin' : 'Staff' }} navigation">
            <div class="panel-brand">
                <a href="{{ $isAdminPanel ? route('admin.dashboard') : route('staff.orders') }}" class="brand">
                    Jmotor <span>Apparel</span>
                </a>
                <p class="panel-brand-sub">{{ $isAdminPanel ? 'Admin panel' : 'Staff panel' }}</p>
            </div>

            <nav class="panel-nav">
                @if ($isAdminPanel)
                    <a href="{{ route('admin.dashboard') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Dashboard
                    </a>
                    <a href="{{ route('admin.orders') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.orders') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Orders
                    </a>
                    <a href="{{ route('admin.products') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.products') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Products &amp; Stock
                    </a>
                    <a href="{{ route('admin.staff') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.staff') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Staff
                    </a>
                    <a href="{{ route('admin.reports') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.reports') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Reports
                    </a>
                    <a href="{{ route('admin.settings') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.settings') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Settings
                    </a>
                @else
                    <a href="{{ route('staff.orders') }}"
                       class="panel-nav-item {{ request()->routeIs('staff.orders') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Orders
                    </a>
                    <a href="{{ route('staff.stock') }}"
                       class="panel-nav-item {{ request()->routeIs('staff.stock') ? 'is-active' : '' }}"
                       style="text-decoration: none; display: block;">
                        Stock
                    </a>
                @endif
            </nav>

            <div class="panel-sidebar-footer">
                <div class="panel-user">
                    <strong>{{ auth()->user()->display_name }}</strong>
                    <span class="panel-user-role">{{ auth()->user()->role }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}" style="margin: 0;">
                    @csrf
                    <button type="submit" class="panel-logout-btn" style="width: 100%;">Logout</button>
                </form>
            </div>
        </aside>

        <div class="panel-main-wrap">
            <header class="panel-mobile-bar">
                <button id="sidebar-toggle" type="button" class="panel-menu-btn"
                        aria-controls="panel-sidebar" aria-expanded="false" aria-label="Open menu">
                    ☰ Menu
                </button>
                <span class="panel-mobile-title">{{ $isAdminPanel ? 'Admin Panel' : 'Staff Panel' }}</span>
            </header>

            <main class="panel-main">
                @if (session('status'))
                    <p class="success-banner" role="status">{{ session('status') }}</p>
                @endif

                @if ($errors->any())
                    <p class="page-message" role="alert">{{ $errors->first() }}</p>
                @endif

                @yield('content')
            </main>
        </div>
    </div>

    <script>
    (() => {
        const toggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('panel-sidebar');
        const backdrop = document.getElementById('panel-backdrop');
        if (!toggle || !sidebar || !backdrop) return;
        function setOpen(open) {
            sidebar.classList.toggle('is-open', open);
            backdrop.hidden = !open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        }
        toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
        backdrop.addEventListener('click', () => setOpen(false));
    })();
    </script>
    @stack('scripts')
</body>
</html>
