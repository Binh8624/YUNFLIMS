@extends('layouts.manage')

@section('title', 'Giao ca - YUNFLIMS')

@section('content')
@php($vnd = fn ($v) => number_format((float) $v, 0, ',', '.').' đ')
<div class="container py-4">
    <span class="hero-kicker">CA LÀM VIỆC</span>
    <h1 class="h2 mt-2 mb-4">Mở ca, đóng ca và bàn giao tiền</h1>

    @if ($staleShifts->isNotEmpty())
        <div class="alert alert-warning">
            <strong>Có {{ $staleShifts->count() }} ca mở quá {{ \App\Models\StaffShift::STALE_AFTER_HOURS }} giờ chưa đóng.</strong>
            Có thể thu ngân đã về mà quên đóng ca. Hãy đếm két và đóng ca hộ:
            <ul class="mb-0 mt-1">
                @foreach ($staleShifts as $stale)
                    <li><a href="{{ route('staff.shifts.show', $stale) }}">{{ $stale->user->name }} · {{ $stale->cinema->name }} · mở từ {{ $stale->opened_at->format('H:i d/m') }}</a></li>
                @endforeach
            </ul>
        </div>
    @endif
    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    @if ($current)
        <section class="cinema-panel p-4 mb-4">
            <div class="d-flex flex-wrap justify-content-between gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1">Ca đang mở tại {{ $current->cinema->name }}</h2>
                    <p class="text-secondary mb-0">Bắt đầu {{ $current->opened_at->format('d/m/Y H:i') }} · Tiền đầu ca {{ $vnd($current->opening_cash) }}</p>
                </div>
                <a href="{{ route('staff.shifts.show', $current) }}" class="btn btn-outline-light align-self-start">Xem chi tiết</a>
            </div>
            @include('staff.shifts._totals', ['totals' => $live])
            <div class="alert alert-info mt-3 mb-0">Tiền mặt dự kiến trong két: <strong>{{ $vnd($live['expected_cash']) }}</strong> (tiền đầu ca + tiền mặt thu trong ca − tiền mặt trả lại khách).</div>

            <form method="POST" action="{{ route('staff.shifts.close', $current) }}" class="row g-2 align-items-end mt-3" onsubmit="return confirm('Đóng ca và chốt số liệu?')">
                @csrf
                <div class="col-md-3">
                    <label class="form-label" for="counted_cash">Tiền mặt đếm thực tế (đ)</label>
                    <input id="counted_cash" name="counted_cash" type="number" min="0" step="1000" class="form-control" required value="{{ old('counted_cash') }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="handed_to">Bàn giao cho</label>
                    <select id="handed_to" name="handed_to" class="form-select">
                        <option value="">Nộp quản lý / không bàn giao</option>
                        @foreach ($colleagues as $colleague)
                            <option value="{{ $colleague->id }}" @selected(old('handed_to') == $colleague->id)>{{ $colleague->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="note">Ghi chú</label>
                    <input id="note" name="note" class="form-control" maxlength="1000" value="{{ old('note') }}" placeholder="Bắt buộc ghi nếu tiền đếm được lệch so với số phải có">
                </div>
                <div class="col-md-2"><button class="btn btn-danger w-100" type="submit">Đóng ca</button></div>
            </form>
        </section>
    @else
        <section class="cinema-panel p-4 mb-4">
            <h2 class="h5">Mở ca mới</h2>
            @if ($cinemas->isEmpty())
                <div class="alert alert-warning mb-0">Tài khoản chưa được phân công rạp.</div>
            @else
                <form method="POST" action="{{ route('staff.shifts.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label" for="shift-cinema">Rạp</label>
                        <select id="shift-cinema" name="cinema_id" class="form-select" required>
                            @if ($cinemas->count() > 1)<option value="">Chọn rạp</option>@endif
                            @foreach ($cinemas as $cinema)
                                <option value="{{ $cinema->id }}" @selected($cinemas->count() === 1 || old('cinema_id') == $cinema->id)>{{ $cinema->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="opening_cash">Tiền đầu ca (đ)</label>
                        <input id="opening_cash" name="opening_cash" type="number" min="0" max="100000000" step="1000" class="form-control" required value="{{ old('opening_cash', 0) }}">
                    </div>
                    <div class="col-md-3"><button class="btn btn-danger w-100" type="submit">Mở ca</button></div>
                </form>
            @endif
        </section>
    @endif

    <h2 class="h5">@can('manage-reports')Ca trong các rạp được phân công @else Ca của bạn @endcan</h2>
    <div class="table-responsive">
        <table class="table table-cards table-dark table-hover align-middle small">
            <thead><tr><th>Nhân viên</th><th>Rạp</th><th>Mở</th><th>Đóng</th><th class="text-end">Tiền mặt dự kiến</th><th class="text-end">Đếm thực tế</th><th class="text-end">Chênh lệch</th><th></th></tr></thead>
            <tbody>
            @forelse ($history as $shift)
                <tr>
                    <td>{{ $shift->user->name }}</td>
                    <td>{{ $shift->cinema->name }}</td>
                    <td>{{ $shift->opened_at->format('d/m H:i') }}</td>
                    <td>{{ $shift->closed_at?->format('d/m H:i') ?? 'Đang mở' }}</td>
                    <td class="text-end">{{ $shift->expected_cash !== null ? $vnd($shift->expected_cash) : '—' }}</td>
                    <td class="text-end">{{ $shift->counted_cash !== null ? $vnd($shift->counted_cash) : '—' }}</td>
                    <td class="text-end {{ (float) $shift->cash_difference < 0 ? 'text-danger' : ((float) $shift->cash_difference > 0 ? 'text-warning' : '') }}">{{ $shift->cash_difference !== null ? $vnd($shift->cash_difference) : '—' }}</td>
                    <td><a href="{{ route('staff.shifts.show', $shift) }}" class="btn btn-sm btn-outline-light">Phiếu</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-secondary">Chưa có ca nào.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $history->links() }}
</div>
@endsection
