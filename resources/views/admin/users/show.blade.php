@extends('layouts.manage')

@section('title', 'Chi tiết người dùng - Quản trị YUNFLIMS')

@section('content')
<div class="container-fluid admin-dashboard">
    <div class="admin-page-header">
        <div>
            <a href="{{ route('admin.users.index') }}" class="small link-light text-decoration-none">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Danh sách người dùng
            </a>
            <h1 class="mt-2">{{ $user->name }}</h1>
            <p>{{ $user->email }} · Tham gia {{ $user->created_at->format('d/m/Y') }}</p>
        </div>
        <span class="badge {{ $user->is_active ? 'text-bg-success' : 'text-bg-danger' }} align-self-start">
            {{ $user->is_active ? 'Tài khoản hoạt động' : 'Tài khoản đã khóa' }}
        </span>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <article class="admin-stat-card">
                <div class="admin-stat-top"><span>Vai trò hiện tại</span><span class="admin-stat-icon"><i class="bi bi-person-badge" aria-hidden="true"></i></span></div>
                <strong class="admin-stat-value">{{ $user->role_label }}</strong>
                <div class="admin-stat-note">Phân quyền theo cấu hình hiện có</div>
            </article>
        </div>
        <div class="col-md-4">
            <article class="admin-stat-card">
                <div class="admin-stat-top"><span>Tổng đơn đặt vé</span><span class="admin-stat-icon"><i class="bi bi-ticket-perforated" aria-hidden="true"></i></span></div>
                <strong class="admin-stat-value">{{ number_format($user->bookings_count, 0, ',', '.') }}</strong>
                <div class="admin-stat-note">Bao gồm đơn ở mọi trạng thái</div>
            </article>
        </div>
        <div class="col-md-4">
            <article class="admin-stat-card">
                <div class="admin-stat-top"><span>Đã thanh toán</span><span class="admin-stat-icon"><i class="bi bi-cash-stack" aria-hidden="true"></i></span></div>
                <strong class="admin-stat-value">{{ number_format((float) ($user->paid_total ?? 0), 0, ',', '.') }} đ</strong>
                <div class="admin-stat-note">Đơn vé đã thanh toán thành công</div>
            </article>
        </div>
    </div>

    @if ($membership)
        <section class="admin-panel mb-3">
            <div class="admin-panel-heading">
                <h2>Thành viên</h2>
                <span class="badge text-bg-warning">{{ $membership['current']['label'] }}</span>
            </div>
            <div class="admin-panel-body">
                <p class="mb-2">
                    Điểm khả dụng <strong>{{ number_format((int) $user->loyalty_points, 0, ',', '.') }}</strong> ·
                    Điểm tích lũy trọn đời <strong>{{ number_format($membership['lifetime'], 0, ',', '.') }}</strong>
                    @if ($membership['next']) · Còn {{ number_format($membership['needed'], 0, ',', '.') }} điểm để lên {{ $membership['next']['label'] }} @endif
                </p>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Thời gian</th><th>Loại</th><th class="text-end">Điểm</th><th>Đơn / voucher</th><th>Ghi chú</th></tr></thead>
                        <tbody>
                            @forelse ($pointHistory as $entry)
                                <tr>
                                    <td>{{ $entry->created_at?->format('d/m/Y H:i') }}</td>
                                    <td>{{ ['earn' => 'Cộng', 'revoke' => 'Thu hồi', 'redeem' => 'Đổi quà'][$entry->type] ?? $entry->type }}</td>
                                    {{-- Sổ điểm lưu số dương; chiều cộng/trừ theo loại giao dịch (giống trang Thành viên của khách). --}}
                                    @php($plus = $entry->type === \App\Models\LoyaltyPointTransaction::TYPE_EARN)
                                    <td class="text-end {{ $plus ? 'text-success' : 'text-danger' }}">{{ $plus ? '+' : '−' }}{{ number_format(abs((int) $entry->points), 0, ',', '.') }}</td>
                                    <td>{{ $entry->booking?->booking_code ?? $entry->promotion?->code ?? '—' }}</td>
                                    <td>{{ $entry->note }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-secondary">Chưa có lịch sử điểm.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
    @endif

    <section class="admin-panel">
        @if (in_array(\App\Models\User::normalizeRole($user->role), [
            \App\Models\User::ROLE_BRANCH_MANAGER,
            \App\Models\User::ROLE_TICKET_SELLER,
            \App\Models\User::ROLE_TICKET_CHECKER,
        ], true))
            <div class="p-3 border-bottom border-secondary">
                <h2 class="h5">Phạm vi rạp được phân công</h2>
                <form method="POST" action="{{ route('admin.users.cinemas', $user) }}">
                    @csrf
                    @method('PUT')
                    <div class="row g-2">
                        @foreach ($cinemas as $cinema)
                            <div class="col-md-6 col-xl-4">
                                <label class="form-check">
                                    <input class="form-check-input" type="checkbox" name="cinemas[]" value="{{ $cinema->id }}" @checked($user->cinemas->contains('id', $cinema->id))>
                                    <span class="form-check-label">{{ $cinema->name }} · {{ $cinema->city }}</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <button class="btn btn-sm btn-danger mt-3" type="submit">Lưu phân công</button>
                </form>
            </div>
        @endif
    </section>

    <section class="admin-panel">
        <div class="admin-panel-heading">
            <h2>Lịch sử đặt vé</h2>
            <span class="small text-secondary">{{ number_format($bookings->total(), 0, ',', '.') }} đơn</span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr><th>Mã đơn vé</th><th>Phim / suất chiếu</th><th>Cụm rạp</th><th>Ngày đặt</th><th>Tổng tiền</th><th>Trạng thái</th><th></th></tr></thead>
                <tbody>
                    @forelse ($bookings as $booking)
                        <tr>
                            <td class="text-warning">{{ $booking->booking_code }}</td>
                            <td>{{ $booking->showtime?->movie?->title ?? 'Phim đã gỡ' }}<div class="small text-secondary">{{ $booking->showtime?->starts_at?->format('d/m/Y H:i') ?? '—' }}</div></td>
                            <td>{{ $booking->showtime?->room?->cinema?->name ?? '—' }}</td>
                            <td>{{ $booking->created_at->format('d/m/Y H:i') }}</td>
                            <td>{{ number_format((float) $booking->total_amount, 0, ',', '.') }} đ</td>
                            <td><span class="badge text-bg-secondary">{{ \App\Support\Labels::bookingStatus($booking->status) }}</span> <span class="badge {{ $booking->payment_status === 'paid' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ \App\Support\Labels::paymentStatus($booking->payment_status) }}</span></td>
                            <td><a href="{{ route('admin.bookings.show', $booking) }}" class="btn btn-sm btn-outline-light">Chi tiết</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><div class="admin-empty-state"><i class="bi bi-ticket" aria-hidden="true"></i>Người dùng chưa có đơn đặt vé.</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($bookings->hasPages())
            <div class="p-3">{{ $bookings->links() }}</div>
        @endif
    </section>
</div>
@endsection
