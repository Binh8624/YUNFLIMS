<div
    data-available-slots-endpoint="{{ route('admin.showtimes.available-slots') }}"
    data-ignore-showtime-id="{{ $ignoreShowtimeId ?? '' }}"
>
    <label for="starts_time" class="form-label">Giờ bắt đầu *</label>
    <select
        id="starts_time"
        name="starts_time"
        class="form-select"
        required
        disabled
    >
        <option value="">Chọn phim, phòng và ngày trước</option>
        @if ($selectedTime)
            <option value="{{ $selectedTime }}" selected>{{ $selectedTime }}</option>
        @endif
    </select>
    <div id="available-slots-status" class="form-text text-secondary" role="status" aria-live="polite">
        Chọn phim, định dạng, phòng và ngày để xem khung giờ còn trống.
    </div>
</div>

<script>
(() => {
    const root = document.currentScript.previousElementSibling;
    const movie = document.querySelector('#movie_id');
    const room = document.querySelector('#room_id');
    const format = document.querySelector('#format_id');
    const date = document.querySelector('#starts_on');
    const time = document.querySelector('#starts_time');
    const status = document.querySelector('#available-slots-status');
    let requestId = 0;

    async function refreshSlots() {
        const currentRequestId = ++requestId;
        const values = [movie.value, room.value, format.value, date.value];
        const selectedTime = time.value;

        time.replaceChildren(new Option('Đang tải khung giờ...', ''));
        time.disabled = true;

        if (values.some(value => value === '')) {
            status.textContent = 'Chọn phim, định dạng, phòng và ngày để xem khung giờ còn trống.';
            return;
        }

        status.textContent = 'Đang kiểm tra lịch phòng...';

        const query = new URLSearchParams({
            movie_id: movie.value,
            room_id: room.value,
            format_id: format.value,
            date: date.value,
            is_special: document.querySelector('#is_special')?.checked ? 1 : 0,
        });
        if (root.dataset.ignoreShowtimeId) {
            query.set('ignore_showtime_id', root.dataset.ignoreShowtimeId);
        }

        try {
            const response = await fetch(`${root.dataset.availableSlotsEndpoint}?${query}`, {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) {
                throw new Error(`Lỗi tải khung giờ (${response.status}).`);
            }

            const result = await response.json();
            if (currentRequestId !== requestId) {
                return;
            }

            time.replaceChildren(new Option('Chọn giờ còn trống', ''));
            const vnd = (value) => Number(value).toLocaleString('vi-VN') + 'đ';
            result.slots.forEach(slot => {
                const price = slot.prices ? ` · Thường ${vnd(slot.prices.standard)} / VIP ${vnd(slot.prices.vip)} / Đôi ${vnd(slot.prices.couple)}` : '';
                time.add(new Option(`${slot.time} – ${slot.end_time}${price}`, slot.time));
            });

            if (result.slots.some(slot => slot.time === selectedTime)) {
                time.value = selectedTime;
            }

            time.disabled = result.slots.length === 0;
            const dayText = result.day
                ? `${result.day.label}: ${result.day.type_label} (nguồn: ${result.day.source}). Giá vé tính tự động theo mục Quy tắc giá. `
                : '';
            status.textContent = dayText + (result.slots.length
                ? `Có ${result.slots.length} khung giờ còn trống. Suất chiếu bao gồm 15 phút vệ sinh sau phim.`
                : 'Ngày này không còn khung giờ phù hợp trong phòng đã chọn.');
            time.dispatchEvent(new Event('change'));
        } catch (error) {
            if (currentRequestId !== requestId) {
                return;
            }

            console.error(error);
            time.replaceChildren(new Option('Không tải được khung giờ', ''));
            status.textContent = 'Không thể tải khung giờ. Vui lòng thử lại.';
        }
    }

    [movie, room, format, date].forEach(input => {
        input.addEventListener('change', () => setTimeout(refreshSlots, 0));
    });

    document.addEventListener('DOMContentLoaded', () => {
        // Ô "Suất chiếu đặc biệt" nằm sau ô giờ nên chỉ gắn sự kiện khi trang đã tải xong; giá dự kiến đổi theo ô này.
        document.querySelector('#is_special')?.addEventListener('change', () => setTimeout(refreshSlots, 0));
        setTimeout(refreshSlots, 0);
    }, { once: true });
})();
</script>
