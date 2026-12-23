@extends('layouts.app')

@section('title', 'Tuyển dụng - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="mx-auto ys-page-xwide">
        <div class="text-center mb-5">
            <span class="hero-kicker">Tuyển dụng</span>
            <h1 class="fw-bold mt-2">Làm việc tại rạp YUNFLIMS</h1>
            <p class="text-secondary mx-auto mb-0 ys-page-medium">Những công việc hằng ngày giúp mỗi suất chiếu diễn ra trọn vẹn.</p>
        </div>
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="feature-box h-100">
                    <i class="bi bi-ticket-perforated feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Bán vé và bắp nước</h2>
                    <p class="text-secondary mb-0">Tư vấn phim, ghế ngồi, in vé và chuẩn bị đồ ăn cho khách tại quầy.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="feature-box h-100">
                    <i class="bi bi-qr-code-scan feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Soát vé</h2>
                    <p class="text-secondary mb-0">Kiểm tra vé ở cửa phòng chiếu và hướng dẫn khách tìm đúng ghế.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="feature-box h-100">
                    <i class="bi bi-megaphone feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Nội dung</h2>
                    <p class="text-secondary mb-0">Cập nhật thông tin phim, hình ảnh và các chương trình ưu đãi.</p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="feature-box h-100">
                    <i class="bi bi-building feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Quản lý rạp</h2>
                    <p class="text-secondary mb-0">Xếp lịch chiếu, phân ca và chăm lo hoạt động của cả rạp.</p>
                </div>
            </div>
        </div>
        <div class="cinema-panel p-4 text-center">
            <h2 class="h5">Cảm ơn bạn đã quan tâm đến YUNFLIMS</h2>
            <p class="text-secondary mb-3">Trang này chưa nhận hồ sơ. Khi rạp cần thêm người, thông tin tuyển dụng sẽ được đăng tại đây.</p>
            <a href="{{ route('pages.contact') }}" class="btn btn-outline-light">Địa chỉ các rạp</a>
        </div>
    </div>
</div>
@endsection
