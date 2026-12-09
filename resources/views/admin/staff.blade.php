@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Staff Accounts | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-staff-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h1 id="admin-staff-heading">Staff</h1>
        <div style="display: flex; gap: 8px; align-items: center;">
            <a href="{{ route('admin.staff', ['status' => 'active']) }}"
               class="{{ $statusFilter === 'active' ? 'add-button' : 'secondary-button' }} admin-small-button" style="width: auto; text-decoration: none;">Active</a>
            <a href="{{ route('admin.staff', ['status' => 'archived']) }}"
               class="{{ $statusFilter === 'archived' ? 'add-button' : 'secondary-button' }} admin-small-button" style="width: auto; text-decoration: none;">Archived</a>
            <a href="{{ route('admin.staff', ['status' => 'all']) }}"
               class="{{ $statusFilter === 'all' ? 'add-button' : 'secondary-button' }} admin-small-button" style="width: auto; text-decoration: none;">All</a>
            <button type="button" class="add-button admin-action-button" onclick="document.getElementById('staff-dialog').showModal()">
                Create staff
            </button>
        </div>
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
                            <div class="table-actions">
                                <button type="button"
                                        class="admin-small-button"
                                        onclick="document.getElementById('edit-staff-{{ $member->id }}').showModal()">
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('admin.staff.active', $member) }}"
                                      data-confirm="{{ $member->is_active ? 'Deactivate' : 'Reactivate' }} {{ $member->display_name }}?"
                                      data-confirm-danger="{{ $member->is_active ? 'true' : 'false' }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="active" value="{{ $member->is_active ? '0' : '1' }}">
                                    <button type="submit" class="{{ $member->is_active ? 'danger-button' : '' }} admin-small-button">
                                        {{ $member->is_active ? 'Deactivate' : 'Reactivate' }}
                                    </button>
                                </form>
                            </div>

                            <dialog id="edit-staff-{{ $member->id }}" class="ui-dialog">
                                <form method="POST" action="{{ route('admin.staff.update', $member) }}" class="admin-form"
                                      data-confirm="Save changes to {{ $member->display_name }}?">
                                    @csrf
                                    @method('PATCH')
                                    <div class="ui-dialog-header">
                                        <h2 class="ui-dialog-title">Edit staff account</h2>
                                        <button class="ui-dialog-close" type="button" onclick="this.closest('dialog').close()">×</button>
                                    </div>
                                    <div class="ui-dialog-body">
                                        <div class="ui-field">
                                            <label>Display name</label>
                                            <input name="display_name" type="text" maxlength="100" value="{{ $member->display_name }}" required>
                                        </div>
                                        <div class="ui-field">
                                            <label>Phone number</label>
                                            <input name="phone" type="tel" inputmode="numeric"
                                                   pattern="09[0-9]{9}" maxlength="11" value="{{ $member->phone }}" required>
                                        </div>
                                        <div class="ui-field">
                                            <label>New password (leave blank to keep current)</label>
                                            <input name="password" type="password" minlength="8" autocomplete="new-password">
                                        </div>
                                    </div>
                                    <div class="ui-dialog-footer">
                                        <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
                                        <button type="submit" class="add-button ui-btn">Save changes</button>
                                    </div>
                                </form>
                            </dialog>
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
