@extends('layouts.manage')

@section('title', 'Soát QR - YUNFLIMS')

@section('content')
<div class="container py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <span class="hero-kicker">KIỂM SOÁT VÉ VÀ NHẬN HÀNG</span>
            <h1 class="h2 mt-2 mb-0">Soát mã QR</h1>
        </div>
    </div>

    @if ($errors->any())<div class="alert alert-danger">@foreach ($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif

    <div class="row g-4 justify-content-center">
        <div class="col-lg-7">
            <section class="cinema-panel p-3 p-lg-4">
                <form method="POST" action="{{ route('staff.scanner.scan') }}" id="staff-scan-form">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label for="scan-type" class="form-label">Loại mã đang soát</label>
                            <select class="form-select" name="scan_type" id="scan-type" required>
                                <option value="ticket">Vé xem phim</option>
                                <option value="concession">Đơn nhận đồ ăn</option>
                            </select>
                        </div>
                        <div class="col-md-7" id="scan-showtime-wrap">
                            <label for="scan-showtime" class="form-label">Suất chiếu đang kiểm tra</label>
                            <select class="form-select" name="showtime_id" id="scan-showtime">
                                <option value="">Chọn suất chiếu</option>
                                @foreach ($showtimes as $showtime)
                                    <option value="{{ $showtime->id }}" @selected($showtime->id === $defaultShowtimeId)>
                                        {{ $showtime->starts_at->format('H:i') }} · {{ $showtime->movie->title }} · {{ $showtime->room->name }}{{ $showtime->status === 'cancelled' ? ' · Đã hủy' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="my-3">
                        <video id="qr-video" class="w-100 rounded bg-black" autoplay playsinline muted style="max-height:420px;display:none"></video>
                        <div id="camera-message" class="small text-secondary">Có thể quét bằng camera hoặc nhập mã/đường dẫn QR thủ công.</div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button class="btn btn-outline-success" type="button" id="start-camera"><i class="bi bi-camera me-1"></i>Bật camera</button>
                        <button class="btn btn-outline-secondary" type="button" id="stop-camera" disabled>Tắt camera</button>
                        <div class="form-check form-switch ms-auto align-self-center">
                            <input class="form-check-input" type="checkbox" role="switch" id="scan-sound" checked>
                            <label class="form-check-label" for="scan-sound"><i class="bi bi-volume-up me-1" aria-hidden="true"></i>Tiếng báo</label>
                        </div>
                    </div>
                    <hr class="border-secondary">
                    <label class="form-label" for="scan-code">Mã hoặc nội dung QR</label>
                    <div class="input-group">
                        <input id="scan-code" name="code" class="form-control" autocomplete="off" maxlength="3000" required placeholder="Quét QR hoặc nhập mã vé">
                        <button class="btn btn-danger" type="submit">Xác thực và ghi nhận</button>
                    </div>
                    <div id="scan-result" class="alert mt-3 mb-0 d-none" role="status" aria-live="polite"></div>
                    <div id="combined-result" class="row g-3 mt-1 d-none"></div>
                </form>
            </section>

            <section class="cinema-panel p-3 p-lg-4 mt-4" aria-labelledby="scan-history-title">
                <h2 id="scan-history-title" class="h6 mb-2">Lượt soát gần đây</h2>
                <ol class="scan-history mb-0" id="scan-history">
                    <li class="text-secondary small">Chưa có lượt soát nào trong lần mở trang này.</li>
                </ol>
            </section>
        </div>
        <div class="col-lg-5">
            <aside class="cinema-panel p-3 p-lg-4 h-100">
                <h2 class="h5">Quy tắc xác thực</h2>
                <ul class="text-secondary mb-0">
                    <li>Vé xem phim và QR đồ ăn được xác thực theo hai loại dữ liệu riêng.</li>
                    <li>QR tổng hợp của đơn (in ở chi tiết đơn) được tự nhận diện và tách thành vé xem phim và vé đồ ăn; bấm nút của từng vé để ghi nhận.</li>
                    <li>Vé phim phải thanh toán, chưa bị hủy, đúng suất chiếu và chưa được soát.</li>
                    <li>Đơn đồ ăn phải thanh toán, ở trạng thái sẵn sàng nhận và chưa giao.</li>
                    <li>Mỗi mã chỉ được ghi nhận một lần, kể cả khi hai máy quét cùng lúc.</li>
                    <li>Muốn quét bằng camera thì trang web phải chạy địa chỉ bảo mật (có biểu tượng ổ khóa) và dùng trình duyệt Chrome hoặc Edge mới; nếu không, gõ mã vào ô bên trên.</li>
                </ul>
            </aside>
        </div>
    </div>
</div>

{{-- Kết quả soát hiện to toàn màn hình: xanh là cho vào, đỏ là không, vàng là cần xem lại. Chạm để đóng. --}}
<div class="scan-flash" id="scan-flash" hidden role="alert" aria-live="assertive">
    <div class="scan-flash-box">
        <i class="bi scan-flash-icon" aria-hidden="true"></i>
        <div class="scan-flash-title"></div>
        <div class="scan-flash-detail"></div>
        <div class="scan-flash-proof"></div>
        <div class="scan-flash-hint">Chạm vào màn hình hoặc bấm phím bất kỳ để soát tiếp</div>
    </div>
</div>

<script>
    (() => {
        const form = document.getElementById('staff-scan-form');
        const type = document.getElementById('scan-type');
        const showtimeWrap = document.getElementById('scan-showtime-wrap');
        const showtime = document.getElementById('scan-showtime');
        const video = document.getElementById('qr-video');
        const result = document.getElementById('scan-result');
        const cameraMessage = document.getElementById('camera-message');
        const startButton = document.getElementById('start-camera');
        const stopButton = document.getElementById('stop-camera');
        let detector = null;
        let stream = null;
        let busy = false;
        let scanning = false;

        function syncType() {
            const ticketMode = type.value === 'ticket';
            showtimeWrap.classList.toggle('d-none', !ticketMode);
            showtime.required = false; // QR tổng hợp không cần chọn suất trước; máy chủ vẫn bắt buộc suất khi soát vé riêng.
        }

        const statusLabels = {
            valid: 'HỢP LỆ',
            used: 'ĐÃ SỬ DỤNG',
            wrong_showtime: 'SAI SUẤT CHIẾU',
            expired: 'HẾT HẠN',
            too_early: 'CHƯA ĐẾN GIỜ SOÁT',
            cancelled: 'ĐÃ HỦY',
            unpaid: 'CHƯA THANH TOÁN',
            not_ready: 'CHƯA SẴN SÀNG',
            wrong_type: 'SAI LOẠI MÃ',
            invalid: 'KHÔNG HỢP LỆ',
            combined: 'QR TỔNG HỢP'
        };

        const flash = document.getElementById('scan-flash');
        const soundToggle = document.getElementById('scan-sound');
        const history = document.getElementById('scan-history');
        let flashTimer;
        let audioContext;

        soundToggle.checked = localStorage.getItem('yf-scan-sound') !== 'off';
        soundToggle.addEventListener('change', () => localStorage.setItem('yf-scan-sound', soundToggle.checked ? 'on' : 'off'));

        // Tiếng báo: hai tiếng "tít" cao là hợp lệ, một tiếng trầm dài là bị từ chối.
        function beep(kind) {
            if (!soundToggle.checked) return;
            try {
                audioContext ??= new (window.AudioContext || window.webkitAudioContext)();
                const tones = kind === 'ok' ? [[880, 0, .12], [1320, .15, .14]] : (kind === 'warn' ? [[520, 0, .25]] : [[220, 0, .5]]);
                tones.forEach(([frequency, start, length]) => {
                    const oscillator = audioContext.createOscillator();
                    const gain = audioContext.createGain();
                    oscillator.type = kind === 'ok' ? 'sine' : 'square';
                    oscillator.frequency.value = frequency;
                    gain.gain.setValueAtTime(.18, audioContext.currentTime + start);
                    gain.gain.exponentialRampToValueAtTime(.001, audioContext.currentTime + start + length);
                    oscillator.connect(gain).connect(audioContext.destination);
                    oscillator.start(audioContext.currentTime + start);
                    oscillator.stop(audioContext.currentTime + start + length + .02);
                });
            } catch (error) {
                // Máy không phát được âm thanh: vẫn có màu báo trên màn hình.
            }
        }

        function hideFlash() {
            window.clearTimeout(flashTimer);
            flash.hidden = true;
            document.getElementById('scan-code').focus();
        }

        function showFlash(kind, title, detail, proof) {
            flash.className = 'scan-flash is-' + kind;
            flash.querySelector('.scan-flash-icon').className = 'bi scan-flash-icon ' + ({ ok: 'bi-check-circle-fill', warn: 'bi-exclamation-triangle-fill', error: 'bi-x-octagon-fill', info: 'bi-qr-code' }[kind]);
            flash.querySelector('.scan-flash-title').textContent = title;
            flash.querySelector('.scan-flash-detail').textContent = detail;
            flash.querySelector('.scan-flash-proof').textContent = proof ? '⚠ ' + proof : '';
            flash.hidden = false;
            beep(kind);
            if (navigator.vibrate) navigator.vibrate(kind === 'ok' ? 80 : [120, 60, 120]);
            window.clearTimeout(flashTimer);
            // Vé có lưu ý (giấy tờ ưu đãi) giữ lâu hơn để nhân viên kịp đọc.
            flashTimer = window.setTimeout(hideFlash, proof ? 6000 : (kind === 'ok' ? 2000 : 3500));
        }

        flash.addEventListener('click', hideFlash);
        document.addEventListener('keydown', (event) => {
            if (!flash.hidden && event.key !== 'Tab') hideFlash();
        });

        function addHistory(kind, title, detail) {
            if (history.querySelector('.text-secondary.small') && history.children.length === 1) history.innerHTML = '';
            const item = document.createElement('li');
            item.className = 'scan-history-item is-' + kind;
            const time = document.createElement('span');
            time.className = 'scan-history-time';
            time.textContent = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            const text = document.createElement('span');
            text.textContent = title + (detail ? ' · ' + detail : '');
            item.append(time, text);
            history.prepend(item);
            while (history.children.length > 8) history.lastElementChild.remove();
        }

        const combined = document.getElementById('combined-result');
        const esc = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

        // QR tổng hợp: hiện 2 khối riêng (vé xem phim / vé đồ ăn), mỗi khối có nút ghi nhận riêng.
        function showCombined(data) {
            const label = (status) => statusLabels[status] || status;
            const tone = (status) => status === 'valid' ? 'success' : (['used', 'not_ready'].includes(status) ? 'warning' : 'danger');
            const t = data.ticket;
            let html = '<div class="col-md-6"><div class="border border-' + tone(t.status) + ' rounded p-3 h-100">'
                + '<div class="small text-secondary">VÉ XEM PHIM</div><div class="fw-bold text-' + tone(t.status) + '">' + esc(label(t.status)) + '</div>'
                + '<div>' + esc(t.movie) + '</div><div class="small text-secondary">' + esc(t.showtime) + ' · ' + esc(t.room) + '</div>'
                + '<div class="small mt-1">Ghế: ' + esc((t.seats || []).join(', ')) + '</div>'
                + (t.status === 'valid' ? '<button type="button" class="btn btn-sm btn-success mt-2" data-combined-ticket>Soát vé xem phim</button>' : '')
                + '</div></div>';
            html += '<div class="col-md-6"><div class="border border-secondary rounded p-3 h-100"><div class="small text-secondary">VÉ ĐỒ ĂN</div>';
            if (!data.food || !data.food.length) {
                html += '<div class="text-secondary">Đơn không có đồ ăn.</div>';
            } else {
                data.food.forEach((order) => {
                    html += '<div class="mt-2 text-break"><span class="fw-bold text-' + tone(order.status) + '">' + esc(label(order.status)) + '</span> · ' + esc(order.code)
                        + '<div class="small text-secondary">' + esc(order.fulfillment) + '</div>'
                        + '<div class="small">' + order.items.map((item) => esc(item.product_name) + ' × ' + esc(item.quantity)).join(', ') + '</div>'
                        + (order.status === 'valid' ? '<button type="button" class="btn btn-sm btn-warning mt-1" data-combined-food="' + esc(order.code) + '">Giao đồ ăn</button>' : '')
                        + '</div>';
                });
            }
            html += '</div></div>';
            combined.innerHTML = html;
            combined.classList.remove('d-none');
            combined.querySelector('[data-combined-ticket]')?.addEventListener('click', () => {
                type.value = 'ticket';
                syncType();
                showtime.value = String(t.showtime_id);
                sendCode(t.code, { scan_type: 'ticket', showtime_id: t.showtime_id });
            });
            combined.querySelectorAll('[data-combined-food]').forEach((button) => button.addEventListener('click', () => {
                sendCode(button.dataset.combinedFood, { scan_type: 'concession', showtime_id: null });
            }));
        }

        function showResult(data, ok) {
            if (data.type === 'combined' && data.ticket) {
                result.className = 'alert mt-3 mb-0 alert-info';
                result.textContent = 'QR TỔNG HỢP: ' + (data.message || '');
                showCombined(data);
                beep('warn');
                addHistory('info', 'QR tổng hợp', data.ticket.movie);
                return;
            }
            const warning = ['used', 'wrong_showtime', 'wrong_type', 'not_ready', 'too_early'].includes(data.status);
            const kind = ok ? 'ok' : (warning ? 'warn' : 'error');
            const title = statusLabels[data.status] || (ok ? 'HỢP LỆ' : 'KHÔNG HỢP LỆ');
            const detailParts = [];
            if (Array.isArray(data.seats) && data.seats.length) detailParts.push('Ghế ' + data.seats.join(', '));
            if (data.movie) detailParts.push(data.movie);
            if (data.showtime) detailParts.push(data.showtime);
            if (data.room) detailParts.push(data.room);
            if (Array.isArray(data.items)) detailParts.push(data.items.map((item) => item.product_name + ' × ' + item.quantity).join(', '));
            const detail = detailParts.length ? detailParts.join(' · ') : (data.message || '');
            showFlash(kind, title, detail, data.proof);
            addHistory(kind, title, detailParts.length ? detailParts.slice(0, 2).join(' · ') : (data.message || ''));
            result.className = 'alert mt-3 mb-0 ' + (ok ? 'alert-success' : (warning ? 'alert-warning' : 'alert-danger'));
            result.textContent = (statusLabels[data.status] ? statusLabels[data.status] + ': ' : '')
                + (data.message || 'Không thể xác thực mã.');
            if (data.code) result.textContent += ' · ' + data.code;
            if (data.movie) result.textContent += ' · ' + data.movie;
            if (data.showtime) result.textContent += ' · ' + data.showtime;
            if (data.room) result.textContent += ' · ' + data.room;
            if (Array.isArray(data.seats) && data.seats.length) result.textContent += ' · Ghế: ' + data.seats.join(', ');
            if (Array.isArray(data.items)) {
                data.items.forEach((item) => {
                    result.textContent += ' · ' + item.product_name + ' × ' + item.quantity;
                });
            }
            if (data.proof) {
                const proof = document.createElement('div');
                proof.className = 'fw-bold mt-2 text-danger';
                proof.textContent = '⚠ ' + data.proof;
                result.appendChild(proof);
            }
        }

        async function sendCode(code, override = null) {
            if (busy) return;
            busy = true;
            document.getElementById('scan-code').value = code;
            if (!override) combined.classList.add('d-none');
            try {
                const payload = override ? { code, ...override } : {
                    code,
                    scan_type: type.value,
                    showtime_id: type.value === 'ticket' ? showtime.value : null
                };
                const response = await fetch(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value
                    },
                    body: JSON.stringify(payload)
                });
                if (response.status === 419 || response.status === 401) {
                    showResult({ status: 'invalid', message: 'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang.' }, false);
                    return;
                }
                if (response.status === 429) {
                    showResult({ status: 'invalid', message: 'Quét quá nhanh. Vui lòng đợi vài giây.' }, false);
                    return;
                }
                const data = await response.json();
                showResult(data, response.ok && data.valid === true);
                // Sẵn sàng cho lượt quét kế tiếp (máy quét cầm tay gõ mã rồi tự nhấn Enter).
                document.getElementById('scan-code').value = '';
            } catch (error) {
                showResult({ message: 'Không thể kết nối máy chủ để xác thực mã.' }, false);
            } finally {
                window.setTimeout(() => { busy = false; }, 1200);
            }
        }

        type.addEventListener('change', syncType);
        syncType();

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            sendCode(document.getElementById('scan-code').value.trim());
        });

        async function scanFrame() {
            if (!scanning || busy) {
                if (scanning) window.requestAnimationFrame(scanFrame);
                return;
            }
            try {
                const codes = await detector.detect(video);
                if (codes.length) {
                    await sendCode(codes[0].rawValue);
                }
            } catch (error) {
                cameraMessage.textContent = 'Không thể đọc QR từ camera. Nhập mã thủ công.';
                stopCamera();
            }
            if (scanning) window.requestAnimationFrame(scanFrame);
        }

        async function startCamera() {
            if (!('BarcodeDetector' in window) || !navigator.mediaDevices?.getUserMedia) {
                cameraMessage.textContent = 'Trình duyệt không hỗ trợ quét QR bằng camera. Nhập mã thủ công.';
                return;
            }
            try {
                detector = new BarcodeDetector({ formats: ['qr_code'] });
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                video.srcObject = stream;
                video.style.display = 'block';
                await video.play();
                scanning = true;
                startButton.disabled = true;
                stopButton.disabled = false;
                cameraMessage.textContent = 'Đưa mã QR vào khung hình để xác thực.';
                window.requestAnimationFrame(scanFrame);
            } catch (error) {
                cameraMessage.textContent = 'Không thể bật camera. Kiểm tra quyền camera hoặc nhập mã thủ công.';
                stopCamera();
            }
        }

        function stopCamera() {
            scanning = false;
            if (stream) stream.getTracks().forEach((track) => track.stop());
            stream = null;
            video.srcObject = null;
            video.style.display = 'none';
            startButton.disabled = false;
            stopButton.disabled = true;
        }

        startButton.addEventListener('click', startCamera);
        stopButton.addEventListener('click', stopCamera);
        window.addEventListener('pagehide', stopCamera);
    })();
</script>
@endsection
