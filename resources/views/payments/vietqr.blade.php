@extends('layouts.app')

@section('title', 'Thanh toán bằng mã QR - YUNFLIMS')

@push('styles')
<style>
    .vietqr-card { background: #fff; color: #1f2a44; border-radius: 16px; max-width: 460px; margin: 0 auto; }
    .vietqr-brand { font-weight: 800; letter-spacing: .5px; font-size: 1.6rem; }
    .vietqr-brand .v { color: #e4252f; }
    .vietqr-brand .q { color: #0c4a8c; }
    .vietqr-code { border: 3px solid #0c4a8c; border-radius: 12px; padding: 6px; display: inline-block; background: #fff; }
    .vietqr-code svg { width: 260px; height: 260px; display: block; }
    .vietqr-row { display: flex; justify-content: space-between; align-items: center; gap: .75rem; padding: .55rem 0; border-top: 1px solid #e7ebf3; text-align: left; }
    .vietqr-row .k { color: #5b6478; font-size: .9rem; }
    .vietqr-row .v { font-weight: 700; color: #0c2f63; word-break: break-all; }
    .vietqr-copy { border: 1px solid #c9d3e6; background: #f4f7fc; color: #0c2f63; border-radius: 8px; font-size: .8rem; padding: .15rem .55rem; white-space: nowrap; }
    .vietqr-amount { color: #e4252f; font-size: 1.35rem; }
    .vietqr-wait { color: #0c4a8c; }
</style>
@endpush

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-7 col-xl-6">
            <h1 class="h3 text-uppercase mb-4 text-center">Thanh toán bằng mã QR</h1>

            @if ($payment->booking)
                @include('bookings.partials.hold-countdown', [
                    'active' => $remainingSeconds !== null,
                    'remainingSeconds' => $remainingSeconds ?? 0,
                ])
            @endif

            <div class="vietqr-card shadow p-4 text-center">
                <div class="vietqr-brand mb-2"><span class="v">Viet</span><span class="q">QR</span></div>
                <div class="vietqr-code mb-2" role="img" aria-label="Mã QR chuyển khoản {{ number_format((float) $payment->amount, 0, ',', '.') }} đồng">
                    {!! $qrSvg !!}
                </div>
                <p class="small text-muted mb-3">Mở ứng dụng ngân hàng bất kỳ, chọn quét mã QR và quét mã này.<br>Số tiền và nội dung đã được điền sẵn.</p>

                <div class="vietqr-row">
                    <span class="k">Số tiền</span>
                    <span class="v vietqr-amount">{{ number_format((float) $payment->amount, 0, ',', '.') }} đ</span>
                    <button type="button" class="vietqr-copy" data-copy="{{ (int) round((float) $payment->amount) }}">Sao chép</button>
                </div>
                <div class="vietqr-row">
                    <span class="k">Nội dung chuyển khoản</span>
                    <span class="v">{{ $content }}</span>
                    <button type="button" class="vietqr-copy" data-copy="{{ $content }}">Sao chép</button>
                </div>
                <div class="vietqr-row">
                    <span class="k">Số tài khoản</span>
                    <span class="v">{{ $account['account_no'] }}</span>
                    <button type="button" class="vietqr-copy" data-copy="{{ $account['account_no'] }}">Sao chép</button>
                </div>
                <div class="vietqr-row">
                    <span class="k">Chủ tài khoản</span>
                    <span class="v">{{ $account['account_name'] }}</span>
                    <span></span>
                </div>
                <div class="vietqr-row">
                    <span class="k">Ngân hàng</span>
                    <span class="v">{{ $account['bank_name'] }}</span>
                    <span></span>
                </div>

                <p class="vietqr-wait small mt-3 mb-0" data-vietqr-wait role="status" aria-live="polite">
                    <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                    Đang chờ tiền về tài khoản rạp. Trang sẽ tự chuyển khi rạp nhận được tiền.
                </p>
            </div>

            <div class="alert alert-warning mt-4 small">
                <strong>Lưu ý:</strong> chuyển <strong>đúng số tiền</strong> và giữ <strong>nguyên nội dung {{ $content }}</strong> để rạp nhận ra đơn của bạn.
                Đã chuyển khoản rồi thì đừng chọn cách thanh toán khác, tránh bị trừ tiền hai lần.
            </div>

            <div class="d-flex flex-wrap justify-content-between gap-2">
                <a href="{{ $backUrl }}" class="btn btn-outline-light">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Chọn cách thanh toán khác
                </a>
                <a href="{{ $doneUrl }}" class="btn btn-warning">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Tôi đã chuyển khoản xong
                </a>
            </div>
            <p class="small text-secondary mt-3">
                Bấm "Tôi đã chuyển khoản xong" để xem đơn. Vé sẽ được xác nhận ngay khi rạp nhận được tiền
                (thường trong vài phút). Mã đơn của bạn: {{ $payment->booking?->booking_code ?? $payment->concessionOrder?->order_code }}.
            </p>
            <form method="POST" action="{{ route('payment.vietqr.abandon', $payment) }}" class="mt-2" data-abandon-qr
                  onsubmit="return confirm('Chỉ bấm khi bạn CHƯA chuyển khoản. Bỏ mã QR này để đổi mã giảm giá hoặc đồ ăn?')">
                @csrf
                <button type="submit" class="btn btn-link btn-sm text-secondary p-0">Chưa chuyển khoản và muốn đổi mã giảm giá hoặc đồ ăn? Bỏ mã QR này</button>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (() => {
        document.querySelectorAll('[data-copy]').forEach((button) => {
            button.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(button.dataset.copy);
                    const old = button.textContent;
                    button.textContent = 'Đã chép';
                    setTimeout(() => { button.textContent = old; }, 1500);
                } catch (error) {
                    window.prompt('Sao chép nội dung này:', button.dataset.copy);
                }
            });
        });

        const statusUrl = @json($statusUrl);
        let stopped = false;
        async function check() {
            if (stopped) return;
            try {
                const response = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                if (response.ok) {
                    const data = await response.json();
                    if (!data.waiting) {
                        stopped = true;
                        window.location.href = data.redirect;
                        return;
                    }
                }
            } catch (error) {
                // Mất mạng tạm thời: thử lại ở lần sau.
            }
            setTimeout(check, 5000);
        }
        setTimeout(check, 5000);
    })();
</script>
@endpush
