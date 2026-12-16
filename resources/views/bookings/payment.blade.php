@extends('layouts.app')

@section('title', 'Thanh toán - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="row g-4 justify-content-center">
        <div class="col-lg-8">
            <div class="card bg-dark text-white border-secondary cinema-panel">
                <div class="card-body p-4">
                    <h2 class="mb-4">Thanh toán vé</h2>
                    @include('bookings.partials.hold-countdown', [
                        'active' => true,
                        'remainingSeconds' => $holdRemainingSeconds,
                    ])

                    @if ($errors->any())
                        <div class="alert alert-danger">
                            @foreach ($errors->all() as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif

                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <p class="text-secondary mb-1">Phim</p>
                            <h4 class="mb-0">{{ $booking->showtime->movie->title }}</h4>
                        </div>
                        <div class="col-md-6 text-md-end">
                            <p class="text-secondary mb-1">Mã đặt vé</p>
                            <strong class="text-warning">{{ $booking->booking_code }}</strong>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <p class="text-secondary mb-1">Rạp</p>
                            <p class="mb-0">{{ $booking->showtime->room->cinema->name ?? 'YUNFLIMS' }}</p>
                        </div>
                        <div class="col-md-4">
                            <p class="text-secondary mb-1">Phòng</p>
                            <p class="mb-0">{{ $booking->showtime->room->name }} · {{ $booking->showtime->format?->name ?? '2D' }}</p>
                        </div>
                        <div class="col-md-4">
                            <p class="text-secondary mb-1">Suất chiếu</p>
                            <p class="mb-0">{{ $booking->showtime->starts_at->format('d/m/Y H:i') }}</p>
                        </div>
                    </div>

                    <div class="mb-4">
                        <p class="text-secondary mb-2">Ghế đã chọn</p>
                        @php
                            $hasTicketChoices = collect($ticketChoices)->contains(fn ($options) => count($options) > 1);
                        @endphp
                        @if ($hasTicketChoices)
                            <form method="POST" action="{{ route('bookings.ticket-types', $booking) }}" class="cinema-panel p-3" aria-labelledby="ticket-type-heading">
                                @csrf
                                <h3 id="ticket-type-heading" class="h6 mb-1">Loại vé</h3>
                                <p class="small text-secondary mb-3">Học sinh, sinh viên, người dưới 22 tuổi và trẻ em được giá ưu đãi. Nhớ mang theo thẻ học sinh, sinh viên, căn cước hoặc giấy tờ chứng minh tuổi: nhân viên sẽ kiểm tra khi vào phòng chiếu.</p>
                                @foreach ($booking->bookingSeats->whereNull('released_at') as $bookingSeat)
                                    @php
                                        $seatLabel = $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number . $bookingSeat->seat->seat_number);
                                    @endphp
                                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                        <span class="badge bg-success px-3 py-2" style="min-width:4rem">{{ $seatLabel }}</span>
                                        <label class="visually-hidden" for="ticket-type-{{ $bookingSeat->seat_id }}">Loại vé ghế {{ $seatLabel }}</label>
                                        <select id="ticket-type-{{ $bookingSeat->seat_id }}" name="ticket_types[{{ $bookingSeat->seat_id }}]" class="form-select form-select-sm w-auto">
                                            @foreach ($ticketChoices[$bookingSeat->seat_id] ?? ['adult' => (float) $bookingSeat->price] as $type => $price)
                                                <option value="{{ $type }}" @selected(($bookingSeat->ticket_type ?? 'adult') === $type)>{{ \App\Services\TicketTypePricing::label($type) }} · {{ number_format($price, 0, ',', '.') }} đ</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endforeach
                                <button type="submit" class="btn btn-sm btn-outline-light mt-1">Cập nhật loại vé</button>
                            </form>
                        @else
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($booking->bookingSeats as $bookingSeat)
                                    <span class="badge bg-success px-3 py-2">
                                        {{ $bookingSeat->seat->seat_code ?? ($bookingSeat->seat->row_number . $bookingSeat->seat->seat_number) }}
                                        · {{ number_format((float) $bookingSeat->price, 0, ',', '.') }} đ
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    @php
                        $concessionQuantities = $concessionOrder
                            ? $concessionOrder->items->keyBy('product_id')
                            : collect();
                        $concessionTotal = (float) ($concessionOrder?->total_amount ?? 0);
                    @endphp
                    <section class="cinema-panel p-3 p-md-4 mb-4" aria-labelledby="concession-heading">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                            <div>
                                <h3 id="concession-heading" class="h5 mb-1">Thêm đồ ăn và combo</h3>
                                <p class="small text-secondary mb-0">Giá được lấy từ hệ thống; doanh thu đồ ăn được theo dõi riêng với doanh thu vé.</p>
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
                                            <label class="d-flex align-items-center gap-3 p-2 rounded border border-secondary h-100">
                                                @if ($product->image_path)
                                                    <img loading="lazy" decoding="async" src="{{ Storage::disk('public')->url($product->image_path) }}" alt="" width="64" height="64" class="rounded object-fit-cover">
                                                @else
                                                    <span class="d-flex align-items-center justify-content-center rounded bg-secondary" style="width:64px;height:64px"><i class="bi bi-cup-straw" aria-hidden="true"></i></span>
                                                @endif
                                                <span class="flex-grow-1">
                                                    <strong class="d-block">{{ $product->name }}</strong>
                                                    <span class="small text-secondary">{{ number_format((float) $product->price, 0, ',', '.') }} đ</span>
                                                </span>
                                                <input type="number"
                                                       name="items[{{ $product->id }}]"
                                                       value="{{ old('items.'.$product->id, $orderedItem?->quantity ?? 0) }}"
                                                       min="0"
                                                       max="20"
                                                       class="form-control form-control-sm booking-concession-quantity"
                                                       style="width:76px"
                                                       data-price="{{ $product->price }}"
                                                       aria-label="Số lượng {{ $product->name }}">
                                            </label>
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

                    <section class="cinema-panel p-3 p-md-4 mb-4" aria-labelledby="promotion-heading">
                        <h3 id="promotion-heading" class="h5 mb-3"><i class="bi bi-ticket-perforated me-2" aria-hidden="true"></i>Mã giảm giá</h3>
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

                    @if ($paymentGateways !== [])
                        <section class="mb-4" aria-labelledby="payment-gateway-title">
                            <h2 id="payment-gateway-title" class="h6 text-uppercase text-secondary mb-3">Chọn phương thức thanh toán</h2>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($paymentGateways as $gateway)
                                    @foreach ($gateway['methods'] as $methodKey => $methodLabel)
                                        <form method="POST" action="{{ route('bookings.payment.process', $booking) }}">
                                            @csrf
                                            <input type="hidden" name="gateway" value="{{ $gateway['name'] }}">
                                            <input type="hidden" name="method" value="{{ $methodKey }}">
                                            <button type="submit" class="btn btn-outline-warning" data-hold-submit>
                                                <i class="bi {{ $gateway['name'] === 'vietqr' ? 'bi-qr-code' : (str_starts_with($methodKey, 'momo') ? 'bi-wallet2' : 'bi-credit-card') }} me-2" aria-hidden="true"></i>{{ $methodLabel }}
                                            </button>
                                        </form>
                                    @endforeach
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($mockPaymentEnabled)
                        <div class="alert alert-secondary" role="status">
                            <i class="bi bi-shield-lock me-2" aria-hidden="true"></i>
                            Đây là cách thanh toán giả để thử hệ thống, không mất tiền thật. Khi mở bán thật, lựa chọn này sẽ tự ẩn.
                        </div>

                        <form method="POST" action="{{ route('bookings.payment.process', $booking) }}" class="mb-4">
                            @csrf
                            <button type="submit" class="btn btn-success" data-hold-submit>
                                <i class="bi bi-check-circle me-2" aria-hidden="true"></i>Thanh toán mô phỏng
                            </button>
                        </form>
                    @elseif ($paymentGateways === [])
                        <div class="alert alert-warning" role="status">
                            Chưa có cổng thanh toán nào được bật. Vui lòng liên hệ rạp.
                        </div>
                    @endif

                    <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3 mt-4 pt-3 border-top border-secondary">
                        <div>
                            <p class="mb-1 text-secondary">Tiền vé</p>
                            <p class="mb-1">{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</p>
                            <p class="mb-1 text-secondary">Tiền đồ ăn</p>
                            <p class="mb-1">{{ number_format($concessionTotal, 0, ',', '.') }} đ</p>
                            @if ((float) $booking->discount_amount > 0)
                                <p class="mb-1 text-secondary">Giảm giá ({{ $booking->promotion?->code }})</p>
                                <p class="mb-1 text-success">−{{ number_format((float) $booking->discount_amount, 0, ',', '.') }} đ</p>
                            @endif
                            <p class="mb-1 text-secondary">Tổng thanh toán</p>
                            <h3 class="text-warning mb-0">{{ number_format(max(0, (float) $booking->total_amount + $concessionTotal - (float) $booking->discount_amount), 0, ',', '.') }} đ</h3>
                        </div>

                        <form method="POST" action="{{ route('bookings.cancel', $booking) }}" onsubmit="return confirm('Hủy đơn đặt vé và giải phóng ghế đang giữ?')">
                            @csrf
                            <button type="submit" class="btn btn-outline-light">
                                <i class="bi bi-x-circle me-2" aria-hidden="true"></i>Hủy giữ ghế
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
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
        }

        inputs.forEach((input) => input.addEventListener('input', updateTotal));
        updateTotal();
    })();
</script>
@endsection
