@php
    $platformName = \App\Models\Setting::getValue('platform_name', 'RentAnything');
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <title>@yield('title', $platformName . ' - Next-Gen Multi-Vendor Rental Marketplace')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="d-flex flex-column min-vh-100 ra-aurora-wrap">
<div id="ra-preloader" class="ra-preloader" aria-hidden="true">
    <img src="{{ asset('images/brand-icon.png') }}" alt="{{ $platformName }}" width="64" height="64" class="rounded-4 shadow mb-1">
    <div class="ra-display fs-4 fw-bold ra-gradient-text">{{ $platformName }}</div>
    <div class="ra-preloader-bar"></div>
</div>
<div class="ra-aurora-bg" aria-hidden="true"></div>
<div class="ra-grid-overlay" aria-hidden="true"></div>

<nav class="navbar navbar-expand-lg navbar-dark sticky-top ra-navbar">
    <div class="container py-1">
        <a class="navbar-brand fw-bold d-flex align-items-center gap-2 ra-display" href="{{ route('home') }}">
            <img src="{{ asset('images/brand-icon.png') }}" alt="{{ $platformName }}" width="38" height="38" class="rounded-3 shadow-sm">
            <span>{{ $platformName }}</span>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><span class="nav-link ra-nav-link text-info fw-semibold">Admin Command Center</span></li>
            </ul>
            <div class="d-flex align-items-center gap-2">
                @auth
                    <a href="{{ route('admin.dashboard') }}" class="ra-btn-glass py-1 px-3 small" data-magnetic>
                        <i class="bi bi-grid-1x2-fill text-info"></i> Admin Dashboard
                    </a>
                    <form method="POST" action="{{ route('logout') }}" class="m-0">
                        @csrf
                        <button type="submit" class="btn btn-outline-light btn-sm rounded-3">Logout</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="ra-btn-aurora py-1 px-3 small" data-magnetic>Admin Login</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

<main class="flex-grow-1">
    @if (session('status') || session('success'))
        <div class="container mt-3">
            <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show">
                <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') ?? session('success') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    @endif
    @if (session('warning'))
        <div class="container mt-3">
            <div class="alert alert-warning border-0 shadow-sm alert-dismissible fade show">
                <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('warning') }}
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
    @endif
    @yield('content')
</main>

<footer class="mt-5 border-top border-secondary border-opacity-25 py-4" style="background: rgba(5, 7, 13, 0.9);">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center text-muted-ra small gap-2">
            <span>&copy; {{ date('Y') }} {{ $platformName }} Admin Portal. All rights reserved.</span>
            <span class="ra-mono">Laravel 13 • React Native • Razorpay Secured</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/three@0.169.0/build/three.min.js"></script>
<script src="{{ asset('js/app.js') }}"></script>
<script src="{{ asset('js/motion.js') }}"></script>
@stack('scripts')
</body>
</html>
