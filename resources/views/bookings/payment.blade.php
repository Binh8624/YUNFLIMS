@extends('layouts.app')

@section('title', 'Thanh toán - YUNFLIMS')

@section('hide_bottom_nav', '1')

@section('content')
@php
    $concessionQuantities = $concessionOrder
        ? $concessionOrder->items->keyBy('product_id')
        : collect();
    $concessionTotal = (float) ($concessionOrder?->total_amount ?? 0);
    $hasTicketChoices = collect($ticketChoices)->contains(fn ($options) => count($options) > 1);
    $activeSeats = $booking->bookingSeats->whereNull('released_at');
    $seatLabelOf = fn ($bookingSeat) => $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number . $bookingSeat->seat->seat_number);
    $grandTotal = max(0, (float) $booking->total_amount + $concessionTotal - (float) $booking->discount_amount);
@endphp
<div class="container py-4 py-md-5 checkout-page">
    <x-booking.steps :current="3" />

    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <h1 class="h3 mb-0">Bắp nước & thanh toán</h1>
        <span class="text-secondary small">Mã đặt vé <strong class="text-warning">{{ $booking->booking_code }}</strong></span>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="row g-4">
        {{-- Cột phải: tóm tắt đơn, luôn nhìn thấy khi cuộn trên máy tính; trên điện thoại nằm đầu trang. --}}
        <div class="col-lg-4 order-first order-lg-last">
            <aside class="checkout-summary ys-panel" aria-labelledby="checkout-summary-title">
                <h2 id="checkout-summary-title" class="visually-hidden">Tóm tắt đơn</h2>
                <x-booking.showtime-card :showtime="$booking->showtime" compact />

                <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Ghế đã chọn">
                    @foreach ($activeSeats as $bookingSeat)
                        <span class="ys-seat-chip">{{ $seatLabelOf($bookingSeat) }}</span>
                    @endforeach
                </div>

                <ul class="checkout-lines">
                    <li><span>Tiền vé ({{ $activeSeats->count() }} ghế)</span><x-ui.money :amount="$booking->total_amount" /></li>
                    <li><span>Tiền đồ ăn</span><x-ui.money :amount="$concessionTotal" /></li>
                    @if ((float) $booking->discount_amount > 0)
                        <li class="is-discount"><span>Giảm giá ({{ $booking->promotion?->code }})</span><span>−<x-ui.money :amount="$booking->discount_amount" /></span></li>
                    @endif
                </ul>
                <div class="checkout-total">
                    <span class="text-secondary">Tổng thanh toán</span>
                    <strong><x-ui.money :amount="$grandTotal" /></strong>
                </div>

                @include('bookings.partials.hold-countdown', [
                    'active' => true,
                    'remainingSeconds' => $holdRemainingSeconds,
                ])

                <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="mt-3" onsubmit="return confirm('Hủy đơn đặt vé và giải phóng ghế đang giữ?')">
                    @csrf
                    <button type="submit" class="btn btn-outline-light btn-sm w-100">
                        <i class="bi bi-x-circle me-2" aria-hidden="true"></i>Hủy giữ ghế
                    </button>
                </form>
            </aside>
        </div>

        <div class="col-lg-8">
            @if ($hasTicketChoices)
                <form method="POST" action="{{ route('bookings.ticket-types', $booking) }}" class="ys-panel" aria-labelledby="ticket-type-heading">
                    @csrf
                    <h2 id="ticket-type-heading" class="ys-panel-title"><i class="bi bi-person-vcard" aria-hidden="true"></i>Loại vé</h2>
                    <p class="small text-secondary mb-3">Học sinh, sinh viên, người dưới 22 tuổi và trẻ em được giá ưu đãi. Nhớ mang theo thẻ học sinh, sinh viên, căn cước hoặc giấy tờ chứng minh tuổi: nhân viên sẽ kiểm tra khi vào phòng chiếu.</p>
                    <div class="row g-2">
                        @foreach ($activeSeats as $bookingSeat)
                            @php($seatLabel = $seatLabelOf($bookingSeat))
                            <div class="col-sm-6">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="ys-seat-chip justify-content-center" style="min-width:3.5rem">{{ $seatLabel }}</span>
                                    <label class="visually-hidden" for="ticket-type-{{ $bookingSeat->seat_id }}">Loại vé ghế {{ $seatLabel }}</label>
                                    <select id="ticket-type-{{ $bookingSeat->seat_id }}" name="ticket_types[{{ $bookingSeat->seat_id }}]" class="form-select form-select-sm">
                                        @foreach ($ticketChoices[$bookingSeat->seat_id] ?? ['adult' => (float) $bookingSeat->price] as $type => $price)
                                            <option value="{{ $type }}" @selected(($bookingSeat->ticket_type ?? 'adult') === $type)>{{ \App\Services\TicketTypePricing::label($type) }} · {{ number_format($price, 0, ',', '.') }} đ</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-light mt-3">Cập nhật loại vé</button>
                </form>
            @endif

            <section class="ys-panel" aria-labelledby="concession-heading">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h2 id="concession-heading" class="ys-panel-title mb-1"><i class="bi bi-cup-straw" aria-hidden="true"></i>Thêm đồ ăn và combo</h2>
                        <p class="small text-secondary mb-0">Bấm dấu cộng để thêm, rồi bấm "Lưu đồ ăn vào đơn".</p>
                    </div>
                    <a href="{{ route('concessions.index') }}" class="small">Xem toàn bộ sản phẩm</a>
                </div>

                @if ($concessionProducts->isEmpty())
                    <p class="text-secondary mb-0">Hiện chưa có sản phẩm đang kinh doanh.</p>
                @else
                    <form method="POST" action="{{ route('bookings.concessions.store', $booking) }}" id="booking-concession-form">
                        @csrf
                        <div class="row g-2">
                            @foreach ($concessionProducts as $product)
                                @php($orderedItem = $concessionQuantities->get($product->id))
                                <div class="col-md-6">
                                    <div class="snack-item">
                                        @if ($product->image_path)
                                            <img loading="lazy" decoding="async" src="{{ Storage::disk('public')->url($product->image_path) }}" alt="" width="60" height="60" class="snack-item-thumb">
                                        @else
                                            <span class="snack-item-thumb"><i class="bi bi-cup-straw" aria-hidden="true"></i></span>
                                        @endif
                                        <span class="snack-item-info">
                                            <strong class="d-block">{{ $product->name }}</strong>
                                            <span class="small text-warning"><x-ui.money :amount="$product->price" /></span>
                                        </span>
                                        <span class="qty-stepper">
                                            <button type="button" data-qty-step="-1" aria-label="Bớt một {{ $product->name }}">−</button>
                                            <input type="number"
                                                   name="items[{{ $product->id }}]"
                                                   value="{{ old('items.'.$product->id, $orderedItem?->quantity ?? 0) }}"
                                                   min="0"
                                                   max="20"
                                                   inputmode="numeric"
                                                   class="booking-concession-quantity"
                                                   data-price="{{ $product->price }}"
                                                   aria-label="Số lượng {{ $product->name }}">
                                            <button type="button" data-qty-step="1" aria-label="Thêm một {{ $product->name }}">+</button>
                                        </span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-3">
                            <div>
                                <span class="text-secondary">Tổng đồ ăn:</span>
                                <strong id="booking-concession-total" class="text-warning ms-1">0 đ</strong>
                            </div>
                            <button type="submit" class="btn btn-outline-light" data-hold-submit>Lưu đồ ăn vào đơn</button>
                        </div>
                    </form>
                @endif
            </section>

            <section class="ys-panel" aria-labelledby="promotion-heading">
                <h2 id="promotion-heading" class="ys-panel-title"><i class="bi bi-ticket-perforated" aria-hidden="true"></i>Mã giảm giá</h2>
                @if ($booking->promotion)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <span class="badge bg-success me-2">{{ $booking->promotion->code }}</span>
                            {{ $booking->promotion->describeDiscount() }} ·
                            <strong class="text-success">−{{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ</strong>
                        </div>
                        <form method="POST" action="{{ route('bookings.promotion.destroy', $booking) }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-light" type="submit">Gỡ mã</button>
                        </form>
                    </div>
                @else
                    <form method="POST" action="{{ route('bookings.promotion.store', $booking) }}" class="d-flex gap-2">
                        @csrf
                        <label for="promotion-code" class="visually-hidden">Mã giảm giá</label>
                        <input id="promotion-code" name="promotion_code" class="form-control text-uppercase" maxlength="50" placeholder="Nhập mã giảm giá" value="{{ old('promotion_code') }}" autocomplete="off">
                        <button class="btn btn-outline-warning text-nowrap" type="submit">Áp dụng</button>
                    </form>
                    @if ($myVouchers->isNotEmpty())
                        <div class="small text-secondary mt-2">Voucher của bạn:
                            @foreach ($myVouchers as $voucher)
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-1 mt-1" onclick="document.getElementById('promotion-code').value = {{ \Illuminate\Support\Js::from($voucher->code) }}">{{ $voucher->code }} · {{ $voucher->describeDiscount() }}</button>
                            @endforeach
                        </div>
                    @endif
                @endif
            </section>

            <section class="ys-panel" aria-labelledby="payment-gateway-title">
                <h2 id="payment-gateway-title" class="ys-panel-title"><i class="bi bi-wallet2" aria-hidden="true"></i>Chọn phương thức thanh toán</h2>

                @if ($paymentGateways !== [])
                    <div class="pay-methods">
                        @foreach ($paymentGateways as $gateway)
                            @foreach ($gateway['methods'] as $methodKey => $methodLabel)
                                <form method="POST" action="{{ route('bookings.payment.process', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="gateway" value="{{ $gateway['name'] }}">
                                    <input type="hidden" name="method" value="{{ $methodKey }}">
                                    <button type="submit" class="pay-method" data-hold-submit>
                                        <span class="pay-method-icon"><i class="bi {{ $gateway['name'] === 'vietqr' ? 'bi-qr-code' : (str_starts_with($methodKey, 'momo') ? 'bi-wallet2' : 'bi-credit-card') }}" aria-hidden="true"></i></span>
                                        <span class="pay-method-label">{{ $methodLabel }}</span>
                                        <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                    </button>
                                </form>
                            @endforeach
                        @endforeach
                    </div>
                @endif

                @if ($mockPaymentEnabled)
                    <div class="alert alert-secondary mt-3" role="status">
                        <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>
                        Đây là cách thanh toán giả để thử hệ thống, không mất tiền thật. Khi mở bán thật, lựa chọn này sẽ tự ẩn.
                    </div>

                    <form method="POST" action="{{ route('bookings.payment.process', $booking) }}">
                        @csrf
                        <button type="submit" class="btn btn-success" data-hold-submit>
                            <i class="bi bi-check-circle me-2" aria-hidden="true"></i>Thanh toán mô phỏng
                        </button>
                    </form>
                @elseif ($paymentGateways === [])
                    <div class="alert alert-warning mb-0" role="status">
                        Chưa có cổng thanh toán nào được bật. Vui lòng liên hệ rạp.
                    </div>
                @endif

                <p class="small text-secondary mt-3 mb-0">
                    <i class="bi bi-lock me-1" aria-hidden="true"></i>Số tiền cần trả: <strong class="text-warning"><x-ui.money :amount="$grandTotal" /></strong>. Ghế được giữ cho bạn đến khi đồng hồ giữ ghế về 0.
                </p>
            </section>
        </div>
    </div>

    {{-- Điện thoại: thanh đáy màn hình luôn hiện tổng tiền và nút đi tới phần chọn cách thanh toán. --}}
    <div class="checkout-mobile-bar d-lg-none">
        <div>
            <span class="small text-secondary d-block">Tổng thanh toán</span>
            <strong><x-ui.money :amount="$grandTotal" /></strong>
        </div>
        <a href="#payment-gateway-title" class="btn btn-danger">Chọn cách thanh toán<i class="bi bi-arrow-down ms-2" aria-hidden="true"></i></a>
    </div>
</div>

<script>
    (() => {
        const form = document.getElementById('booking-concession-form');
        if (!form) return;
        const inputs = form.querySelectorAll('.booking-concession-quantity');
        const total = document.getElementById('booking-concession-total');

        function updateTotal() {
            let amount = 0;
            inputs.forEach((input) => {
                const quantity = Math.min(20, Math.max(0, Number(input.value) || 0));
                amount += Math.round(Number(input.dataset.price) * 100) * quantity;
            });
            total.textContent = (amount / 100).toLocaleString('vi-VN') + ' đ';
            inputs.forEach((input) => {
                input.closest('.snack-item')?.classList.toggle('has-quantity', Number(input.value) > 0);
            });
        }

        inputs.forEach((input) => input.addEventListener('input', updateTotal));

        // Nút cộng / trừ cạnh mỗi món.
        form.querySelectorAll('[data-qty-step]').forEach((button) => {
            button.addEventListener('click', () => {
                const input = button.parentElement.querySelector('input');
                const next = (Number(input.value) || 0) + Number(button.dataset.qtyStep);
                input.value = String(Math.min(20, Math.max(0, next)));
                input.dispatchEvent(new Event('input'));
            });
        });

        updateTotal();
    })();
</script>
@endsection
