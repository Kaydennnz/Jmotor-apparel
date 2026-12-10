<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Panel | Jmotor Apparel')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/style.css') }}?v={{ filemtime(public_path('css/style.css')) }}">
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
                    <p class="panel-nav-section">Home</p>
                    <a href="{{ route('admin.dashboard') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}">
                        Dashboard
                    </a>
                    <a href="{{ route('admin.orders') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.orders') ? 'is-active' : '' }}">
                        <span>Orders</span>
                        @if (($panelPendingOrdersCount ?? 0) > 0)
                            <span class="cart-badge" style="margin-left: auto;">{{ $panelPendingOrdersCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('admin.products') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.products') ? 'is-active' : '' }}">
                        <span>Products &amp; Stock</span>
                        @if (($panelLowStockCount ?? 0) > 0)
                            <span class="cart-badge" style="margin-left: auto; background: #ffae1f; color: #ffffff;">{{ $panelLowStockCount }}</span>
                        @endif
                    </a>
                    <p class="panel-nav-section">Management</p>
                    <a href="{{ route('admin.categories') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.categories') ? 'is-active' : '' }}">
                        Categories
                    </a>
                    <a href="{{ route('admin.staff') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.staff') ? 'is-active' : '' }}">
                        Staff
                    </a>
                    <a href="{{ route('admin.attendance') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.attendance') ? 'is-active' : '' }}">
                        Attendance
                    </a>
                    <a href="{{ route('admin.customers') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.customers') ? 'is-active' : '' }}">
                        Customers
                    </a>
                    <a href="{{ route('admin.reports') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.reports') ? 'is-active' : '' }}">
                        Reports
                    </a>
                    <a href="{{ route('panel.logs') }}"
                       class="panel-nav-item {{ request()->routeIs('panel.logs') ? 'is-active' : '' }}">
                        Activity Logs
                    </a>
                    <a href="{{ route('admin.settings') }}"
                       class="panel-nav-item {{ request()->routeIs('admin.settings') ? 'is-active' : '' }}">
                        Settings
                    </a>
                    <a href="{{ route('panel.account') }}"
                       class="panel-nav-item {{ request()->routeIs('panel.account') ? 'is-active' : '' }}">
                        My Account
                    </a>
                @else
                    <p class="panel-nav-section">Operations</p>
                    <a href="{{ route('staff.orders') }}"
                       class="panel-nav-item {{ request()->routeIs('staff.orders') ? 'is-active' : '' }}">
                        <span>Orders</span>
                        @if (($panelPendingOrdersCount ?? 0) > 0)
                            <span class="cart-badge" style="margin-left: auto;">{{ $panelPendingOrdersCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('staff.stock') }}"
                       class="panel-nav-item {{ request()->routeIs('staff.stock') ? 'is-active' : '' }}">
                        <span>Stock</span>
                        @if (($panelLowStockCount ?? 0) > 0)
                            <span class="cart-badge" style="margin-left: auto; background: #b45309; color: #fff;">{{ $panelLowStockCount }}</span>
                        @endif
                    </a>
                    <a href="{{ route('staff.attendance') }}"
                       class="panel-nav-item {{ request()->routeIs('staff.attendance') ? 'is-active' : '' }}">
                        Attendance
                    </a>
                    <a href="{{ route('panel.logs') }}"
                       class="panel-nav-item {{ request()->routeIs('panel.logs') ? 'is-active' : '' }}">
                        Activity Logs
                    </a>
                    <a href="{{ route('panel.account') }}"
                       class="panel-nav-item {{ request()->routeIs('panel.account') ? 'is-active' : '' }}">
                        My Account
                    </a>
                @endif
            </nav>

            <div class="panel-sidebar-footer">
                <div class="panel-user">
                    <strong>{{ auth()->user()->display_name }}</strong>
                    <span class="panel-user-role">{{ auth()->user()->role }}</span>
                </div>
                <form method="POST" action="{{ route('logout') }}" data-confirm="Are you sure you want to log out?">
                    @csrf
                    <button type="submit" class="panel-logout-btn">Logout</button>
                </form>
            </div>
        </aside>

        <div class="panel-main-wrap">
            <header class="panel-topbar">
                <span class="panel-topbar-title">{{ $isAdminPanel ? 'Admin Workspace' : 'Staff Workspace' }}</span>
                <span class="panel-topbar-meta">
                    PH Time: {{ \Carbon\Carbon::now('Asia/Manila')->format('M j, Y · g:i A') }}
                </span>
            </header>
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
        const toggle = document.getElementById('sidebar-toggle');
        const sidebar = document.getElementById('panel-sidebar');
        const backdrop = document.getElementById('panel-backdrop');
        if (toggle && sidebar && backdrop) {
            function setOpen(open) {
                sidebar.classList.toggle('is-open', open);
                backdrop.hidden = !open;
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
            toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
            backdrop.addEventListener('click', () => setOpen(false));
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
</body>
</html>
