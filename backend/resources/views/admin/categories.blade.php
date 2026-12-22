@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Categories &amp; Subcategories</h1>
<div class="row g-4 mb-4">
    <div class="col-md-6">
        <div class="ra-glass-card p-4">
            <h2 class="h6 fw-bold text-info mb-3">Add Category</h2>
            <form method="POST" action="{{ route('admin.categories.store') }}">
                @csrf
                <div class="input-group">
                    <input type="text" name="name" class="form-control" placeholder="Category name" required>
                    <input type="number" name="sort_order" class="form-control" placeholder="Order" style="max-width:90px" value="10">
                    <button type="submit" class="ra-btn-aurora">Add</button>
                </div>
            </form>
        </div>
    </div>
    <div class="col-md-6">
        <div class="ra-glass-card p-4">
            <h2 class="h6 fw-bold text-info mb-3">Add Subcategory</h2>
            <form method="POST" action="{{ route('admin.subcategories.store') }}">
                @csrf
                <div class="input-group">
                    <select name="category_id" class="form-select" required>
                        @foreach ($categories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="name" class="form-control" placeholder="Subcategory name" required>
                    <button type="submit" class="ra-btn-glass">Add</button>
                </div>
            </form>
        </div>
    </div>
</div>
<div class="ra-glass-card">
    <div class="table-responsive">
        <table class="table ra-table-saas table-hover mb-0">
            <thead><tr><th>Category</th><th>Subcategories</th><th>Status</th></tr></thead>
            <tbody>
                @foreach ($categories as $cat)
                    <tr>
                        <td class="fw-semibold">{{ $cat->name }}</td>
                        <td class="text-muted-ra">{{ $cat->subcategories->pluck('name')->join(', ') ?: 'None' }}</td>
                        <td><span class="ra-status-chip is-success">{{ $cat->is_active ? 'Active' : 'Inactive' }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
