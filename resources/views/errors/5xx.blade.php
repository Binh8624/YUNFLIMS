@extends('layouts.app')

@section('title', 'Có lỗi xảy ra - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="card bg-dark border-secondary mx-auto text-center" style="max-width: 640px;">
        <div class="card-body p-5">
            <div class="display-1 fw-bold text-warning mb-3">{{ $exception->getStatusCode() }}</div>
            <h2 class="mb-3">Hệ thống đang gặp sự cố</h2>
            <p class="text-secondary mb-4">Xin lỗi, đã có lỗi xảy ra phía hệ thống. Vui lòng thử lại sau ít phút.</p>
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="btn btn-outline-light me-2">Quay lại trang trước</a>
            <a href="{{ route('home') }}" class="btn btn-red">Về trang chủ</a>
        </div>
    </div>
</div>
@endsection
