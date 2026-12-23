@extends('layouts.manage')

@section('title', 'Tạo lịch tự động - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="mb-4"><h1 class="h2 fw-bold mb-1">Tạo suất chiếu tự động</h1><p class="text-secondary mb-0">Tạo lịch liên tiếp trong một ngày hoặc dùng cách lập lịch hàng loạt hiện tại. Suất chiếu không vượt quá giờ hoạt động và không ghi đè lịch có sẵn.</p></div>
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    <div class="card bg-dark border-secondary mb-4"><div class="card-body">
        <form method="POST" action="{{ route('admin.showtimes.auto.preview') }}" class="row g-3">@csrf
            <div class="col-md-6"><label class="form-label">Phim</label><select name="movie_id" class="form-select" required><option value="">Chọn phim</option>@foreach ($movies as $movie)<option value="{{ $movie->id }}" data-format-id="{{ $movie->format_id }}" data-format-ids="{{ $movie->formats->pluck('id')->push($movie->format_id)->filter()->unique()->implode(',') }}" @selected(old('movie_id') == $movie->id)>{{ $movie->title }} · {{ $movie->duration }} phút ({{ $movie->formats->pluck('name')->push($movie->format?->name)->filter()->unique()->implode(', ') }})</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label">Định dạng</label><select name="format_id" class="form-select" required><option value="">Chọn định dạng</option>@foreach ($formats as $format)<option value="{{ $format->id }}" @selected(old('format_id') == $format->id)>{{ $format->name }}</option>@endforeach</select></div>
            <div class="col-md-3"><label class="form-label">Ngày chiếu</label><input type="date" name="starts_on" min="{{ now()->toDateString() }}" value="{{ old('starts_on', now()->toDateString()) }}" class="form-control" required></div>
            <div class="col-md-3" id="ends-on-field"><label class="form-label">Ngày kết thúc</label><input type="date" name="ends_on" min="{{ now()->toDateString() }}" value="{{ old('ends_on', now()->toDateString()) }}" class="form-control"></div>
            <div class="col-md-6 d-flex align-items-end">
                <div class="small text-secondary pb-2">
                    <i class="bi bi-tag"></i> Giá vé tự tính theo @can('manage-pricing')<a href="{{ route('admin.pricing.index') }}" class="link-light">Quy tắc giá vé</a>@else Quy tắc giá vé (do admin đặt)@endcan (ngày thường, cuối tuần, ngày lễ). Giá dự kiến hiện trong phần xem trước.
                </div>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="daily_fill" id="daily-fill" value="1" @checked(old('daily_fill'))>
                    <label class="form-check-label" for="daily-fill">Tự động tạo các suất liên tiếp trong một phòng/ngày</label>
                </div>
            </div>
            <div class="col-md-4 daily-fill-field" @if (!old('daily_fill')) hidden @endif>
                <label class="form-label" for="daily-start-time">Giờ bắt đầu suất đầu tiên</label>
                <input type="time" id="daily-start-time" name="daily_start_time" value="{{ old('daily_start_time', '08:00') }}" class="form-control">
            </div>
            <div class="col-md-4 daily-fill-field" @if (!old('daily_fill')) hidden @endif>
                <label class="form-label" for="break-minutes">Khoảng nghỉ giữa hai suất (phút)</label>
                <input type="number" id="break-minutes" name="break_minutes" value="{{ old('break_minutes', 30) }}" min="10" max="180" class="form-control">
            </div>
            <div class="col-md-4 daily-fill-field d-flex align-items-end" @if (!old('daily_fill')) hidden @endif>
                <small class="text-secondary pb-2">Giờ hoạt động: {{ $openingTime }}–{{ $closingTime }} (giờ Việt Nam)</small>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="auto_allocate" id="auto-allocate" value="1" @checked(old('auto_allocate'))>
                    <label class="form-check-label" for="auto-allocate">
                        Tự động chọn một phòng tương thích còn trống cho mỗi ngày và khung giờ
                    </label>
                </div>
                <small class="text-secondary">Hệ thống xếp lần lượt theo thứ tự phòng, kiểm tra lịch hiện có và giữ khoảng nghỉ tối thiểu 15 phút. Tích chọn phòng bên dưới để chỉ xếp trong các phòng đó; không tích phòng nào thì xếp trong tất cả phòng phù hợp.</small>
            </div>
            <div class="col-12" id="manual-room-selection">
                <fieldset>
                    <legend class="form-label" id="room-legend">Phòng tương thích</legend>
                    <div class="row g-2">
                        @foreach ($rooms as $room)
                            <div class="col-sm-6 col-xl-4">
                                <label class="schedule-choice w-100 room-format-option" data-format-id="{{ $room->format_id }}" data-format-ids="{{ $room->formats->pluck('id')->push($room->format_id)->filter()->unique()->implode(',') }}">
                                    <input
                                        class="schedule-choice-input"
                                        type="checkbox"
                                        name="room_ids[]"
                                        value="{{ $room->id }}"
                                        @checked(in_array($room->id, old('room_ids', [])))
                                    >
                                    <span class="schedule-choice-card">
                                        <span class="d-block text-warning fw-semibold">{{ $room->cinema->name }}</span>
                                        <span class="d-block mt-1">{{ $room->room_code }} — {{ $room->name }}</span>
                                        <span class="d-block mt-2"><span class="badge bg-secondary">{{ $room->format?->name }}</span></span>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
            </div>
            <div class="col-12" id="bulk-time-selection">
                <fieldset>
                    <legend class="form-label">Khung giờ bắt đầu</legend>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach (['09:00', '12:00', '15:00', '18:00', '21:00'] as $time)
                            <label class="schedule-choice">
                                <input
                                    class="schedule-choice-input"
                                    type="checkbox"
                                    name="times[]"
                                    value="{{ $time }}"
                                    @checked(in_array($time, old('times', [])))
                                >
                                <span class="schedule-time">{{ $time }}</span>
                            </label>
                        @endforeach
                    </div>
                    <small class="text-secondary d-block mt-2">Lịch hàng loạt: tối đa 31 ngày, 10 phòng ở chế độ thủ công và 8 khung giờ mỗi ngày.</small>
                </fieldset>
            </div>
            <div class="col-12"><button class="btn btn-outline-light">Xem trước lịch</button></div>
        </form>
    </div></div>

    @php($schedulePlan = $result ?? $preview)
    @if ($schedulePlan)
        <div class="card bg-dark border-secondary"><div class="card-body">
            <h2 class="h5">{{ $result ? 'Kết quả tạo lịch' : 'Xem trước: '.$schedulePlan['count'].' suất có thể tạo' }}</h2>
            <p class="text-secondary">
                @if ($result)
                    Tạo thành công {{ $schedulePlan['count'] }} suất; bỏ qua {{ count($schedulePlan['skipped']) }} suất.
                @elseif (old('daily_fill'))
                    Tạo liên tiếp trong phòng đã chọn, nghỉ {{ old('break_minutes', 30) }} phút giữa hai suất; giờ hoạt động {{ $openingTime }}–{{ $closingTime }}.
                @elseif (old('auto_allocate'))
                    Mỗi ngày/khung giờ được gán tối đa một phòng phù hợp.
                @else
                    Mỗi khung giờ được tạo ở từng phòng đã chọn.
                @endif
                @unless ($result) Bỏ qua {{ count($schedulePlan['skipped']) }} suất; xem nguyên nhân trong bảng. Khi bấm lưu, hệ thống kiểm tra lại một lần nữa để tránh trùng suất. @endunless
            </p>
            <div class="table-responsive mb-3"><table class="table table-dark table-sm"><thead><tr><th>Rạp / phòng</th><th>Bắt đầu</th><th>Kết thúc</th><th>Loại ngày</th><th>Giá dự kiến (thường / VIP / đôi)</th><th>Trạng thái</th></tr></thead><tbody>
                @foreach ($schedulePlan['accepted'] as $slot)<tr><td>{{ $slot['cinema_name'] }} / {{ $slot['room_name'] }}</td><td>{{ \Illuminate\Support\Carbon::parse($slot['starts_at'])->format('d/m/Y H:i') }}</td><td>{{ \Illuminate\Support\Carbon::parse($slot['ends_at'])->format('H:i') }}</td><td>{{ $slot['day_label'] ?? '' }}</td><td>@isset($slot['prices']){{ number_format($slot['prices']['standard'], 0, ',', '.') }}đ / {{ number_format($slot['prices']['vip'], 0, ',', '.') }}đ / {{ number_format($slot['prices']['couple'], 0, ',', '.') }}đ@endisset</td><td class="text-success">{{ $result ? 'Đã tạo' : 'Có thể tạo' }}</td></tr>@endforeach
                @foreach ($schedulePlan['skipped'] as $slot)<tr><td>{{ $slot['cinema_name'] }} / {{ $slot['room_name'] }}</td><td>{{ \Illuminate\Support\Carbon::parse($slot['starts_at'])->format('d/m/Y H:i') }}</td><td>{{ \Illuminate\Support\Carbon::parse($slot['ends_at'])->format('H:i') }}</td><td></td><td></td><td class="text-warning">{{ $slot['skip_reason'] ?? 'Bỏ qua do trùng lịch hoặc chưa đủ thời gian nghỉ.' }}</td></tr>@endforeach
            </tbody></table></div>
            @unless ($result)
                <form method="POST" action="{{ route('admin.showtimes.auto.store') }}">@csrf
                    @foreach (['movie_id', 'format_id', 'starts_on', 'ends_on', 'daily_start_time', 'break_minutes'] as $field)<input type="hidden" name="{{ $field }}" value="{{ old($field) }}">@endforeach
                    @if (old('daily_fill'))<input type="hidden" name="daily_fill" value="1">@endif
                    @if (old('auto_allocate'))<input type="hidden" name="auto_allocate" value="1">@endif
                    @foreach (old('room_ids', []) as $roomId)<input type="hidden" name="room_ids[]" value="{{ $roomId }}">@endforeach
                    @foreach (old('times', []) as $time)<input type="hidden" name="times[]" value="{{ $time }}">@endforeach
                    <button class="btn btn-red" {{ $schedulePlan['count'] === 0 ? 'disabled' : '' }}>Tạo {{ $schedulePlan['count'] }} suất chiếu</button>
                </form>
            @endunless
        </div></div>
    @endif
</div>

<script>
    const movieSelect = document.querySelector('[name="movie_id"]');
    const formatSelect = document.querySelector('[name="format_id"]');
    const roomChoices = document.querySelectorAll('.room-format-option');
    const autoAllocate = document.querySelector('#auto-allocate');
    const manualRoomSelection = document.querySelector('#manual-room-selection');
    const dailyFill = document.querySelector('#daily-fill');
    const dailyFields = document.querySelectorAll('.daily-fill-field');
    const bulkTimeSelection = document.querySelector('#bulk-time-selection');
    const endsOnField = document.querySelector('#ends-on-field');

    function updateScheduleFormats() {
        const isDailyFill = dailyFill.checked;
        if (isDailyFill) autoAllocate.checked = false;
        const movieOption = movieSelect.selectedOptions[0];
        const movieFormatIds = (movieOption?.dataset.formatIds || '').split(',').filter(Boolean);
        // Giữ định dạng đang chọn nếu phim hỗ trợ, nếu không thì chọn định dạng chính của phim.
        if (!movieFormatIds.includes(formatSelect.value)) {
            formatSelect.value = movieOption?.dataset.formatId || movieFormatIds[0] || '';
        }
        const formatId = formatSelect.value;
        Array.from(formatSelect.options).forEach((option) => {
            if (option.value) option.disabled = !movieFormatIds.includes(option.value);
        });
        roomChoices.forEach((choice) => {
            const compatible = formatId !== '' && (choice.dataset.formatIds || choice.dataset.formatId).split(',').includes(formatId);
            choice.hidden = !compatible;
            const input = choice.querySelector('input');
            input.disabled = !compatible;
            if (!compatible) input.checked = false;
        });
        autoAllocate.disabled = isDailyFill;
        document.querySelector('#room-legend').textContent = autoAllocate.checked
            ? 'Chỉ xếp vào các phòng này (không tích phòng nào = tất cả phòng phù hợp)'
            : 'Phòng tương thích';
        dailyFields.forEach((field) => field.hidden = !isDailyFill);
        bulkTimeSelection.hidden = isDailyFill;
        endsOnField.hidden = isDailyFill;
        document.querySelector('[name="ends_on"]').required = !isDailyFill;
        document.querySelectorAll('[name="times[]"]').forEach((input) => input.disabled = isDailyFill);
        document.querySelector('[name="daily_start_time"]').required = isDailyFill;
        document.querySelector('[name="break_minutes"]').required = isDailyFill;
        if (isDailyFill) {
            const checkedRooms = Array.from(manualRoomSelection.querySelectorAll('input[name="room_ids[]"]:checked'));
            checkedRooms.slice(1).forEach((input) => input.checked = false);
        }
    }

    movieSelect.addEventListener('change', () => { formatSelect.value = ''; updateScheduleFormats(); });
    formatSelect.addEventListener('change', updateScheduleFormats);
    autoAllocate.addEventListener('change', updateScheduleFormats);
    dailyFill.addEventListener('change', updateScheduleFormats);
    manualRoomSelection.addEventListener('change', (event) => {
        if (dailyFill.checked && event.target.matches('input[name="room_ids[]"]') && event.target.checked) {
            manualRoomSelection.querySelectorAll('input[name="room_ids[]"]').forEach((input) => {
                if (input !== event.target) input.checked = false;
            });
        }
    });
    updateScheduleFormats();
</script>

<style>
    .schedule-choice {
        display: inline-flex;
        position: relative;
        cursor: pointer;
    }

    .schedule-choice-input {
        position: absolute;
        width: 1px;
        height: 1px;
        opacity: 0;
    }

    .schedule-choice-card,
    .schedule-time {
        display: block;
        padding: .7rem .9rem;
        color: #3c5348;
        background: #fff;
        border: 1px solid #cfd8d0;
        border-radius: 8px;
        transition: border-color .15s ease, background-color .15s ease, color .15s ease;
    }

    .schedule-choice-card {
        min-height: 100%;
    }

    .schedule-choice:hover .schedule-choice-card,
    .schedule-choice:hover .schedule-time {
        border-color: var(--ys-thread);
    }

    .schedule-choice-input:checked + .schedule-choice-card,
    .schedule-choice-input:checked + .schedule-time {
        color: #fff;
        background: var(--ys-red);
        border-color: var(--ys-thread);
        box-shadow: 0 0 0 2px rgb(165 66 63 / 20%);
    }

    .schedule-choice-input:checked + .schedule-choice-card .text-warning {
        color: #22382f !important;
    }

    .schedule-choice-input:focus-visible + .schedule-choice-card,
    .schedule-choice-input:focus-visible + .schedule-time {
        outline: 3px solid #27493c;
        outline-offset: 2px;
    }
</style>
@endsection
