@extends('layouts.manage')

@section('title', 'Sơ đồ ghế - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="h2 fw-bold mb-1">Sơ đồ ghế: {{ $room->name }}</h1>
            <p class="text-secondary mb-0">{{ $room->cinema->name }} · {{ $room->seats()->count() }}/{{ $room->total_seats }} ghế</p>
        </div>
        <a href="{{ route('admin.rooms.index') }}" class="btn btn-outline-light">Quay lại phòng chiếu</a>
    </div>
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
    @if ($lockedToday)
        <div class="alert alert-warning" data-layout-lock>
            <div>
                <strong>Chưa sửa được sơ đồ phòng hôm nay</strong> (thêm, xóa, đổi vị trí ghế) vì phòng còn {{ $todayShowtimes->count() }} suất chưa chiếu xong:
                @foreach ($todayShowtimes as $todayShowtime)
                    <span class="badge bg-dark text-light fw-normal me-1" title="{{ $todayShowtime->movie->title }}">{{ $todayShowtime->starts_at->format('H:i') }} {{ $todayShowtime->movie->title }}</span>
                @endforeach
                Sửa lại được sau khoảng <strong>{{ $todayShowtimes->max('ends_at')->format('H:i') }}</strong>.
            </div>
            <div class="mt-2">
                Ghế hỏng? Bấm vào ghế bên dưới để ngưng bán ghế đó.
                Cả phòng gặp sự cố? <a href="{{ route('admin.rooms.cancel-showtimes', $room) }}" class="alert-link">Hủy suất chiếu của phòng</a>.
            </div>
        </div>
    @endif

    @if ($warning = session('seat_lock_warning'))
        <div class="alert alert-danger" data-seat-lock-warning>
            <div class="fw-bold mb-2">Ghế {{ $warning['seat_code'] }} đã có {{ count($warning['tickets']) }} vé ở các suất sắp tới. Bạn có chắc muốn ngưng bán ghế này?</div>
            <ul class="mb-2">
                @foreach ($warning['tickets'] as $ticket)
                    <li>{{ $ticket['showtime'] }} · {{ $ticket['movie'] }} · đơn {{ $ticket['booking_code'] }} · {{ $ticket['customer'] }}{{ $ticket['paid'] ? '' : ' (chưa thanh toán)' }}</li>
                @endforeach
            </ul>
            <p class="small mb-3">Sau khi ngưng bán, ghế không bán cho suất nào nữa. Vé của những khách trên vẫn giữ nguyên; danh sách sẽ hiện ở cuối trang để quầy đổi ghế khác khi khách tới.</p>
            <div class="d-flex flex-wrap gap-2">
                <form method="POST" action="{{ route('admin.rooms.seats.toggle', [$room, $warning['seat_id']]) }}">
                    @csrf @method('PATCH')
                    <input type="hidden" name="is_active" value="0">
                    <input type="hidden" name="confirm" value="1">
                    <button class="btn btn-danger">Vẫn ngưng bán ghế {{ $warning['seat_code'] }}</button>
                </form>
                <a href="{{ route('admin.rooms.seats.index', $room) }}" class="btn btn-outline-dark">Thôi, giữ nguyên</a>
            </div>
        </div>
    @endif
    <fieldset @disabled($lockedToday) class="{{ $lockedToday ? 'opacity-50' : '' }}">

    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 mb-3">Thêm ghế</h2>
            <form method="POST" action="{{ route('admin.rooms.seats.store', $room) }}" class="row g-3 align-items-end">
                @csrf
                <div class="col-sm-3 col-md-2"><label class="form-label">Hàng (1–26)</label><input name="row_number" type="number" min="1" max="26" value="{{ old('row_number', 1) }}" class="form-control" required></div>
                <div class="col-sm-3 col-md-2"><label class="form-label">Số ghế</label><input name="seat_number" type="number" min="1" max="999" value="{{ old('seat_number', 1) }}" class="form-control" required></div>
                <div class="col-sm-3 col-md-3"><label class="form-label">Loại ghế</label><select name="seat_type" class="form-select"><option value="standard">Thường</option><option value="vip">VIP</option><option value="couple">Đôi</option></select></div>
                <div class="col-sm-3 col-md-2"><label class="form-label">Trạng thái</label><select name="is_active" class="form-select"><option value="1">Hoạt động</option><option value="0">Tạm ngưng</option></select></div>
                <div class="col-md-3"><button class="btn btn-red w-100">Thêm ghế</button></div>
            </form>
        </div>
    </div>

    <div class="card bg-dark border-secondary mb-4">
        <div class="card-body">
            <h2 class="h5 mb-3">Chỉnh sơ đồ theo hàng / cột</h2>
            <div class="row g-4">
                <form method="POST" action="{{ route('admin.rooms.seats.rows.store', $room) }}" class="col-lg-6 row g-2 align-items-end">
                    @csrf
                    <div class="col-4"><label class="form-label">Hàng</label><input name="row_number" type="number" min="1" max="26" class="form-control" required></div>
                    <div class="col-4"><label class="form-label">Số ghế</label><input name="seat_count" type="number" min="1" max="999" value="10" class="form-control" required></div>
                    <div class="col-4"><label class="form-label">Loại</label><select name="seat_type" class="form-select"><option value="standard">Thường</option><option value="vip">VIP</option><option value="couple">Đôi</option></select></div>
                    <div class="col-12"><button class="btn btn-outline-light w-100">Tạo hàng và đánh số tự động</button></div>
                </form>
                <form method="POST" action="{{ route('admin.rooms.seats.columns.store', $room) }}" class="col-lg-6 row g-2 align-items-end">
                    @csrf
                    <div class="col-4"><label class="form-label">Số cột</label><input name="seat_number" type="number" min="1" max="999" class="form-control" required></div>
                    <div class="col-4"><label class="form-label">Loại ghế</label><select name="seat_type" class="form-select"><option value="standard">Thường</option><option value="vip">VIP</option><option value="couple">Đôi</option></select></div>
                    <div class="col-4"><button class="btn btn-outline-light w-100">Thêm cột</button></div>
                </form>
                <div class="col-12">
                    <span class="form-label d-block">Xóa cột có sẵn:</span>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($rows->flatten()->pluck('seat_number')->unique()->sort() as $columnNumber)
                            <form method="POST" action="{{ route('admin.rooms.seats.columns.destroy', [$room, 'seatNumber' => $columnNumber]) }}" onsubmit="return confirm('Xóa các ghế ở cột số {{ $columnNumber }}? Ghế có lịch sử đặt vé sẽ không thể xóa.')">
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger">Cột {{ $columnNumber }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            </div>
            <p class="small text-secondary mt-3 mb-0">Hàng/cột được đánh số tự động theo vị trí. Hệ thống từ chối vượt sức chứa và không xóa vị trí đã có lịch sử vé.</p>
        </div>
    </div>

    </fieldset>

    <div class="card bg-dark border-secondary mb-3">
        <div class="card-body text-center">
            <div class="mx-auto border border-light rounded-pill py-2 mb-4 ys-page-narrow">MÀN HÌNH</div>
            @forelse ($rows as $rowNumber => $seats)
                <div class="d-flex align-items-center justify-content-center flex-wrap gap-2 mb-3">
                    <span class="text-secondary me-2">{{ chr(64 + (int) $rowNumber) }}</span>
                    @foreach ($seats as $seat)
                        <div class="dropdown">
                            <button class="btn btn-sm {{ !$seat->is_active ? 'btn-secondary' : ($seat->seat_type === 'vip' ? 'btn-warning' : ($seat->seat_type === 'couple' ? 'btn-info' : 'btn-outline-light')) }}"
                                    type="button" data-bs-toggle="dropdown" aria-expanded="false"
                                    title="{{ $seat->seat_code }} · {{ \App\Support\Labels::seatType($seat->seat_type) }}{{ $seat->is_active ? '' : ' · Tạm ngưng' }}">
                                {{ $seat->seat_code }}
                            </button>
                            <div class="dropdown-menu dropdown-menu-dark p-3 ys-minw-270">
                                <form method="POST" action="{{ route('admin.rooms.seats.toggle', [$room, $seat]) }}" class="mb-3">
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $seat->is_active ? 0 : 1 }}">
                                    @if ($seat->is_active)
                                        <button class="btn btn-warning btn-sm w-100">Ngưng bán ghế {{ $seat->seat_code }} (ghế hỏng)</button>
                                    @else
                                        <button class="btn btn-success btn-sm w-100">Bán lại ghế {{ $seat->seat_code }}</button>
                                    @endif
                                </form>
                                <form method="POST" action="{{ route('admin.rooms.seats.update', [$room, $seat]) }}">
                                    @csrf @method('PUT')
                                    <fieldset @disabled($lockedToday)>
                                    <label class="form-label small">Hàng</label><input type="number" name="row_number" min="1" max="26" value="{{ $seat->row_number }}" class="form-control form-control-sm mb-2" required>
                                    <label class="form-label small">Số ghế</label><input type="number" name="seat_number" min="1" max="999" value="{{ $seat->seat_number }}" class="form-control form-control-sm mb-2" required>
                                    <label class="form-label small">Loại ghế</label><select name="seat_type" class="form-select form-select-sm mb-2"><option value="standard" @selected($seat->seat_type === 'standard')>Thường</option><option value="vip" @selected($seat->seat_type === 'vip')>VIP</option><option value="couple" @selected($seat->seat_type === 'couple')>Đôi</option></select>
                                    <button class="btn btn-primary btn-sm w-100 mt-1">Lưu vị trí, loại ghế {{ $seat->seat_code }}</button>
                                    </fieldset>
                                </form>
                                <form method="POST" action="{{ route('admin.rooms.seats.destroy', [$room, $seat]) }}" class="mt-2" onsubmit="return confirm('Xóa ghế {{ $seat->seat_code }}?')">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-danger btn-sm w-100" {{ $lockedToday || $seat->bookingSeats()->exists() ? 'disabled' : '' }}>Xóa ghế</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                    <form method="POST" action="{{ route('admin.rooms.seats.rows.destroy', [$room, 'rowNumber' => $rowNumber]) }}" onsubmit="return confirm('Xóa toàn bộ hàng {{ chr(64 + (int) $rowNumber) }}?')">
                        @csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger" @disabled($lockedToday)>Xóa hàng</button>
                    </form>
                </div>
            @empty
                <div class="text-secondary py-3">Phòng chưa có ghế. Thêm vị trí ghế ở biểu mẫu phía trên.</div>
            @endforelse
            <div class="d-flex justify-content-center flex-wrap gap-3 small mt-4">
                <span><span class="badge bg-secondary">■</span> Thường</span><span><span class="badge bg-warning">■</span> VIP</span><span><span class="badge bg-info">■</span> Ghế đôi</span><span><span class="badge bg-dark border">■</span> Tạm ngưng</span>
            </div>
        </div>
    </div>

    @if ($lockedSeatTickets->isNotEmpty())
        <div class="card bg-dark border-warning mb-3" data-locked-seat-tickets>
            <div class="card-body">
                <h2 class="h5 fw-bold mb-2">Khách đang có vé trên ghế đã ngưng bán</h2>
                <p class="small text-secondary">Vé vẫn còn hiệu lực. Khi khách tới, quầy mời khách sang ghế trống cùng loại (hoặc hoàn tiền nếu khách muốn).</p>
                <div class="table-responsive">
                    <table class="table table-cards table-dark table-sm align-middle mb-0">
                        <thead><tr><th>Giờ chiếu</th><th>Phim</th><th>Ghế</th><th>Đơn</th><th>Khách</th></tr></thead>
                        <tbody>
                            @foreach ($lockedSeatTickets as $ticket)
                                <tr>
                                    <td>{{ $ticket['showtime'] }}</td>
                                    <td>{{ $ticket['movie'] }}</td>
                                    <td>{{ $ticket['seat'] }}</td>
                                    <td>
                                        @can('manage-bookings')
                                            <a href="{{ route('admin.bookings.show', $ticket['booking_id']) }}" class="link-light">{{ $ticket['booking_code'] }}</a>
                                        @else
                                            {{ $ticket['booking_code'] }}
                                        @endcan
                                        {{ $ticket['paid'] ? '' : '(chưa thanh toán)' }}
                                    </td>
                                    <td>{{ $ticket['customer'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
