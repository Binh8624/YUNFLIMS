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
                @php
                    $savedProof = auth()->user()->discount_proof_path;
                    $missingProof = $booking->seatsMissingProof();
                @endphp
                <form method="POST" action="{{ route('bookings.ticket-types', $booking) }}" enctype="multipart/form-data" class="ys-panel" aria-labelledby="ticket-type-heading" id="ticket-type-form">
                    @csrf
                    <h2 id="ticket-type-heading" class="ys-panel-title"><i class="bi bi-person-vcard" aria-hidden="true"></i>Loại vé</h2>
                    <p class="small text-secondary mb-1">Học sinh, sinh viên, người dưới 22 tuổi và trẻ em được giá ưu đãi.</p>
                    <ul class="small text-secondary mb-3 ps-3">
                        <li><strong class="text-white">Vé học sinh, sinh viên, dưới 22 tuổi:</strong> tải ảnh thẻ học sinh, sinh viên hoặc căn cước của người xem ghế đó. Chưa có ảnh thì chưa thanh toán được. Nhân viên quầy sẽ đối chiếu ảnh và thẻ gốc khi in vé.</li>
                        <li><strong class="text-white">Vé trẻ em dưới 13 tuổi:</strong> không cần tải ảnh, nhân viên kiểm tra tại quầy khi in vé. Trẻ phải đi cùng người lớn.</li>
                    </ul>
                    @if ($missingProof !== [])
                        <div class="alert alert-warning py-2 small" role="alert"><i class="bi bi-exclamation-triangle me-1"></i>Còn thiếu ảnh giấy tờ cho ghế {{ implode(', ', $missingProof) }}.</div>
                    @endif
                    @error('proof_consent')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                    @error('proofs.*')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                    <div class="row g-3">
                        @foreach ($activeSeats as $bookingSeat)
                            @php
                                $seatLabel = $seatLabelOf($bookingSeat);
                                $currentType = $bookingSeat->ticket_type ?? 'adult';
                            @endphp
                            <div class="col-sm-6" data-ticket-seat>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="ys-seat-chip justify-content-center ys-minw-3">{{ $seatLabel }}</span>
                                    <label class="visually-hidden" for="ticket-type-{{ $bookingSeat->seat_id }}">Loại vé ghế {{ $seatLabel }}</label>
                                    <select id="ticket-type-{{ $bookingSeat->seat_id }}" name="ticket_types[{{ $bookingSeat->seat_id }}]" class="form-select form-select-sm" data-ticket-type>
                                        @foreach ($ticketChoices[$bookingSeat->seat_id] ?? ['adult' => (float) $bookingSeat->price] as $type => $price)
                                            <option value="{{ $type }}" @selected($currentType === $type)>{{ \App\Services\TicketTypePricing::label($type) }} · {{ number_format($price, 0, ',', '.') }} đ</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mt-2 small" data-proof-box @if ($currentType !== 'student') hidden @endif>
                                    @if ($bookingSeat->proof_path)
                                        <div class="text-success mb-1"><i class="bi bi-check-circle me-1"></i>Đã có ảnh giấy tờ.
                                            <a href="{{ route('bookings.proof', [$booking, $bookingSeat]) }}" target="_blank" rel="noopener">Xem ảnh</a></div>
                                        <label class="form-label small text-secondary mb-1" for="proof-{{ $bookingSeat->seat_id }}">Đổi ảnh khác (không bắt buộc)</label>
                                    @else
                                        <label class="form-label small mb-1" for="proof-{{ $bookingSeat->seat_id }}">Ảnh thẻ học sinh, sinh viên hoặc căn cước <span class="text-danger">*</span></label>
                                    @endif
                                    <x-ui.photo-input :id="'proof-'.$bookingSeat->seat_id" :name="'proofs['.$bookingSeat->seat_id.']'" />
                                    @if ($savedProof)
                                        <div class="form-check mt-1">
                                            <input class="form-check-input" type="radio" name="use_saved_proof" value="{{ $bookingSeat->seat_id }}" id="use-saved-{{ $bookingSeat->seat_id }}">
                                            <label class="form-check-label" for="use-saved-{{ $bookingSeat->seat_id }}">Dùng ảnh đã lưu trong tài khoản cho ghế này</label>
                                        </div>
                                    @endif
                                </div>
                                <div class="mt-2 small text-secondary" data-child-note @if ($currentType !== 'child') hidden @endif>
                                    <i class="bi bi-info-circle me-1"></i>Không cần ảnh. Nhân viên kiểm tra tuổi của trẻ tại quầy khi in vé.
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="mt-3 small" data-consent @if (! $activeSeats->contains(fn ($seat) => ($seat->ticket_type ?? 'adult') === 'student')) hidden @endif>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="proof_consent" value="1" id="proof-consent" @checked(old('proof_consent'))>
                            <label class="form-check-label" for="proof-consent">Tôi đồng ý cho rạp xem ảnh này để kiểm tra vé ưu đãi. Ảnh được giữ kín và tự xóa 7 ngày sau suất chiếu.</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="save_to_account" value="1" id="save-to-account">
                            <label class="form-check-label" for="save-to-account">Lưu ảnh của tôi vào tài khoản để lần sau khỏi chụp lại</label>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-light mt-3">Cập nhật loại vé</button>
                </form>
                <script>
                    document.querySelectorAll('#ticket-type-form [data-ticket-seat]').forEach((seat) => {
                        const select = seat.querySelector('[data-ticket-type]');
                        const sync = () => {
                            seat.querySelector('[data-proof-box]').hidden = select.value !== 'student';
                            seat.querySelector('[data-child-note]').hidden = select.value !== 'child';
                            document.querySelector('#ticket-type-form [data-consent]').hidden =
                                ![...document.querySelectorAll('#ticket-type-form [data-ticket-type]')].some((item) => item.value === 'student');
                        };
                        select.addEventListener('change', sync);
                    });
                </script>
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
                @if (($ticketChoices ?? []) !== [] && $booking->seatsMissingProof() !== [])
                    <div class="alert alert-warning small py-2"><i class="bi bi-person-vcard me-1"></i>Ghế {{ implode(', ', $booking->seatsMissingProof()) }} là vé học sinh, sinh viên nhưng chưa có ảnh giấy tờ. Hãy tải ảnh ở mục "Loại vé" phía trên rồi mới thanh toán.</div>
                @endif

                @if ($grandTotal <= 0)
                    <div class="alert alert-success small py-2" role="status"><i class="bi bi-gift me-1" aria-hidden="true"></i>Đơn của bạn được giảm hết, số tiền cần trả là 0 đ. Bấm nút dưới đây để nhận vé.</div>
                    <form method="POST" action="{{ route('bookings.payment.process', $booking) }}">
                        @csrf
                        <input type="hidden" name="confirm_free" value="1">
                        <button type="submit" class="btn btn-success" data-hold-submit>
                            <i class="bi bi-check-circle me-2" aria-hidden="true"></i>Xác nhận đơn 0 đ
                        </button>
                    </form>
                @elseif ($paymentGateways !== [])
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

                @if ($grandTotal <= 0)
                @elseif ($mockPaymentEnabled)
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
