@extends('layouts.panel')

@section('title', 'Activity Logs | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="logs-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h1 id="logs-heading">Activity &amp; Audit Logs</h1>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('panel.logs', ['tab' => 'orders']) }}"
               class="{{ $tab === 'orders' ? 'add-button' : 'secondary-button' }} admin-small-button"
               style="width: auto; text-decoration: none;">
                Order Status Logs
            </a>
            <a href="{{ route('panel.logs', ['tab' => 'stock']) }}"
               class="{{ $tab === 'stock' ? 'add-button' : 'secondary-button' }} admin-small-button"
               style="width: auto; text-decoration: none;">
                Stock Adjustment Logs
            </a>
        </div>
    </div>

    @if ($tab === 'stock')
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
                            <td colspan="5" class="panel-empty">No stock adjustments recorded yet.</td>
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
                            <td colspan="5" class="panel-empty">No order status changes recorded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.pagination', ['paginator' => $orderLogs])
    @endif
</section>
@endsection
