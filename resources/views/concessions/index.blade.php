@extends('layouts.app')

@section('title', 'Đồ ăn và combo - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
        <div>
            <span class="hero-kicker">BẮP NƯỚC YUNFLIMS</span>
            <h1 class="display-6 fw-bold mt-2 mb-1">Đồ ăn, thức uống và combo</h1>
            <p class="text-secondary mb-0">Đặt riêng để thanh toán, nhận hàng tại quầy hoặc thêm vào đơn vé đang chờ thanh toán.</p>
        </div>
        <a href="{{ route('showtimes.index') }}" class="btn btn-outline-light">Chọn suất chiếu</a>
    </div>

    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    <form method="GET" class="d-flex flex-wrap gap-2 mb-4">
        <select name="category" class="form-select" style="max-width:240px" aria-label="Lọc loại sản phẩm">
            <option value="">Tất cả sản phẩm</option>
            <option value="food" @selected(($filters['category'] ?? '') === 'food')>Đồ ăn</option>
            <option value="drink" @selected(($filters['category'] ?? '') === 'drink')>Thức uống</option>
            <option value="combo" @selected(($filters['category'] ?? '') === 'combo')>Combo</option>
        </select>
        <button class="btn btn-outline-light" type="submit">Lọc</button>
        @auth
            <a href="{{ route('bookings.history', ['status' => 'pending']) }}" class="btn btn-outline-secondary ms-auto">Đơn vé đang chờ</a>
        @endauth
    </form>

    @if ($products->isEmpty())
        <div class="cinema-panel p-5 text-center text-secondary">
            <i class="bi bi-cup-straw fs-1 d-block mb-3" aria-hidden="true"></i>
            Hiện chưa có sản phẩm đang kinh doanh.
        </div>
    @else
        <form method="POST" action="{{ route('concession-orders.store') }}" id="concession-order-form">
            @csrf
            <div class="cinema-panel p-3 mb-3">
                <label for="pickup-cinema" class="form-label">Rạp nhận hàng</label>
                <select id="pickup-cinema" name="cinema_id" class="form-select" style="max-width:480px" required>
                    <option value="">Chọn rạp nhận đồ ăn</option>
                    @foreach ($cinemas as $cinema)
                        <option value="{{ $cinema->id }}" @selected(old('cinema_id') == $cinema->id)>{{ $cinema->name }} · {{ $cinema->city }}</option>
                    @endforeach
                </select>
                @if ($cinemas->isEmpty())
                    <div class="small text-warning mt-2">Hiện chưa có rạp hoạt động để nhận đơn đồ ăn.</div>
                @endif
            </div>
            <div class="row g-3">
                @foreach ($products as $product)
                    <div class="col-sm-6 col-lg-4 col-xl-3">
                        <article class="cinema-panel h-100 overflow-hidden">
                            @if ($product->image_path)
                                <img src="{{ Storage::disk('public')->url($product->image_path) }}" alt="{{ $product->name }}" class="w-100" style="height:190px;object-fit:cover">
                            @else
                                <div class="d-flex align-items-center justify-content-center bg-dark text-secondary" style="height:190px"><i class="bi bi-cup-straw fs-1" aria-hidden="true"></i></div>
                            @endif
                            <div class="p-3">
                                <span class="badge bg-secondary">{{ ['food' => 'Đồ ăn', 'drink' => 'Thức uống', 'combo' => 'Combo'][$product->category] }}</span>
                                <h2 class="h5 mt-2 mb-1">{{ $product->name }}</h2>
                                <p class="small text-secondary" style="min-height:42px">{{ $product->description }}</p>
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <strong class="text-warning">{{ number_format((float) $product->price, 0, ',', '.') }} đ</strong>
                                    <label class="d-flex align-items-center gap-2">
                                        <span class="small">SL</span>
                                        <input type="number" name="items[{{ $product->id }}]" value="{{ old('items.'.$product->id, 0) }}" min="0" max="20" class="form-control form-control-sm concession-quantity" style="width:76px" data-price="{{ $product->price }}" aria-label="Số lượng {{ $product->name }}">
                                    </label>
                                </div>
                            </div>
                        </article>
                    </div>
                @endforeach
            </div>

            <div class="booking-total-bar mt-4">
                <div>
                    <p>Tổng tiền đồ ăn</p>
                    <strong id="concession-total">0 đ</strong>
                    <span class="small text-secondary ms-2">Thanh toán và nhận tại quầy</span>
                </div>
                @auth
                    <button type="submit" class="btn btn-danger px-4" id="concession-submit" disabled @disabled($cinemas->isEmpty())>Tạo đơn riêng</button>
                @else
                    <a href="{{ route('login') }}" class="btn btn-danger px-4">Đăng nhập để đặt hàng</a>
                @endauth
            </div>
        </form>
        <div class="mt-3">{{ $products->links() }}</div>
    @endif
</div>

<script>
    (() => {
        const form = document.getElementById('concession-order-form');
        if (!form) return;
        const quantities = form.querySelectorAll('.concession-quantity');
        const total = document.getElementById('concession-total');
        const submit = document.getElementById('concession-submit');

        function updateTotal() {
            let amount = 0;
            let count = 0;
            quantities.forEach((input) => {
                const quantity = Math.min(20, Math.max(0, Number(input.value) || 0));
                amount += Math.round(Number(input.dataset.price) * 100) * quantity;
                count += quantity;
            });
            total.textContent = (amount / 100).toLocaleString('vi-VN') + ' đ';
            if (submit) submit.disabled = count === 0;
        }

        quantities.forEach((input) => input.addEventListener('input', updateTotal));
        updateTotal();
    })();
</script>
@endsection
