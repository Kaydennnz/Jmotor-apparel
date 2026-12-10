@extends('layouts.panel')

@section('title', 'Attendance | Staff Panel | Jmotor Apparel')

@section('content')
@php
    $shiftStart = \Carbon\Carbon::parse($user->shift_start ?: '08:00:00')->format('g:i A');
    $shiftEnd = \Carbon\Carbon::parse($user->shift_end ?: '17:00:00')->format('g:i A');
@endphp

<section class="panel-section" aria-labelledby="staff-attendance-heading">
    <div class="panel-section-header">
        <h1 id="staff-attendance-heading">My Attendance (PH Time)</h1>
    </div>

    <section class="admin-card" style="margin-bottom: 20px;">
        <p style="margin: 0 0 6px; color: #5b6860; font-size: 0.9rem;">
            Today (Asia/Manila): <strong>{{ $nowManila->format('l, M j, Y · g:i A') }}</strong>
        </p>
        <p style="margin: 0 0 16px; font-size: 1rem;">
            Your Assigned Shift: <strong>{{ $shiftStart }} &ndash; {{ $shiftEnd }}</strong>
        </p>

        @if (! $todayRecord)
            <form method="POST" action="{{ route('staff.attendance.time-in') }}"
                  data-confirm="Time in for today's shift ({{ $nowManila->format('g:i A') }} PH Time)?">
                @csrf
                <button type="submit" class="add-button" style="width: auto;">Time In Now</button>
            </form>
        @elseif (! $todayRecord->time_out)
            <p class="success-banner" style="margin: 0 0 14px;">
                Currently On Duty since <strong>{{ $todayRecord->time_in?->timezone('Asia/Manila')->format('g:i A') }}</strong>
                ({{ $todayRecord->status === 'late' ? 'Late' : 'On Time' }})
            </p>
            <form method="POST" action="{{ route('staff.attendance.time-out') }}"
                  data-confirm="Time out and end your shift for today ({{ $nowManila->format('g:i A') }} PH Time)?"
                  data-confirm-danger="true">
                @csrf
                <button type="submit" class="danger-button" style="width: auto;">Time Out</button>
            </form>
        @else
            <p class="success-banner" style="margin: 0;">
                Shift completed today:
                <strong>{{ $todayRecord->time_in?->timezone('Asia/Manila')->format('g:i A') }}</strong>
                &ndash;
                <strong>{{ $todayRecord->time_out?->timezone('Asia/Manila')->format('g:i A') }}</strong>
                ({{ $todayRecord->status === 'late' ? 'Late' : 'On Time' }})
            </p>
        @endif
    </section>

    <h2 style="margin-bottom: 10px;">Recent Attendance (Last 14 Shifts)</h2>
    <div class="table-scroll">
        <table class="panel-table">
            <thead>
                <tr>
                    <th scope="col">Date</th>
                    <th scope="col">Time In (PH)</th>
                    <th scope="col">Time Out (PH)</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($history as $row)
                    <tr>
                        <td>{{ $row->work_date?->format('M j, Y') }}</td>
                        <td>{{ $row->time_in?->timezone('Asia/Manila')->format('g:i A') }}</td>
                        <td>{{ $row->time_out ? $row->time_out->timezone('Asia/Manila')->format('g:i A') : 'On Duty' }}</td>
                        <td>
                            <span class="status-badge {{ $row->status === 'late' ? 'status-pending' : 'status-delivered' }}">
                                {{ $row->status === 'late' ? 'Late' : 'On Time' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="panel-empty">No attendance records yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
