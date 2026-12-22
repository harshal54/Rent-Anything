@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 fw-bold mb-0">Owners &amp; KYC Verification</h1>
    <div class="btn-group btn-group-sm">
        <a href="{{ route('admin.owners') }}" class="btn {{ !request('kyc_status') ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">All</a>
        <a href="{{ route('admin.owners', ['kyc_status' => 'pending']) }}" class="btn {{ request('kyc_status') === 'pending' ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">Pending KYC</a>
        <a href="{{ route('admin.owners', ['kyc_status' => 'approved']) }}" class="btn {{ request('kyc_status') === 'approved' ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">Approved</a>
    </div>
</div>

<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0 align-middle">
            <thead><tr><th>Owner</th><th>Business</th><th>KYC Status</th><th>Fee Paid</th><th>Products</th><th>Documents &amp; Moderation</th></tr></thead>
            <tbody>
                @forelse ($owners as $owner)
                    @php $latestKyc = $owner->ownerVerifications->first(); @endphp
                    <tr>
                        <td><div class="fw-semibold">{{ $owner->name }}</div><small class="text-muted-ra">{{ $owner->email }}</small></td>
                        <td>{{ $owner->ownerProfile?->business_name ?? '-' }}</td>
                        <td><span class="ra-status-chip is-info">{{ $owner->ownerProfile?->kyc_status?->value ?? 'unsubmitted' }}</span></td>
                        <td>{{ $owner->ownerProfile?->onboarding_fee_paid ? 'Yes' : 'No' }}</td>
                        <td class="ra-mono">{{ $owner->products_count }}</td>
                        <td>
                            @if ($latestKyc)
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <a href="{{ route('admin.verifications.document', [$latestKyc, 'front']) }}" target="_blank" class="ra-btn-glass py-1 px-2 small">Front ID</a>
                                    @if ($latestKyc->back_file_path)
                                        <a href="{{ route('admin.verifications.document', [$latestKyc, 'back']) }}" target="_blank" class="ra-btn-glass py-1 px-2 small">Back ID</a>
                                    @endif
                                    @if ($latestKyc->status === 'pending')
                                        <form method="POST" action="{{ route('admin.verifications.review', $latestKyc) }}" class="d-inline">
                                            @csrf <input type="hidden" name="decision" value="approve">
                                            <button type="submit" class="btn btn-sm btn-success">Approve KYC</button>
                                        </form>
                                        <form method="POST" action="{{ route('admin.verifications.review', $latestKyc) }}" class="d-inline d-flex gap-1">
                                            @csrf <input type="hidden" name="decision" value="reject">
                                            <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" required style="width:120px">
                                            <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                        </form>
                                    @endif
                                </div>
                            @else
                                <span class="text-muted-ra small">No KYC submitted</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted-ra py-4">No owners found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $owners->links() }}</div>
@endsection
