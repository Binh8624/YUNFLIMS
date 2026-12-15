@extends('layouts.app')

@section('title', 'Thành viên YUNFLIMS')

@section('content')
<div class="container py-5">
    <span class="hero-kicker">THÀNH VIÊN</span>
    <h1 class="h2 mt-2 mb-4">Điểm thưởng và ưu đãi</h1>

    @if ($errors->any())
        <div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif

    @if ($birthdayVoucher)
        <div class="alert alert-warning d-flex align-items-center gap-3" role="status">
            <i class="bi bi-gift fs-3"></i>
            <div>
                <strong>Chúc mừng sinh nhật {{ $user->name }}!</strong>
                YUNFLIMS tặng bạn mã <strong>{{ $birthdayVoucher->code }}</strong> ({{ $birthdayVoucher->name }}),
                dùng được đến hết ngày {{ $birthdayVoucher->ends_at->format('d/m/Y') }} khi đặt vé trên trang web.
            </div>
        </div>
    @elseif (! $user->birth_date && $user->role === \App\Models\User::ROLE_CUSTOMER && config('loyalty.birthday.enabled'))
        <div class="alert alert-secondary small" role="note">
            <i class="bi bi-gift me-1"></i> Thêm ngày sinh trong <a href="{{ route('profile') }}">trang cá nhân</a> để nhận quà sinh nhật mỗi năm.
        </div>
    @endif

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <section class="cinema-panel p-4 h-100" aria-labelledby="tier-heading">
                <p class="text-secondary mb-1">Hạng hiện tại</p>
                <h2 id="tier-heading" class="h3 text-warning">{{ $progress['current']['label'] }}</h2>
                <p class="small text-secondary">{{ $progress['current']['perks'] }}</p>
                <div class="d-flex justify-content-between mt-3">
                    <span>Điểm khả dụng</span><strong class="fs-4">{{ number_format($user->loyalty_points, 0, ',', '.') }}</strong>
                </div>
                <div class="d-flex justify-content-between small text-secondary">
                    <span>Điểm tích lũy trọn đời</span><span>{{ number_format($progress['lifetime'], 0, ',', '.') }}</span>
                </div>
                @if ($progress['next'])
                    <div class="progress mt-3" role="progressbar" aria-label="Tiến độ lên hạng" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100" style="height:10px">
                        <div class="progress-bar bg-warning" style="width: {{ $progress['percent'] }}%"></div>
                    </div>
                    <p class="small mt-2 mb-0">Còn <strong>{{ number_format($progress['needed'], 0, ',', '.') }}</strong> điểm để lên hạng <strong>{{ $progress['next']['label'] }}</strong>.</p>
                @else
                    <p class="small mt-3 mb-0 text-success">Bạn đang ở hạng cao nhất.</p>
                @endif
            </section>
        </div>
        <div class="col-lg-7">
            <section class="cinema-panel p-4 h-100" aria-labelledby="tier-rules">
                <h2 id="tier-rules" class="h5">Quy tắc hạng thành viên</h2>
                <div class="table-responsive">
                    <table class="table table-dark table-sm mb-2">
                        <thead><tr><th>Hạng</th><th>Điểm trọn đời</th><th>Hệ số tích điểm</th></tr></thead>
                        <tbody>
                        @foreach ($tiers as $key => $tier)
                            <tr class="{{ $key === $progress['current']['key'] ? 'table-active' : '' }}"><td>{{ $tier['label'] }}</td><td>từ {{ number_format($tier['min'], 0, ',', '.') }}</td><td>x{{ rtrim(rtrim(number_format($tier['multiplier'], 1, ',', '.'), '0'), ',') }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="small text-secondary mb-0">Mỗi {{ number_format(config('loyalty.vnd_per_point'), 0, ',', '.') }}đ thực trả (sau giảm giá) được 1 điểm. Đổi điểm không làm giảm hạng. Đơn được hoàn tiền sẽ bị thu hồi điểm.</p>
            </section>
        </div>
    </div>

    <section class="cinema-panel p-4 mb-4" aria-labelledby="reward-heading">
        <h2 id="reward-heading" class="h5 mb-3">Đổi điểm lấy quà</h2>
        <div class="row g-3">
            @foreach ($rewards as $key => $reward)
                <div class="col-md-4">
                    <div class="border border-secondary rounded p-3 h-100 d-flex flex-column">
                        <strong>{{ $reward['name'] }}</strong>
                        <span class="text-warning my-2">{{ number_format($reward['points'], 0, ',', '.') }} điểm</span>
                        <form method="POST" action="{{ route('membership.redeem') }}" class="mt-auto" onsubmit="return confirm('Dùng {{ $reward['points'] }} điểm để đổi quà này?')">
                            @csrf
                            <input type="hidden" name="reward" value="{{ $key }}">
                            <button class="btn btn-sm {{ $user->loyalty_points >= $reward['points'] ? 'btn-warning' : 'btn-outline-secondary' }} w-100" type="submit" @disabled($user->loyalty_points < $reward['points'])>Đổi quà</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    <div class="row g-4">
        <div class="col-lg-6">
            <section class="cinema-panel p-4 h-100" aria-labelledby="voucher-heading">
                <h2 id="voucher-heading" class="h5 mb-3">Voucher của tôi</h2>
                @forelse ($vouchers as $voucher)
                    @php($usable = $voucher->is_active && $voucher->usage_count < $voucher->usage_limit && (! $voucher->ends_at || $voucher->ends_at->isFuture()))
                    <div class="d-flex justify-content-between align-items-center border-bottom border-secondary py-2">
                        <div><strong class="{{ $usable ? 'text-warning' : 'text-secondary' }}">{{ $voucher->code }}</strong><div class="small text-secondary">{{ $voucher->name }} · hạn {{ $voucher->ends_at?->format('d/m/Y') }}</div></div>
                        <span class="badge {{ $usable ? 'bg-success' : 'bg-secondary' }}">{{ $usable ? 'Dùng được' : ($voucher->usage_count >= $voucher->usage_limit ? 'Đã dùng' : 'Hết hạn') }}</span>
                    </div>
                @empty
                    <p class="text-secondary mb-0">Bạn chưa có voucher. Đổi điểm ở trên để nhận voucher.</p>
                @endforelse
                @if ($memberOffers->isNotEmpty())
                    <h3 class="h6 mt-4">Ưu đãi theo hạng</h3>
                    @foreach ($memberOffers as $offer)
                        <div class="small py-1"><strong class="text-warning">{{ $offer->code }}</strong> · {{ $offer->describeDiscount() }} · hạng {{ \App\Models\User::memberTierOptions()[$offer->min_member_tier] ?? $offer->min_member_tier }}+</div>
                    @endforeach
                @endif
            </section>
        </div>
        <div class="col-lg-6">
            <section class="cinema-panel p-4 h-100" aria-labelledby="history-heading">
                <h2 id="history-heading" class="h5 mb-3">Lịch sử điểm</h2>
                @forelse ($transactions as $transaction)
                    @php($plus = $transaction->type === \App\Models\LoyaltyPointTransaction::TYPE_EARN)
                    <div class="d-flex justify-content-between border-bottom border-secondary py-2">
                        <div class="small">{{ $transaction->note }}<div class="text-secondary">{{ $transaction->created_at->format('d/m/Y H:i') }}</div></div>
                        <div class="text-end"><strong class="{{ $plus ? 'text-success' : 'text-danger' }}">{{ $plus ? '+' : '−' }}{{ number_format($transaction->points, 0, ',', '.') }}</strong><div class="small text-secondary">Số dư {{ number_format($transaction->balance_after, 0, ',', '.') }}</div></div>
                    </div>
                @empty
                    <p class="text-secondary mb-0">Chưa có giao dịch điểm.</p>
                @endforelse
                <div class="mt-3">{{ $transactions->links() }}</div>
            </section>
        </div>
    </div>
</div>
@endsection
