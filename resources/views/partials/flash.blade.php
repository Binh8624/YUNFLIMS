{{-- Thông báo một lần sau chuyển hướng. Chỉ render ở layout, view con không lặp lại. --}}
@foreach (['success' => 'alert-success', 'warning' => 'alert-warning', 'error' => 'alert-danger'] as $flashKey => $flashClass)
    @if (session($flashKey))
        <div class="{{ $wrapperClass ?? '' }} alert {{ $flashClass }}" role="{{ $flashKey === 'success' ? 'status' : 'alert' }}">{{ session($flashKey) }}</div>
    @endif
@endforeach
