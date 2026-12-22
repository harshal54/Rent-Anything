@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Platform Commissions &amp; Earnings</h1>
    <a href="{{ route('admin.commissions.export') }}" class="ra-btn-aurora btn-sm" data-magnetic><i class="bi bi-download"></i> Export CSV Report</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6"><div class="ra-kpi-tile"><small class="text-muted-ra">Platform Commission Revenue</small><div class="ra-mono h3 fw-bold text-info mt-1" data-counter="{{ $totalPlatformRevenue }}" data-prefix="₹" data-decimals="2">₹{{ number_format($totalPlatformRevenue, 2) }}</div></div></div>
    <div class="col-md-6"><div class="ra-kpi-tile"><small class="text-muted-ra">Owner Net Earnings</small><div class="ra-mono h3 fw-bold text-success mt-1" data-counter="{{ $totalOwnerNet }}" data-prefix="₹" data-decimals="2">₹{{ number_format($totalOwnerNet, 2) }}</div></div></div>
</div>

<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Booking</th><th>Owner</th><th>Source</th><th>Gross</th><th>Rate</th><th>Commission</th><th>Owner Net</th><th>Status</th></tr></thead>
            <tbody>
                @forelse ($commissions as $c)
                    <tr>
                        <td class="ra-mono">{{ $c->booking?->booking_reference }}</td>
                        <td>{{ $c->booking?->owner?->name }}</td>
                        <td class="text-capitalize">{{ str_replace('_', ' ', $c->source_type) }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $c->gross_amount, 2) }}</td>
                        <td class="ra-mono">{{ $c->commission_rate }}%</td>
                        <td class="ra-mono text-info fw-semibold">₹{{ number_format((float) $c->commission_amount, 2) }}</td>
                        <td class="ra-mono text-success fw-semibold">₹{{ number_format((float) $c->owner_net_amount, 2) }}</td>
                        <td><span class="ra-status-chip is-info">{{ $c->status }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-muted-ra py-4">No commission records yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $commissions->links() }}</div>
@endsection
