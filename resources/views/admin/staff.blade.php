@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Staff Accounts | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-staff-heading">
    <div class="panel-section-header">
        <h1 id="admin-staff-heading">Staff</h1>
        <button type="button" class="add-button admin-action-button" onclick="document.getElementById('staff-dialog').showModal()">
            Create staff
        </button>
    </div>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Name</th>
                    <th scope="col">Phone</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($staff as $member)
                    <tr>
                        <td><strong>{{ $member->display_name }}</strong></td>
                        <td>{{ $member->phone }}</td>
                        <td>
                            <span class="status-badge {{ $member->is_active ? 'status-paid' : 'status-cancelled' }}">
                                {{ $member->is_active ? 'Active' : 'Inactive' }}
                            </span>
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.staff.active', $member) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="active" value="{{ $member->is_active ? '0' : '1' }}">
                                <button type="submit" class="{{ $member->is_active ? 'danger-button' : '' }} admin-small-button">
                                    {{ $member->is_active ? 'Deactivate' : 'Reactivate' }}
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="panel-empty">No staff accounts yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<dialog id="staff-dialog" class="ui-dialog">
    <form method="POST" action="{{ route('admin.staff.store') }}" class="admin-form">
        @csrf
        <div class="ui-dialog-header">
            <h2 class="ui-dialog-title">Create staff account</h2>
            <button class="ui-dialog-close" type="button" onclick="this.closest('dialog').close()">×</button>
        </div>
        <div class="ui-dialog-body">
            <div class="ui-field">
                <label for="staff-name">Display name</label>
                <input id="staff-name" name="display_name" type="text" maxlength="100" required>
            </div>
            <div class="ui-field">
                <label for="staff-phone">Phone number</label>
                <input id="staff-phone" name="phone" type="tel" inputmode="numeric"
                       pattern="09[0-9]{9}" maxlength="11" placeholder="09XXXXXXXXX" required>
            </div>
            <div class="ui-field">
                <label for="staff-password">Password</label>
                <input id="staff-password" name="password" type="password" minlength="8" autocomplete="new-password" required>
            </div>
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="add-button ui-btn">Create staff</button>
        </div>
    </form>
</dialog>
@endsection
