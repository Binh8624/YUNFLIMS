@extends('layouts.manage')

@section('title', 'Nhật ký hoạt động - Quản trị YUNFLIMS')

@section('content')
<div class="container-fluid admin-dashboard">
    <div class="admin-page-header">
        <div>
            <span class="admin-page-eyebrow">KIỂM SOÁT VẬN HÀNH</span>
            <h1>Nhật ký hoạt động</h1>
            <p>Ghi lại ai đã làm gì, vào lúc nào và kết quả ra sao. Không lưu mật khẩu hay dữ liệu thanh toán.</p>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <form method="GET" action="{{ route('admin.activity-logs.index') }}" class="admin-dashboard-filters">
        <div>
            <label for="activity-search" class="form-label">Tìm quản trị viên / đối tượng</label>
            <input id="activity-search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Tên hoặc email người thực hiện">
        </div>
        <div>
            <label for="activity-action" class="form-label">Thao tác</label>
            <select id="activity-action" name="action" class="form-select">
                <option value="">Tất cả thao tác</option>
                @foreach ($actions as $action)
                    <option value="{{ $action }}" @selected(request('action') === $action)>{{ \App\Support\Labels::activityAction($action) }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-outline-light"><i class="bi bi-funnel me-1" aria-hidden="true"></i> Lọc nhật ký</button>
    </form>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <h2>Hoạt động quản trị</h2>
            <span class="small text-secondary">{{ number_format($logs->total(), 0, ',', '.') }} bản ghi</span>
        </div>
        <div class="table-responsive">
            <table class="table table-cards table-hover align-middle mb-0">
                <thead><tr><th>Thời gian</th><th>Người thực hiện</th><th>Thao tác</th><th>Đối tượng</th><th>Kết quả</th></tr></thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td>{{ $log->actor?->name ?? 'Tài khoản đã xóa' }}</td>
                            <td class="text-break">{{ \App\Support\Labels::activityAction($log->action) }}</td>
                            <td>{{ $log->subject_type ? \App\Support\Labels::subjectType($log->subject_type) . ' số ' . $log->subject_id : '—' }}</td>
                            <td><span class="badge {{ $log->response_status < 400 ? 'text-bg-success' : 'text-bg-warning' }}">{{ $log->response_status < 400 ? 'Thành công' : 'Bị từ chối / lỗi' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><div class="admin-empty-state"><i class="bi bi-journal-text" aria-hidden="true"></i>Chưa có hoạt động quản trị được ghi nhận.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($logs->hasPages())
            <div class="p-3">{{ $logs->links() }}</div>
        @endif
    </section>
</div>
@endsection
