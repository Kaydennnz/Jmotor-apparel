@extends('layouts.panel', ['panelRole' => 'staff'])

@section('title', 'Update Stock | Staff Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="staff-stock-heading">
    <div class="panel-section-header">
        <h1 id="staff-stock-heading">Update stock</h1>
    </div>

    <form method="GET" action="{{ route('staff.stock') }}" class="product-filters" style="margin-bottom: 16px;">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search product name..." aria-label="Search product name">
        <button type="submit" class="add-button admin-small-button" style="width: auto;">Search</button>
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
                @forelse ($products as $product)
                    @foreach ($product->variants as $variant)
                        <tr>
                            <td>
                                <strong>{{ $product->name }}</strong>
                                @if (! $product->is_active || ! $variant->is_active)
                                    <span class="status-badge status-cancelled">Inactive</span>
                                @endif
                            </td>
                            <td>{{ $variant->size ?: 'Default size' }} · {{ $variant->color ?: 'Default color' }}</td>
                            <td>₱{{ number_format((float) $variant->price, 2) }}</td>
                            <td><strong>{{ $variant->stock }}</strong></td>
                            <td>
                                <form method="POST" action="{{ route('staff.variants.stock', $variant) }}" style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                                    @csrf
                                    @method('PATCH')
                                    <input type="number" name="stock" min="0" step="1" value="{{ $variant->stock }}" required
                                           aria-label="New stock for {{ $product->name }}"
                                           style="width: 82px; min-height: 36px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 6px 8px;">
                                    <input type="text" name="reason" maxlength="255" placeholder="Reason (restock, audit...)" required
                                           aria-label="Reason for stock change"
                                           style="min-width: 170px; min-height: 36px; border: 1px solid #cdd4ce; border-radius: 6px; padding: 6px 8px;">
                                    <button type="submit" class="add-button admin-small-button" style="width: auto;">Save</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="5" class="panel-empty">No products found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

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
