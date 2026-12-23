@extends('layouts.app')

@section('title', 'Tin tức & ưu đãi - YUNFLIMS')

@section('content')
<div class="container py-5">
    <x-page-heading kicker="YUNFLIMS có gì mới" title="Tin tức & ưu đãi" lead="Sự kiện, thông báo của rạp và các mã giảm giá đang dùng được." />

    <section aria-labelledby="news-title">
        <h2 class="section-title mb-4" id="news-title">Tin tức và sự kiện</h2>
        @if ($posts->isEmpty())
            <div class="cinema-panel p-4 text-secondary">Rạp chưa có tin mới. Bạn quay lại sau nhé.</div>
        @else
            <div class="news-grid">
                @foreach ($posts as $post)
                    @include('partials.news-card', ['post' => $post])
                @endforeach
            </div>
            <div class="d-flex justify-content-center mt-4">{{ $posts->links() }}</div>
        @endif
    </section>

    <section class="mt-5" id="uu-dai" aria-labelledby="promotions-title">
        <h2 class="section-title mb-2" id="promotions-title">Mã giảm giá đang có</h2>
        @if ($promotions->isEmpty())
            <div class="cinema-panel p-4 mt-3">
                <h3 class="h5">Hiện chưa có chương trình khuyến mãi</h3>
                <p class="text-secondary mb-0">Rạp sẽ đăng mã giảm giá mới tại đây. Thành viên có thể đổi điểm lấy mã ở mục <a href="{{ route('membership.index') }}">Thành viên &amp; điểm</a>.</p>
            </div>
        @else
            <p class="text-secondary">Nhập mã ở bước thanh toán khi đặt vé trên web, hoặc đọc mã cho nhân viên khi mua tại quầy.</p>
            <div class="row g-3 mt-1" data-promotions>
                @foreach ($promotions as $promotion)
                    <div class="col-md-6 col-lg-4">
                        <div class="promotion-card h-100 d-flex flex-column">
                            <div class="promotion-card-value">{{ $promotion->describeDiscount() }}</div>
                            <h3 class="h5 mt-1 mb-2">{{ $promotion->name }}</h3>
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
    </section>
</div>
@endsection
