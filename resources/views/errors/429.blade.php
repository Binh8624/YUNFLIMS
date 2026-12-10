@extends('layouts.app')

@section('title', '429 - Thao tác quá nhanh')

@section('content')
<div class="container py-5">
    <div class="card bg-dark border-secondary mx-auto text-center" style="max-width: 640px;">
        <div class="card-body p-5">
            <div class="display-1 fw-bold text-warning mb-3">429</div>
            <h2 class="mb-3">Thao tác quá nhanh</h2>
            <p class="text-secondary mb-4">Bạn đã gửi quá nhiều yêu cầu trong thời gian ngắn. Vui lòng đợi khoảng một phút rồi thử lại.</p>
            <a href="{{ route('home') }}" class="btn btn-red">Quay lại trang chủ</a>
        </div>
    </div>
</div>
@endsection
