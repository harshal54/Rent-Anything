@extends('layouts.auth')
@section('title', 'Admin Sign In - RentAnything')
@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5" data-reveal>
            <div class="ra-glass-card p-4 p-lg-5">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <img src="{{ asset('images/brand-icon.png') }}" alt="RentAnything" width="48" height="48" class="rounded-3 shadow-sm">
                    <div>
                        <span class="ra-mono small" style="color:var(--ra-cyan);">ADMIN COMMAND ACCESS</span>
                        <h1 class="h4 fw-bold text-white mt-1 mb-0">Admin Sign In</h1>
                    </div>
                </div>
                <p class="small text-muted-ra mb-4">Web access is reserved for platform administrators. Buyers and Owners use the mobile app.</p>
                @if ($errors->any())
                    <div class="alert alert-danger"><ul class="mb-0 small">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <form method="POST" action="{{ route('login') }}">
                    @csrf
                    <div class="mb-3">
                        <label for="email" class="form-label small text-muted-ra">Admin Email Address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required autofocus>
                    </div>
                    <div class="mb-3">
                        <label for="password" class="form-label small text-muted-ra">Password</label>
                        <input id="password" type="password" name="password" class="form-control" required>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div class="form-check">
                            <input id="remember" type="checkbox" name="remember" value="1" class="form-check-input">
                            <label for="remember" class="form-check-label small text-muted-ra">Remember Me</label>
                        </div>
                        <a href="{{ route('password.request') }}" class="small text-info text-decoration-none">Forgot password?</a>
                    </div>
                    <button type="submit" class="ra-btn-aurora w-100" data-magnetic>Access Admin Panel</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
