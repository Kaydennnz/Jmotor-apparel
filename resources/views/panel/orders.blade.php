@extends('layouts.panel')

@section('title', ($panelRole === 'admin' ? 'Orders | Admin Panel' : 'Orders | Staff Panel').' | Jmotor Apparel')

@section('content')
@php
    $ordersRoute = $panelRole === 'admin' ? 'admin.orders' : 'staff.orders';
@endphp

<section class="panel-section" aria-labelledby="orders-heading">
    <div class="panel-section-header">
        <h1 id="orders-heading">Orders</h1>
    </div>

    <form method="GET" action="{{ route($ordersRoute) }}" class="order-filters">
        <input type="search"
               name="q"
               value="{{ $filters['q'] }}"
               placeholder="Search order # or customer..."
               aria-label="Search order number or customer name">

        <select name="status" aria-label="Filter by order status" onchange="this.form.submit()">
            <option value="">All statuses</option>
            @foreach (['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'] as $st)
                <option value="{{ $st }}" {{ $filters['status'] === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
            @endforeach
        </select>

        <select name="payment" aria-label="Filter by payment status" onchange="this.form.submit()">
            <option value="">All payments</option>
            @foreach (['unpaid' => 'Unpaid', 'paid' => 'Paid', 'rejected' => 'Rejected', 'refund_pending' => 'Refund pending', 'refunded' => 'Refunded'] as $val => $label)
                <option value="{{ $val }}" {{ $filters['payment'] === $val ? 'selected' : '' }}>{{ $label }}</option>
            @endforeach
        </select>

        <select name="range" aria-label="Filter by date range" onchange="this.form.submit()">
            <option value="all" {{ $filters['range'] === 'all' ? 'selected' : '' }}>All dates</option>
            <option value="today" {{ $filters['range'] === 'today' ? 'selected' : '' }}>Today</option>
            <option value="7d" {{ $filters['range'] === '7d' ? 'selected' : '' }}>Last 7 days</option>
        </select>

        <button type="submit" class="add-button admin-small-button" style="width: auto;">Filter</button>
    </form>

    @if ($selectedOrder)
        <section class="admin-card" style="margin: 18px 0; border: 2px solid #263f30;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                <h2 style="margin: 0;">Order #{{ $selectedOrder->id }} Details</h2>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <a href="{{ route('panel.orders.receipt', $selectedOrder) }}"
                       target="_blank"
                       class="secondary-button admin-small-button"
                       style="text-decoration: none;">
                        Print packing slip
                    </a>
                    <a href="{{ route($ordersRoute, request()->except('view')) }}"
                       class="secondary-button admin-small-button"
                       style="text-decoration: none;">
                        Close details ×
                    </a>
                </div>
            </div>

            <p class="detail-summary" style="margin: 12px 0;">
                Customer: <strong>{{ $selectedOrder->user?->display_name ?? '—' }}</strong>
                · Status: <span class="status-badge status-{{ $selectedOrder->status }}">{{ $selectedOrder->status }}</span>
                · Total: <strong>₱{{ number_format((float) $selectedOrder->total_amount, 2) }}</strong>
                · Placed: {{ $selectedOrder->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
            </p>

            <div class="admin-report-grid" style="margin-top: 14px;">
                <div>
                    <h3 class="detail-subheading">Items</h3>
                    <div class="detail-list">
                        @foreach ($selectedOrder->items as $item)
                            <p style="margin: 4px 0;">
                                {{ $item->variant?->product?->name ?? 'Product' }}
                                · {{ $item->variant?->size ?: 'Default size' }}
                                · {{ $item->variant?->color ?: 'Default color' }}
                                · Qty {{ $item->quantity }}
                                · ₱{{ number_format((float) $item->unit_price * $item->quantity, 2) }}
                            </p>
                        @endforeach
                    </div>
                </div>

                <div>
                    <h3 class="detail-subheading">Shipping address</h3>
                    <p class="detail-address" style="white-space: pre-line;">{{ $selectedOrder->recipient_name }} · {{ $selectedOrder->recipient_phone }}
{{ $selectedOrder->shipping_address }}</p>
                </div>

                <div>
                    <h3 class="detail-subheading">Payments</h3>
                    <div class="detail-list">
                        @forelse ($selectedOrder->payments as $pay)
                            <p style="margin: 4px 0;">
                                {{ strtoupper($pay->method) }}
                                · <span class="status-badge status-{{ $pay->status }}">{{ $pay->status }}</span>
                                · ₱{{ number_format((float) $pay->amount, 2) }}
                                · Ref: {{ $pay->reference_number ?: 'None' }}
                            </p>
                        @empty
                            <p>No payment records.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <h3 class="detail-subheading" style="margin-top: 16px;">Status history</h3>
            <ol class="detail-status-log">
                @forelse ($selectedOrder->statusLogs as $log)
                    <li>
                        {{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                        · {{ $log->old_status ?: 'new' }} → {{ $log->new_status }}
                        · {{ $log->changedByUser?->display_name ?? 'System' }}
                        @if ($log->reason)
                            ({{ $log->reason }})
                        @endif
                    </li>
                @empty
                    <li>No status changes recorded.</li>
                @endforelse
            </ol>

            @php
                $nextMap = [
                    'pending' => ['confirmed', 'Confirm order'],
                    'confirmed' => ['packed', 'Pack order'],
                    'packed' => ['shipped', 'Ship order'],
                    'shipped' => ['delivered', 'Mark delivered'],
                ];
                $nextTransition = $nextMap[$selectedOrder->status] ?? null;
                $hasUnpaidGcash = $selectedOrder->payments->contains(fn ($p) => $p->method === 'gcash' && $p->status === 'unpaid');
                $hasPendingRefund = $selectedOrder->payments->contains(fn ($p) => $p->status === 'refund_pending');
                $canCancel = in_array($selectedOrder->status, ['pending', 'confirmed', 'packed'], true);
            @endphp

            <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; margin-top: 18px; padding-top: 14px; border-top: 1px solid #e0e4e0;">
                @if ($nextTransition)
                    <form method="POST" action="{{ route('panel.orders.status', $selectedOrder) }}"
                          data-confirm="Change Order #{{ $selectedOrder->id }} status to {{ $nextTransition[0] }}?">
                        @csrf
                        <input type="hidden" name="status" value="{{ $nextTransition[0] }}">
                        <button type="submit" class="add-button admin-small-button" style="width: auto;">
                            {{ $nextTransition[1] }}
                        </button>
                    </form>
                @endif

                @if ($hasUnpaidGcash)
                    <form method="POST" action="{{ route('panel.orders.mark-paid', $selectedOrder) }}"
                          data-confirm="Confirm that GCash payment for Order #{{ $selectedOrder->id }} is verified and paid?">
                        @csrf
                        <button type="submit" class="add-button admin-small-button" style="width: auto;">
                            Mark GCash paid
                        </button>
                    </form>

                    @if (in_array($selectedOrder->status, ['pending', 'confirmed'], true))
                        <form method="POST" action="{{ route('panel.orders.reject-payment', $selectedOrder) }}"
                              data-confirm="Reject GCash payment and cancel Order #{{ $selectedOrder->id }}?" data-confirm-danger="true"
                              style="display: flex; gap: 6px; align-items: center;">
                            @csrf
                            <input type="text" name="reason" maxlength="500" placeholder="Rejection reason..." required
                                   style="min-height: 36px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 6px 10px;">
                            <button type="submit" class="danger-button admin-small-button" style="width: auto;">
                                Reject payment
                            </button>
                        </form>
                    @endif
                @endif

                @if ($hasPendingRefund)
                    <form method="POST" action="{{ route('panel.orders.mark-refunded', $selectedOrder) }}"
                          data-confirm="Mark Order #{{ $selectedOrder->id }} as refunded?">
                        @csrf
                        <button type="submit" class="add-button admin-small-button" style="width: auto;">
                            Mark refunded
                        </button>
                    </form>
                @endif

                @if ($canCancel)
                    <form method="POST"
                          action="{{ route('panel.orders.cancel', $selectedOrder) }}"
                          data-confirm="Cancel Order #{{ $selectedOrder->id }} and restore stock?"
                          data-confirm-danger="true"
                          style="display: flex; gap: 6px; align-items: center;">
                        @csrf
                        <input type="text" name="reason" maxlength="500" placeholder="Cancellation reason..." required
                               style="min-height: 36px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 6px 10px;">
                        <button type="submit" class="danger-button admin-small-button" style="width: auto;">
                            Cancel order
                        </button>
                    </form>
                @endif
            </div>
        </section>
    @endif

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Order #</th>
                    <th scope="col">Date</th>
                    <th scope="col">Customer</th>
                    <th scope="col">Status</th>
                    <th scope="col">Total</th>
                    <th scope="col">Method</th>
                    <th scope="col">Payment</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><strong>#{{ $order->id }}</strong></td>
                        <td>{{ $order->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}</td>
                        <td>{{ $order->user?->display_name ?? $order->recipient_name }}</td>
                        <td><span class="status-badge status-{{ $order->status }}">{{ $order->status }}</span></td>
                        <td>₱{{ number_format((float) $order->total_amount, 2) }}</td>
                        <td>{{ strtoupper($order->latestPayment?->method ?? '—') }}</td>
                        <td>
                            @if ($order->latestPayment)
                                <span class="status-badge status-{{ $order->latestPayment->status }}">{{ $order->latestPayment->status }}</span>
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <a href="{{ route($ordersRoute, array_merge(request()->query(), ['view' => $order->id])) }}"
                               class="secondary-button admin-small-button"
                               style="width: auto; margin: 0; text-decoration: none;">
                                Manage
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="panel-empty">No orders match the current filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $orders])
</section>
@endsection
