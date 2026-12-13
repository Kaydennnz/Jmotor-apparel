@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Staff & Admins | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-staff-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <h1 id="admin-staff-heading">Staff</h1>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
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
                    <th scope="col">Username</th>
                    <th scope="col">Email</th>
                    <th scope="col">Shift (PH)</th>
                    <th scope="col">Status</th>
                    <th scope="col">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($staff as $member)
                    <tr>
                        <td><strong>{{ $member->display_name }}</strong></td>
                        <td>{{ $member->username ?: '—' }}</td>
                        <td>{{ $member->email ?: 'Not verified yet' }}</td>
                        <td>
                            {{ \Carbon\Carbon::parse($member->shift_start ?: '08:00:00')->format('g:i A') }}
                            &ndash;
                            {{ \Carbon\Carbon::parse($member->shift_end ?: '17:00:00')->format('g:i A') }}
                        </td>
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
                                            <label>Username</label>
                                            <input name="username" type="text" maxlength="50" pattern="[A-Za-z0-9_.\-]{3,50}"
                                                   placeholder="staff_juan" value="{{ $member->username }}" required>
                                        </div>
                                        <div class="ui-field">
                                            <label>Email (optional)</label>
                                            <input name="email" type="email" maxlength="255" value="{{ $member->email }}">
                                        </div>
                                        <div class="admin-form-grid">
                                            <div class="ui-field">
                                                <label>Shift start (PH)</label>
                                                <input name="shift_start" type="time" value="{{ substr((string) ($member->shift_start ?: '08:00:00'), 0, 5) }}">
                                            </div>
                                            <div class="ui-field">
                                                <label>Shift end (PH)</label>
                                                <input name="shift_end" type="time" value="{{ substr((string) ($member->shift_end ?: '17:00:00'), 0, 5) }}">
                                            </div>
                                        </div>
                                        <div class="ui-field">
                                            <label>New password (leave blank to keep current)</label>
                                            <span class="password-toggle-wrap">
                                                <input id="edit-staff-password-{{ $member->id }}" name="password" type="password" minlength="8" autocomplete="new-password">
                                                @include('partials.password-toggle', ['id' => 'edit-staff-password-'.$member->id])
                                            </span>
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
                        <td colspan="6" class="panel-empty">No staff accounts found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <section class="admin-card" style="margin-top: 24px;" aria-labelledby="admin-transfer-heading">
        <h2 id="admin-transfer-heading" style="margin-top: 0;">Admin Access &amp; Ownership Transfer</h2>
        <p style="margin: 0 0 12px; color: #5b6860; font-size: 0.9rem;">
            Active Admins:
            <strong>{{ $admins->map(fn ($a) => $a->display_name.($a->username ? " (@{$a->username})" : ''))->implode(', ') }}</strong>
        </p>

        <form method="POST" action="{{ route('admin.staff.transfer-admin') }}" class="panel-form"
              data-confirm="Confirm this admin access change? If you chose Transfer & Deactivate, your current account will be signed out immediately."
              data-confirm-danger="true">
            @csrf

            <div class="admin-form-grid">
                <div class="ui-field">
                    <label for="transfer-mode">Method</label>
                    <select id="transfer-mode" name="mode" onchange="toggleTransferMode(this.value)">
                        <option value="create" {{ old('mode') === 'promote' ? '' : 'selected' }}>Create new Admin account</option>
                        <option value="promote" {{ old('mode') === 'promote' ? 'selected' : '' }} {{ $activeStaff->isEmpty() ? 'disabled' : '' }}>
                            Promote active Staff to Admin
                        </option>
                    </select>
                </div>

                <div class="ui-field">
                    <label for="transfer-action">Your account after transfer</label>
                    <select id="transfer-action" name="transfer_action">
                        <option value="coadmin" {{ old('transfer_action') === 'deactivate_self' ? '' : 'selected' }}>Keep me as Co-Admin</option>
                        <option value="deactivate_self" {{ old('transfer_action') === 'deactivate_self' ? 'selected' : '' }}>Transfer &amp; Deactivate my account</option>
                    </select>
                </div>
            </div>

            <div id="transfer-promote-fields" {{ old('mode') === 'promote' ? '' : 'hidden' }}>
                <div class="ui-field">
                    <label for="transfer-staff-id">Select active Staff to promote</label>
                    <select id="transfer-staff-id" name="staff_id">
                        <option value="">Choose staff member...</option>
                        @foreach ($activeStaff as $st)
                            <option value="{{ $st->id }}">{{ $st->display_name }} ({{ $st->username ?: $st->phone }})</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div id="transfer-create-fields" {{ old('mode') === 'promote' ? 'hidden' : '' }}>
                <div class="admin-form-grid">
                    <div class="ui-field">
                        <label for="new-admin-name">New Admin name</label>
                        <input id="new-admin-name" name="display_name" type="text" maxlength="100" value="{{ old('display_name') }}">
                    </div>
                    <div class="ui-field">
                        <label for="new-admin-username">New Admin username</label>
                        <input id="new-admin-username" name="username" type="text" maxlength="50" placeholder="admin_new" value="{{ old('username') }}">
                    </div>
                </div>
                <div class="admin-form-grid">
                    <div class="ui-field">
                        <label for="new-admin-email">New Admin email (optional)</label>
                        <input id="new-admin-email" name="email" type="email" maxlength="255" placeholder="you@example.com" value="{{ old('email') }}">
                    </div>
                    <div class="ui-field">
                        <label for="new-admin-password">New Admin password</label>
                        <span class="password-toggle-wrap">
                            <input id="new-admin-password" name="password" type="password" minlength="8" autocomplete="new-password">
                            @include('partials.password-toggle', ['id' => 'new-admin-password'])
                        </span>
                    </div>
                </div>
            </div>

            <div class="ui-field" style="max-width: 360px;">
                <label for="transfer-current-pw">Confirm with your current Admin password</label>
                <span class="password-toggle-wrap">
                    <input id="transfer-current-pw" name="current_password" type="password" autocomplete="current-password" required>
                    @include('partials.password-toggle', ['id' => 'transfer-current-pw'])
                </span>
            </div>

            <button type="submit" class="danger-button" style="width: auto;">Apply Admin Access Change</button>
        </form>
    </section>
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
                <label for="staff-username">Username</label>
                <input id="staff-username" name="username" type="text" maxlength="50"
                       pattern="[A-Za-z0-9_.\-]{3,50}" placeholder="staff_juan" required>
            </div>
            <div class="ui-field">
                <label for="staff-email">Email (optional)</label>
                <input id="staff-email" name="email" type="email" maxlength="255" placeholder="staff@example.com">
            </div>
            <div class="admin-form-grid">
                <div class="ui-field">
                    <label for="staff-shift-start">Shift start (PH)</label>
                    <input id="staff-shift-start" name="shift_start" type="time" value="08:00">
                </div>
                <div class="ui-field">
                    <label for="staff-shift-end">Shift end (PH)</label>
                    <input id="staff-shift-end" name="shift_end" type="time" value="17:00">
                </div>
            </div>
            <div class="ui-field">
                <label for="staff-password">Initial password</label>
                <span class="password-toggle-wrap">
                    <input id="staff-password" name="password" type="password" minlength="8" autocomplete="new-password" required>
                    @include('partials.password-toggle', ['id' => 'staff-password'])
                </span>
            </div>
        </div>
        <div class="ui-dialog-footer">
            <button type="button" class="secondary-button ui-btn" onclick="this.closest('dialog').close()">Cancel</button>
            <button type="submit" class="add-button ui-btn">Create staff</button>
        </div>
    </form>
</dialog>

@push('scripts')
<script>
function toggleTransferMode(mode) {
    const isPromote = mode === 'promote';
    document.getElementById('transfer-promote-fields').hidden = !isPromote;
    document.getElementById('transfer-create-fields').hidden = isPromote;
}
</script>
@endpush
@endsection
