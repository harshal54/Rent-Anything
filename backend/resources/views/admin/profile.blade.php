@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Admin Account &amp; Security</h1>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="ra-glass-card p-4">
            <h2 class="h6 fw-bold text-info mb-3">Administrator Details</h2>
            <form method="POST" action="{{ route('admin.profile.update') }}">
                @csrf @method('PUT')
                <div class="mb-3"><label class="form-label small text-muted-ra">Full Name</label><input type="text" name="name" value="{{ old('name', $admin->name) }}" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small text-muted-ra">Email Address</label><input type="email" name="email" value="{{ old('email', $admin->email) }}" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small text-muted-ra">Mobile Number</label><input type="text" name="mobile" value="{{ old('mobile', $admin->mobile) }}" class="form-control" required></div>
                <button type="submit" class="ra-btn-aurora" data-magnetic>Update Profile</button>
            </form>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="ra-glass-card p-4">
            <h2 class="h6 fw-bold text-info mb-3">Change Admin Password</h2>
            <form method="POST" action="{{ route('admin.password.update') }}">
                @csrf
                <div class="mb-3"><label class="form-label small text-muted-ra">Current Password</label><input type="password" name="current_password" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small text-muted-ra">New Password</label><input type="password" name="password" class="form-control" required></div>
                <div class="mb-3"><label class="form-label small text-muted-ra">Confirm Password</label><input type="password" name="password_confirmation" class="form-control" required></div>
                <button type="submit" class="ra-btn-glass w-100">Update Password</button>
            </form>
        </div>
    </div>
</div>
@endsection
