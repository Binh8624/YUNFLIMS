@extends('layouts.app')

@section('title', '419 - Phiên làm việc đã hết hạn')

@section('content')
<div class="container py-5">
    <div class="card bg-dark border-secondary mx-auto text-center" style="max-width: 640px;">
        <div class="card-body p-5">
            <div class="display-1 fw-bold text-warning mb-3">419</div>
            <h2 class="mb-3">Phiên làm việc đã hết hạn</h2>
            <p class="text-secondary mb-4">Trang đã mở quá lâu nên mã bảo mật hết hạn. Vui lòng tải lại trang và thao tác lại.</p>
            <a href="{{ route('home') }}" class="btn btn-red">Quay lại trang chủ</a>
        </div>
    </div>
</div>
@endsection
