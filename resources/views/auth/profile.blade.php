@extends('layouts.app')

@section('title', 'Hồ sơ cá nhân - YUNFLIMS')

@section('content')
<div class="container py-4 py-lg-5">
    <div class="row g-4">
        <div class="col-lg-4">
            <aside class="account-side cinema-panel">
                <div class="account-side-head">
                    <div class="profile-avatar">{{ mb_strtoupper(mb_substr($user->shortName(), 0, 1)) }}</div>
                    <div class="min-w-0">
                        <h1 class="h5 mb-0 text-truncate">{{ $user->name }}</h1>
                        <small class="text-secondary d-block text-truncate">{{ $user->email }}</small>
                    </div>
                </div>
                <div class="account-side-stats">
                    <a href="{{ route('membership.index') }}">
                        <span>Hạng</span>
                        <strong><i class="bi bi-gem me-1" aria-hidden="true"></i>{{ $user->memberTierLabel() }}</strong>
                    </a>
                    <a href="{{ route('membership.index') }}">
                        <span>Điểm</span>
                        <strong>{{ number_format($user->loyalty_points ?? 0, 0, ',', '.') }}</strong>
                    </a>
                </div>
                <nav class="account-nav" aria-label="Tài khoản">
                    @foreach ([
                        ['profile', 'bi-person', 'Thông tin cá nhân'],
                        ['bookings.history', 'bi-ticket-perforated', 'Vé của tôi'],
                        ['membership.index', 'bi-gift', 'Thành viên, điểm và voucher'],
                        ['favorites.index', 'bi-heart', 'Phim yêu thích'],
                        ['concession-orders.index', 'bi-cup-straw', 'Đơn đồ ăn'],
                        ['payments.history', 'bi-clock-history', 'Lịch sử giao dịch'],
                    ] as [$routeName, $icon, $label])
                        <a href="{{ route($routeName) }}" class="{{ request()->routeIs($routeName) ? 'active' : '' }}" {!! request()->routeIs($routeName) ? 'aria-current="page"' : '' !!}>
                            <i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                        </a>
                    @endforeach
                </nav>
                <form action="{{ route('logout') }}" method="POST" class="account-logout">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary w-100"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Đăng xuất</button>
                </form>
            </aside>
        </div>

        <div class="col-lg-8 account-main">
            <div class="card bg-dark border-secondary mb-4 cinema-panel">
                <div class="card-body p-4">
                    <h2 class="h4 mb-3">Thông tin cá nhân</h2>

                    @if ($errors->any())
                        <div class="alert alert-danger" role="alert">
                            @foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach
                        </div>
                    @endif

                    <form method="POST" action="{{ route('profile.update') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="profile-name" class="form-label">Họ tên</label>
                                <input id="profile-name" type="text" name="name" value="{{ old('name', $user->name) }}" class="form-control" required autocomplete="name">
                            </div>
                            <div class="col-md-6">
                                <label for="profile-email" class="form-label">Email</label>
                                <input id="profile-email" type="email" name="email" value="{{ old('email', $user->email) }}" class="form-control" required autocomplete="email">
                                <div class="form-text">Đổi email thì cần nhập mật khẩu hiện tại bên dưới và bấm liên kết xác minh gửi tới email mới.</div>
                            </div>
                                <div class="col-md-6">
                                    <label for="profile-email-password" class="form-label">Mật khẩu hiện tại (chỉ cần khi đổi email)</label>
                                    <input id="profile-email-password" type="password" name="current_password_for_email" class="form-control @error('current_password_for_email') is-invalid @enderror" autocomplete="current-password">
                                    @error('current_password_for_email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    @if ($user->google_id)
                                        <div class="form-text">Bạn đăng nhập bằng Google và chưa có mật khẩu? Dùng "Quên mật khẩu" ở trang đăng nhập để đặt mật khẩu trước.</div>
                                    @endif
                                </div>
                            <div class="col-md-6">
                                <label for="profile-phone" class="form-label">Số điện thoại</label>
                                <input id="profile-phone" type="tel" name="phone" value="{{ old('phone', $user->phone) }}" class="form-control" maxlength="30" autocomplete="tel">
                            </div>
                            <div class="col-md-6">
                                <label for="profile-birth-date" class="form-label">Ngày sinh</label>
                                @if ($user->birth_date)
                                    <input id="profile-birth-date" type="text" value="{{ $user->birth_date->format('d/m/Y') }}" class="form-control" disabled>
                                    <div class="form-text">Ngày sinh đã lưu. Muốn sửa, vui lòng liên hệ rạp.</div>
                                @else
                                    <input id="profile-birth-date" type="date" name="birth_date" value="{{ old('birth_date') }}" class="form-control" max="{{ now()->subYears(10)->toDateString() }}" autocomplete="bday">
                                    <div class="form-text">Nhập để nhận quà sinh nhật mỗi năm. Chỉ nhập được một lần.</div>
                                @endif
                            </div>
                        </div>

                        <button type="submit" class="btn btn-red mt-4">Lưu thay đổi</button>
                    </form>
                </div>
            </div>

            <div class="card bg-dark border-secondary mb-4 cinema-panel">
                <div class="card-body p-4">
                    <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
                        <h2 class="h4 mb-0">Phim yêu thích</h2>
                        <a href="{{ route('favorites.index') }}" class="btn btn-outline-light btn-sm">Xem tất cả</a>
                    </div>

                    @if ($favorites->isEmpty())
                        <p class="text-secondary mb-0">Bạn chưa lưu phim nào vào danh sách yêu thích.</p>
                    @else
                        <div class="row g-3">
                            @foreach ($favorites as $favorite)
                                <div class="col-md-6 col-xl-4">
                                    <div class="border border-secondary rounded overflow-hidden h-100">
                                        <a href="{{ route('movies.show', $favorite) }}" class="d-block text-decoration-none">
                                            <img loading="lazy" decoding="async" src="{{ $favorite->poster ?? 'https://placehold.co/600x900/1b1b22/e50914?text=YUNFLIMS' }}" alt="{{ $favorite->title }}" class="img-fluid ys-poster-fit w-100">
                                        </a>
                                        <div class="p-3">
                                            <h5 class="mb-2"><a href="{{ route('movies.show', $favorite) }}" class="text-white text-decoration-none">{{ $favorite->title }}</a></h5>
                                            <div class="small text-secondary">{{ $favorite->format?->name ?? 'Định dạng chưa cập nhật' }}</div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="card bg-dark border-secondary mb-4 cinema-panel" id="discount-proof">
                <div class="card-body p-4">
                    <h2 class="h4 mb-2">Ảnh thẻ học sinh, sinh viên</h2>
                    <p class="small text-secondary">Lưu sẵn ảnh thẻ học sinh, sinh viên hoặc căn cước của bạn để lần sau đặt vé ưu đãi chỉ cần chọn lại, khỏi chụp lại. Ảnh được giữ kín, chỉ nhân viên quầy vé xem khi bạn nhận vé.</p>
                    @error('proof')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                    @error('proof_consent')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                    @if ($user->discount_proof_path)
                        <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
                            <img src="{{ route('profile.discount-proof') }}" alt="Ảnh giấy tờ đã lưu" class="rounded border border-secondary" style="max-height: 140px">
                            <div class="small">
                                <div class="text-success"><i class="bi bi-check-circle me-1"></i>Đã lưu lúc {{ $user->discount_proof_uploaded_at?->format('H:i d/m/Y') }}</div>
                                <form method="POST" action="{{ route('profile.discount-proof.destroy') }}" class="mt-2" onsubmit="return confirm('Xóa ảnh giấy tờ đã lưu?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger">Xóa ảnh</button>
                                </form>
                            </div>
                        </div>
                    @endif
                    <form method="POST" action="{{ route('profile.discount-proof.store') }}" enctype="multipart/form-data">
                        @csrf
                        <label class="form-label small" for="profile-proof">{{ $user->discount_proof_path ? 'Đổi ảnh khác' : 'Chọn hoặc chụp ảnh' }}</label>
                        <x-ui.photo-input id="profile-proof" name="proof" required />
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="proof_consent" value="1" id="profile-proof-consent" required>
                            <label class="form-check-label small" for="profile-proof-consent">Tôi đồng ý cho rạp xem ảnh này để kiểm tra vé ưu đãi.</label>
                        </div>
                        <button type="submit" class="btn btn-outline-light mt-3">Lưu ảnh</button>
                    </form>
                </div>
            </div>

            <div class="card bg-dark border-secondary cinema-panel">
                <div class="card-body p-4">
                    <h2 class="h4 mb-3">Đổi mật khẩu</h2>

                    <form method="POST" action="{{ route('profile.password') }}">
                        @csrf
                        @method('PUT')

                        <div class="row g-3">
                            <div class="col-md-4">
                                <label for="current-password" class="form-label">Mật khẩu hiện tại</label>
                                <input id="current-password" type="password" name="current_password" class="form-control" required autocomplete="current-password">
                            </div>
                            <div class="col-md-4">
                                <label for="new-password" class="form-label">Mật khẩu mới</label>
                                <input id="new-password" type="password" name="password" class="form-control" required autocomplete="new-password">
                            </div>
                            <div class="col-md-4">
                                <label for="password-confirmation" class="form-label">Xác nhận mật khẩu</label>
                                <input id="password-confirmation" type="password" name="password_confirmation" class="form-control" required autocomplete="new-password">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-red mt-4">Đổi mật khẩu</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
