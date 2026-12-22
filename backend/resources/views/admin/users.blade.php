@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <h1 class="h3 fw-bold mb-0">User Management</h1>
    <input type="search" class="form-control form-control-sm" style="width:220px;" placeholder="Instant table filter..." data-table-filter="#adminUsersTable">
</div>
<form method="GET" action="{{ route('admin.users') }}" class="ra-glass-card p-3 mb-4">
    <div class="row g-2">
        <div class="col-md-5"><input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Search name, email, mobile..."></div>
        <div class="col-md-3">
            <select name="role" class="form-select">
                <option value="">All Roles</option>
                <option value="buyer" @selected(request('role') === 'buyer')>Buyer</option>
                <option value="owner" @selected(request('role') === 'owner')>Owner</option>
                <option value="admin" @selected(request('role') === 'admin')>Admin</option>
            </select>
        </div>
        <div class="col-md-2">
            <select name="status" class="form-select">
                <option value="">All Statuses</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="blocked" @selected(request('status') === 'blocked')>Blocked</option>
                <option value="suspended" @selected(request('status') === 'suspended')>Suspended</option>
            </select>
        </div>
        <div class="col-md-2 d-grid"><button type="submit" class="ra-btn-aurora">Filter</button></div>
    </div>
</form>

<div class="ra-glass-card">
    <div class="table-responsive">
        <table id="adminUsersTable" class="table ra-table-saas table-hover mb-0 align-middle">
            <thead><tr><th>Name</th><th>Email</th><th>Mobile</th><th>Roles</th><th>Status</th><th>Joined</th><th>Action</th></tr></thead>
            <tbody>
                @foreach ($users as $u)
                    <tr>
                        <td class="fw-semibold">{{ $u->name }}</td>
                        <td>{{ $u->email }}</td>
                        <td class="ra-mono">{{ $u->mobile }}</td>
                        <td>{{ $u->roles->pluck('name')->join(', ') }}</td>
                        <td><span class="ra-status-chip {{ $u->status->value === 'active' ? 'is-success' : 'is-danger' }}">{{ $u->status->value }}</span></td>
                        <td class="text-muted-ra small">{{ $u->created_at->format('d M Y') }}</td>
                        <td>
                            @if ($u->id !== auth()->id())
                                <form method="POST" action="{{ route('admin.users.status', $u) }}" class="d-flex gap-1">
                                    @csrf @method('PATCH')
                                    <select name="status" class="form-select form-select-sm" style="width:auto">
                                        <option value="active" @selected($u->status->value === 'active')>Active</option>
                                        <option value="blocked" @selected($u->status->value === 'blocked')>Blocked</option>
                                        <option value="suspended" @selected($u->status->value === 'suspended')>Suspended</option>
                                    </select>
                                    <button type="submit" class="ra-btn-glass py-1 px-2 small">Save</button>
                                </form>
                            @else
                                <span class="text-muted-ra small">Current Admin</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
<div class="mt-3">{{ $users->links() }}</div>
@endsection
