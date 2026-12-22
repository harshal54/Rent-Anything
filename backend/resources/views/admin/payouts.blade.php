@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 fw-bold mb-0">Owner Payouts &amp; Balances</h1>
    <a href="{{ route('admin.payouts.export') }}" class="ra-btn-aurora btn-sm" data-magnetic><i class="bi bi-download"></i> Export Payouts CSV</a>
</div>

<div class="ra-glass-card p-3 mb-4 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div class="small">
        <span class="fw-bold text-white">RazorpayX Automated Bank Transfer:</span>
        @if (!empty($razorpayxEnabled))
            <span class="ra-status-chip is-success ms-2">Connected — Deducts from RazorpayX Balance</span>
        @else
            <span class="ra-status-chip is-warning ms-2">Manual Reconciliation Mode</span>
            <span class="text-muted-ra ms-2">Configure <code>razorpayx_account_number</code> in <a href="{{ route('admin.settings') }}" class="text-info">Settings</a> for live RazorpayX bank payouts.</span>
        @endif
    </div>
</div>

<div class="ra-glass-card">
    <div class="p-3 px-4 border-bottom border-secondary border-opacity-25 fw-bold">Payout Requests</div>
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Ref</th><th>Owner</th><th>Destination</th><th>Amount</th><th>Mode</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse ($payouts as $p)
                    <tr>
                        <td class="ra-mono">{{ $p->payout_reference }}</td>
                        <td>{{ $p->owner?->name }}</td>
                        <td class="ra-mono">{{ $p->bank_snapshot_json['ifsc'] ?? ($p->bank_snapshot_json['upi_id'] ?? '-') }} ({{ $p->bank_snapshot_json['account_number_masked'] ?? '' }})</td>
                        <td class="ra-mono fw-semibold">₹{{ number_format((float) $p->amount, 2) }}</td>
                        <td><span class="badge bg-secondary bg-opacity-25 text-light">{{ strtoupper($p->payout_mode ?? 'manual') }}</span></td>
                        <td><span class="ra-status-chip is-info">{{ $p->status }}</span></td>
                        <td>
                            @if (in_array($p->status, ['requested', 'approved']))
                                <div class="d-flex flex-wrap gap-1">
                                    <form method="POST" action="{{ route('admin.payouts.review', $p) }}">
                                        @csrf <input type="hidden" name="decision" value="process">
                                        <button type="submit" class="btn btn-sm btn-success">
                                            {{ !empty($razorpayxEnabled) ? 'Pay via RazorpayX' : 'Approve & Process' }}
                                        </button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.payouts.review', $p) }}" class="d-flex gap-1">
                                        @csrf <input type="hidden" name="decision" value="reject">
                                        <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" required style="width:120px">
                                        <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                    </form>
                                </div>
                            @else
                                <code>{{ $p->razorpay_payout_id ?? ($p->failure_reason ?? ($p->rejection_reason ?? '-')) }}</code>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted-ra py-4">No payout requests yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $payouts->links() }}</div>
@endsection
