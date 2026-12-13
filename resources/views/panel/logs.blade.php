@extends('layouts.panel')

@section('title', 'Activity Logs | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="logs-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h1 id="logs-heading">Activity &amp; Audit Logs</h1>
        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
            <a href="{{ route('panel.logs', ['tab' => 'orders', 'q' => $q, 'range' => $range]) }}"
               class="{{ $tab === 'orders' ? 'add-button' : 'secondary-button' }} admin-small-button"
               style="width: auto; text-decoration: none; margin: 0;">
                Order Status Logs
            </a>
            <a href="{{ route('panel.logs', ['tab' => 'stock', 'q' => $q, 'range' => $range]) }}"
               class="{{ $tab === 'stock' ? 'add-button' : 'secondary-button' }} admin-small-button"
               style="width: auto; text-decoration: none; margin: 0;">
                Stock Adjustment Logs
            </a>
            @if ($panelRole === 'admin')
                <a href="{{ route('panel.logs', ['tab' => 'audit', 'q' => $q, 'range' => $range]) }}"
                   class="{{ $tab === 'audit' ? 'add-button' : 'secondary-button' }} admin-small-button"
                   style="width: auto; text-decoration: none; margin: 0;">
                    Admin Audit Logs
                </a>
            @endif
        </div>
    </div>

    <form method="GET" action="{{ route('panel.logs') }}" class="order-filters" style="margin-bottom: 16px;">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search user, order #, product, or reason..." aria-label="Search logs">
        <select name="range" aria-label="Filter by date range" onchange="this.form.submit()">
            <option value="all" {{ $range === 'all' ? 'selected' : '' }}>All dates</option>
            <option value="today" {{ $range === 'today' ? 'selected' : '' }}>Today</option>
            <option value="7d" {{ $range === '7d' ? 'selected' : '' }}>Last 7 days</option>
        </select>
        <div style="display: flex; gap: 8px; align-items: center;">
            <button type="submit" class="add-button admin-small-button" style="width: auto;">Filter</button>
            @if ($q !== '' || $range !== 'all')
                <a href="{{ route('panel.logs', ['tab' => $tab]) }}" class="secondary-button admin-small-button" style="width: auto; margin: 0;">Reset</a>
            @endif
        </div>
    </form>

    @if ($tab === 'audit' && $panelRole === 'admin')
        <div class="table-scroll">
            <table class="panel-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Actor</th>
                        <th scope="col">Action</th>
                        <th scope="col">Summary</th>
                        <th scope="col">IP Address</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($auditLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                            <td>{{ $log->user?->display_name ?? 'System' }}</td>
                            <td><code>{{ $log->action }}</code></td>
                            <td>{{ $log->summary }}</td>
                            <td>{{ $log->ip_address ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="panel-empty">No admin audit logs recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $auditLogs])
    @elseif ($tab === 'stock')
        <div class="table-scroll">
            <table class="panel-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Product / Variant</th>
                        <th scope="col">Changed By</th>
                        <th scope="col">Old &rarr; New</th>
                        <th scope="col">Reason</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($stockLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                            <td>
                                <strong>{{ $log->variant?->product?->name ?? 'Variant #'.$log->variant_id }}</strong><br>
                                <span style="font-size: 0.82rem; color: #5b6860;">
                                    {{ $log->variant?->size ?: 'Default' }} · {{ $log->variant?->color ?: 'Default' }}
                                </span>
                            </td>
                            <td>{{ $log->changedByUser?->display_name ?? 'System' }}</td>
                            <td>{{ $log->old_stock }} &rarr; <strong>{{ $log->new_stock }}</strong></td>
                            <td>{{ $log->reason }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="panel-empty">No stock adjustments match your filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $stockLogs])
    @else
        <div class="table-scroll">
            <table class="panel-table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">Order #</th>
                        <th scope="col">Changed By</th>
                        <th scope="col">Transition</th>
                        <th scope="col">Reason / Note</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($orderLogs as $log)
                        <tr>
                            <td>{{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                            <td><strong>#{{ $log->order_id }}</strong></td>
                            <td>{{ $log->changedByUser?->display_name ?? 'System' }}</td>
                            <td>
                                {{ $log->old_status ? str_replace('_', ' ', $log->old_status) : 'new' }}
                                &rarr;
                                <span class="status-badge status-{{ $log->new_status }}">{{ str_replace('_', ' ', $log->new_status) }}</span>
                            </td>
                            <td>{{ $log->reason ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="panel-empty">No order status changes match your filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $orderLogs])
    @endif
</section>
@endsection
