@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-3">
    <div>
        <span class="ra-mono small text-info">EXECUTIVE COMMAND CENTER</span>
        <h1 class="h3 fw-bold mb-0">Admin Dashboard</h1>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="{{ route('admin.owners', ['kyc_status' => 'pending']) }}" class="ra-btn-glass py-1 px-3 small"><i class="bi bi-person-check text-warning"></i> Review KYC</a>
        <a href="{{ route('admin.products', ['status' => 'pending_approval']) }}" class="ra-btn-glass py-1 px-3 small"><i class="bi bi-box-seam text-info"></i> Approve Products</a>
        <a href="{{ route('admin.payouts') }}" class="ra-btn-aurora py-1 px-3 small" data-magnetic><i class="bi bi-cash-stack"></i> Process Payouts</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-4 col-xl-3"><div class="ra-kpi-tile"><small class="text-muted-ra">Total Revenue</small><div class="ra-mono h3 fw-bold text-info mt-1 mb-0" data-counter="{{ $stats['total_revenue'] }}" data-prefix="₹" data-decimals="2">₹{{ number_format((float) $stats['total_revenue'], 2) }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="ra-kpi-tile"><small class="text-muted-ra">Platform Commission</small><div class="ra-mono h3 fw-bold text-success mt-1 mb-0" data-counter="{{ $stats['platform_commission'] }}" data-prefix="₹" data-decimals="2">₹{{ number_format((float) $stats['platform_commission'], 2) }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="ra-kpi-tile"><small class="text-muted-ra">Owner Earnings</small><div class="ra-mono h3 fw-bold mt-1 mb-0" data-counter="{{ $stats['owner_earnings'] }}" data-prefix="₹" data-decimals="2">₹{{ number_format((float) $stats['owner_earnings'], 2) }}</div></div></div>
    <div class="col-6 col-md-4 col-xl-3"><div class="ra-kpi-tile"><small class="text-muted-ra">Pending Payouts</small><div class="ra-mono h3 fw-bold text-warning mt-1 mb-0" data-counter="{{ $stats['pending_payouts'] }}" data-prefix="₹" data-decimals="2">₹{{ number_format((float) $stats['pending_payouts'], 2) }}</div></div></div>

    @foreach ([
        'Total Users' => $stats['total_users'],
        'Total Buyers' => $stats['total_buyers'],
        'Total Owners' => $stats['total_owners'],
        'Total Products' => $stats['total_products'],
        'Active Products' => $stats['active_products'],
        'Pending Approvals' => $stats['pending_approvals'],
        'Total Bookings' => $stats['total_bookings'],
        'Active Rentals' => $stats['active_rentals'],
        'Completed Rentals' => $stats['completed_rentals'],
        'Cancelled Bookings' => $stats['cancelled_bookings'],
    ] as $label => $value)
        <div class="col-6 col-md-4 col-xl-2">
            <div class="ra-kpi-tile h-100">
                <small class="text-muted-ra">{{ $label }}</small>
                <div class="ra-mono h4 fw-bold mb-0 mt-1" data-counter="{{ $value }}">{{ $value }}</div>
            </div>
        </div>
    @endforeach
    <div class="col-6 col-md-4 col-xl-2">
        <div class="ra-kpi-tile h-100">
            <small class="text-muted-ra">Total Refunds</small>
            <div class="ra-mono h5 fw-bold mb-0 mt-1 text-danger" data-counter="{{ $stats['total_refunds'] }}" data-prefix="₹" data-decimals="2">₹{{ number_format((float) $stats['total_refunds'], 2) }}</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="ra-glass-card p-4 h-100">
            <h2 class="h6 fw-bold text-info mb-3">Monthly Booking Volume (Last 6 Months)</h2>
            <canvas id="adminVolumeChart" height="105"></canvas>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="ra-glass-card p-4 h-100">
            <h2 class="h6 fw-bold text-info mb-3">Catalog Distribution by Category</h2>
            <canvas id="adminCategoryChart" height="190"></canvas>
        </div>
    </div>
</div>

<div class="ra-glass-card p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h2 class="h6 fw-bold text-info mb-0">Recent Platform Activity</h2>
        <span class="ra-mono small text-muted-ra">AUDIT STREAM</span>
    </div>
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Action</th><th>Actor</th><th>Target</th><th>Timestamp</th></tr></thead>
            <tbody>
                @forelse ($stats['recent_activities'] as $log)
                    <tr>
                        <td><span class="ra-status-chip is-info ra-mono">{{ $log->action }}</span></td>
                        <td>{{ $log->user?->name ?? 'System / Scheduler' }}</td>
                        <td class="text-muted-ra ra-mono">{{ $log->subject_type ? class_basename($log->subject_type) . ' #' . $log->subject_id : '-' }}</td>
                        <td class="text-muted-ra ra-mono">{{ $log->created_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-center text-muted-ra py-3">No recent activity logged.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const series = @json($stats['monthly_series']);
    const cats = @json($stats['category_breakdown']);
    const textColor = '#94a3b8';

    const ctx = document.getElementById('adminVolumeChart');
    if (ctx) {
        new Chart(ctx, {
            type: 'bar',
            data: {
                labels: series.length ? series.map(s => s.label) : ['No Data'],
                datasets: [
                    { label: 'Bookings', data: series.length ? series.map(s => s.bookings) : [0], backgroundColor: 'rgba(34, 211, 238, 0.75)', borderRadius: 6 },
                    { label: 'Rental Volume (INR)', data: series.length ? series.map(s => s.volume) : [0], backgroundColor: 'rgba(99, 102, 241, 0.75)', borderRadius: 6 }
                ]
            },
            options: {
                responsive: true,
                plugins: { legend: { labels: { color: textColor } } },
                scales: {
                    x: { ticks: { color: textColor }, grid: { color: 'rgba(148,163,184,0.08)' } },
                    y: { ticks: { color: textColor }, grid: { color: 'rgba(148,163,184,0.08)' } }
                }
            }
        });
    }

    const catCtx = document.getElementById('adminCategoryChart');
    if (catCtx) {
        new Chart(catCtx, {
            type: 'doughnut',
            data: {
                labels: cats.map(c => c.name),
                datasets: [{
                    data: cats.map(c => c.count),
                    backgroundColor: ['#22d3ee', '#6366f1', '#a855f7', '#10b981', '#f59e0b', '#f43f5e'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: { legend: { position: 'bottom', labels: { color: textColor, boxWidth: 10 } } }
            }
        });
    }
});
</script>
@endpush
