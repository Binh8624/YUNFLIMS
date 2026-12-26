@extends('layouts.manage')

@section('title', 'Mã giảm giá - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">KHUYẾN MÃI</span>
            <h1 class="h2 mt-2 mb-0">Mã giảm giá và voucher</h1>
        </div>
        <a href="{{ route('admin.promotions.create') }}" class="btn btn-red">Tạo mã giảm giá</a>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" class="row g-2 mb-4">
        <div class="col-md-5"><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Tìm mã hoặc tên" aria-label="Tìm mã giảm giá"></div>
        <div class="col-md-3">
            <select name="state" class="form-select" aria-label="Lọc trạng thái">
                <option value="">Tất cả mã chung</option>
                <option value="active" @selected(($filters['state'] ?? '') === 'active')>Đang áp dụng</option>
                <option value="inactive" @selected(($filters['state'] ?? '') === 'inactive')>Đã tắt</option>
                <option value="expired" @selected(($filters['state'] ?? '') === 'expired')>Đã hết hạn</option>
                <option value="personal" @selected(($filters['state'] ?? '') === 'personal')>Voucher cá nhân (đổi điểm)</option>
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-outline-light">Lọc</button></div>
    </form>

    <div class="table-responsive cinema-panel">
        <table class="table table-cards table-dark table-hover align-middle mb-0">
            <thead><tr><th>Mã</th><th>Ưu đãi</th><th>Điều kiện</th><th>Thời gian</th><th>Đã dùng</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
            @forelse ($promotions as $promotion)
                <tr>
                    <td><strong class="text-warning">{{ $promotion->code }}</strong><div class="small text-secondary">{{ $promotion->name }}</div></td>
                    <td>{{ $promotion->describeDiscount() }}<div class="small text-secondary">{{ \App\Models\Promotion::appliesToOptions()[$promotion->applies_to] ?? $promotion->applies_to }}</div></td>
                    <td class="small">
                        @if ((float) $promotion->min_order_amount > 0)<div>Đơn từ {{ number_format((float) $promotion->min_order_amount, 0, ',', '.') }} đ</div>@endif
                        @if ($promotion->movie)<div>Phim: {{ $promotion->movie->title }}</div>@endif
                        @if ($promotion->product)<div>Sản phẩm: {{ $promotion->product->name }}</div>@endif
                        @if ($promotion->min_member_tier)<div>Hạng {{ \App\Models\User::memberTierOptions()[$promotion->min_member_tier] ?? $promotion->min_member_tier }}+</div>@endif
                        @if ($promotion->owner)<div>Của: {{ $promotion->owner->name }}</div>@endif
                        <div class="text-secondary">{{ \App\Models\Promotion::channelOptions()[$promotion->channel] ?? $promotion->channel }}</div>
                    </td>
                    <td class="small">{{ $promotion->starts_at?->format('d/m/Y H:i') ?? 'Ngay' }} → {{ $promotion->ends_at?->format('d/m/Y H:i') ?? 'Không hạn' }}</td>
                    <td>{{ $promotion->usage_count }}{{ $promotion->usage_limit ? ' / '.$promotion->usage_limit : '' }}@if ($promotion->per_user_limit)<div class="small text-secondary">{{ $promotion->per_user_limit }}/khách</div>@endif</td>
                    <td>
                        @if (! $promotion->is_active)<span class="badge bg-secondary">Đã tắt</span>
                        @elseif ($promotion->ends_at && $promotion->ends_at->isPast())<span class="badge bg-dark border">Hết hạn</span>
                        @elseif ($promotion->usage_limit && $promotion->usage_count >= $promotion->usage_limit)<span class="badge bg-warning text-dark">Hết lượt</span>
                        @else<span class="badge bg-success">Đang áp dụng</span>@endif
                    </td>
                    <td class="text-end">@if (! $promotion->owner_user_id)<a href="{{ route('admin.promotions.edit', $promotion) }}" class="btn btn-sm btn-outline-light">Sửa</a>@endif</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-secondary py-4">Chưa có mã giảm giá.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-3">{{ $promotions->links() }}</div>
</div>
@endsection
