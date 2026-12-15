@extends('layouts.app')

@section('title', 'Chọn ghế - YUNFLIMS')

@section('content')
<div class="container py-5">
    <div class="booking-step">
        <span class="booking-step-number">02</span>
        <div>
            <span class="hero-kicker">ĐẶT VÉ</span>
            <h1 class="h3 mb-0 mt-1">Chọn ghế yêu thích</h1>
        </div>
    </div>

    {{-- Thông tin suất chiếu gọn để sơ đồ ghế hiện ngay trong màn hình đầu, nhất là trên điện thoại. --}}
    <div class="seat-showtime-summary cinema-panel mb-3">
        <div class="fw-bold seat-showtime-title">{{ $showtime->movie->title }}</div>
        <div class="small text-secondary">
            {{ $showtime->room->cinema->name ?? 'YUNFLIMS' }} · {{ $showtime->room->name }}
            · <span class="text-white">{{ $showtime->starts_at->format('H:i d/m/Y') }}</span>
            · {{ $showtime->format?->name ?? $showtime->room->format?->name ?? '2D' }}
        </div>
    </div>

    @include('bookings.partials.hold-countdown', [
        'active' => (bool) $activeHold,
        'remainingSeconds' => $holdRemainingSeconds,
    ])

    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="seat-legend-bar mb-3" aria-label="Chú thích ghế và giá">
        @foreach (['standard' => 'Thường', 'vip' => 'VIP', 'couple' => 'Đôi'] as $seatType => $seatLabel)
            @if ($seat = $seats->firstWhere('seat_type', $seatType))
                <span class="seat-legend-item"><span class="seat seat-swatch {{ $seatType }}"></span>{{ $seatLabel }} <strong>{{ number_format($priceMap[$seat->id], 0, ',', '.') }} đ</strong></span>
            @endif
        @endforeach
        <span class="seat-legend-item"><span class="seat seat-swatch selected"></span>Đang chọn</span>
        <span class="seat-legend-item"><span class="seat seat-swatch held"></span>Người khác đang giữ</span>
        <span class="seat-legend-item"><span class="seat seat-swatch booked"></span>Đã bán</span>
        <span class="seat-legend-item"><span class="seat seat-swatch inactive"></span>Khóa / hỏng</span>
    </div>

    <div class="text-center mb-4 px-3">
        <div class="seat-screen mx-auto">
            <div class="seat-screen-logo" aria-label="YUNFLIMS">
                YUNFLIMS<span>.</span>
            </div>
            <div class="seat-screen-label">MÀN HÌNH</div>
        </div>
    </div>

    <form method="POST"
          action="{{ route('bookings.store', $showtime) }}">
        @csrf

        <div id="seat-map" class="seat-map-scroll" aria-label="Sơ đồ ghế, có thể cuộn ngang trên màn hình nhỏ">
            <div class="seat-map">
                @foreach ($seats->groupBy('row_number') as $rowNumber => $rowSeats)
                    <div class="d-flex flex-nowrap justify-content-center align-items-center gap-2 mb-2 seat-row">
                <span class="text-secondary me-2 seat-row-label">{{ chr(64 + (int) $rowNumber) }}</span>
                @php
                    $previousSeatNumber = null;
                @endphp
                @foreach ($rowSeats as $seat)
                    @php
                        $booked = in_array($seat->id, $bookedSeatIds);
                        $held = in_array($seat->id, $heldSeatIds);
                        $status = ! $seat->is_active ? 'inactive' : ($booked ? 'booked' : ($held ? 'held' : 'available'));
                        $seatLabel = $seat->seat_code ?: (chr(64 + (int) $seat->row_number).$seat->seat_number);
                        $seatGap = $previousSeatNumber === null ? 0 : max(0, $seat->seat_number - $previousSeatNumber - 1);
                    @endphp

                    <label class="seat-label" style="--seat-gap: {{ $seatGap }}" title="Hàng {{ chr(64 + (int) $seat->row_number) }}, ghế {{ $seat->seat_number }} · {{ \App\Support\Labels::seatType($seat->seat_type) }} · {{ number_format($priceMap[$seat->id], 0, ',', '.') }} đ">
                        <input
                            type="checkbox"
                            name="seats[]"
                            value="{{ $seat->id }}"
                            class="seat-checkbox"
                            data-price="{{ $priceMap[$seat->id] }}"
                            data-row="{{ $seat->row_number }}"
                            data-position="{{ $seat->seat_number }}"
                            data-seat-type="{{ $seat->seat_type }}"
                            data-seat-label="{{ $seatLabel }}"
                            data-status="{{ $status }}"
                            aria-label="Hàng {{ chr(64 + (int) $seat->row_number) }}, ghế {{ $seat->seat_number }}, {{ \App\Support\Labels::seatType($seat->seat_type) }}, {{ ['available' => 'còn trống', 'booked' => 'đã bán', 'held' => 'đang được giữ', 'inactive' => 'tạm ngưng'][$status] ?? $status }}, {{ number_format($priceMap[$seat->id], 0, ',', '.') }} đồng"
                            {{ in_array($status, ['booked', 'inactive']) ? 'disabled' : '' }}
                            {{ in_array($seat->id, $ownHeldSeatIds) || in_array($seat->id, old('seats', [])) ? 'checked' : '' }}
                        >

                        <span class="seat {{ $status }} {{ $seat->seat_type }}">
                            {{ $seatLabel }}
                        </span>
                    </label>
                    @php($previousSeatNumber = $seat->seat_number)
                @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        <div id="selection-feedback" class="alert d-none" role="status" aria-live="polite"></div>
        <div id="selected-seats" class="selected-seats mb-3" aria-live="polite">
            <span class="text-secondary">Chưa chọn ghế</span>
        </div>

        <div class="booking-total-bar">
            <div>
                <p>Tổng tiền</p>
                <strong id="total">0 đ</strong>
                <span id="selected-count" class="small text-secondary ms-2">0 ghế</span>
            </div>
            <button type="submit" class="btn btn-danger px-5" id="submit-booking" data-hold-submit>
                Xác nhận đặt vé
            </button>
        </div>
    </form>
