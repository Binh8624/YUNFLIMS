@extends('layouts.manage')

@section('title', 'Sửa rạp - YUNFLIMS')

@section('content')
<div class="container-fluid py-4 px-lg-4">
    <div class="card bg-dark border-secondary mx-auto" style="max-width: 760px;">
        <div class="card-body p-4">
            <h1 class="h3 fw-bold mb-4">Sửa rạp chiếu</h1>
            @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
            <form method="POST" action="{{ route('admin.cinemas.update', $cinema) }}" data-cinema-form data-was-active="{{ (int) $cinema->is_active }}">
                @csrf
                @method('PUT')
                <div class="mb-3"><label class="form-label">Tên rạp *</label><input name="name" class="form-control" value="{{ old('name', $cinema->name) }}" required maxlength="150"></div>
                <div class="mb-3"><label class="form-label">Địa chỉ *</label><input name="address" class="form-control" value="{{ old('address', $cinema->address) }}" required maxlength="255"></div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6"><label class="form-label">Thành phố *</label><input name="city" class="form-control" value="{{ old('city', $cinema->city ?? 'Hà Nội') }}" required maxlength="100"></div>
                    <div class="col-md-6"><label class="form-label">Điện thoại</label><input name="phone" class="form-control" value="{{ old('phone', $cinema->phone) }}" maxlength="30"></div>
                </div>
                @if ($cinema->is_active)
                    <div class="alert alert-warning">
                        Rạp hiện có <strong>{{ $upcomingShowtimeCount }}</strong> suất chiếu sắp tới và
                        <strong>{{ $soldTicketCount }}</strong> vé đã thanh toán. Ngừng rạp không hủy lịch hoặc vô hiệu hóa vé đã mua.
                    </div>
                @endif
                <div class="mb-3">
                    <label class="form-label" for="is_active">Trạng thái</label>
                    <select id="is_active" name="is_active" class="form-select" data-cinema-status>
                        <option value="1" @selected((string) old('is_active', (int) $cinema->is_active) === '1')>Hoạt động</option>
                        <option value="0" @selected((string) old('is_active', (int) $cinema->is_active) === '0')>Tạm ngưng</option>
                    </select>
                </div>
                @if ($cinema->is_active)
                    <div class="border border-warning rounded p-3 mb-4" data-deactivation-fields>
                        <label class="form-label" for="deactivation_reason">Lý do ngừng hoạt động *</label>
                        <textarea id="deactivation_reason" name="deactivation_reason" class="form-control mb-3" rows="3" maxlength="500" minlength="5">{{ old('deactivation_reason') }}</textarea>
                        <div class="form-check">
                            <input id="confirm_deactivation" type="checkbox" class="form-check-input" name="confirm_deactivation" value="1" @checked(old('confirm_deactivation'))>
                            <label class="form-check-label" for="confirm_deactivation">Tôi đã xem cảnh báo lịch chiếu và vé đã bán; vé đã mua vẫn được bảo toàn.</label>
                        </div>
                    </div>
                @endif
                <button class="btn btn-red">Lưu rạp</button><a href="{{ route('admin.cinemas.index') }}" class="btn btn-outline-light ms-2">Quay lại</a>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (() => {
        const cinemaStatus = document.querySelector('[data-cinema-status]');
        const deactivationFields = document.querySelector('[data-deactivation-fields]');
        const cinemaForm = document.querySelector('[data-cinema-form]');
        const wasActive = cinemaForm?.dataset.wasActive === '1';

        function updateDeactivationFields() {
            if (!cinemaStatus || !deactivationFields) return;
            const deactivating = wasActive && cinemaStatus.value === '0';
            deactivationFields.hidden = !deactivating;
            deactivationFields.querySelector('textarea').required = deactivating;
            deactivationFields.querySelector('input[type="checkbox"]').required = deactivating;
        }

        cinemaStatus?.addEventListener('change', updateDeactivationFields);
        cinemaForm?.addEventListener('submit', (event) => {
            if (wasActive && cinemaStatus?.value === '0' && !confirm('Ngừng rạp sẽ ngăn phát sinh đặt vé mới. Các vé đã mua vẫn giữ hiệu lực. Tiếp tục?')) {
                event.preventDefault();
            }
        });

        updateDeactivationFields();
    })();
</script>
@endpush
