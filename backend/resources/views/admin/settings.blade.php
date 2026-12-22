@extends('layouts.dashboard', ['portal' => 'admin'])
@section('sidebar') @include('admin._sidebar') @endsection
@section('content')
<h1 class="h3 fw-bold mb-4">Platform Settings</h1>
<form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf @method('PUT')
    @foreach ($settings as $group => $items)
        <div class="ra-glass-card mb-4">
            <div class="p-3 px-4 border-bottom border-secondary border-opacity-25 fw-bold text-uppercase ra-mono small text-info">{{ $group }} Settings</div>
            <div class="p-4">
                <div class="row g-3">
                    @foreach ($items as $item)
                        <div class="col-md-6">
                            <label class="form-label small text-muted-ra text-capitalize">{{ str_replace('_', ' ', $item->key) }}</label>
                            @if ($item->type === 'secret')
                                <input type="password" name="settings[{{ $item->key }}]" class="form-control" placeholder="{{ $item->value ? '•••••••• (saved)' : 'Not configured' }}">
                            @elseif ($item->type === 'bool')
                                <select name="settings[{{ $item->key }}]" class="form-select">
                                    <option value="1" @selected($item->value === '1')>Enabled</option>
                                    <option value="0" @selected($item->value === '0')>Disabled</option>
                                </select>
                            @else
                                <input type="text" name="settings[{{ $item->key }}]" value="{{ $item->value }}" class="form-control">
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endforeach
    <button type="submit" class="ra-btn-aurora" data-magnetic>Save All Settings</button>
</form>
@endsection
