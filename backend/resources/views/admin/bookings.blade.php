@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 fw-bold mb-0">All Bookings</h1>
    <input type="search" class="form-control form-control-sm" style="width:210px;" placeholder="Instant table filter..." data-table-filter="#adminBookingsTable">
</div>
<form method="GET" action="{{ route('admin.bookings') }}" class="ra-glass-card p-3 mb-4">
    <div class="row g-2">
        <div class="col-md-4">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                @foreach (\App\Enums\BookingStatus::cases() as $st)
                    <option value="{{ $st->value }}" @selected(request('status') === $st->value)>{{ str_replace('_', ' ', $st->value) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-md-3"><input type="date" name="date" value="{{ request('date') }}" class="form-control"></div>
        <div class="col-md-2 d-grid"><button type="submit" class="ra-btn-aurora">Filter</button></div>
    </div>
</form>

<div class="ra-glass-card">
    <div class="table-responsive">
        <table id="adminBookingsTable" class="table ra-table-saas table-hover mb-0 align-middle small">
            <thead><tr><th>Ref</th><th>Product</th><th>Buyer</th><th>Owner</th><th>Total</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
                @forelse ($bookings as $b)
                    <tr>
                        <td class="ra-mono fw-semibold">{{ $b->booking_reference }}</td>
                        <td>{{ $b->product?->title }}</td>
                        <td>{{ $b->buyer?->name }}</td>
                        <td>{{ $b->owner?->name }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $b->total_payable, 2) }}</td>
                        <td><span class="ra-status-chip is-info">{{ $b->status->value }}</span></td>
                        <td>
                            @if ($b->status->canTransitionTo(\App\Enums\BookingStatus::CANCELLED))
                                <form method="POST" action="{{ route('admin.bookings.cancel', $b) }}" class="d-flex gap-1">
                                    @csrf <input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason" required style="width:110px">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Cancel</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="text-center text-muted-ra py-4">No bookings found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $bookings->links() }}</div>
@endsection
