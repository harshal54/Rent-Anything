@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Payments &amp; Transactions</h1>
    <input type="search" class="form-control form-control-sm" style="width:210px;" placeholder="Filter payments..." data-table-filter="#adminPaymentsTable">
</div>
<div class="ra-glass-card">
    <div class="p-3 px-4 border-bottom border-secondary border-opacity-25 fw-bold">Rental &amp; Fee Payments</div>
    <div class="table-responsive">
        <table id="adminPaymentsTable" class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Ref</th><th>User</th><th>Type</th><th>Razorpay Order</th><th>Amount</th><th>Status</th><th>Refund Action</th></tr></thead>
            <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td class="ra-mono">{{ $p->payment_reference }}</td>
                        <td>{{ $p->user?->name }}</td>
                        <td>{{ $p->payment_type->value }}</td>
                        <td><code>{{ $p->razorpay_order_id }}</code></td>
                        <td class="ra-mono fw-semibold">₹{{ number_format((float) $p->amount, 2) }}</td>
                        <td><span class="ra-status-chip is-info">{{ $p->status->value }}</span></td>
                        <td>
                            @if ($p->status->value === 'captured')
                                <form method="POST" action="{{ route('admin.refunds.process', $p) }}" class="d-flex gap-1">
                                    @csrf
                                    <input type="number" step="0.01" name="amount" value="{{ $p->amount }}" max="{{ $p->amount }}" class="form-control form-control-sm" style="width:90px" required>
                                    <input type="text" name="reason" placeholder="Reason" class="form-control form-control-sm" style="width:120px" required>
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Refund</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted-ra py-4">No payments recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $payments->links() }}</div>
@endsection
