@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="mb-4">
    <span class="ra-mono small text-info">ACCESS CONTROL MATRIX</span>
    <h1 class="h3 fw-bold mb-0">Roles &amp; Permissions</h1>
</div>
<div class="row g-4">
    @foreach ($roles as $role)
        <div class="col-lg-4">
            <div class="ra-glass-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h2 class="h5 fw-bold mb-0">{{ $role->display_name }}</h2>
                    <span class="ra-status-chip is-info ra-mono">{{ $role->users_count }} users</span>
                </div>
                <p class="small text-muted-ra mb-3">{{ $role->description }}</p>
                <form method="POST" action="{{ route('admin.roles.permissions', $role) }}">
                    @csrf @method('PUT')
                    <div class="d-grid gap-2 mb-3">
                        @foreach ($permissions as $perm)
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $perm->id }}" id="r{{ $role->id }}p{{ $perm->id }}"
                                    @checked($role->permissions->contains('id', $perm->id))>
                                <label class="form-check-label small" for="r{{ $role->id }}p{{ $perm->id }}">
                                    <span class="ra-mono">{{ $perm->name }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="ra-btn-glass btn-sm w-100">Save Role Permissions</button>
                </form>
            </div>
        </div>
    @endforeach
</div>
@endsection
