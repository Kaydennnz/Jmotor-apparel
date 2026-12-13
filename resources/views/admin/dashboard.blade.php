@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Dashboard | Admin Panel | Jmotor Apparel')

@push('head')
    <script src="{{ asset('js/chart.umd.min.js') }}" defer></script>
@endpush

@section('content')
<section class="panel-section" aria-labelledby="admin-dashboard-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <div>
            <h1 id="admin-dashboard-heading" style="margin: 0;">Dashboard</h1>
            <p style="margin: 4px 0 0; font-size: 0.88rem; color: rgba(0,0,0,0.58);">
                Orders, inventory, staff attendance, and revenue overview.
            </p>
        </div>
        <a href="{{ route('admin.reports') }}" class="add-button admin-small-button" style="text-decoration: none; width: auto;">View Reports</a>
    </div>

    <div class="dashboard-grid">
        <a href="{{ route('admin.orders', ['status' => 'delivered', 'range' => 'today']) }}"
           class="admin-card dashboard-stat-card dashboard-stat-link"
           style="text-decoration: none;">
            <span class="dashboard-stat-label">Sales today</span>
            <span class="dashboard-stat-value">₱{{ number_format($cards['salesToday'], 2) }}</span>
            <span class="dashboard-stat-sub">Delivered today (PH time)</span>
        </a>

        <a href="{{ route('admin.orders', ['range' => 'today']) }}"
           class="admin-card dashboard-stat-card dashboard-stat-link"
           style="text-decoration: none;">
            <span class="dashboard-stat-label">Orders today</span>
            <span class="dashboard-stat-value">{{ $cards['ordersToday'] }}</span>
            <span class="dashboard-stat-sub">Placed today (PH time)</span>
        </a>

        <a href="{{ route('admin.orders', ['status' => 'pending']) }}"
           class="admin-card dashboard-stat-card dashboard-stat-link"
           style="text-decoration: none;">
            <span class="dashboard-stat-label">Pending orders</span>
            <span class="dashboard-stat-value">{{ $cards['pendingOrders'] }}</span>
            <span class="dashboard-stat-sub">Awaiting confirmation</span>
        </a>

        <a href="{{ route('admin.orders', ['payment' => 'refund_pending']) }}"
           class="admin-card dashboard-stat-card dashboard-stat-link"
           style="text-decoration: none;">
            <span class="dashboard-stat-label">Refunds pending</span>
            <span class="dashboard-stat-value">{{ $cards['refundsPending'] }}</span>
            <span class="dashboard-stat-sub">Awaiting refund</span>
        </a>

        <a href="{{ route('admin.products') }}"
           class="admin-card dashboard-stat-card dashboard-stat-link"
           style="text-decoration: none;">
            <span class="dashboard-stat-label">Low stock</span>
            <span class="dashboard-stat-value">{{ $cards['lowStockCount'] }}</span>
            <span class="dashboard-stat-sub">Variants with stock &lt; {{ $threshold }}</span>
        </a>
    </div>

    <section class="admin-card dashboard-chart-card" style="margin-top: 18px;">
        <div class="dashboard-chart-header">
            <h2>Daily delivered sales</h2>
            <div class="dashboard-chart-toggle">
                <button type="button" id="chart-btn-7" class="secondary-button admin-small-button is-active" style="width: auto; margin: 0;">Last 7 days</button>
                <button type="button" id="chart-btn-30" class="secondary-button admin-small-button" style="width: auto; margin: 0;">Last 30 days</button>
            </div>
        </div>
        <div class="dashboard-chart-wrap">
            <canvas id="daily-sales-canvas" aria-label="Daily delivered sales chart"></canvas>
        </div>
    </section>

    <div class="dashboard-lower-grid" style="margin-top: 18px;">
        <section class="admin-card">
            <h2>Today's activity</h2>
            @if ($activityFeed->isEmpty())
                <p class="admin-empty">No activity recorded today.</p>
            @else
                <ul class="dashboard-feed-list">
                    @foreach ($activityFeed as $item)
                        <li>
                            {{ $item['created_at']?->timezone('Asia/Manila')->format('g:i A') }}
                            @if ($item['type'] === 'order')
                                · Order #{{ $item['order_id'] }}
                                {{ $item['old_status'] ? $item['old_status'].' → '.$item['new_status'] : $item['new_status'] }}
                                by {{ $item['changed_by_name'] }}
                                @if ($item['reason'])
                                    ({{ $item['reason'] }})
                                @endif
                            @else
                                · Stock: {{ $item['product_name'] }} {{ $item['size'] }} {{ $item['color'] }}
                                {{ $item['old_stock'] }} → {{ $item['new_stock'] }}
                                by {{ $item['changed_by_name'] }} ({{ $item['reason'] }})
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="admin-card">
            <h2>Low-stock variants (&lt; {{ $threshold }})</h2>
            @if ($lowStockVariants->isEmpty())
                <p class="admin-empty">All variants have {{ $threshold }} or more in stock.</p>
            @else
                <ul class="dashboard-feed-list">
                    @foreach ($lowStockVariants as $v)
                        <li>
                            #{{ $v->id }} · {{ $v->product?->name }}
                            · {{ $v->size ?: 'Default size' }} · {{ $v->color ?: 'Default color' }}
                            · <strong>Stock: {{ $v->stock }}</strong>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    <section class="admin-card dashboard-recent-card" style="margin-top: 18px;">
        <h2>Recent orders</h2>
        @if ($recentOrders->isEmpty())
            <p class="admin-empty">No orders yet.</p>
        @else
            <div class="table-scroll">
                <table class="panel-table">
                    <thead>
                        <tr>
                            <th scope="col">Order #</th>
                            <th scope="col">Date</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Status</th>
                            <th scope="col">Total</th>
                            <th scope="col">Payment</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentOrders as $order)
                            <tr>
                                <td><strong>#{{ $order->id }}</strong></td>
                                <td>{{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                                <td>{{ $order->user?->display_name ?? $order->recipient_name }}</td>
                                <td><span class="status-badge status-{{ $order->status }}">{{ $order->status }}</span></td>
                                <td>₱{{ number_format((float) $order->total_amount, 2) }}</td>
                                <td>
                                    {{ strtoupper($order->latestPayment?->method ?? '—') }}
                                    · {{ $order->latestPayment?->status ?? '—' }}
                                </td>
                                <td>
                                    <a href="{{ route('admin.orders', ['view' => $order->id]) }}"
                                       class="secondary-button admin-small-button"
                                       style="width: auto; margin: 0; text-decoration: none;">
                                        Open
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</section>
@endsection

@push('scripts')
<script>
window.addEventListener('DOMContentLoaded', () => {
    const series7 = @json($dailySales7);
    const series30 = @json($dailySales30);
    const canvas = document.getElementById('daily-sales-canvas');
    const btn7 = document.getElementById('chart-btn-7');
    const btn30 = document.getElementById('chart-btn-30');
    if (!canvas || typeof window.Chart !== 'function') return;

    let chart = null;
    function render(days) {
        btn7.classList.toggle('is-active', days === 7);
        btn30.classList.toggle('is-active', days === 30);
        if (chart) chart.destroy();
        const data = days === 30 ? series30 : series7;
        const maxSales = Math.max(0, ...data.map(d => Number(d.sales) || 0));
        chart = new window.Chart(canvas, {
            type: 'bar',
            data: {
                labels: data.map(d => d.date.slice(5)),
                datasets: [{
                    label: 'Sales (PHP)',
                    data: data.map(d => d.sales),
                    backgroundColor: '#111111',
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: {
                        beginAtZero: true,
                        suggestedMax: maxSales === 0 ? 1000 : undefined,
                        ticks: {
                            precision: 0,
                            callback: v => '₱' + Number(v).toLocaleString('en-PH'),
                        },
                    },
                },
            },
        });
    }

    btn7.addEventListener('click', () => render(7));
    btn30.addEventListener('click', () => render(30));
    render(7);
});
</script>
@endpush
