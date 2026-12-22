<div class="text-muted-ra ra-mono px-2 mb-2" style="font-size:0.68rem;">CORE TELEMETRY</div>
<ul class="nav flex-column mb-3">
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.dashboard')) active @endif" href="{{ route('admin.dashboard') }}"><i class="bi bi-grid-1x2"></i>Dashboard</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.users*')) active @endif" href="{{ route('admin.users') }}"><i class="bi bi-people"></i>Users</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.roles*')) active @endif" href="{{ route('admin.roles') }}"><i class="bi bi-key"></i>Roles &amp; Permissions</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.owners*')) active @endif" href="{{ route('admin.owners') }}"><i class="bi bi-person-check"></i>Owners &amp; KYC</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.products*')) active @endif" href="{{ route('admin.products') }}"><i class="bi bi-box-seam"></i>Product Approvals</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.categories*')) active @endif" href="{{ route('admin.categories') }}"><i class="bi bi-tags"></i>Categories</a></li>
</ul>

<div class="text-muted-ra ra-mono px-2 mb-2" style="font-size:0.68rem;">OPERATIONS &amp; LEDGER</div>
<ul class="nav flex-column mb-3">
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.bookings*')) active @endif" href="{{ route('admin.bookings') }}"><i class="bi bi-calendar-check"></i>Bookings</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.disputes*')) active @endif" href="{{ route('admin.disputes') }}"><i class="bi bi-exclamation-triangle"></i>Disputes</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.payments*')) active @endif" href="{{ route('admin.payments') }}"><i class="bi bi-credit-card"></i>Payments</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.commissions*')) active @endif" href="{{ route('admin.commissions') }}"><i class="bi bi-percent"></i>Commissions</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.deposits*')) active @endif" href="{{ route('admin.deposits') }}"><i class="bi bi-shield-lock"></i>Security Deposits</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.refunds*')) active @endif" href="{{ route('admin.refunds') }}"><i class="bi bi-arrow-counterclockwise"></i>Refunds</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.late-charges*')) active @endif" href="{{ route('admin.late-charges') }}"><i class="bi bi-clock-history"></i>Late Charges</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.payouts*')) active @endif" href="{{ route('admin.payouts') }}"><i class="bi bi-cash-stack"></i>Payouts</a></li>
</ul>

<div class="text-muted-ra ra-mono px-2 mb-2" style="font-size:0.68rem;">SYSTEM</div>
<ul class="nav flex-column">
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.notifications*')) active @endif" href="{{ route('admin.notifications') }}"><i class="bi bi-bell"></i>Notifications</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.settings*')) active @endif" href="{{ route('admin.settings') }}"><i class="bi bi-gear"></i>Settings</a></li>
    <li class="nav-item"><a class="nav-link @if(request()->routeIs('admin.profile*')) active @endif" href="{{ route('admin.profile') }}"><i class="bi bi-person-gear"></i>Admin Profile</a></li>
</ul>
