@extends('layouts.app')

@section('title', 'Khuyến mãi - YUNFLIMS')

@section('content')
<div class="container py-5">
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-secondary">Trang chủ</a></li>
            <li class="breadcrumb-item"><a href="{{ route('services.index') }}" class="text-decoration-none text-secondary">Dịch vụ</a></li>
            <li class="breadcrumb-item active text-light" aria-current="page">Khuyến mãi</li>
        </ol>
    </nav>

    <span class="hero-kicker">ƯU ĐÃI YUNFLIMS</span>
    <h1 class="display-6 fw-bold mt-2">Khuyến mãi &amp; voucher</h1>
    @if ($promotions->isEmpty())
        <div class="cinema-panel p-4 p-md-5 mt-4 text-center">
            <i class="bi bi-stars feature-icon" aria-hidden="true"></i>
            <h2 class="h4 mt-3">Hiện chưa có chương trình khuyến mãi</h2>
            <p class="text-secondary mb-3">Rạp sẽ cập nhật mã giảm giá mới tại đây. Thành viên có thể đổi điểm lấy voucher ở mục Thành viên &amp; điểm.</p>
            <a href="{{ route('showtimes.index') }}" class="btn btn-red">Xem lịch chiếu</a>
        </div>
    @else
        <p class="text-secondary mt-2">Nhập mã ở bước thanh toán (đặt vé online) hoặc đọc mã cho nhân viên khi mua tại quầy.</p>
        <div class="row g-3 mt-1" data-promotions>
            @foreach ($promotions as $promotion)
                <div class="col-md-6 col-lg-4">
                    <div class="cinema-panel p-4 h-100 d-flex flex-column">
                        <div class="text-warning fw-bold">{{ $promotion->describeDiscount() }}</div>
                        <h2 class="h5 mt-1 mb-2">{{ $promotion->name }}</h2>
                        @if ($promotion->description)<p class="text-secondary small mb-2">{{ $promotion->description }}</p>@endif
                        <ul class="small text-secondary ps-3 mb-3">
                            <li>{{ \App\Models\Promotion::appliesToOptions()[$promotion->applies_to] ?? 'Cả vé và đồ ăn' }}{{ $promotion->movie ? ', phim '.$promotion->movie->title : '' }}{{ $promotion->product ? ', món '.$promotion->product->name : '' }}</li>
                            <li>{{ \App\Models\Promotion::channelOptions()[$promotion->channel] ?? 'Website và quầy' }}</li>
                            @if ((float) $promotion->min_order_amount > 0)<li>Đơn từ {{ number_format((float) $promotion->min_order_amount, 0, ',', '.') }} đ</li>@endif
                            @if ($promotion->min_member_tier && isset($tiers[$promotion->min_member_tier]))<li>Dành cho thành viên hạng {{ $tiers[$promotion->min_member_tier] }} trở lên</li>@endif
                            @if ($promotion->ends_at)<li>Hết hạn {{ $promotion->ends_at->format('H:i d/m/Y') }}</li>@endif
                            @if ($promotion->remainingUses() !== null)<li>Còn {{ $promotion->remainingUses() }} lượt</li>@endif
                        </ul>
                        <div class="mt-auto d-flex align-items-center gap-2">
                            <span class="small text-secondary">Mã:</span>
                            <code class="fs-5 text-light">{{ $promotion->code }}</code>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
@endsection
