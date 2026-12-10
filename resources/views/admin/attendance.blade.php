@extends('layouts.panel', ['panelRole' => 'admin'])

@section('title', 'Staff Attendance | Admin Panel | Jmotor Apparel')

@section('content')
<section class="panel-section" aria-labelledby="admin-attendance-heading">
    <div class="panel-section-header" style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
        <div>
            <h1 id="admin-attendance-heading" style="margin-bottom: 4px;">Staff Attendance (PH Time)</h1>
            <p style="margin: 0; color: #5b6860; font-size: 0.88rem;">
                Current Time: <strong>{{ $nowManila->format('l, M j, Y · g:i A') }}</strong>
            </p>
        </div>

        <form method="GET" action="{{ route('admin.attendance') }}" class="order-filters" style="margin: 0;">
            <select name="staff_id" aria-label="Filter by staff" onchange="this.form.submit()">
                <option value="">All staff</option>
                @foreach ($staffList as $st)
                    <option value="{{ $st->id }}" {{ $staffFilter === $st->id ? 'selected' : '' }}>{{ $st->display_name }}</option>
                @endforeach
            </select>
            <input type="date" name="date" value="{{ $dateFilter }}" aria-label="Filter by date">
            <button type="submit" class="add-button admin-small-button" style="width: auto;">Filter</button>
        </form>
    </div>

    <section class="admin-card" style="margin-bottom: 20px;">
        <h2 style="margin-top: 0;">Currently On Duty Today ({{ $onDutyToday->count() }})</h2>
        @if ($onDutyToday->isEmpty())
            <p class="admin-empty" style="margin: 0;">No staff members are currently clocked in right now.</p>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px;">
                @foreach ($onDutyToday as $duty)
                    <div style="border: 1px solid #d5ddd6; border-radius: 8px; padding: 12px; background: #fafbfa;">
                        <strong>{{ $duty->user?->display_name ?? 'Staff' }}</strong>
                        <p style="margin: 4px 0 0; font-size: 0.84rem; color: #5b6860;">
                            Shift: {{ \Carbon\Carbon::parse($duty->user?->shift_start ?: '08:00:00')->format('g:i A') }}
                            &ndash; {{ \Carbon\Carbon::parse($duty->user?->shift_end ?: '17:00:00')->format('g:i A') }}
                        </p>
                        <p style="margin: 6px 0 0; font-size: 0.86rem;">
                            Timed in: <strong>{{ $duty->time_in?->timezone('Asia/Manila')->format('g:i A') }}</strong>
                            <span class="status-badge {{ $duty->status === 'late' ? 'status-pending' : 'status-delivered' }}" style="margin-left: 4px;">
                                {{ $duty->status === 'late' ? 'Late' : 'On Time' }}
                            </span>
                        </p>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Staff</th>
                    <th scope="col">Shift</th>
                    <th scope="col">Time In (PH)</th>
                    <th scope="col">Time Out (PH)</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $row)
                    <tr>
                        <td>{{ $row->work_date?->format('M j, Y') }}</td>
                        <td><strong>{{ $row->user?->display_name ?? 'Staff' }}</strong></td>
                        <td>
                            {{ \Carbon\Carbon::parse($row->user?->shift_start ?: '08:00:00')->format('g:i A') }}
                            &ndash;
                            {{ \Carbon\Carbon::parse($row->user?->shift_end ?: '17:00:00')->format('g:i A') }}
                        </td>
                        <td>{{ $row->time_in?->timezone('Asia/Manila')->format('g:i A') }}</td>
                        <td>
                            @if ($row->time_out)
                                {{ $row->time_out->timezone('Asia/Manila')->format('g:i A') }}
                            @else
                                <span class="status-badge status-confirmed">On Duty</span>
                            @endif
                        </td>
                        <td>
                            <span class="status-badge {{ $row->status === 'late' ? 'status-pending' : 'status-delivered' }}">
                                {{ $row->status === 'late' ? 'Late' : 'On Time' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="panel-empty">No attendance records match the current filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @include('partials.pagination', ['paginator' => $history])
</section>
@endsection
