@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Reports | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-reports-heading">
    <div class="panel-section-header">
        <h1 id="admin-reports-heading">Reports</h1>

        <form method="GET" action="{{ route('admin.reports') }}" class="reports-controls" id="reports-filter-form">
            <select name="range" id="reports-range" class="reports-range-select" aria-label="Report date range">
                <option value="all" {{ $range === 'all' ? 'selected' : '' }}>All time</option>
                <option value="today" {{ $range === 'today' ? 'selected' : '' }}>Today</option>
                <option value="7d" {{ $range === '7d' ? 'selected' : '' }}>Last 7 days</option>
                <option value="30d" {{ $range === '30d' ? 'selected' : '' }}>Last 30 days</option>
                <option value="custom" {{ $range === 'custom' ? 'selected' : '' }}>Custom range</option>
            </select>

            <div id="reports-custom-dates" class="reports-custom-dates" {{ $range === 'custom' ? '' : 'hidden' }}>
                <input type="date" name="start_date" value="{{ $startDate }}" aria-label="Start date">
                <input type="date" name="end_date" value="{{ $endDate }}" aria-label="End date">
            </div>

            <button type="submit" class="add-button admin-small-button" style="width: auto;">Apply</button>

            <a href="{{ route('admin.reports.export', request()->only(['range', 'start_date', 'end_date'])) }}"
               class="secondary-button admin-small-button"
               style="width: auto; margin: 0; text-decoration: none;">
                Export CSV
            </a>
        </form>
    </div>

    <div class="dashboard-grid">
        <section class="admin-card dashboard-stat-card">
            <p class="dashboard-stat-label">Total sales (delivered)</p>
            <p class="dashboard-stat-value">₱{{ number_format($totalSales, 2) }}</p>
        </section>
        <section class="admin-card dashboard-stat-card">
            <p class="dashboard-stat-label">Units sold</p>
            <p class="dashboard-stat-value">{{ $totalUnits }}</p>
        </section>
        <section class="admin-card dashboard-stat-card">
            <p class="dashboard-stat-label">Delivered orders</p>
            <p class="dashboard-stat-value">{{ $deliveredOrderCount }}</p>
        </section>
        <section class="admin-card dashboard-stat-card">
            <p class="dashboard-stat-label">Cancelled ({{ $cancelledCount }})</p>
            <p class="dashboard-stat-value">₱{{ number_format($cancelledAmount, 2) }}</p>
        </section>
        <section class="admin-card dashboard-stat-card">
            <p class="dashboard-stat-label">Refunds (Pending {{ $refundPendingCount }} / Done {{ $refundedCount }})</p>
            <p class="dashboard-stat-value">₱{{ number_format($refundPendingAmount + $refundedAmount, 2) }}</p>
        </section>
    </div>

    <div class="admin-report-grid" style="margin-top: 18px;">
        <section class="admin-card">
            <h2>Orders placed in range</h2>
            <dl class="admin-count-list">
                @foreach ($orderCounts as $entry)
                    <dt>{{ ucfirst(str_replace('_', ' ', $entry['status'])) }}</dt>
                    <dd>{{ $entry['count'] }}</dd>
                @endforeach
            </dl>
        </section>

        <section class="admin-card">
            <h2>Revenue by category</h2>
            @if ($byCategory->isEmpty())
                <p class="admin-empty">No delivered sales in this range.</p>
            @else
                <div class="table-scroll">
                    <table class="panel-table">
                        <thead>
                            <tr><th>Category</th><th>Units</th><th>Revenue</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($byCategory as $cat)
                                <tr>
                                    <td>{{ $cat->name }}</td>
                                    <td>{{ $cat->units_sold }}</td>
                                    <td>₱{{ number_format((float) $cat->revenue, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="admin-card">
            <h2>Revenue by payment method</h2>
            @if ($byPaymentMethod->isEmpty())
                <p class="admin-empty">No delivered sales in this range.</p>
            @else
                <div class="table-scroll">
                    <table class="panel-table">
                        <thead>
                            <tr><th>Method</th><th>Orders</th><th>Revenue</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($byPaymentMethod as $pm)
                                <tr>
                                    <td>{{ strtoupper($pm->method) }}</td>
                                    <td>{{ $pm->order_count }}</td>
                                    <td>₱{{ number_format((float) $pm->revenue, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>

    <section class="admin-card report-table-card" style="margin-top: 18px;">
        <h2>Sales per product</h2>
        @if ($byProduct->isEmpty())
            <p class="admin-empty">No delivered product sales in this range.</p>
        @else
            <div class="table-scroll">
                <table class="panel-table">
                    <thead>
                        <tr><th>Rank</th><th>Product</th><th>Category</th><th>Units sold</th><th>Revenue</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($byProduct as $idx => $prod)
                            <tr>
                                <td>#{{ ($byProduct->currentPage() - 1) * $byProduct->perPage() + $idx + 1 }}</td>
                                <td>{{ $prod->product_name }}</td>
                                <td>{{ $prod->category_name }}</td>
                                <td>{{ $prod->units_sold }}</td>
                                <td>₱{{ number_format((float) $prod->revenue, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['paginator' => $byProduct])
        @endif
    </section>

    <section class="admin-card report-table-card" style="margin-top: 18px;">
        <h2>Low-stock inventory alert (&le; {{ $lowStockThreshold }} units)</h2>
        @if ($lowStockVariants->isEmpty())
            <p class="admin-empty">All active variants are above the low-stock threshold.</p>
        @else
            <div class="table-scroll">
                <table class="panel-table">
                    <thead>
                        <tr><th>Product</th><th>Variant</th><th>Category</th><th>Stock</th><th>Price</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($lowStockVariants as $lv)
                            <tr>
                                <td>{{ $lv->product?->name ?? 'Product' }}</td>
                                <td>{{ $lv->size ?: 'Default size' }} · {{ $lv->color ?: 'Default color' }}</td>
                                <td>{{ $lv->product?->category?->name ?? '—' }}</td>
                                <td><span class="status-badge {{ $lv->stock === 0 ? 'status-cancelled' : 'status-pending' }}">{{ $lv->stock }}</span></td>
                                <td>₱{{ number_format((float) $lv->price, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="admin-card report-table-card" style="margin-top: 18px;">
        <h2>Sales per variant</h2>
        @if ($byVariant->isEmpty())
            <p class="admin-empty">No delivered variant sales in this range.</p>
        @else
            <div class="table-scroll">
                <table class="panel-table">
                    <thead>
                        <tr><th>Rank</th><th>Product</th><th>Variant</th><th>Category</th><th>Units sold</th><th>Revenue</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($byVariant as $idx => $v)
                            <tr>
                                <td>#{{ ($byVariant->currentPage() - 1) * $byVariant->perPage() + $idx + 1 }}</td>
                                <td>{{ $v->product_name }}</td>
                                <td>{{ $v->size ?: 'Default size' }} · {{ $v->color ?: 'Default color' }}</td>
                                <td>{{ $v->category_name }}</td>
                                <td>{{ $v->units_sold }}</td>
                                <td>₱{{ number_format((float) $v->revenue, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['paginator' => $byVariant])
        @endif
    </section>
</section>
@endsection

@push('scripts')
<script>
(() => {
    const sel = document.getElementById('reports-range');
    const customBox = document.getElementById('reports-custom-dates');
    const form = document.getElementById('reports-filter-form');
    if (!sel || !customBox || !form) return;
    sel.addEventListener('change', () => {
        if (sel.value === 'custom') {
            customBox.hidden = false;
        } else {
            customBox.hidden = true;
            form.submit();
        }
    });
})();
</script>
@endpush
