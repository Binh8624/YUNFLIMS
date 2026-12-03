@extends('layouts.app')

@section('title', 'Chọn ghế - Quầy bán vé')

@section('content')
<div class="container py-4">
    <a class="btn btn-sm btn-outline-light mb-3" href="{{ route('staff.dashboard', ['date' => $showtime->starts_at->toDateString()]) }}">
        ← Quay lại danh sách suất
    </a>

    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">{{ $showtime->movie->title }}</h1>
            <p class="text-secondary mb-0">
                {{ $showtime->room->cinema->name }} · {{ $showtime->room->name }} ·
                {{ $showtime->starts_at->format('d/m/Y H:i') }} · {{ $showtime->format?->name ?? '2D' }}
            </p>
        </div>
        @if ($showtime->is_special)
            <span class="badge text-bg-warning">Suất đặc biệt</span>
        @endif
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('staff.pos.sales.store') }}" id="pos-sale-form">
        @csrf
        <input type="hidden" name="showtime_id" value="{{ $showtime->id }}">

        <div class="row g-4">
            <div class="col-12 col-lg-8">
                <section class="card bg-dark border-secondary">
                    <div class="card-body">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                            <h2 class="h5 fw-bold mb-0">Sơ đồ ghế</h2>
                            <span class="small text-secondary" id="seat-refresh-status">Đang cập nhật trạng thái ghế…</span>
                        </div>
                        <div class="screen-label text-center mx-auto mb-4 py-2">MÀN HÌNH</div>
                        <div class="d-flex flex-wrap gap-3 small mb-3" aria-label="Chú thích trạng thái ghế">
                            <span><span class="seat-legend available"></span> Trống</span>
                            <span><span class="seat-legend selected"></span> Đang chọn</span>
                            <span><span class="seat-legend occupied"></span> Đã đặt / đang giữ</span>
                            <span><span class="seat-legend blocked"></span> Khóa</span>
                        </div>
                        <div class="seat-grid">
                            @foreach ($seats as $seat)
                                @php
                                    $isOccupied = in_array($seat->id, $occupiedSeatIds, true);
                                    $isAvailable = $seat->is_active && ! $isOccupied;
                                @endphp
                                <label
                                    class="seat-card {{ $isAvailable ? 'available' : ($isOccupied ? 'occupied' : 'blocked') }}"
                                    data-seat-id="{{ $seat->id }}"
                                >
                                    <input
                                        type="checkbox"
                                        name="seats[]"
                                        value="{{ $seat->id }}"
                                        data-price="{{ $priceMap->get($seat->id) }}"
                                        @disabled(! $isAvailable)
                                        @checked(in_array($seat->id, old('seats', [])))
                                    >
                                    <span class="seat-code">{{ $seat->seat_code }}</span>
                                    <span class="seat-price">{{ number_format((float) $priceMap->get($seat->id), 0, ',', '.') }} đ</span>
                                    <span class="seat-state">{{ $isOccupied ? 'Đã đặt / đang giữ' : ($seat->is_active ? 'Trống' : 'Khóa') }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="card bg-dark border-secondary mt-4">
                    <div class="card-body">
                        <h2 class="h5 fw-bold mb-3">Combo bắp nước</h2>
                        @forelse ($products as $product)
                            <div class="row g-2 align-items-center border-bottom border-secondary py-2">
                                <div class="col">
                                    <div class="fw-semibold">{{ $product->name }}</div>
                                    <div class="small text-secondary">
                                        {{ number_format((float) $product->price, 0, ',', '.') }} đ · Còn {{ $product->stock_quantity }}
                                    </div>
                                </div>
                                <div class="col-auto">
                                    <label class="visually-hidden" for="item-{{ $product->id }}">Số lượng {{ $product->name }}</label>
                                    <input
                                        id="item-{{ $product->id }}"
                                        type="number"
                                        name="items[{{ $product->id }}]"
                                        class="form-control form-control-sm combo-quantity"
                                        min="0"
                                        max="{{ min(50, $product->stock_quantity) }}"
                                        value="{{ old('items.'.$product->id, 0) }}"
                                        data-price="{{ $product->price }}"
                                        data-stock="{{ $product->stock_quantity }}"
                                    >
                                </div>
                            </div>
                        @empty
                            <p class="text-secondary mb-0">Hiện không có combo khả dụng.</p>
                        @endforelse
                    </div>
                </section>
            </div>

            <aside class="col-12 col-lg-4">
                <div class="card bg-dark border-secondary position-sticky" style="top: 1rem;">
                    <div class="card-body">
                        <h2 class="h5 fw-bold mb-3">Thanh toán tiền mặt</h2>
                        <div class="d-flex justify-content-between mb-2">
                            <span>Vé</span><strong id="ticket-total">0 đ</strong>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span>Combo</span><strong id="combo-total">0 đ</strong>
                        </div>
                        <hr>
                        <div class="d-flex justify-content-between fs-5 mb-3">
                            <span>Tổng cộng</span><strong id="grand-total" class="text-danger">0 đ</strong>
                        </div>
                        <p class="small text-secondary">
                            Giá được máy chủ tính theo bảng giá Admin. Không thể tự sửa giá.
                            Đơn sẽ được xác nhận ngay khi bán tại quầy.
                        </p>
                        <button class="btn btn-red w-100" type="submit" id="submit-sale">
                            Xác nhận bán và in vé
                        </button>
                    </div>
                </div>
            </aside>
        </div>
    </form>
</div>

<style>
    .screen-label { max-width: 520px; background: #e50914; color: #fff; border-radius: 50% 50% 8px 8px; letter-spacing: .2em; }
    .seat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(88px, 1fr)); gap: .55rem; }
    .seat-card { min-height: 82px; display: flex; flex-direction: column; align-items: center; justify-content: center; border: 1px solid #474751; border-radius: .5rem; padding: .4rem; cursor: pointer; }
    .seat-card.available { background: #23232c; }
    .seat-card.available:hover { border-color: #e50914; }
    .seat-card.selected { background: #e50914; border-color: #e50914; }
    .seat-card.occupied { background: #4a2d31; color: #ddd; cursor: not-allowed; }
    .seat-card.blocked { background: #35353b; color: #9c9ca3; cursor: not-allowed; }
    .seat-card input { position: absolute; opacity: 0; pointer-events: none; }
    .seat-code { font-weight: 700; }
    .seat-price, .seat-state { font-size: .68rem; }
    .seat-legend { display: inline-block; width: .8rem; height: .8rem; border-radius: .2rem; vertical-align: -.1rem; margin-right: .25rem; }
    .seat-legend.available { background: #23232c; border: 1px solid #777; }
    .seat-legend.selected { background: #e50914; }
    .seat-legend.occupied { background: #7f3b44; }
    .seat-legend.blocked { background: #57575f; }
</style>

<script>
    (function () {
        const form = document.getElementById('pos-sale-form');
        const status = document.getElementById('seat-refresh-status');
        const statusUrl = @json(route('staff.pos.showtimes.seat-status', $showtime));
        const money = new Intl.NumberFormat('vi-VN');

        function updateTotals() {
            let ticketTotal = 0;
            document.querySelectorAll('.seat-card input:checked').forEach((input) => {
                ticketTotal += Number(input.dataset.price || 0);
                input.closest('.seat-card').classList.add('selected');
            });
            document.querySelectorAll('.seat-card input:not(:checked)').forEach((input) => {
                input.closest('.seat-card').classList.remove('selected');
            });
            let comboTotal = 0;
            document.querySelectorAll('.combo-quantity').forEach((input) => {
                const quantity = Math.min(Number(input.value || 0), Number(input.dataset.stock || 0));
                comboTotal += Number(input.dataset.price || 0) * quantity;
            });
            document.getElementById('ticket-total').textContent = money.format(ticketTotal) + ' đ';
            document.getElementById('combo-total').textContent = money.format(comboTotal) + ' đ';
            document.getElementById('grand-total').textContent = money.format(ticketTotal + comboTotal) + ' đ';
        }

        form.addEventListener('change', updateTotals);
        updateTotals();

        async function refreshSeats() {
            try {
                const response = await fetch(statusUrl, {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                });
                if (!response.ok) throw new Error('Không tải được trạng thái ghế.');
                const payload = await response.json();
                payload.seats.forEach((seat) => {
                    const card = document.querySelector('[data-seat-id="' + seat.id + '"]');
                    if (!card) return;
                    const input = card.querySelector('input');
                    const becameUnavailable = !seat.active || seat.occupied;
                    if (becameUnavailable && input.checked) {
                        input.checked = false;
                        status.textContent = 'Ghế vừa chọn đã được người khác giữ/bán; vui lòng chọn lại.';
                    }
                    input.disabled = becameUnavailable;
                    input.dataset.price = seat.price;
                    card.classList.toggle('occupied', seat.occupied);
                    card.classList.toggle('blocked', !seat.active && !seat.occupied);
                    card.classList.toggle('available', !becameUnavailable);
                    card.querySelector('.seat-state').textContent = seat.occupied
                        ? 'Đã đặt / đang giữ'
                        : (seat.active ? 'Trống' : 'Khóa');
                    card.querySelector('.seat-price').textContent = money.format(Number(seat.price)) + ' đ';
                });
                if (!status.textContent.includes('vừa chọn')) status.textContent = 'Sơ đồ ghế vừa được cập nhật.';
                updateTotals();
            } catch (error) {
                status.textContent = 'Không thể cập nhật ghế. Hãy tải lại trang trước khi xác nhận.';
            }
        }

        window.setInterval(refreshSeats, 10000);
        form.addEventListener('submit', (event) => {
            const selectedSeats = document.querySelectorAll('.seat-card input:checked').length;
            if (selectedSeats === 0) {
                event.preventDefault();
                status.textContent = 'Chọn ít nhất một ghế trước khi xác nhận.';
            } else {
                document.getElementById('submit-sale').disabled = true;
                document.getElementById('submit-sale').textContent = 'Đang tạo đơn…';
            }
        });
    }());
</script>
@endsection
