@php
    $rule = $rule ?? null;
    $adjustmentType = old(
        'adjustment_type',
        $rule?->adjustment_type ?? ($rule?->amount_type === 'fixed' ? 'fixed_price' : 'increase_fixed')
    );
    $specialValue = old('is_special', $rule?->is_special === null ? '' : (int) $rule->is_special);
@endphp

<div class="col-md-4">
    <label class="form-label">Tên quy tắc</label>
    <input name="name" class="form-control" maxlength="120" value="{{ old('name', $rule?->name) }}" required>
</div>
<div class="col-md-2">
    <label class="form-label">Hạng ghế</label>
    <select name="seat_type" class="form-select">
        <option value="" @selected(old('seat_type', $rule?->seat_type) === null || old('seat_type', $rule?->seat_type) === '')>Mọi hạng</option>
        <option value="standard" @selected(old('seat_type', $rule?->seat_type) === 'standard')>Thường</option>
        <option value="vip" @selected(old('seat_type', $rule?->seat_type) === 'vip')>VIP</option>
        <option value="couple" @selected(old('seat_type', $rule?->seat_type) === 'couple')>Đôi</option>
    </select>
</div>
<div class="col-md-2">
    <label class="form-label">Định dạng</label>
    <select name="format_id" class="form-select">
        <option value="">Mọi định dạng</option>
        @foreach ($formats as $format)
            <option value="{{ $format->id }}" @selected((string) old('format_id', $rule?->format_id) === (string) $format->id)>
                {{ $format->name }}
            </option>
        @endforeach
    </select>
</div>
<div class="col-md-2">
    <label class="form-label">Ngày áp dụng</label>
    <select name="day_type" class="form-select" required>
        @foreach (['any' => 'Mọi ngày', 'weekday' => 'Ngày thường', 'weekend' => 'Cuối tuần', 'holiday' => 'Ngày lễ / Tết'] as $value => $label)
            <option value="{{ $value }}" @selected(old('day_type', $rule?->day_type ?? 'any') === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-2">
    <label class="form-label">Loại suất</label>
    <select name="is_special" class="form-select">
        <option value="" @selected($specialValue === '' || $specialValue === null)>Mọi suất</option>
        <option value="1" @selected((string) $specialValue === '1')>Đặc biệt</option>
        <option value="0" @selected((string) $specialValue === '0')>Thông thường</option>
    </select>
</div>
<div class="col-md-2">
    <label class="form-label">Ưu tiên</label>
    <input type="number" name="priority" class="form-control" value="{{ old('priority', $rule?->priority ?? 0) }}" min="0" max="65535" required>
</div>
<div class="col-md-2">
    <label class="form-label">Từ giờ</label>
    <input type="time" name="time_start" class="form-control" value="{{ old('time_start', $rule?->time_start ? substr($rule->time_start, 0, 5) : '') }}">
</div>
<div class="col-md-2">
    <label class="form-label">Đến giờ</label>
    <input type="time" name="time_end" class="form-control" value="{{ old('time_end', $rule?->time_end ? substr($rule->time_end, 0, 5) : '') }}">
</div>
<div class="col-md-3">
    <label class="form-label">Điều chỉnh</label>
    <select name="adjustment_type" class="form-select" required>
        @foreach ([
            'increase_fixed' => 'Tăng số tiền',
            'decrease_fixed' => 'Giảm số tiền',
            'increase_percent' => 'Tăng phần trăm',
            'decrease_percent' => 'Giảm phần trăm',
            'fixed_price' => 'Đặt giá cuối cùng',
        ] as $value => $label)
            <option value="{{ $value }}" @selected($adjustmentType === $value)>{{ $label }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-3">
    <label class="form-label">Giá trị (đ hoặc %)</label>
    <input type="number" name="amount" class="form-control" min="0" step="any" value="{{ old('amount', $rule ? (float) $rule->amount : null) }}" required>
</div>
<div class="col-md-3">
    <label class="form-label">Có hiệu lực từ</label>
    <input type="date" name="valid_from" class="form-control" value="{{ old('valid_from', $rule?->valid_from?->format('Y-m-d')) }}">
</div>
<div class="col-md-3">
    <label class="form-label">Có hiệu lực đến</label>
    <input type="date" name="valid_until" class="form-control" value="{{ old('valid_until', $rule?->valid_until?->format('Y-m-d')) }}">
</div>
<div class="col-md-2">
    <label class="form-label">Trạng thái</label>
    <select name="is_active" class="form-select" required>
        <option value="1" @selected((string) old('is_active', $rule?->is_active ?? 1) === '1')>Hoạt động</option>
        <option value="0" @selected((string) old('is_active', $rule?->is_active ?? 1) === '0')>Tạm ngưng</option>
    </select>
</div>
