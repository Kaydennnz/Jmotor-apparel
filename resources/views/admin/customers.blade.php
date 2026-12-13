@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Customers | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-customers-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h1 id="admin-customers-heading">Customers</h1>
        <form method="GET" action="{{ route('admin.customers') }}" class="order-filters" style="margin: 0;">
            <input type="search" name="q" value="{{ $q }}" placeholder="Search name, phone, email..." aria-label="Search customers" style="min-width: 270px;">
            <select name="status" aria-label="Filter by status" onchange="this.form.submit()">
                <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Active</option>
                <option value="archived" {{ $statusFilter === 'archived' ? 'selected' : '' }}>Archived</option>
                <option value="all" {{ $statusFilter === 'all' ? 'selected' : '' }}>All</option>
            </select>
            <button type="submit" class="add-button admin-small-button" style="width: auto;">Search</button>
        </form>
    </div>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">ID</th>
                    <th scope="col">Full Name</th>
                    <th scope="col">Phone</th>
                    <th scope="col">Email</th>
                    <th scope="col">Orders</th>
                    <th scope="col">Status</th>
                    <th scope="col">Joined</th>
                    <th scope="col">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($customers as $customer)
                    <tr>
                        <td>#{{ $customer->id }}</td>
                        <td><strong>{{ $customer->display_name }}</strong></td>
                        <td>{{ $customer->phone }}</td>
                        <td>{{ $customer->email ?: '—' }}</td>
                        <td>{{ $customer->orders_count }}</td>
                        <td>
                            <span class="status-badge {{ $customer->is_active ? 'status-delivered' : 'status-cancelled' }}">
                                {{ $customer->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td>{{ $customer->created_at?->timezone('Asia/Manila')->format('M j, Y') }}</td>
                        <td>
                            <form method="POST"
                                  action="{{ route('admin.customers.active', $customer) }}"
                                  data-confirm="{{ $customer->is_active ? 'Deactivate' : 'Reactivate' }} customer {{ $customer->display_name }}?"
                                  @if ($customer->is_active) data-confirm-danger="true" @endif>
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $customer->is_active ? '0' : '1' }}">
                                <button type="submit" class="{{ $customer->is_active ? 'danger-button' : 'add-button' }} admin-small-button" style="width: auto;">
                                    {{ $customer->is_active ? 'Deactivate' : 'Reactivate' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="panel-empty">No customers found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $customers])
</section>
@endsection
