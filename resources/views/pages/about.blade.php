@extends('layouts.app')

@section('title', 'Giới thiệu - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="mx-auto ys-page-xwide">
        <div class="text-center mb-5">
            <span class="hero-kicker">Về YUNFLIMS</span>
            <h1 class="fw-bold mt-2">Rạp chiếu phim YUNFLIMS</h1>
            <p class="text-secondary mx-auto mb-0 ys-page-medium">Chọn phim, chọn đúng ghế mình thích, thanh toán rồi đến rạp nhận vé.</p>
        </div>
        <div class="row g-3 mb-5">
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-film feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Xem phim gì</h2>
                    <p class="text-secondary mb-0">Mỗi phim có nội dung, đoạn giới thiệu, độ tuổi được xem và đánh giá của khán giả đã xem tại rạp.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-grid-3x3-gap feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Ngồi ở đâu</h2>
                    <p class="text-secondary mb-0">Sơ đồ ghế cho biết ghế nào còn trống. Ghế bạn chọn được giữ riêng trong lúc thanh toán.</p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="feature-box h-100">
                    <i class="bi bi-cup-straw feature-icon" aria-hidden="true"></i>
                    <h2 class="h5 mt-3">Ăn uống gì</h2>
                    <p class="text-secondary mb-0">Đặt bắp nước cùng vé, đến quầy nhận một lần, không phải xếp hàng hai nơi.</p>
                </div>
            </div>
        </div>
        <div class="cinema-panel p-4 p-md-5 mb-5">
            <h2 class="h4 mb-3">Đặt vé gồm 4 bước</h2>
            <ol class="mb-0 ps-3 ys-steps-list">
                <li>Chọn phim và bấm vào giờ chiếu phù hợp.</li>
                <li>Chọn ghế trên sơ đồ phòng.</li>
                <li>Thêm bắp nước nếu muốn, rồi thanh toán.</li>
                <li>Đưa mã vé cho nhân viên ở quầy để nhận vé giấy và vào phòng chiếu.</li>
            </ol>
        </div>
        <div class="text-center">
            <a href="{{ route('showtimes.index') }}" class="btn btn-red btn-lg">Xem lịch chiếu</a>
            <a href="{{ route('pages.contact') }}" class="btn btn-outline-light btn-lg ms-2">Địa chỉ rạp</a>
        </div>
    </div>
</div>
@endsection
