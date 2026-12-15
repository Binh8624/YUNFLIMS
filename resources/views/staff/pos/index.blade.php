@extends('layouts.staff')

@section('title', 'Bán vé tại quầy - YUNFLIMS')

@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">Bán vé tại quầy</span>
            <h1 class="h2 mt-2 mb-0">Bán vé tại quầy</h1>
        </div>
        <a href="{{ route('staff.dashboard') }}" class="btn btn-outline-light">Khu vực nhân viên</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger" role="alert">
            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
        </div>
    @endif

    @if ($cinemas->isEmpty())
        <div class="cinema-panel p-4 text-secondary">Tài khoản chưa được phân công rạp đang hoạt động.</div>
    @else
        <form method="GET" action="{{ route('staff.pos.index') }}" class="cinema-panel p-3 mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label" for="pos-cinema">Rạp</label>
                    <select class="form-select" name="cinema_id" id="pos-cinema" required onchange="this.form.requestSubmit()">
                        @if ($cinemas->count() > 1)<option value="">Chọn rạp</option>@endif
                        @foreach ($cinemas as $cinema)
                            <option value="{{ $cinema->id }}" @selected($cinemaId === $cinema->id)>{{ $cinema->name }} · {{ $cinema->city }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="pos-date">Ngày chiếu</label>
                    <input type="date" class="form-control" name="date" id="pos-date" value="{{ $date }}" min="{{ now()->toDateString() }}" required onchange="this.form.requestSubmit()">
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="pos-showtime">Suất chiếu đang mở bán</label>
                    <select class="form-select" name="showtime_id" id="pos-showtime" onchange="if (this.value) this.form.requestSubmit()">
                        <option value="">Chọn suất chiếu để tải sơ đồ ghế</option>
                        @foreach ($showtimes as $showtime)
                            <option value="{{ $showtime->id }}" @selected($selectedShowtime?->id === $showtime->id)>
                                {{ $showtime->starts_at->format('H:i') }} · {{ $showtime->movie->title }} · {{ $showtime->room->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 text-end">
                    <button class="btn btn-danger" type="submit">Tải suất chiếu</button>
                </div>
            </div>
        </form>

        @if ($showtimes->isEmpty())
            <div class="cinema-panel p-4 text-secondary mb-4">Không có suất chiếu đang mở bán trong ngày đã chọn.</div>
        @endif

        @if ($selectedShowtime && $seatData)
            <form method="POST" action="{{ route('staff.pos.store') }}" id="pos-sale-form">
                @csrf
                <input type="hidden" name="cinema_id" value="{{ $selectedShowtime->room->cinema_id }}">
                <input type="hidden" name="showtime_id" value="{{ $selectedShowtime->id }}">
                <input type="hidden" name="pos_request_key" value="{{ $idempotencyKey }}">

                <div class="row g-4">
                    <div class="col-xl-8">
                        <section class="cinema-panel p-3 p-lg-4 mb-4">
                            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                                <div>
                                    <h2 class="h5 mb-1">{{ $selectedShowtime->movie->title }}</h2>
                                    <p class="small text-secondary mb-0">
                                        {{ $selectedShowtime->room->cinema->name }} · {{ $selectedShowtime->room->name }}
                                        · {{ $selectedShowtime->starts_at->format('d/m/Y H:i') }}
                                    </p>
                                </div>
                                <span class="small text-secondary" id="pos-seat-refresh" role="status" aria-live="polite">Sơ đồ ghế tự cập nhật</span>
                            </div>
                            <div class="text-center text-secondary small mb-3">MÀN HÌNH</div>
                            <div class="row g-2 justify-content-center" id="pos-seat-map">
                                @foreach ($seatData['seats'] as $seat)
                                    @php
                                        $statusLabel = ['available' => 'Còn trống', 'booked' => 'Đã đặt', 'held' => 'Đang được giữ bởi khách hoặc nhân viên khác', 'inactive' => 'Không khả dụng'][$seat['status']];
                                        $statusClass = ['available' => 'btn-outline-success', 'booked' => 'btn-secondary', 'held' => 'btn-warning', 'inactive' => 'btn-dark'][$seat['status']];
                                    @endphp
                                    <div class="col-auto">
                                        <label class="btn {{ $statusClass }} pos-seat-label {{ $seat['status'] !== 'available' ? 'disabled' : '' }}"
                                               data-seat-id="{{ $seat['id'] }}"
                                               data-status="{{ $seat['status'] }}"
                                               title="{{ $statusLabel }} · {{ \App\Support\Labels::seatType($seat['type']) }}">
                                            <input type="checkbox"
                                                   name="seat_ids[]"
                                                   value="{{ $seat['id'] }}"
                                                   class="visually-hidden pos-seat"
                                                   data-price="{{ $seat['price'] ?? 0 }}"
                                                   data-seat-type="{{ $seat['type'] }}"
                                                   data-choices='@json($seat['choices'] ?? new \stdClass)'
                                                   @disabled($seat['status'] !== 'available')
                                                   @checked(in_array((string) $seat['id'], old('seat_ids', []), true))>
                                            {{ $seat['code'] }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <div class="d-flex flex-wrap gap-3 justify-content-center small text-secondary mt-3">
                                <span><i class="bi bi-square-fill text-success me-1"></i>Còn trống</span>
                                <span><i class="bi bi-square-fill text-secondary me-1"></i>Đã đặt</span>
                                <span><i class="bi bi-square-fill text-warning me-1"></i>Đang giữ</span>
                                <span><i class="bi bi-square-fill text-dark me-1"></i>Ngừng sử dụng</span>
                            </div>
                        </section>

                        <section class="cinema-panel p-3 p-lg-4">
                            <h2 class="h5 mb-3">Thông tin khách hàng</h2>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="pos-customer-name" class="form-label">Tên khách hàng</label>
                                    <input id="pos-customer-name" name="customer_name" class="form-control" maxlength="255" value="{{ old('customer_name') }}" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="pos-customer-phone" class="form-label">Số điện thoại</label>
                                    <input id="pos-customer-phone" name="customer_phone" class="form-control" maxlength="30" value="{{ old('customer_phone') }}" inputmode="tel" required>
                                </div>
                            </div>
                        </section>
                    </div>

                    <div class="col-xl-4">
                        <section class="cinema-panel p-3 p-lg-4">
                            <h2 class="h5 mb-3">Đồ ăn và combo</h2>
                            @forelse ($products as $product)
                                <label class="d-flex align-items-center justify-content-between gap-2 border-bottom border-secondary py-2">
                                    <span>
                                        <strong class="d-block">{{ $product->name }}</strong>
                                        <span class="small text-secondary">{{ number_format((float) $product->price, 0, ',', '.') }} đ</span>
                                    </span>
                                    <input type="number"
                                           name="items[{{ $product->id }}]"
                                           class="form-control form-control-sm pos-product-quantity"
                                           style="width:76px"
                                           min="0"
                                           max="20"
                                           value="{{ old('items.'.$product->id, 0) }}"
                                           data-price="{{ $product->price }}"
                                           aria-label="Số lượng {{ $product->name }}">
                                </label>
                            @empty
                                <p class="small text-secondary">Chưa có sản phẩm đang kinh doanh.</p>
                            @endforelse
                        </section>

                        <section class="cinema-panel p-3 p-lg-4 mt-4">
                            <h2 class="h5 mb-3">Tổng kết đơn</h2>
                            <div class="d-flex justify-content-between"><span>Số ghế</span><strong id="pos-seat-count">0</strong></div>
                            <div class="d-flex justify-content-between mt-2"><span>Tiền vé</span><strong id="pos-ticket-total">0 đ</strong></div>
                            <div class="d-flex justify-content-between mt-2"><span>Tiền đồ ăn</span><strong id="pos-food-total">0 đ</strong></div>
                            @if (! empty($seatData['ticketOffers']))
                                <div class="mt-3 border-top border-secondary pt-3">
                                    <p class="small text-secondary mb-2">Vé ưu đãi theo đối tượng (kiểm tra giấy tờ của khách trước khi bán):</p>
                                    @foreach ($seatData['ticketOffers'] as $type => $label)
                                        <div class="d-flex align-items-center justify-content-between gap-2 mb-2">
                                            <label for="pos-ticket-count-{{ $type }}" class="small mb-0">Số vé {{ $label }}</label>
                                            <input id="pos-ticket-count-{{ $type }}" type="number" min="0" max="10" name="ticket_counts[{{ $type }}]" value="{{ old('ticket_counts.'.$type, 0) }}" class="form-control form-control-sm pos-ticket-count" data-type="{{ $type }}" style="width:5rem">
                                        </div>
                                    @endforeach
                                    <div class="form-text">Các vé còn lại tính giá người lớn.</div>
                                </div>
                            @endif
                            <div class="mt-3">
                                <label for="pos-promotion-code" class="form-label small text-secondary mb-1">Mã giảm giá (nếu có)</label>
                                <input id="pos-promotion-code" name="promotion_code" class="form-control form-control-sm text-uppercase" maxlength="50" value="{{ old('promotion_code') }}" autocomplete="off" placeholder="VD: YUNFLIMS10">
                                <div class="form-text">Hệ thống kiểm tra và trừ giảm giá khi xác nhận; mã sai thì đơn không được tạo.</div>
                            </div>
                            <hr class="border-secondary">
                            <div class="d-flex justify-content-between fw-bold fs-5"><span>Tổng trước giảm giá</span><strong class="text-warning" id="pos-grand-total">0 đ</strong></div>
                            <p class="small text-secondary mt-3 mb-3">Giá vé được tính theo quy tắc hiện hành. Thu tiền mặt tại quầy; đơn đã thanh toán không thể hủy tại màn hình này.</p>
                            <button type="submit" class="btn btn-danger w-100" id="pos-submit">
                                <i class="bi bi-printer me-2" aria-hidden="true"></i>Xác nhận bán và mở vé in
                            </button>
                        </section>
                    </div>
                </div>
            </form>
        @endif
    @endif
</div>

@if ($selectedShowtime)
    <script>
        (() => {
            const form = document.getElementById('pos-sale-form');
            const showtimeId = @json($selectedShowtime->id);
            const seats = Array.from(document.querySelectorAll('.pos-seat'));
            const products = Array.from(document.querySelectorAll('.pos-product-quantity'));
            const numberFormat = (value) => Math.round(value).toLocaleString('vi-VN') + ' đ';

            const ticketCounts = Array.from(document.querySelectorAll('.pos-ticket-count'));

            // Tạm tính giống máy chủ: vé ưu đãi gán vào ghế thường trước, rồi tới ghế VIP.
            function ticketPrices(selected) {
                const prices = new Map(selected.map((seat) => [seat, Number(seat.dataset.price) || 0]));
                const ordered = selected.slice().sort((a, b) => (a.dataset.seatType === 'standard' ? 0 : 1) - (b.dataset.seatType === 'standard' ? 0 : 1) || Number(a.value) - Number(b.value));
                const used = new Set();
                ticketCounts.forEach((input) => {
                    let count = Math.max(0, Number(input.value) || 0);
                    ordered.forEach((seat) => {
                        if (count === 0 || used.has(seat)) return;
                        let choices = {};
                        try { choices = JSON.parse(seat.dataset.choices || '{}'); } catch (error) { choices = {}; }
                        if (choices[input.dataset.type] !== undefined) {
                            prices.set(seat, Number(choices[input.dataset.type]) || 0);
                            used.add(seat);
                            count--;
                        }
                    });
                });
                return prices;
            }

            function updateTotal() {
                let ticketTotal = 0;
                let foodTotal = 0;
                const selected = seats.filter((seat) => seat.checked);
                const seatCount = selected.length;
                ticketPrices(selected).forEach((price) => { ticketTotal += price; });
                products.forEach((product) => {
                    foodTotal += (Number(product.dataset.price) || 0) * Math.max(0, Number(product.value) || 0);
                });
                document.getElementById('pos-seat-count').textContent = String(seatCount);
                document.getElementById('pos-ticket-total').textContent = numberFormat(ticketTotal);
                document.getElementById('pos-food-total').textContent = numberFormat(foodTotal);
                document.getElementById('pos-grand-total').textContent = numberFormat(ticketTotal + foodTotal);
            }

            seats.forEach((seat) => seat.addEventListener('change', updateTotal));
            products.forEach((product) => product.addEventListener('input', updateTotal));
            ticketCounts.forEach((input) => input.addEventListener('input', updateTotal));
            updateTotal();

            async function refreshSeats() {
                try {
                    const response = await fetch(@json(route('staff.pos.seats', $selectedShowtime)), {
                        headers: { 'Accept': 'application/json' },
                        credentials: 'same-origin'
                    });
                    if (!response.ok) {
                        document.getElementById('pos-seat-refresh').textContent = 'Không thể cập nhật sơ đồ ghế.';
                        return;
                    }
                    const data = await response.json();
                    const statusClasses = { available: 'btn-outline-success', booked: 'btn-secondary', held: 'btn-warning', inactive: 'btn-dark' };
                    const lostSeats = [];
                    data.seats.forEach((item) => {
                        const checkbox = document.querySelector('.pos-seat[value="' + item.id + '"]');
                        if (!checkbox) return;
                        const label = checkbox.closest('.pos-seat-label');
                        label.dataset.status = item.status;
                        Object.values(statusClasses).forEach((className) => label.classList.remove(className));
                        label.classList.add(statusClasses[item.status] || 'btn-dark');
                        checkbox.dataset.price = item.price || 0;
                        checkbox.dataset.choices = JSON.stringify(item.choices || {});
                        if (item.status !== 'available') {
                            if (checkbox.checked) lostSeats.push(label.textContent.trim());
                            checkbox.disabled = true;
                            label.classList.add('disabled');
                        } else {
                            checkbox.disabled = false;
                            label.classList.remove('disabled');
                        }
                    });
                    updateTotal();
                    document.getElementById('pos-seat-refresh').textContent = lostSeats.length
                        ? 'Ghế ' + lostSeats.join(', ') + ' vừa được bán hoặc đang được khách/nhân viên khác giữ. Vui lòng chọn ghế khác.'
                        : 'Sơ đồ ghế cập nhật lúc ' + new Date().toLocaleTimeString('vi-VN') + '.';
                } catch (error) {
                    document.getElementById('pos-seat-refresh').textContent = 'Mất kết nối khi cập nhật ghế.';
                }
            }

            window.setInterval(refreshSeats, 5000);
            form.addEventListener('submit', (event) => {
                if (!seats.some((seat) => seat.checked)) {
                    event.preventDefault();
                    alert('Vui lòng chọn ít nhất một ghế.');
                }
            });
        })();
    </script>
@endif
@endsection
