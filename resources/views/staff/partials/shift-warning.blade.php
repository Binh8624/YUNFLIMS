{{-- Nhắc mở ca trước khi thu tiền mặt. Cần biến $cinemaId (rạp đang chọn) hoặc để trống. --}}
@php
    $shiftUser = auth()->user();
    $shiftCinemaId = isset($cinemaId) && $cinemaId ? (int) $cinemaId : null;
    $openShiftHere = $shiftUser && $shiftCinemaId
        ? \App\Services\Staff\ShiftGuard::openShift($shiftUser, $shiftCinemaId)
        : null;
    $openShiftAny = $shiftUser
        ? \App\Models\StaffShift::where('user_id', $shiftUser->id)->whereNull('closed_at')->exists()
        : false;
@endphp
@if ($shiftUser && (($shiftCinemaId && ! $openShiftHere) || (! $shiftCinemaId && ! $openShiftAny)))
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="alert">
        <span>
            @if ($openShiftAny && $shiftCinemaId)
                Ca bạn đang mở thuộc rạp khác. Bán hàng thu tiền mặt tại rạp này cần mở ca tại đây.
            @else
                Bạn chưa mở ca. Cần mở ca trước khi bán hàng thu tiền mặt, để tiền được ghi vào phiếu giao ca.
            @endif
        </span>
        <a class="btn btn-sm btn-dark" href="{{ route('staff.shifts.index') }}">Mở ca</a>
    </div>
@endif
