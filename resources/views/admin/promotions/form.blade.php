@extends('layouts.manage')

@section('title', ($promotion->exists ? 'Sửa' : 'Tạo').' mã giảm giá - YUNFLIMS')

@section('content')
<div class="container py-5" style="max-width: 860px;">
    <div class="mb-4">
        <span class="hero-kicker">KHUYẾN MÃI</span>
        <h1 class="h2 mt-2">{{ $promotion->exists ? 'Sửa mã '.$promotion->code : 'Tạo mã giảm giá' }}</h1>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    @if ($promotion->exists && $promotion->usage_count > 0)
        <div class="alert alert-secondary">Mã đã được dùng {{ $promotion->usage_count }} lần nên không thể đổi mã và kiểu giảm giá.</div>
    @endif

    <form method="POST" action="{{ $promotion->exists ? route('admin.promotions.update', $promotion) : route('admin.promotions.store') }}" class="cinema-panel p-4">
        @csrf
        @if ($promotion->exists) @method('PUT') @endif
        @php($locked = $promotion->exists && $promotion->usage_count > 0)

        <div class="row g-3">
            <div class="col-md-6">
                <label for="promo-name" class="form-label">Tên chương trình *</label>
                <input id="promo-name" name="name" class="form-control" maxlength="150" value="{{ old('name', $promotion->name) }}" required>
            </div>
            <div class="col-md-6">
                <label for="promo-code" class="form-label">Mã *</label>
                <input id="promo-code" name="code" class="form-control text-uppercase" maxlength="30" value="{{ old('code', $promotion->code) }}" required @readonly($locked)>
                <div class="form-text">Chữ in hoa, số, dấu gạch ngang. VD: YUNFLIMS10</div>
            </div>
            <div class="col-md-4">
                <label for="promo-type" class="form-label">Kiểu giảm *</label>
                <select id="promo-type" name="discount_type" class="form-select" @disabled($locked)>
                    @foreach (\App\Models\Promotion::typeOptions() as $value => $label)
                        <option value="{{ $value }}" @selected(old('discount_type', $promotion->discount_type) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($locked)<input type="hidden" name="discount_type" value="{{ $promotion->discount_type }}">@endif
            </div>
            <div class="col-md-4">
                <label for="promo-value" class="form-label">Mức giảm (% hoặc đ) *</label>
                <input id="promo-value" type="number" name="discount_value" class="form-control" min="1" step="1" value="{{ old('discount_value', $promotion->discount_value !== null ? (float) $promotion->discount_value : null) }}" required>
            </div>
            <div class="col-md-4">
                <label for="promo-max" class="form-label">Giảm tối đa (đ)</label>
                <input id="promo-max" type="number" name="max_discount_amount" class="form-control" min="0" step="1000" value="{{ old('max_discount_amount', $promotion->max_discount_amount !== null ? (float) $promotion->max_discount_amount : null) }}">
            </div>
            <div class="col-md-4">
                <label for="promo-min" class="form-label">Đơn tối thiểu (đ)</label>
                <input id="promo-min" type="number" name="min_order_amount" class="form-control" min="0" step="1000" value="{{ old('min_order_amount', (float) $promotion->min_order_amount) }}">
            </div>
            <div class="col-md-4">
                <label for="promo-limit" class="form-label">Tổng lượt dùng</label>
                <input id="promo-limit" type="number" name="usage_limit" class="form-control" min="1" value="{{ old('usage_limit', $promotion->usage_limit) }}" placeholder="Không giới hạn">
            </div>
            <div class="col-md-4">
                <label for="promo-user-limit" class="form-label">Lượt mỗi khách</label>
                <input id="promo-user-limit" type="number" name="per_user_limit" class="form-control" min="1" value="{{ old('per_user_limit', $promotion->per_user_limit) }}" placeholder="Không giới hạn">
                <div class="form-text">Có giới hạn này thì khách phải đăng nhập.</div>
            </div>
            <div class="col-md-6">
                <label for="promo-start" class="form-label">Bắt đầu</label>
                <input id="promo-start" type="datetime-local" name="starts_at" class="form-control" value="{{ old('starts_at', $promotion->starts_at?->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-6">
                <label for="promo-end" class="form-label">Kết thúc</label>
                <input id="promo-end" type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at', $promotion->ends_at?->format('Y-m-d\TH:i')) }}">
            </div>
            <div class="col-md-4">
                <label for="promo-applies" class="form-label">Áp dụng cho *</label>
                <select id="promo-applies" name="applies_to" class="form-select">
                    @foreach (\App\Models\Promotion::appliesToOptions() as $value => $label)
                        <option value="{{ $value }}" @selected(old('applies_to', $promotion->applies_to) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="promo-channel" class="form-label">Kênh *</label>
                <select id="promo-channel" name="channel" class="form-select">
                    @foreach (\App\Models\Promotion::channelOptions() as $value => $label)
                        <option value="{{ $value }}" @selected(old('channel', $promotion->channel) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label for="promo-tier" class="form-label">Hạng thành viên tối thiểu</label>
                <select id="promo-tier" name="min_member_tier" class="form-select">
                    <option value="">Mọi khách</option>
                    @foreach (\App\Models\User::memberTierOptions() as $value => $label)
                        @continue($value === 'new')
                        <option value="{{ $value }}" @selected(old('min_member_tier', $promotion->min_member_tier) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="promo-movie" class="form-label">Chỉ cho phim</label>
                <select id="promo-movie" name="movie_id" class="form-select">
                    <option value="">Mọi phim</option>
                    @foreach ($movies as $movie)
                        <option value="{{ $movie->id }}" @selected((string) old('movie_id', $promotion->movie_id) === (string) $movie->id)>{{ $movie->title }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-6">
                <label for="promo-product" class="form-label">Chỉ cho sản phẩm (combo)</label>
                <select id="promo-product" name="concession_product_id" class="form-select">
                    <option value="">Mọi sản phẩm</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((string) old('concession_product_id', $promotion->concession_product_id) === (string) $product->id)>{{ $product->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12">
                <label for="promo-desc" class="form-label">Mô tả</label>
                <textarea id="promo-desc" name="description" rows="2" maxlength="1000" class="form-control">{{ old('description', $promotion->description) }}</textarea>
            </div>
        </div>

        <input type="hidden" name="is_active" value="0">
        <div class="form-check my-3">
            <input id="promo-active" type="checkbox" name="is_active" value="1" class="form-check-input" @checked(old('is_active', $promotion->is_active))>
            <label for="promo-active" class="form-check-label">Đang áp dụng</label>
        </div>

        <div class="d-flex gap-2">
            <button class="btn btn-red" type="submit">Lưu mã giảm giá</button>
            <a href="{{ route('admin.promotions.index') }}" class="btn btn-outline-light">Quay lại</a>
        </div>
    </form>
</div>
@endsection
