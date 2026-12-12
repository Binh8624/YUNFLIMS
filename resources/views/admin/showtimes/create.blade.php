@extends('layouts.app')

@section('title', 'Thêm suất chiếu - YUNFLIMS')

@section('content')
<div class="container py-5" style="max-width: 800px">
    <h2 class="fw-bold mb-4">THÊM SUẤT CHIẾU</h2>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($movies->isEmpty())
        <div class="alert alert-warning">
            Chưa có phim. Hãy thêm phim trong mục Quản lý phim trước.
        </div>
    @endif

    @if ($rooms->isEmpty())
        <div class="alert alert-warning">
            Chưa có phòng chiếu đang hoạt động. Hãy kiểm tra dữ liệu rạp và phòng.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.showtimes.store') }}">
        @csrf

        <div class="mb-3">
            <label class="form-label">Phim *</label>

            <select name="movie_id" class="form-select" required>
                <option value="">-- Chọn phim --</option>

                @foreach ($movies as $movie)
                    <option
                        value="{{ $movie->id }}"
                        data-format-id="{{ $movie->format_id }}"
                        @selected(old('movie_id') == $movie->id)
                    >
                        {{ $movie->title }} — {{ $movie->format?->name }}
                    </option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Rạp và phòng chiếu *</label>

            <select name="room_id" class="form-select" required>
                <option value="">-- Chọn phòng --</option>

                @foreach ($rooms as $room)
                    <option
                        value="{{ $room->id }}"
                        data-format-id="{{ $room->format_id }}"
                        @selected(old('room_id') == $room->id)
                    >
                        {{ $room->cinema->name }} — {{ $room->room_code }} — {{ $room->name }} ({{ $room->format?->name }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="mb-3">
            <label class="form-label">Định dạng *</label>
            <select name="format_id" class="form-select" required>
                <option value="">-- Chọn định dạng --</option>
                @foreach ($formats as $format)
                    <option value="{{ $format->id }}" @selected(old('format_id') == $format->id)>{{ $format->name }}</option>
                @endforeach
            </select>
            <small class="text-secondary">Định dạng được xác định theo phim; chỉ các phòng tương thích mới khả dụng.</small>
        </div>

        <div class="row g-3">
            <div class="col-md-6">
                <label for="starts_on" class="form-label">Ngày chiếu *</label>
                <input
                    type="date"
                    id="starts_on"
                    name="starts_on"
                    class="form-control"
                    min="{{ now()->toDateString() }}"
                    value="{{ old('starts_on') }}"
                    required
                >
            </div>

            <div class="col-md-6">
                <label for="starts_time" class="form-label">Giờ bắt đầu *</label>
                <input
                    type="time"
                    id="starts_time"
                    name="starts_time"
                    class="form-control"
                    value="{{ old('starts_time') }}"
                    required
                >
            </div>
        </div>
        <div class="mt-2 mb-3">
            <label for="ends_at" class="form-label">Thời gian kết thúc (tự tính theo thời lượng phim)</label>
            <input type="datetime-local" id="ends_at" class="form-control" readonly>
        </div>

        <div class="mb-3">
            <label class="form-label">Khung giờ còn trống</label>
            <div id="available-slots" class="d-flex flex-wrap gap-2">
                <span class="text-secondary">Chọn phim, phòng và ngày để xem khung giờ.</span>
            </div>
            <div id="day-type-note" class="small text-secondary mt-2"></div>
        </div>

        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" id="is_special" name="is_special" value="1" @checked(old('is_special'))>
            <label class="form-check-label" for="is_special">Suất chiếu đặc biệt</label>
        </div>

        <div class="mb-4">
            <label class="form-label">Trạng thái *</label>

            <select name="status" class="form-select" required>
                <option
                    value="scheduled"
                    @selected(old('status', 'scheduled') === 'scheduled')
                >
                    Đã lên lịch
                </option>

                <option
                    value="cancelled"
                    @selected(old('status') === 'cancelled')
                >
                    Đã hủy
                </option>
            </select>
        </div>

        <button type="submit" class="btn btn-red">
            Lưu suất chiếu
        </button>

        <a
            href="{{ route('admin.showtimes.index') }}"
            class="btn btn-outline-light ms-2"
        >
            Quay lại
        </a>
    </form>
</div>
<script>
    const movieDurations = @json($movies->pluck('duration', 'id'));
    const movieSelect = document.querySelector('[name="movie_id"]');
    const startsOnInput = document.querySelector('[name="starts_on"]');
    const startsTimeInput = document.querySelector('[name="starts_time"]');
    const endsInput = document.querySelector('#ends_at');
    const roomSelect = document.querySelector('[name="room_id"]');
    const formatSelect = document.querySelector('[name="format_id"]');
    const slotsContainer = document.querySelector('#available-slots');
    const dayTypeNote = document.querySelector('#day-type-note');

    async function loadAvailableSlots() {
        slotsContainer.innerHTML = '<span class="text-secondary">Đang tải khung giờ...</span>';
        dayTypeNote.textContent = '';
        if (!movieSelect.value || !roomSelect.value || !startsOnInput.value) {
            slotsContainer.innerHTML = '<span class="text-secondary">Chọn phim, phòng và ngày để xem khung giờ.</span>';
            return;
        }
        const params = new URLSearchParams({
            movie_id: movieSelect.value,
            room_id: roomSelect.value,
            date: startsOnInput.value,
        });
        const response = await fetch(`{{ route('admin.showtimes.available-slots') }}?${params}`, {
            headers: {'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}
        });
        if (!response.ok) {
            slotsContainer.innerHTML = '<span class="text-danger">Không thể tải khung giờ.</span>';
            return;
        }
        const data = await response.json();
        slotsContainer.innerHTML = '';
        if (!data.slots.length) {
            slotsContainer.innerHTML = '<span class="text-warning">Không còn khung giờ trống trong ngày này.</span>';
        }
        data.slots.forEach((slot) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'btn btn-sm btn-outline-light';
            button.textContent = slot.label;
            button.addEventListener('click', () => {
                startsTimeInput.value = slot.time;
                updateEndTime();
                slotsContainer.querySelectorAll('button').forEach((item) => item.classList.remove('active'));
                button.classList.add('active');
            });
            slotsContainer.appendChild(button);
        });
        dayTypeNote.textContent = data.is_holiday
            ? 'Ngày được xác định là ngày lễ.'
            : (data.is_weekend ? 'Ngày được xác định là cuối tuần.' : 'Ngày thường.');
    }

    function updateCompatibleRooms() {
        const selectedMovie = movieSelect.selectedOptions[0];
        const formatId = selectedMovie?.dataset.formatId || '';
        formatSelect.value = formatId;
        Array.from(formatSelect.options).forEach((option) => {
            if (option.value) option.disabled = option.value !== formatId;
        });

        Array.from(roomSelect.options).forEach((option) => {
            if (!option.value) return;
            const compatible = formatId !== '' && option.dataset.formatId === formatId;
            option.hidden = !compatible;
            option.disabled = !compatible;
        });

        if (roomSelect.selectedOptions[0]?.disabled) {
            roomSelect.value = '';
        }
    }

    function updateEndTime() {
        const duration = Number(movieDurations[movieSelect.value] || 0);
        const start = new Date(`${startsOnInput.value}T${startsTimeInput.value}`);
        if (!duration || Number.isNaN(start.getTime())) {
            endsInput.value = '';
            return;
        }
        start.setMinutes(start.getMinutes() + duration);
        const local = new Date(start.getTime() - start.getTimezoneOffset() * 60000);
        endsInput.value = local.toISOString().slice(0, 16);
    }

    movieSelect.addEventListener('change', updateEndTime);
    movieSelect.addEventListener('change', updateCompatibleRooms);
    startsOnInput.addEventListener('change', updateEndTime);
    startsOnInput.addEventListener('change', loadAvailableSlots);
    startsTimeInput.addEventListener('change', updateEndTime);
    movieSelect.addEventListener('change', loadAvailableSlots);
    roomSelect.addEventListener('change', loadAvailableSlots);
    updateCompatibleRooms();
</script>
@endsection