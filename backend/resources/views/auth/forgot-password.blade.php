@extends('layouts.auth')
@section('title', 'Forgot Password - RentAnything')
@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-5" data-reveal>
            <div class="ra-glass-card p-4 p-lg-5">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <img src="{{ asset('images/brand-icon.png') }}" alt="RentAnything" width="44" height="44" class="rounded-3 shadow-sm">
                    <h1 class="h4 fw-bold text-white mb-0">Forgot Password</h1>
                </div>
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <div class="mb-4">
                        <label for="email" class="form-label small text-muted-ra">Email Address</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control" required>
                    </div>
                    <button type="submit" class="ra-btn-aurora w-100" data-magnetic>Send Password Reset Link</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
