@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Disputes Resolution</h1>
<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Ref</th><th>Booking</th><th>Raised By</th><th>Reason</th><th>Status</th><th>Resolve</th></tr></thead>
            <tbody>
                @forelse ($disputes as $d)
                    <tr>
                        <td class="ra-mono">{{ $d->dispute_reference }}</td>
                        <td class="ra-mono">{{ $d->booking?->booking_reference }}</td>
                        <td>{{ $d->raisedByUser?->name }}</td>
                        <td>{{ $d->reason }}</td>
                        <td><span class="ra-status-chip is-warning">{{ $d->status }}</span></td>
                        <td>
                            <form method="POST" action="{{ route('admin.disputes.resolve', $d) }}" class="d-flex gap-1">
                                @csrf
                                <select name="status" class="form-select form-select-sm" style="width:auto">
                                    <option value="resolved_buyer">Favor Buyer</option>
                                    <option value="resolved_owner">Favor Owner</option>
                                    <option value="closed">Close</option>
                                </select>
                                <input type="text" name="resolution_notes" class="form-control form-control-sm" placeholder="Notes" required>
                                <button type="submit" class="ra-btn-aurora py-1 px-3 small">Resolve</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted-ra py-4">No disputes raised.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $disputes->links() }}</div>
@endsection
