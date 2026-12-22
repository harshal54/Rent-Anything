@php
    $platformName = \App\Models\Setting::getValue('platform_name', 'RentAnything');
    $portal = $portal ?? 'admin';
    $unreadCount = auth()->user()?->unreadNotifications()->count() ?? 0;
@endphp
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <title>@yield('title', ucfirst($portal) . ' Workspace - ' . $platformName)</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
    @stack('styles')
</head>
<body class="ra-dashboard-body">
<div class="ra-aurora-bg" aria-hidden="true"></div>
<div class="ra-shell">
    <aside id="raSidebar" class="ra-sidebar-saas">
        <div class="d-flex align-items-center justify-content-between px-2 mb-4">
            <a href="{{ route('admin.dashboard') }}" class="text-decoration-none d-flex align-items-center gap-2">
                <img src="{{ asset('images/brand-icon.png') }}" alt="{{ $platformName }}" width="40" height="40" class="rounded-3 shadow-sm flex-shrink-0">
                <div>
                    <div class="ra-display fw-bold small" style="color:var(--ra-text)">{{ $platformName }}</div>
                    <span class="ra-mono" style="font-size:0.68rem;color:var(--ra-cyan);">{{ strtoupper($portal) }} CONSOLE</span>
                </div>
            </a>
        </div>
        <div class="flex-grow-1 overflow-y-auto">
            @yield('sidebar')
        </div>
        <div class="pt-3 mt-3 border-top border-secondary border-opacity-25 px-2">
            <div class="small fw-semibold text-truncate">{{ auth()->user()->name }}</div>
            <div class="text-muted-ra text-truncate" style="font-size:0.75rem;">{{ auth()->user()->email }}</div>
        </div>
    </aside>

    <div class="ra-main-saas">
        <header class="ra-topbar-saas">
            <div class="d-flex align-items-center gap-2">
                <button type="button" id="raSidebarToggle" class="btn btn-sm btn-outline-secondary d-lg-none" aria-label="Toggle Menu">
                    <i class="bi bi-list"></i>
                </button>
                <span class="ra-status-chip is-info d-none sm:inline-flex d-md-inline-flex">
                    <span class="ra-pulse-dot"></span> Live Sync
                </span>
            </div>

            <div class="d-flex align-items-center gap-2">

                <button type="button" id="raThemeToggle" class="ra-btn-glass py-1 px-2" title="Toggle Dark/Light Theme" aria-label="Toggle Theme">
                    <i class="bi bi-circle-half"></i>
                </button>

                @if ($portal === 'admin')
                    <a href="{{ route('admin.notifications') }}" class="ra-btn-glass py-1 px-2 position-relative" title="Notifications">
                        <i class="bi bi-bell"></i>
                        @if ($unreadCount > 0)
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:0.65rem;">{{ $unreadCount }}</span>
                        @endif
                    </a>
                @endif

                <form method="POST" action="{{ route('logout') }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger rounded-3">Logout</button>
                </form>
            </div>
        </header>

        <main class="p-3 p-lg-4 flex-grow-1">
            @if (session('status') || session('success'))
                <div class="alert alert-success border-0 shadow-sm alert-dismissible fade show">
                    <i class="bi bi-check-circle-fill me-2"></i>{{ session('status') ?? session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if (session('warning'))
                <div class="alert alert-warning border-0 shadow-sm alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('warning') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger border-0 shadow-sm">
                    <ul class="mb-0 small">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
<script src="{{ asset('js/app.js') }}"></script>
<script src="{{ asset('js/motion.js') }}"></script>
@stack('scripts')
</body>
</html>
