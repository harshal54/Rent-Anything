@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Refunds Ledger</h1>
<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Razorpay Refund ID</th><th>Booking</th><th>Type</th><th>Amount</th><th>Reason</th><th>Status</th><th>Date</th></tr></thead>
            <tbody>
                @forelse ($refunds as $r)
                    <tr>
                        <td><code>{{ $r->razorpay_refund_id }}</code></td>
                        <td class="ra-mono">{{ $r->booking?->booking_reference ?? '-' }}</td>
                        <td>{{ $r->refund_type }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $r->amount, 2) }}</td>
                        <td>{{ $r->reason }}</td>
                        <td><span class="ra-status-chip is-success">{{ $r->status }}</span></td>
                        <td class="text-muted-ra">{{ $r->created_at->format('d M Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted-ra py-4">No refunds processed.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $refunds->links() }}</div>
@endsection
