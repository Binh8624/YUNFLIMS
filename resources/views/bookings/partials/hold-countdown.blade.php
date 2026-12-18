@php($variant = $variant ?? 'panel')
@if ($variant === 'pill')
    {{-- Bản nhỏ nằm trong thanh tổng tiền ở đáy màn hình (trang chọn ghế). --}}
    <div
        class="hold-timer-pill"
        data-hold-timer
        data-active="{{ $active ? 'true' : 'false' }}"
        data-remaining-seconds="{{ $remainingSeconds }}"
        data-total-seconds="{{ (int) config('cinema.hold_minutes', 10) * 60 }}"
        role="status"
        aria-live="polite"
        title="Thời gian giữ ghế còn lại"
        @unless ($active) hidden @endunless
    >
        <span class="hold-timer-pill-label">Giữ ghế</span>
        <strong class="hold-timer-clock" data-hold-countdown>--:--</strong>
        <div class="progress" role="progressbar" aria-label="Thời gian giữ ghế còn lại" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar" data-hold-progress></div>
        </div>
        <span class="hold-timer-expired" data-hold-expired hidden>Hết giờ giữ ghế</span>
    </div>
@else
<section
    class="hold-timer-panel mb-4"
    data-hold-timer
    data-active="{{ $active ? 'true' : 'false' }}"
    data-remaining-seconds="{{ $remainingSeconds }}"
    data-total-seconds="{{ (int) config('cinema.hold_minutes', 10) * 60 }}"
    role="status"
    aria-live="polite"
    @unless ($active) hidden @endunless
>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <div class="hold-timer-label">THỜI GIAN GIỮ GHẾ CÒN LẠI</div>
            <strong class="hold-timer-clock" data-hold-countdown>--:--</strong>
        </div>
        <p class="hold-timer-copy mb-0">Hoàn tất thanh toán trước khi bộ đếm kết thúc.</p>
    </div>
    <div class="progress hold-timer-track mt-3" role="progressbar" aria-label="Thời gian giữ ghế còn lại" aria-valuemin="0" aria-valuemax="100">
        <div class="progress-bar" data-hold-progress></div>
    </div>
    <p class="hold-timer-expired mb-0 mt-2" data-hold-expired hidden>Thời gian giữ ghế đã hết. Đang cập nhật trạng thái ghế…</p>
</section>
@endif

@push('scripts')
    <script>
        (() => {
            const panel = document.querySelector('[data-hold-timer]');
            if (!panel) return;

            let timeoutId;
            let reloadTimeoutId;

            function start(remainingSeconds) {
                window.clearTimeout(timeoutId);
                window.clearTimeout(reloadTimeoutId);
                panel.hidden = false;
                panel.dataset.active = 'true';
                const clock = panel.querySelector('[data-hold-countdown]');
                const progress = panel.querySelector('[data-hold-progress]');
                const progressTrack = panel.querySelector('.progress');
                const expiredMessage = panel.querySelector('[data-hold-expired]');
                const duration = Math.max(1, Number(panel.dataset.totalSeconds));
                const deadline = performance.now() + Math.max(0, Number(remainingSeconds)) * 1000;

                function update() {
                    const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
                    const percent = Math.min(100, (seconds / duration) * 100);
                    clock.textContent = String(Math.floor(seconds / 60)).padStart(2, '0')
                        + ':' + String(seconds % 60).padStart(2, '0');
                    progress.style.width = percent + '%';
                    progressTrack.setAttribute('aria-valuenow', String(Math.round(percent)));
                    panel.classList.toggle('is-warning', seconds > 0 && seconds <= 60);
                    panel.classList.toggle('is-expired', seconds === 0);

                    if (seconds === 0) {
                        expiredMessage.hidden = false;
                        document.querySelectorAll('.seat-checkbox').forEach((checkbox) => {
                            checkbox.disabled = true;
                        });
                        document.querySelectorAll('[data-hold-submit]').forEach((button) => {
                            button.disabled = true;
                        });
                        reloadTimeoutId = window.setTimeout(() => window.location.reload(), 1200);
                        return;
                    }

                    timeoutId = window.setTimeout(update, 250);
                }

                expiredMessage.hidden = true;
                update();
            }

            function stop() {
                window.clearTimeout(timeoutId);
                window.clearTimeout(reloadTimeoutId);
                panel.hidden = true;
                panel.dataset.active = 'false';
            }

            window.YunflimsHoldCountdown = { start, stop };
            window.dispatchEvent(new Event('yunflims-hold-countdown-ready'));

            if (panel.dataset.active === 'true') {
                start(Number(panel.dataset.remainingSeconds));
            }
        })();
    </script>
@endpush
