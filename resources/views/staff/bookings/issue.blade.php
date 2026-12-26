@extends('layouts.manage')

@section('title', 'Nhận vé tại quầy - YUNFLIMS')

@section('content')
@php
    $showtime = $booking->showtime;
    $money = fn ($v) => number_format((float) $v, 0, ',', '.').' đ';
    $seatCode = fn ($bookingSeat) => $bookingSeat->seat->seat_code ?: chr(64 + (int) $bookingSeat->seat->row_number).$bookingSeat->seat->seat_number;
    $activeSeats = $booking->bookingSeats->whereNull('released_at');
    $toCheck = $activeSeats->filter(fn ($seat) => ($seat->ticket_type ?? 'adult') !== 'adult' && $seat->proof_status === null);
    $food = $booking->concessionOrders->where('status', 'paid');
@endphp
<div class="container py-4 ys-page-wide">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="hero-kicker">QUẦY VÉ</span>
            <h1 class="h3 mt-1 mb-0 text-break">Nhận vé tại quầy · {{ $booking->booking_code }}</h1>
        </div>
        <form method="POST" action="{{ route('staff.tickets.lookup') }}" class="d-flex gap-2">
            @csrf
            <label for="issue-lookup" class="visually-hidden">Quét hoặc nhập mã đơn khác</label>
            <input id="issue-lookup" name="code" class="form-control" placeholder="Quét mã đơn khác" autocomplete="off">
            <button class="btn btn-outline-light" type="submit">Tìm</button>
        </form>
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    @if ($blocker)
        <div class="alert alert-danger fs-5"><i class="bi bi-x-octagon me-1"></i>{{ $blocker }}</div>
    @elseif ($booking->tickets_printed_at)
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-1"></i>Đơn này đã nhận vé giấy lúc <strong>{{ $booking->tickets_printed_at->format('H:i d/m/Y') }}</strong>
            ({{ $booking->ticketPrinter?->name ?? 'nhân viên' }}). Chỉ in lại khi khách làm mất hoặc máy in lỗi; mỗi lần in lại đều được ghi lại.
        </div>
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="cinema-panel p-3 p-lg-4">
                <h2 class="h4">{{ $showtime->movie->title }}</h2>
                <dl class="row mb-0">
                    <dt class="col-5">Suất chiếu</dt><dd class="col-7 fw-bold">{{ $showtime->starts_at->format('H:i d/m/Y') }}</dd>
                    <dt class="col-5">Rạp / phòng</dt><dd class="col-7">{{ $showtime->room->cinema->name }} / {{ $showtime->room->name }}</dd>
                    <dt class="col-5">Khách</dt><dd class="col-7">{{ $booking->customerDisplayName() }}</dd>
                    <dt class="col-5">Ghế</dt><dd class="col-7">{{ $activeSeats->map($seatCode)->join(', ') }}</dd>
                    @if ($food->isNotEmpty())
                        <dt class="col-5">Bắp nước</dt>
                        <dd class="col-7">{{ $food->flatMap(fn ($order) => $order->items)->map(fn ($item) => $item->quantity.' × '.$item->product_name)->join(', ') }}</dd>
                    @endif
                    <dt class="col-5">Thanh toán</dt><dd class="col-7">{{ $booking->isPaid() ? 'Đã thanh toán' : 'Chưa thanh toán' }} · {{ $money($booking->grandTotal()) }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-7">
            <form method="POST" action="{{ route('staff.bookings.issue.store', $booking) }}" class="cinema-panel p-3 p-lg-4">
                @csrf
                <h2 class="h5">Vé trong đơn</h2>
                @foreach ($activeSeats as $bookingSeat)
                    @php
                        $type = $bookingSeat->ticket_type ?? 'adult';
                    @endphp
                    <div class="border-bottom border-secondary py-3">
                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <strong class="fs-5">Ghế {{ $seatCode($bookingSeat) }}</strong>
                            <span>{{ \App\Services\TicketTypePricing::label($type) }} · {{ $money($bookingSeat->price + (float) $bookingSeat->proof_extra_amount) }}</span>
                        </div>

                        @if ($bookingSeat->proof_status === 'accepted')
                            <div class="small text-success mt-1"><i class="bi bi-check-circle me-1"></i>Giấy tờ đã được kiểm tra ({{ $bookingSeat->proofChecker?->name ?? 'nhân viên' }}, {{ $bookingSeat->proof_checked_at?->format('H:i d/m') }}).</div>
                        @elseif ($bookingSeat->proof_status === 'rejected')
                            <div class="small text-warning mt-1"><i class="bi bi-exclamation-circle me-1"></i>Giấy tờ không đúng: đã đổi sang vé người lớn, thu thêm {{ $money($bookingSeat->proof_extra_amount) }} ({{ $bookingSeat->proofChecker?->name ?? 'nhân viên' }}).</div>
                        @elseif ($type !== 'adult')
                            @if ($type === \App\Services\TicketTypePricing::STUDENT)
                                @if ($bookingSeat->proof_path)
                                    <p class="small text-secondary mt-2 mb-1">Ảnh giấy tờ khách đã tải lên. So khuôn mặt, tên và ngày sinh với người đứng trước quầy, và xem thẻ gốc:</p>
                                    <a href="{{ route('staff.bookings.proof', [$booking, $bookingSeat]) }}" target="_blank" rel="noopener">
                                        <img src="{{ route('staff.bookings.proof', [$booking, $bookingSeat]) }}" alt="Ảnh giấy tờ ghế {{ $seatCode($bookingSeat) }}" class="img-fluid rounded border border-secondary" style="max-height: 260px">
                                    </a>
                                @else
                                    <p class="small text-warning mt-2 mb-1">Khách chưa tải ảnh giấy tờ. Xem thẻ học sinh, sinh viên hoặc căn cước gốc của khách.</p>
                                @endif
                            @else
                                <p class="small text-secondary mt-2 mb-1">Vé trẻ em: nhìn trẻ có dưới 13 tuổi và đi cùng người lớn không (không cần giấy tờ).</p>
                            @endif
                            @php
                                $extra = max(0, ($adultPrices[$bookingSeat->id] ?? $bookingSeat->price) - $bookingSeat->price);
                            @endphp
                            <div class="d-flex flex-wrap gap-3 mt-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="proof[{{ $bookingSeat->id }}]" id="proof-ok-{{ $bookingSeat->id }}" value="accepted" @checked(old('proof.'.$bookingSeat->id) === 'accepted') @disabled($blocker)>
                                    <label class="form-check-label text-success" for="proof-ok-{{ $bookingSeat->id }}">Đúng, giữ vé ưu đãi</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="proof[{{ $bookingSeat->id }}]" id="proof-bad-{{ $bookingSeat->id }}" value="rejected" @checked(old('proof.'.$bookingSeat->id) === 'rejected') @disabled($blocker)>
                                    <label class="form-check-label text-warning" for="proof-bad-{{ $bookingSeat->id }}">Không đúng: đổi sang vé người lớn, thu thêm {{ $money($extra) }}</label>
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
                @if ($food->isNotEmpty())
                    <p class="small text-secondary mt-3 mb-0"><i class="bi bi-cup-straw me-1"></i>Bắp nước được in thành một vé riêng, khách đưa vé đó ở quầy bắp nước.</p>
                @endif

                @unless ($blocker)
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <button type="submit" class="btn btn-red btn-lg"><i class="bi bi-printer me-1"></i>{{ $booking->tickets_printed_at ? 'In lại vé giấy' : 'In vé giấy' }}</button>
                        @if ($booking->tickets_printed_at)
                            <a href="{{ route('staff.bookings.tickets', $booking) }}" target="_blank" class="btn btn-outline-light btn-lg">Xem vé đã in</a>
                        @endif
                    </div>
                    @if ($toCheck->isNotEmpty())
                        <div class="form-check mt-3">
                            <input class="form-check-input" type="checkbox" name="extra_collected" value="1" id="extra-collected" @checked(old('extra_collected'))>
                            <label class="form-check-label" for="extra-collected">Đã thu đủ tiền chênh lệch (chỉ cần đánh dấu khi có vé chọn "Không đúng")</label>
                        </div>
                        <div class="form-text">Chọn kết quả kiểm tra cho từng vé ưu đãi trước khi in. Khách không chịu trả tiền chênh lệch thì không in vé. Tiền thu thêm được ghi vào ca của bạn.</div>
                    @endif
                @endunless
            </form>
        </div>
    </div>
</div>
@if (session('print_tickets'))
    <script>window.addEventListener('load', () => window.open(@json(route('staff.bookings.tickets', $booking)), '_blank'));</script>
@endif
@endsection
