@extends('layouts.app')

@section('title', 'Tin tức & ưu đãi - YUNFLIMS')
@section('share_description', 'Tin tức, sự kiện, thông báo của rạp và các mã giảm giá đang dùng được tại YUNFLIMS.')

@section('content')
<div class="container py-5">
    <x-page-heading kicker="YUNFLIMS CÓ GÌ MỚI" title="Tin tức & ưu đãi" lead="Sự kiện, thông báo của rạp và các mã giảm giá đang dùng được." />

    <nav class="catalog-tabs mb-4" aria-label="Lọc theo loại tin">
        @foreach ($tabs as $key => $label)
            @php($isCurrent = (string) $type === (string) $key)
            <a href="{{ route('news.index', $key ? ['type' => $key] : []) }}" class="{{ $isCurrent ? 'active' : '' }}" @if ($isCurrent) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($posts !== null)
        <section aria-label="{{ $type ? $tabs[$type] : 'Tin mới' }}">
            @if ($posts->isEmpty())
                <div class="cinema-panel news-empty">
                    <i class="bi bi-newspaper" aria-hidden="true"></i>
                    <h2 class="h4">{{ $type ? 'Chưa có bài nào ở mục này' : 'Rạp chưa có tin mới' }}</h2>
                    <p class="text-secondary mb-0">{{ $type ? 'Bạn xem các mục khác nhé.' : 'Bạn quay lại sau nhé.' }}</p>
                    @if ($type)<a href="{{ route('news.index') }}" class="btn btn-outline-light mt-3">Xem tất cả tin</a>@endif
                </div>
            @else
                @include('partials.news-list', ['posts' => $posts, 'withLead' => $posts->onFirstPage()])
                @if ($posts->hasPages())
                    <div class="d-flex justify-content-center mt-4">{{ $posts->links() }}</div>
                @endif
            @endif
        </section>
    @endif

    @if ($promotions !== null)
        <section class="{{ $posts !== null ? 'news-offers' : '' }}" id="uu-dai" aria-labelledby="promotions-title">
            <h2 class="section-title mb-2" id="promotions-title">Mã giảm giá đang có</h2>
            @if ($promotions->isEmpty())
                <div class="cinema-panel news-empty mt-3">
                    <i class="bi bi-ticket-perforated" aria-hidden="true"></i>
                    <h3 class="h4">Hiện chưa có mã giảm giá</h3>
                    <p class="text-secondary mb-0">Rạp sẽ đăng mã mới tại đây. Thành viên có thể đổi điểm lấy mã ở mục <a href="{{ route('membership.index') }}">Thành viên &amp; điểm</a>.</p>
                </div>
            @else
                <p class="text-secondary mb-4">Nhập mã ở bước thanh toán khi đặt vé trên web, hoặc đọc mã cho nhân viên khi mua tại quầy.</p>
                @include('partials.promotion-tickets', ['promotions' => $promotions])
            @endif
        </section>
    @endif
</div>
@endsection
