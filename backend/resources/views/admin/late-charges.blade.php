@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Late Return Charges</h1>
<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Booking</th><th>Buyer</th><th>Overdue</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse ($charges as $c)
                    <tr>
                        <td class="ra-mono">{{ $c->booking?->booking_reference }}</td>
                        <td>{{ $c->booking?->buyer?->name }}</td>
                        <td class="ra-mono">{{ $c->billable_late_days }} day(s) ({{ $c->overdue_hours }} hrs)</td>
                        <td class="ra-mono fw-semibold text-danger">₹{{ number_format((float) $c->calculated_amount, 2) }}</td>
                        <td><span class="ra-status-chip is-warning">{{ $c->status }}</span></td>
                        <td>
                            @if (in_array($c->status, ['pending', 'invoiced']))
                                <form method="POST" action="{{ route('admin.late-charges.waive', $c) }}">
                                    @csrf <button type="submit" class="btn btn-sm btn-outline-warning">Waive</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted-ra py-4">No late charges generated.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $charges->links() }}</div>
@endsection
