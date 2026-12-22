@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Security Deposits</h1>
<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Booking</th><th>Buyer</th><th>Held</th><th>Deducted</th><th>Refunded</th><th>Status</th><th>Release</th></tr></thead>
            <tbody>
                @forelse ($deposits as $d)
                    <tr>
                        <td class="ra-mono">{{ $d->booking?->booking_reference }}</td>
                        <td>{{ $d->booking?->buyer?->name }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $d->held_amount, 2) }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $d->deducted_amount, 2) }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $d->refunded_amount, 2) }}</td>
                        <td><span class="ra-status-chip is-info">{{ $d->status }}</span></td>
                        <td>
                            @if ($d->status === 'held')
                                <form method="POST" action="{{ route('admin.deposits.release', $d) }}" class="d-flex gap-1">
                                    @csrf
                                    <input type="number" step="0.01" name="refund_amount" value="{{ $d->held_amount }}" max="{{ $d->held_amount }}" class="form-control form-control-sm" style="width:90px" required>
                                    <input type="text" name="reason" value="Safe return deposit release" class="form-control form-control-sm" style="width:140px" required>
                                    <button type="submit" class="btn btn-sm btn-success">Release</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted-ra py-4">No security deposits held.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $deposits->links() }}</div>
@endsection
