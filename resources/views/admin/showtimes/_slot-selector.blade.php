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
    <div id="available-slots-price" class="form-text text-light" aria-live="polite"></div>
    <div id="available-slots-surcharge" class="form-text text-warning" hidden></div>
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
    const priceInfo = document.querySelector('#available-slots-price');
    const surchargeInfo = document.querySelector('#available-slots-surcharge');
    const vnd = (value) => Number(value).toLocaleString('vi-VN') + 'đ';
    const priceText = (prices) => `Thường ${vnd(prices.standard)} / VIP ${vnd(prices.vip)} / Đôi ${vnd(prices.couple)}`;
    let slotsByTime = {};
    let requestId = 0;

    // Giá chỉ hiện một lần bên dưới ô giờ, theo khung giờ đang chọn.
    function showSelectedSlot() {
        const slot = slotsByTime[time.value];
        priceInfo.textContent = slot
            ? `Phim chiếu ${slot.time} – ${slot.end_time}, sau đó phòng nghỉ 15 phút để dọn. Giá vé suất này: ${priceText(slot.prices)}.`
            : '';
    }
    time.addEventListener('change', showSelectedSlot);

    async function refreshSlots() {
        const currentRequestId = ++requestId;
        const values = [movie.value, room.value, format.value, date.value];
        const selectedTime = time.value;

        time.replaceChildren(new Option('Đang tải khung giờ...', ''));
        slotsByTime = {};
        priceInfo.textContent = '';
        surchargeInfo.hidden = true;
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
            // Giá phổ biến nhất trong ngày; chỉ khung giờ có giá khác mới ghi giá riêng trên dòng.
            const counts = {};
            result.slots.forEach(slot => {
                const key = JSON.stringify(slot.prices);
                counts[key] = (counts[key] || 0) + 1;
            });
            const commonKey = Object.keys(counts).sort((a, b) => counts[b] - counts[a])[0];
            result.slots.forEach(slot => {
                slotsByTime[slot.time] = slot;
                const differs = slot.prices && JSON.stringify(slot.prices) !== commonKey;
                const label = `${slot.time} – ${slot.end_time}` + (differs ? ` (giá khác: ${priceText(slot.prices)})` : '');
                time.add(new Option(label, slot.time));
            });

            if (result.slots.some(slot => slot.time === selectedTime)) {
                time.value = selectedTime;
            }

            time.disabled = result.slots.length === 0;
            const dayText = result.day ? `${result.day.label}: ${result.day.type_label}. ` : '';
            const commonPrices = commonKey ? JSON.parse(commonKey) : null;
            status.textContent = dayText + (result.slots.length
                ? `Có ${result.slots.length} khung giờ còn trống. Giá vé hôm đó: ${priceText(commonPrices)} (tính tự động theo Quy tắc giá vé).`
                : 'Ngày này không còn khung giờ phù hợp trong phòng đã chọn.');
            if (result.day && result.day.surcharge_off) {
                surchargeInfo.textContent = `Hôm đó là ${result.day.type_label.toLowerCase()} nhưng phụ thu ${result.day.type_label.toLowerCase()} đang tắt nên giá như ngày thường. Bật ở trang Quy tắc giá vé nếu muốn tăng giá.`;
                surchargeInfo.hidden = false;
            }
            if (result.day && result.day.special_off) {
                surchargeInfo.textContent = (surchargeInfo.hidden ? '' : surchargeInfo.textContent + ' ') + 'Phụ thu suất chiếu đặc biệt đang tắt nên tích "Suất chiếu đặc biệt" không làm đổi giá. Bật ở trang Giá vé nếu muốn tăng giá.';
                surchargeInfo.hidden = false;
            }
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
