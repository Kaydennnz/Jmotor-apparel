@extends('layouts.panel', ['panelRole' => 'staff'])

@section('title', 'Update Stock | Staff Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="staff-stock-heading">
    <div class="panel-section-header">
        <h1 id="staff-stock-heading">Update stock</h1>
    </div>

    <form method="GET" action="{{ route('staff.stock') }}" class="product-filters staff-stock-filters" style="margin-bottom: 16px;">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search product name or SKU..." aria-label="Search product name or SKU">
        <div style="display: flex; gap: 8px; align-items: center;">
            <button type="submit" class="add-button admin-small-button" style="width: auto;">Search</button>
            @if ($q !== '')
                <a href="{{ route('staff.stock') }}" class="secondary-button admin-small-button" style="width: auto; margin: 0;">Reset</a>
            @endif
        </div>
    </form>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Product</th>
                    <th scope="col">Variant</th>
                    <th scope="col">Price</th>
                    <th scope="col">Current Stock</th>
                    <th scope="col">Update Stock</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($variants as $variant)
                    <tr>
                        <td>
                            <strong>{{ $variant->product?->name }}</strong>
                            @if (! $variant->product?->is_active || ! $variant->is_active)
                                <span class="status-badge status-cancelled">Inactive</span>
                            @endif
                        </td>
                        <td>{{ $variant->size ?: 'Default size' }} · {{ $variant->color ?: 'Default color' }}</td>
                        <td>₱{{ number_format((float) $variant->price, 2) }}</td>
                        <td>
                            <strong>{{ $variant->stock }}</strong>
                            @if ($variant->stock <= $lowStockThreshold)
                                <span class="status-badge {{ $variant->stock === 0 ? 'status-cancelled' : 'status-pending' }}" style="margin-left: 6px;">
                                    {{ $variant->stock === 0 ? 'Out of stock' : 'Low stock' }}
                                </span>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('staff.variants.stock', $variant) }}"
                                  class="inline-action-form"
                                  data-confirm="Update stock for {{ $variant->product?->name }}?">
                                @csrf
                                @method('PATCH')
                                <input type="number" name="stock" min="0" step="1" value="{{ $variant->stock }}" required
                                       aria-label="New stock for {{ $variant->product?->name }}"
                                       style="width: 64px;">
                                <input type="text" name="reason" maxlength="255" placeholder="Reason..." required
                                       aria-label="Reason for stock change"
                                       style="min-width: 115px; width: 130px;">
                                <button type="submit" class="add-button admin-small-button">Save</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="panel-empty">No variants match your search.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $variants])

    <section class="admin-card" style="margin-top: 24px;">
        <h2>Recent stock adjustments</h2>
        @if ($recentLogs->isEmpty())
            <p class="admin-empty">No stock adjustments logged yet.</p>
        @else
            <ul class="dashboard-feed-list">
                @foreach ($recentLogs as $log)
                    <li>
                        {{ $log->created_at?->timezone('Asia/Manila')->format('M j, Y g:i A') }}
                        · {{ $log->variant?->product?->name ?? 'Product' }}
                        ({{ $log->variant?->size ?: 'Default' }} / {{ $log->variant?->color ?: 'Default' }})
                        · {{ $log->old_stock }} → <strong>{{ $log->new_stock }}</strong>
                        by {{ $log->changedByUser?->display_name ?? 'Staff' }}
                        ({{ $log->reason }})
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</section>
@endsection
