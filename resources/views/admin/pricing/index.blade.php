@extends('layouts.manage')

@section('title', 'Quy tắc giá vé - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="mb-4">
        <h1 class="h2 fw-bold mb-1">Quy tắc giá vé</h1>
        <p class="text-secondary mb-0">
            Quy tắc có ưu tiên cao hơn và cụ thể hơn sẽ được áp dụng trước.
            Không cộng dồn quy tắc. Giá được lưu vào từng vé khi đặt.
        </p>
    </div>


    @if ($errors->any())
        <div class="alert alert-danger">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">Bảng giá cơ bản theo hạng ghế</h2>
            <p class="small text-secondary">
                Giá này được lưu vào suất chiếu mới. Suất chiếu và vé đã tạo vẫn giữ nguyên giá cũ.
            </p>
            <form method="POST" action="{{ route('admin.pricing.base-prices') }}" class="row g-3">
                @csrf
                @foreach (['standard' => 'Ghế thường', 'vip' => 'Ghế VIP', 'couple' => 'Ghế đôi'] as $seatType => $label)
                    <div class="col-md-4">
                        <label class="form-label" for="base-price-{{ $seatType }}">{{ $label }} (VNĐ)</label>
                        <input
                            id="base-price-{{ $seatType }}"
                            type="number"
                            name="{{ $seatType }}"
                            class="form-control"
                            min="{{ \App\Support\PriceLimits::BASE_MIN }}"
                            max="{{ \App\Support\PriceLimits::BASE_MAX }}"
                            step="1"
                            value="{{ old($seatType, (int) ($basePrices[$seatType]->amount ?? config('pricing.base_prices.'.$seatType))) }}"
                            required
                        >
                    </div>
                @endforeach
                <div class="col-12">
                    <button class="btn btn-red" type="submit">Lưu bảng giá</button>
                </div>
            </form>
        </div>
    </div>

    {{-- PHỤ THU CUỐI TUẦN / NGÀY LỄ --}}
    <div class="card bg-dark border-secondary mb-4" id="surcharges">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">Phụ thu cuối tuần, ngày lễ và suất chiếu đặc biệt</h2>
            <p class="small text-secondary">
                Máy tự nhận ra hôm nào là Thứ Bảy, Chủ Nhật hay ngày lễ và cộng thêm vào giá vé. Ngày lễ rơi vào cuối tuần thì chỉ tính phụ thu ngày lễ, không cộng hai lần.
                Suất có tích "Suất chiếu đặc biệt" (ra mắt, chiếu sớm) chỉ tính phụ thu suất đặc biệt, kể cả khi rơi vào cuối tuần hay ngày lễ.
                Áp dụng cho vé bán từ lúc bấm lưu.
            </p>
            <form method="POST" action="{{ route('admin.pricing.surcharges') }}">
                @csrf
                <div class="row g-4">
                    @foreach (['weekend' => ['Cuối tuần (Thứ Bảy, Chủ Nhật)', 10000, 'cuối tuần'], 'holiday' => ['Ngày lễ', 20000, 'ngày lễ'], 'special' => ['Suất chiếu đặc biệt', 50, 'suất chiếu đặc biệt']] as $preset => [$label, $suggested, $shortLabel])
                        @php $rule = $surcharges[$preset] ?? null; @endphp
                        <div class="col-lg-4">
                            <fieldset class="border border-secondary rounded p-3 h-100" data-surcharge="{{ $preset }}">
                                <legend class="float-none w-auto px-2 fs-6 fw-semibold mb-0">{{ $label }}</legend>
                                <div class="form-check form-switch my-3">
                                    <input type="hidden" name="surcharges[{{ $preset }}][is_active]" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="surcharge-{{ $preset }}-active" name="surcharges[{{ $preset }}][is_active]" value="1" @checked(old("surcharges.$preset.is_active", $rule?->is_active))>
                                    <label class="form-check-label" for="surcharge-{{ $preset }}-active">Bật phụ thu {{ $shortLabel }}</label>
                                </div>
                                <div class="row g-3">
                                    <div class="col-sm-6">
                                        <label class="form-label" for="surcharge-{{ $preset }}-type">Cách tính</label>
                                        <select class="form-select" id="surcharge-{{ $preset }}-type" name="surcharges[{{ $preset }}][adjustment_type]">
                                            <option value="increase_fixed" @selected(old("surcharges.$preset.adjustment_type", $rule?->adjustment_type ?? ($preset === 'special' ? 'increase_percent' : 'increase_fixed')) === 'increase_fixed')>Cộng thêm tiền mỗi vé</option>
                                            <option value="increase_percent" @selected(old("surcharges.$preset.adjustment_type", $rule?->adjustment_type ?? ($preset === 'special' ? 'increase_percent' : null)) === 'increase_percent')>Tăng theo %</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label" for="surcharge-{{ $preset }}-amount">Số tiền (đ) hoặc phần trăm</label>
                                        <input class="form-control" type="number" min="0" max="1000000" step="any" id="surcharge-{{ $preset }}-amount" name="surcharges[{{ $preset }}][amount]" value="{{ old("surcharges.$preset.amount", $rule ? (float) $rule->amount : $suggested) }}" required>
                                    </div>
                                </div>
                            </fieldset>
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-red mt-3" type="submit">Lưu phụ thu</button>
            </form>

            <h3 class="h6 fw-bold mt-4 mb-2">Ngày lễ trong 60 ngày tới</h3>
            @if ($upcomingHolidays->isEmpty())
                <p class="small text-secondary mb-0">Chưa có ngày lễ nào trong 60 ngày tới. Bạn có thể tự thêm ngày nghỉ của rạp ở mục "Quản lý ngày lễ / Tết" bên dưới.</p>
            @else
                @php $weekdays = ['Chủ Nhật', 'Thứ Hai', 'Thứ Ba', 'Thứ Tư', 'Thứ Năm', 'Thứ Sáu', 'Thứ Bảy']; @endphp
                <div class="d-flex flex-wrap gap-2" data-upcoming-holidays>
                    @foreach ($upcomingHolidays as $holiday)
                        <span class="badge bg-warning text-dark fw-semibold p-2">{{ $weekdays[$holiday['date']->dayOfWeek] }} {{ $holiday['date']->format('d/m/Y') }} · {{ $holiday['name'] }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- GIÁ VÉ THEO ĐỐI TƯỢNG --}}
    <div class="card bg-dark border-secondary mb-4" id="ticket-type-prices">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-2">Giá vé theo đối tượng</h2>
            <p class="small text-secondary">
                Khách chọn loại vé khi thanh toán; nhân viên quầy nhập số vé ưu đãi khi bán. Giá ưu đãi chỉ được dùng khi thấp hơn giá thường của ghế.
                Nhân viên soát vé sẽ được nhắc kiểm tra giấy tờ. Vé trẻ em chỉ bán cho phim phân loại P và K.
            </p>
            <form method="POST" action="{{ route('admin.pricing.ticket-types') }}">
                @csrf
                <div class="row g-4">
                    @foreach (['student' => 'Học sinh, sinh viên, người dưới 22 tuổi', 'child' => 'Trẻ em dưới 13 tuổi'] as $type => $label)
                        @php
                            $setting = $ticketTypePrices[$type] ?? null;
                        @endphp
                        <div class="col-lg-6">
                            <fieldset class="border border-secondary rounded p-3 h-100">
                                <legend class="h6 float-none w-auto px-2 mb-2">{{ $label }}</legend>
                                <div class="form-check form-switch mb-3">
                                    <input type="hidden" name="types[{{ $type }}][is_active]" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="tt-{{ $type }}-active" name="types[{{ $type }}][is_active]" value="1" @checked(old("types.$type.is_active", $setting?->is_active))>
                                    <label class="form-check-label" for="tt-{{ $type }}-active">Đang bán loại vé này</label>
                                </div>
                                <div class="row g-2">
                                    <div class="col-sm-6">
                                        <label class="form-label small" for="tt-{{ $type }}-kind">Cách tính giá</label>
                                        <select class="form-select" id="tt-{{ $type }}-kind" name="types[{{ $type }}][adjustment_type]">
                                            @foreach (['fixed_price' => 'Đồng giá', 'decrease_fixed' => 'Giảm số tiền', 'decrease_percent' => 'Giảm phần trăm'] as $value => $text)
                                                <option value="{{ $value }}" @selected(old("types.$type.adjustment_type", $setting?->adjustment_type) === $value)>{{ $text }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label small" for="tt-{{ $type }}-amount">Số tiền (đ) hoặc phần trăm</label>
                                        <input class="form-control" type="number" min="0" step="1" id="tt-{{ $type }}-amount" name="types[{{ $type }}][amount]" value="{{ old("types.$type.amount", (int) ($setting?->amount ?? 0)) }}" required>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label small" for="tt-{{ $type }}-days">Ngày áp dụng</label>
                                        <select class="form-select" id="tt-{{ $type }}-days" name="types[{{ $type }}][day_type]">
                                            <option value="any" @selected(old("types.$type.day_type", $setting?->day_type) === 'any')>Mọi ngày</option>
                                            <option value="weekday" @selected(old("types.$type.day_type", $setting?->day_type) === 'weekday')>Chỉ ngày thường (trừ cuối tuần, ngày lễ)</option>
                                        </select>
                                    </div>
                                    <div class="col-sm-6">
                                        <span class="form-label small d-block">Loại ghế được bán</span>
                                        @foreach (['standard' => 'Ghế thường', 'vip' => 'Ghế VIP', 'couple' => 'Ghế đôi'] as $seatType => $seatLabel)
                                            <div class="form-check form-check-inline">
                                                <input class="form-check-input" type="checkbox" id="tt-{{ $type }}-{{ $seatType }}" name="types[{{ $type }}][seat_types][]" value="{{ $seatType }}" @checked(in_array($seatType, old("types.$type.seat_types", $setting?->seat_types ?? []), true))>
                                                <label class="form-check-label small" for="tt-{{ $type }}-{{ $seatType }}">{{ $seatLabel }}</label>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </fieldset>
                        </div>
                    @endforeach
                </div>
                <button class="btn btn-red mt-3" type="submit">Lưu giá vé theo đối tượng</button>
            </form>
        </div>
    </div>

    {{-- QUẢN LÝ NGÀY LỄ --}}
    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Quản lý ngày lễ / Tết</h2>
            <p class="small text-secondary">
                Lịch công khai được đồng bộ hàng tuần; danh sách bên dưới bổ sung ngày lễ Việt Nam mà nguồn ngoài
                chưa liệt kê và được dùng thay thế khi không lấy được lịch từ bên ngoài.
            </p>

            <form method="POST" action="{{ route('admin.pricing.holidays.store') }}" class="row g-3 mb-4">
                @csrf

                <div class="col-md-5">
                    <label class="form-label">Tên ngày lễ</label>
                    <input
                        type="text"
                        name="name"
                        class="form-control"
                        maxlength="120"
                        placeholder="Ví dụ: Tết Nguyên Đán"
                        required
                    >
                </div>

                <div class="col-md-4">
                    <label class="form-label">Ngày</label>
                    <input type="date" name="holiday_date" class="form-control" required>
                </div>

                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" class="btn btn-red w-100">
                        Thêm ngày lễ
                    </button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-dark table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tên ngày lễ</th>
                            <th>Ngày áp dụng</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($holidays as $holiday)
                            <tr>
                                <td>{{ $holiday->name }}</td>
                                <td>{{ $holiday->holiday_date->format('d/m/Y') }}</td>
                                <td class="text-end">
                                    <form
                                        method="POST"
                                        action="{{ route('admin.pricing.holidays.destroy', $holiday) }}"
                                        onsubmit="return confirm('Xóa ngày lễ này?')"
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-danger">
                                            Xóa
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-secondary py-3">
                                    Chưa có ngày lễ nào.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- TẠO QUY TẮC GIÁ --}}
    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 fw-bold mb-3">Tạo quy tắc giá</h2>

            <form method="POST" action="{{ route('admin.pricing.store') }}" class="row g-3">
                @csrf

                <div class="col-md-4">
                    <label class="form-label">Tên</label>
                    <input name="name" class="form-control" required maxlength="120">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Hạng ghế</label>
                    <select name="seat_type" class="form-select">
                        <option value="">Mọi hạng</option>
                        <option value="standard">Thường</option>
                        <option value="vip">VIP</option>
                        <option value="couple">Đôi</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Định dạng</label>
                    <select name="format_id" class="form-select">
                        <option value="">Mọi định dạng</option>
                        @foreach ($formats as $format)
                            <option value="{{ $format->id }}">{{ $format->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Ngày áp dụng</label>
                    <select name="day_type" class="form-select">
                        <option value="any">Mọi ngày</option>
                        <option value="weekday">Ngày thường</option>
                        <option value="weekend">Cuối tuần</option>
                        <option value="holiday">Ngày lễ / Tết</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Loại suất</label>
                    <select name="is_special" class="form-select">
                        <option value="">Mọi suất</option>
                        <option value="1">Suất đặc biệt</option>
                        <option value="0">Suất thường</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label">Ưu tiên</label>
                    <input type="number" name="priority" class="form-control" value="0" min="0" max="65535" required>
                </div>

                <div class="col-md-2">
    <label class="form-label">Từ giờ (24h)</label>
    <input
        type="text"
        name="time_start"
        class="form-control"
        placeholder="22:00"
        pattern="^([01][0-9]|2[0-3]):[0-5][0-9]$"
        maxlength="5"
    >
</div>

<div class="col-md-2">
    <label class="form-label">Đến giờ (24h)</label>
    <input
        type="text"
        name="time_end"
        class="form-control"
        placeholder="02:00"
        pattern="^([01][0-9]|2[0-3]):[0-5][0-9]$"
        maxlength="5"
    >
</div>

                <div class="col-md-3">
                    <label class="form-label">Điều chỉnh</label>
                    <select name="adjustment_type" class="form-select" required>
                        <option value="increase_fixed">Tăng số tiền</option>
                        <option value="decrease_fixed">Giảm số tiền</option>
                        <option value="increase_percent">Tăng phần trăm</option>
                        <option value="decrease_percent">Giảm phần trăm</option>
                        <option value="fixed_price">Đặt giá cuối cùng</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Giá trị (đ hoặc %)</label>
                    <input type="number" name="amount" class="form-control" min="0" step="any" required>
                </div>

                <div class="col-md-3">
                    <label class="form-label">Có hiệu lực từ</label>
                    <input type="date" name="valid_from" class="form-control">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Có hiệu lực đến</label>
                    <input type="date" name="valid_until" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Trạng thái</label>
                    <select name="is_active" class="form-select">
                        <option value="1">Hoạt động</option>
                        <option value="0">Tạm ngưng</option>
                    </select>
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-red w-100">
                        Tạo quy tắc
                    </button>
                </div>
            </form>

            <div class="small text-secondary mt-3">
                Có thể nhập khung giờ qua đêm, ví dụ từ 22:00 đến 02:00.
                Để trống cả hai ô giờ nếu áp dụng cả ngày. Quy tắc có ưu tiên cao hơn và cụ thể hơn được chọn;
                các quy tắc không cộng dồn. Với giá phần trăm, nhập từ 0 đến 100.
                <br>Ví dụ phụ thu tự động: Ngày áp dụng "Cuối tuần" + "Tăng số tiền" 20.000 đ; giảm giá ngày thường: "Ngày thường" + "Giảm phần trăm" 10.
                Máy tự biết hôm nào là Thứ Bảy, Chủ Nhật; ngày lễ lấy từ lịch ngày lễ ở trên. Phụ thu cuối tuần và ngày lễ đơn giản nhất là dùng khung "Phụ thu cuối tuần và ngày lễ" ở đầu trang.
            </div>
        </div>
    </div>

    {{-- DANH SÁCH QUY TẮC --}}
    <div class="card bg-dark border-secondary">
        <div class="table-responsive">
            <table class="table table-dark table-hover align-middle mb-0">
                <thead>
                    <tr>
                        <th>Tên / Ưu tiên</th>
                        <th>Điều kiện</th>
                        <th>Thời gian</th>
                        <th>Giá</th>
                        <th>Trạng thái</th>
                        <th></th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($rules as $rule)
                        <tr>
                            <td>
                                {{ $rule->name }}
                                <div class="small text-secondary">
                                    Ưu tiên {{ $rule->priority }}
                                </div>
                            </td>

                            <td>
                                {{ match ($rule->seat_type) { 'standard' => 'Thường', 'vip' => 'VIP', 'couple' => 'Đôi', default => 'Mọi ghế' } }}
                                · {{ $rule->format?->name ?? 'Mọi định dạng' }}
                                ·
                                @switch($rule->day_type)
                                    @case('weekday') Ngày thường @break
                                    @case('weekend') Cuối tuần @break
                                    @case('holiday') Ngày lễ / Tết @break
                                    @default Mọi ngày
                                @endswitch
                                · {{ $rule->is_special === null ? 'Mọi suất' : ($rule->is_special ? 'Suất đặc biệt' : 'Suất thường') }}
                            </td>

                            <td>
                                {{ $rule->time_start ? substr($rule->time_start, 0, 5) : 'Cả ngày' }}
                                {{ $rule->time_end ? '–' . substr($rule->time_end, 0, 5) : '' }}
                                <div class="small text-secondary">
                                    {{ $rule->valid_from?->format('d/m/Y') ?? 'Không giới hạn' }}
                                    –
                                    {{ $rule->valid_until?->format('d/m/Y') ?? 'Không giới hạn' }}
                                </div>
                            </td>

                            <td>
                                @switch($rule->adjustment_type ?? ($rule->amount_type === 'fixed' ? 'fixed_price' : 'increase_fixed'))
                                    @case('decrease_fixed') Giảm @break
                                    @case('increase_percent') Tăng @break
                                    @case('decrease_percent') Giảm @break
                                    @case('fixed_price') Giá cuối @break
                                    @default Tăng
                                @endswitch
                                @if (str_ends_with($rule->adjustment_type ?? '', '_percent'))
                                    {{ number_format((float) $rule->amount, 2, ',', '.') }}%
                                @else
                                    {{ number_format((float) $rule->amount, 0, ',', '.') }} đ
                                @endif
                            </td>

                            <td>
                                {{ $rule->is_active ? 'Hoạt động' : 'Tạm ngưng' }}
                            </td>

                            <td class="text-nowrap">
                                <a
                                    href="{{ route('admin.pricing.edit', $rule) }}"
                                    class="btn btn-sm btn-outline-light"
                                >
                                    Sửa
                                </a>

                                <form
                                    method="POST"
                                    action="{{ route('admin.pricing.update', $rule) }}"
                                    class="d-inline-flex gap-2"
                                >
                                    @csrf
                                    @method('PUT')

                                    <input type="hidden" name="name" value="{{ $rule->name }}">
                                    <input type="hidden" name="seat_type" value="{{ $rule->seat_type }}">
                                    <input type="hidden" name="format_id" value="{{ $rule->format_id }}">
                                    <input type="hidden" name="day_type" value="{{ $rule->day_type }}">
                                    <input type="hidden" name="is_special" value="{{ $rule->is_special === null ? '' : (int) $rule->is_special }}">
                                    <input type="hidden" name="time_start" value="{{ $rule->time_start ? substr($rule->time_start, 0, 5) : '' }}">
                                    <input type="hidden" name="time_end" value="{{ $rule->time_end ? substr($rule->time_end, 0, 5) : '' }}">
                                    <input type="hidden" name="adjustment_type" value="{{ $rule->adjustment_type ?? ($rule->amount_type === 'fixed' ? 'fixed_price' : 'increase_fixed') }}">
                                    <input type="hidden" name="amount" value="{{ $rule->amount }}">
                                    <input type="hidden" name="valid_from" value="{{ $rule->valid_from?->format('Y-m-d') }}">
                                    <input type="hidden" name="valid_until" value="{{ $rule->valid_until?->format('Y-m-d') }}">
                                    <input type="hidden" name="priority" value="{{ $rule->priority }}">
                                    <input type="hidden" name="is_active" value="{{ $rule->is_active ? 0 : 1 }}">

                                    <button type="submit" class="btn btn-sm btn-outline-light">
                                        {{ $rule->is_active ? 'Tắt' : 'Bật' }}
                                    </button>
                                </form>

                                <form
                                    method="POST"
                                    action="{{ route('admin.pricing.destroy', $rule) }}"
                                    class="d-inline"
                                    onsubmit="return confirm('Xóa quy tắc?')"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-danger">
                                        Xóa
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-secondary py-4">
                                Chưa có quy tắc giá.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-3">{{ $rules->links() }}</div>
</div>
@endsection