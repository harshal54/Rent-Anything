@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 fw-bold mb-0">Product Approvals &amp; Catalog</h1>
    <div class="d-flex flex-wrap gap-2">
        <input type="search" class="form-control form-control-sm" style="width:180px;" placeholder="Filter products..." data-table-filter="#adminProductsTable">
        <div class="btn-group btn-group-sm">
            <a href="{{ route('admin.products') }}" class="btn {{ !request('status') ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">All</a>
            <a href="{{ route('admin.products', ['status' => 'pending_approval']) }}" class="btn {{ request('status') === 'pending_approval' ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">Pending Approval</a>
            <a href="{{ route('admin.products', ['status' => 'active']) }}" class="btn {{ request('status') === 'active' ? 'btn-info text-dark fw-bold' : 'btn-outline-secondary' }}">Active</a>
        </div>
    </div>
</div>

<div class="ra-glass-card">
    <div class="table-responsive">
        <table id="adminProductsTable" class="table ra-table-saas table-hover mb-0 align-middle">
            <thead><tr><th>Product</th><th>Owner</th><th>Category</th><th>Daily Price</th><th>Status</th><th>Moderation</th></tr></thead>
            <tbody>
                @forelse ($products as $product)
                    <tr>
                        <td class="fw-semibold">{{ $product->title }}</td>
                        <td>{{ $product->owner?->name }}</td>
                        <td>{{ $product->category?->name }}</td>
                        <td class="ra-mono">₹{{ number_format((float) $product->price_per_day, 2) }}</td>
                        <td><span class="ra-status-chip is-info">{{ $product->status->value }}</span></td>
                        <td>
                            <div class="d-flex flex-wrap gap-1">
                                <form method="POST" action="{{ route('admin.products.review', $product) }}">
                                    @csrf <input type="hidden" name="decision" value="approve">
                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                </form>
                                <form method="POST" action="{{ route('admin.products.review', $product) }}" class="d-flex gap-1">
                                    @csrf <input type="hidden" name="decision" value="reject">
                                    <input type="text" name="rejection_reason" class="form-control form-control-sm" placeholder="Reason" required style="width:120px">
                                    <button type="submit" class="btn btn-sm btn-danger">Reject</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted-ra py-4">No products found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $products->links() }}</div>
@endsection
