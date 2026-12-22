@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h3 fw-bold mb-0">Admin Notifications</h1>
    <form method="POST" action="{{ route('admin.notifications.read') }}">
        @csrf
        <button type="submit" class="ra-btn-glass btn-sm">Mark All as Read</button>
    </form>
</div>
<div class="d-grid gap-3">
    @forelse ($notifications as $notification)
        <div class="ra-glass-card p-3 px-4 {{ $notification->read_at ? '' : 'border-info' }}">
            <div class="d-flex justify-content-between mb-1">
                <strong>{{ $notification->data['title'] ?? 'System Alert' }}</strong>
                <small class="text-muted-ra ra-mono">{{ $notification->created_at->diffForHumans() }}</small>
            </div>
            <p class="mb-0 small text-muted-ra">{{ $notification->data['message'] ?? '' }}</p>
        </div>
    @empty
        <div class="ra-glass-card p-5 text-center text-muted-ra">No admin notifications yet.</div>
    @endforelse
</div>
<div class="mt-3">{{ $notifications->links() }}</div>
@endsection