</div>

<script>
    const checkboxes = document.querySelectorAll('.seat-checkbox');
    const totalElement = document.getElementById('total');
    const selectedList = document.getElementById('selected-seats');
    const selectedCountElement = document.getElementById('selected-count');
    const feedbackElement = document.getElementById('selection-feedback');
    const bookingForm = document.querySelector('form[action="{{ route('bookings.store', $showtime) }}"]');
    const submitButton = document.getElementById('submit-booking');
    const csrfToken = bookingForm.querySelector('[name="_token"]').value;
    const availabilityUrl = @json(route('bookings.seats.check', $showtime));
    const seatStatusUrl = @json(route('bookings.seats.status', $showtime));
    let acceptedSelection = [];
    let checkingSelection = false;
    let refreshingSeatMap = false;
    let refreshErrorShown = false;

    function updateTotal() {
        let total = 0;
        const selected = [];

        checkboxes.forEach(function (checkbox) {
            if (checkbox.checked) {
                total += Number(checkbox.dataset.price);
                selected.push(checkbox);
            }
        });

        totalElement.textContent =
            total.toLocaleString('vi-VN') + ' đ';
        selectedCountElement.textContent = selected.length + ' ghế';
        submitButton.disabled = selected.length === 0 || checkingSelection
            || document.querySelector('[data-hold-timer]')?.classList.contains('is-expired');
        selectedList.replaceChildren();

        if (selected.length === 0) {
            const emptyMessage = document.createElement('span');
            emptyMessage.className = 'text-secondary';
            emptyMessage.textContent = 'Chưa chọn ghế';
            selectedList.append(emptyMessage);
            return;
        }

        selected.forEach(function (checkbox) {
            const seat = document.createElement('span');
            seat.className = 'badge bg-success px-3 py-2';
            seat.textContent = checkbox.dataset.seatLabel;
            selectedList.append(seat);
        });
    }

    function showFeedback(message) {
        feedbackElement.replaceChildren();
        feedbackElement.className = 'alert alert-warning';
        const text = document.createElement('span');
        text.textContent = message;
        feedbackElement.append(text);

        feedbackElement.classList.remove('d-none');
    }

    function sessionProblemMessage(response) {
        if (response.status === 401) return 'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại để tiếp tục chọn ghế.';
        if (response.status === 419) return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang để tiếp tục.';
        if (response.status === 429) return 'Bạn thao tác quá nhanh. Vui lòng đợi vài giây rồi thử lại.';
        if (response.status >= 500) return 'Lỗi máy chủ khi xử lý ghế. Vui lòng thử lại sau.';
        return null;
    }

    function clearFeedback() {
        feedbackElement.replaceChildren();
        feedbackElement.className = 'alert d-none';
    }

    function setSelection(seatIds) {
        const selected = new Set(seatIds.map(Number));
        checkboxes.forEach((checkbox) => {
            checkbox.checked = selected.has(Number(checkbox.value))
                && !['booked', 'held', 'inactive'].includes(checkbox.dataset.status);
        });
        updateTotal();
    }

    function updateUnavailableSeats(unavailableSeats) {
        Object.entries(unavailableSeats || {}).forEach(([seatId, status]) => {
            const checkbox = document.querySelector(`.seat-checkbox[value="${seatId}"]`);
            if (!checkbox) return;
            checkbox.checked = false;
            checkbox.disabled = status !== 'available';
            checkbox.dataset.status = status;
            checkbox.nextElementSibling.classList.remove('available', 'held', 'booked');
            checkbox.nextElementSibling.classList.add(status);
        });
    }

    function updateSeatStatuses(seatStatuses) {
        const lostSeats = [];

        Object.entries(seatStatuses || {}).forEach(([seatId, status]) => {
            const checkbox = document.querySelector(`.seat-checkbox[value="${seatId}"]`);
            if (!checkbox) return;

            if (checkbox.checked && status !== 'available') {
                lostSeats.push({
                    label: checkbox.dataset.seatLabel,
                    status: status,
                });
                checkbox.checked = false;
            }

            checkbox.dataset.status = status;
            checkbox.disabled = status !== 'available';
            checkbox.nextElementSibling.classList.remove('available', 'held', 'booked', 'inactive');
            checkbox.nextElementSibling.classList.add(status);
        });

        if (lostSeats.length) {
            const lostSeat = lostSeats[0];
            acceptedSelection = acceptedSelection.filter((seatId) => {
                const checkbox = document.querySelector(`.seat-checkbox[value="${seatId}"]`);
                return checkbox && checkbox.dataset.status === 'available';
            });
            showFeedback(lostSeat.status === 'booked'
                ? `Ghế ${lostSeat.label} vừa có người khác đặt, vui lòng chọn ghế khác.`
                : lostSeat.status === 'held'
                    ? `Ghế ${lostSeat.label} đang được khách khác giữ, vui lòng chọn ghế khác.`
                    : `Ghế ${lostSeat.label} hiện không khả dụng.`);
        }

        setSelection(acceptedSelection);
    }

    async function refreshSeatMap() {
        if (refreshingSeatMap || checkingSelection || document.hidden) return;

        refreshingSeatMap = true;
        try {
            const response = await fetch(seatStatusUrl, {
                headers: { 'Accept': 'application/json' },
            });
            const sessionMessage = sessionProblemMessage(response);
            if (sessionMessage) {
                showFeedback(sessionMessage);
                refreshErrorShown = true;
                return;
            }
            const result = await response.json();

            if (!response.ok || !result.valid) {
                checkboxes.forEach((checkbox) => {
                    checkbox.checked = false;
                    checkbox.disabled = true;
                });
                acceptedSelection = [];
                updateTotal();
                showFeedback(result.message || 'Suất chiếu không còn mở bán. Vui lòng chọn suất khác.');
                return;
            }

            updateSeatStatuses(result.seatStatuses);
            if (result.hold && window.YunflimsHoldCountdown) {
                window.YunflimsHoldCountdown.start(result.hold.remaining_seconds);
            }
            if (refreshErrorShown) {
                clearFeedback();
                refreshErrorShown = false;
            }
        } catch (error) {
            showFeedback(error instanceof TypeError
                ? 'Mất kết nối khi cập nhật sơ đồ ghế. Vui lòng kiểm tra mạng và thử lại.'
                : 'Lỗi máy chủ khi cập nhật sơ đồ ghế. Vui lòng thử lại sau.');
            refreshErrorShown = true;
        } finally {
            refreshingSeatMap = false;
        }
    }

    async function validateSelection(seatIds) {
        const normalizedSeatIds = [...new Set(seatIds.map(Number))];
        if (normalizedSeatIds.length > 10) {
            setSelection(acceptedSelection);
            showFeedback('Mỗi lần chỉ được đặt tối đa 10 ghế.');
            return false;
        }

        checkingSelection = true;
        document.getElementById('seat-map').setAttribute('aria-busy', 'true');
        updateTotal();

        try {
            const response = await fetch(availabilityUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({ seats: normalizedSeatIds }),
            });
            const sessionMessage = sessionProblemMessage(response);
            if (sessionMessage) throw new Error(sessionMessage);
            const result = await response.json();

            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0]
                    || result.message
                    || 'Không thể kiểm tra ghế lúc này. Vui lòng thử lại sau.';
                throw new Error(message);
            }

            if (result.hold) {
                if (window.YunflimsHoldCountdown) {
                    window.YunflimsHoldCountdown.start(result.hold.remaining_seconds);
                } else {
                    window.addEventListener('yunflims-hold-countdown-ready', () => {
                        window.YunflimsHoldCountdown.start(result.hold.remaining_seconds);
                    }, { once: true });
                }
            }

            if (result.valid && result.hold === null && window.YunflimsHoldCountdown?.stop) {
                window.YunflimsHoldCountdown.stop();
            }

            updateUnavailableSeats(result.unavailableSeats);
            if (!result.valid) {
                if (result.showtimeAvailable === false) {
                    checkboxes.forEach((checkbox) => {
                        checkbox.checked = false;
                        checkbox.disabled = true;
                    });
                    acceptedSelection = [];
                    updateTotal();
                }
                const unavailableIds = Object.keys(result.unavailableSeats || {}).map(Number);
                acceptedSelection = acceptedSelection.filter((seatId) => !unavailableIds.includes(seatId));
                setSelection(acceptedSelection);
                showFeedback(result.message || 'Không thể chọn các vị trí này.');
                return false;
            }

            normalizedSeatIds.forEach((seatId) => {
                const checkbox = document.querySelector(`.seat-checkbox[value="${seatId}"]`);
                if (!checkbox) return;
                checkbox.dataset.status = 'available';
                checkbox.nextElementSibling.classList.remove('held');
                checkbox.nextElementSibling.classList.add('available');
            });
            acceptedSelection = normalizedSeatIds;
            setSelection(acceptedSelection);
            if (result.promotionNotice) {
                showFeedback(result.promotionNotice);
            } else {
                clearFeedback();
            }
            return true;
        } catch (error) {
            setSelection(acceptedSelection);
            showFeedback(error instanceof TypeError
                ? 'Mất kết nối khi kiểm tra ghế. Vui lòng kiểm tra mạng và thử lại.'
                : (error.name === 'SyntaxError'
                    ? 'Lỗi máy chủ khi kiểm tra ghế. Vui lòng thử lại sau.'
                    : (error.message || 'Lỗi máy chủ khi kiểm tra ghế. Vui lòng thử lại sau.')));
            return false;
        } finally {
            checkingSelection = false;
            document.getElementById('seat-map').removeAttribute('aria-busy');
            updateTotal();
        }
    }

    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', function () {
            if (checkingSelection) {
                setSelection(acceptedSelection);
                return;
            }

            validateSelection(Array.from(document.querySelectorAll('.seat-checkbox:checked'))
                .map((seat) => Number(seat.value)));
        });
    });

    bookingForm.addEventListener('submit', (event) => {
        if (checkingSelection || acceptedSelection.length === 0) {
            event.preventDefault();
            return;
        }
        setSelection(acceptedSelection);
    });

    const initialSelection = Array.from(document.querySelectorAll('.seat-checkbox:checked'))
        .map((seat) => Number(seat.value));
    setSelection([]);
    if (initialSelection.length) validateSelection(initialSelection);
    else updateTotal();

    // Đồng bộ gần thời gian thực: 5 giây/lần khi tab đang mở.
    window.setInterval(refreshSeatMap, 5000);
    document.addEventListener('visibilitychange', refreshSeatMap);
</script>
@endsection