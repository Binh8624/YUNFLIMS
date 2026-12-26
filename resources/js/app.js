import * as bootstrap from 'bootstrap';
import './bootstrap';

// Bản đóng gói qua Vite không tự gắn "bootstrap" vào window như bản tải từ CDN,
// nên trước đây window.bootstrap không có và ảnh lớn trang chủ không tự chuyển. Gắn lại ở đây.
window.bootstrap = bootstrap;

const adminSidebarToggle = document.querySelectorAll('[data-admin-sidebar-toggle]');
const adminSidebar = document.getElementById('adminProSidebar');

adminSidebarToggle.forEach((toggle) => {
    toggle.addEventListener('click', () => {
        const isMobile = window.matchMedia('(max-width: 991.98px)').matches;
        const className = isMobile ? 'admin-pro-mobile-open' : 'admin-pro-collapsed';
        const isExpanded = document.body.classList.toggle(className);

        if (isMobile) {
            document.querySelectorAll('[data-admin-sidebar-toggle][aria-controls]').forEach((button) => {
                button.setAttribute('aria-expanded', String(isExpanded));
            });
        }
    });
});

adminSidebar?.querySelectorAll('a').forEach((link) => {
    link.addEventListener('click', () => {
        if (window.matchMedia('(max-width: 991.98px)').matches) {
            document.body.classList.remove('admin-pro-mobile-open');
            document.querySelectorAll('[data-admin-sidebar-toggle][aria-controls]').forEach((button) => {
                button.setAttribute('aria-expanded', 'false');
            });
        }
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.body.classList.contains('admin-pro-mobile-open')) {
        document.body.classList.remove('admin-pro-mobile-open');
        document.querySelectorAll('[data-admin-sidebar-toggle][aria-controls]').forEach((button) => {
            button.setAttribute('aria-expanded', 'false');
        });
    }
});

document.querySelectorAll('[data-movie-suggestions]').forEach((input) => {
    const suggestions = document.getElementById(input.getAttribute('list'));
    let timer;
    let request;

    input.addEventListener('input', () => {
        window.clearTimeout(timer);

        const search = input.value.trim();

        if (search.length < 2) {
            request?.abort();
            suggestions.replaceChildren();
            return;
        }

        timer = window.setTimeout(async () => {
            request?.abort();
            request = new AbortController();

            const endpoint = new URL(input.dataset.movieSuggestions, window.location.origin);
            endpoint.searchParams.set('search', search);

            try {
                const response = await fetch(endpoint, {
                    headers: { Accept: 'application/json' },
                    signal: request.signal,
                });

                if (! response.ok) {
                    throw new Error(`Movie suggestions request failed (${response.status}).`);
                }

                const titles = await response.json();
                const options = titles.map((title) => {
                    const option = document.createElement('option');
                    option.value = title;

                    return option;
                });

                suggestions.replaceChildren(...options);
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }

                console.error('Unable to load movie search suggestions.', error);
            }
        }, 200);
    });
});

document.querySelectorAll('[data-home-carousel]').forEach((element) => {
    const Carousel = window.bootstrap?.Carousel;

    if (! Carousel || element.querySelectorAll('.carousel-item').length < 2) {
        return;
    }

    const carousel = Carousel.getOrCreateInstance(element, {
        interval: 7000,
        pause: 'hover',
        touch: true,
        wrap: true,
    });
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    if (reducedMotion.matches) {
        carousel.pause();
    } else {
        carousel.cycle();
    }

    reducedMotion.addEventListener('change', (event) => {
        if (event.matches) {
            carousel.pause();
        } else {
            carousel.cycle();
        }
    });
});

document.querySelectorAll('[data-schedule-city]').forEach((citySelect) => {
    citySelect.addEventListener('change', () => {
        const form = citySelect.form;
        const cinemaSelect = form?.elements.namedItem('cinema_id');

        if (cinemaSelect) {
            cinemaSelect.value = '';
        }

        form?.requestSubmit();
    });
});

// Ảnh poster/đồ ăn lỗi (link ngoài chết, chưa chạy storage:link, mất mạng) thì thay bằng khung YUNFLIMS nội bộ
// để giao diện không hiện biểu tượng ảnh vỡ. Không gọi dịch vụ ngoài.
const IMAGE_FALLBACK = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 600 900"><rect width="600" height="900" fill="#1b1b22"/>'
    + '<text x="300" y="460" font-family="Arial,sans-serif" font-size="64" font-weight="700" fill="#e50914" text-anchor="middle">YUNFLIMS</text></svg>'
);
const useImageFallback = (img) => {
    if (!(img instanceof HTMLImageElement) || img.dataset.fallbackApplied || img.closest('[data-no-image-fallback]')) {
        return;
    }
    img.dataset.fallbackApplied = '1';
    img.removeAttribute('srcset');
    img.src = IMAGE_FALLBACK;
};
document.addEventListener('error', (event) => useImageFallback(event.target), true);
document.querySelectorAll('img').forEach((img) => {
    if (img.complete && img.naturalWidth === 0 && img.getAttribute('src')) {
        useImageFallback(img);
    }
});

// Thanh "Đặt vé nhanh" ở trang chủ: phim → rạp → ngày → suất. Không có JS thì form
// vẫn gửi tới trang lịch chiếu với phim/rạp/ngày đã chọn.
document.querySelectorAll('[data-quick-booking]').forEach((form) => {
    const endpoint = form.dataset.quickBooking;
    const step = (name) => form.querySelector(`[data-qb-step="${name}"]`);
    const movie = step('movie');
    const cinema = step('cinema');
    const date = step('date');
    const showtime = step('showtime');
    const submitText = form.querySelector('[data-qb-submit-text]');
    const note = form.querySelector('[data-qb-note]');
    let showtimeUrls = {};
    let requestId = 0;

    const fill = (select, placeholder, items, valueKey, labelFn) => {
        select.replaceChildren(new Option(placeholder, ''));
        items.forEach((item) => select.add(new Option(labelFn(item), item[valueKey])));
        select.disabled = items.length === 0;
    };

    const reset = (select, placeholder) => fill(select, placeholder, [], 'id', () => '');

    const updateSubmit = () => {
        submitText.textContent = showtime.value ? 'Chọn ghế' : 'Xem suất chiếu';
    };

    const load = async () => {
        const params = new URLSearchParams();
        [['movie_id', movie], ['cinema_id', cinema], ['date', date]].forEach(([key, select]) => {
            if (select.value) {
                params.set(key, select.value);
            }
        });
        const current = ++requestId;
        note.textContent = 'Đang tải...';

        try {
            const response = await fetch(`${endpoint}?${params}`, { headers: { Accept: 'application/json' } });

            if (! response.ok) {
                throw new Error(String(response.status));
            }

            const data = await response.json();

            if (current !== requestId) {
                return null;
            }

            note.textContent = '';

            return data;
        } catch (error) {
            if (current === requestId) {
                note.textContent = 'Không tải được danh sách. Bạn bấm "Xem suất chiếu" để xem trên trang lịch chiếu nhé.';
            }

            return null;
        }
    };

    movie.addEventListener('change', async () => {
        reset(cinema, 'Chọn rạp');
        reset(date, 'Chọn ngày');
        reset(showtime, 'Chọn giờ chiếu');
        updateSubmit();

        if (! movie.value) {
            return;
        }

        const data = await load();

        if (data) {
            fill(cinema, 'Chọn rạp', data.cinemas, 'id', (item) => item.name);

            if (data.cinemas.length === 1) {
                cinema.value = String(data.cinemas[0].id);
                cinema.dispatchEvent(new Event('change'));
            } else if (data.cinemas.length === 0) {
                note.textContent = 'Phim này hiện chưa có suất chiếu.';
            }
        }
    });

    cinema.addEventListener('change', async () => {
        reset(date, 'Chọn ngày');
        reset(showtime, 'Chọn giờ chiếu');
        updateSubmit();

        if (! cinema.value) {
            return;
        }

        const data = await load();

        if (data) {
            fill(date, 'Chọn ngày', data.dates, 'value', (item) => item.label);

            if (data.dates.length > 0) {
                date.value = data.dates[0].value;
                date.dispatchEvent(new Event('change'));
            }
        }
    });

    date.addEventListener('change', async () => {
        reset(showtime, 'Chọn giờ chiếu');
        showtimeUrls = {};
        updateSubmit();

        if (! date.value) {
            return;
        }

        const data = await load();

        if (data) {
            data.showtimes.forEach((item) => {
                showtimeUrls[item.id] = item.url;
            });
            fill(showtime, 'Chọn giờ chiếu', data.showtimes, 'id', (item) => [item.time, item.format, item.room].filter(Boolean).join(' · '));

            if (data.showtimes.length === 0) {
                note.textContent = 'Ngày này đã hết suất. Bạn chọn ngày khác nhé.';
            }
        }
    });

    showtime.addEventListener('change', updateSubmit);

    form.addEventListener('submit', (event) => {
        const url = showtimeUrls[showtime.value];

        if (url) {
            event.preventDefault();
            window.location.assign(url);
        } else if (! movie.value) {
            event.preventDefault();
            note.textContent = 'Bạn chọn phim trước nhé.';
            movie.focus();
        }
    });
});

// Đoạn giới thiệu phim: mở trong khung nổi thay vì rời trang. Đóng khung là dừng video.
(() => {
    const modalElement = document.getElementById('trailerModal');
    if (!modalElement || !window.bootstrap?.Modal) return;
    const frame = modalElement.querySelector('[data-trailer-frame]');
    const title = modalElement.querySelector('.modal-title');
    const modal = window.bootstrap.Modal.getOrCreateInstance(modalElement);

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-trailer-src]');
        if (!trigger) return;
        event.preventDefault();
        title.textContent = trigger.dataset.trailerTitle
            ? `Giới thiệu phim ${trigger.dataset.trailerTitle}`
            : 'Đoạn giới thiệu phim';
        frame.src = trigger.dataset.trailerSrc;
        modal.show();
    });

    modalElement.addEventListener('hidden.bs.modal', () => {
        frame.removeAttribute('src');
    });
})();

// Mã giảm giá: bấm để chép mã, nút báo lại ngay tại chỗ.
document.querySelectorAll('[data-copy-text]').forEach((button) => {
    const label = button.querySelector('[data-copy-label]') ?? button;
    const original = label.textContent;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copyText);
        } catch {
            // Trang mở bằng địa chỉ http:// thì trình duyệt không cho dùng cách trên.
            const field = document.createElement('textarea');
            field.value = button.dataset.copyText;
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.append(field);
            field.select();
            const copied = document.execCommand('copy');
            field.remove();
            button.focus();
            if (!copied) {
                label.textContent = 'Chưa chép được';
                setTimeout(() => { label.textContent = original; }, 2000);
                return;
            }
        }
        label.textContent = 'Đã chép';
        setTimeout(() => { label.textContent = original; }, 2000);
    });
});

// Ảnh phim: hiện khung chờ lấp lánh cho tới khi ảnh tải xong (ảnh lỗi thì giữ nền tối).
document.querySelectorAll('img.movie-poster, .hero-poster img, .ys-showtime-poster, .e-ticket-poster').forEach((image) => {
    if (image.complete && image.naturalWidth > 0) return;
    image.classList.add('is-loading');
    const done = () => image.classList.remove('is-loading');
    image.addEventListener('load', done, { once: true });
    image.addEventListener('error', done, { once: true });
});

// Dải ngày lịch chiếu: cuộn sẵn tới ngày đang chọn (điện thoại không thấy hết 7 ngày).
document.querySelectorAll('.date-strip').forEach((strip) => {
    const active = strip.querySelector('.active');
    if (!active) return;
    strip.scrollLeft += active.getBoundingClientRect().left - strip.getBoundingClientRect().left - 8;
});

// Chống bấm hai lần: sau khi gửi biểu mẫu, nút bấm chuyển thành "Đang xử lý…" và lần bấm sau bị bỏ qua.
// Chỉ áp dụng cho biểu mẫu gửi dữ liệu (không áp dụng ô lọc, ô tìm kiếm, biểu mẫu mở tab mới
// hoặc biểu mẫu có data-no-busy). Nghe ở mức trang để chạy sau mọi kiểm tra riêng của từng trang.
(() => {
    const busyForms = new WeakSet();
    const restore = (button) => {
        if (!button?.dataset.busyHtml) return;
        button.innerHTML = button.dataset.busyHtml;
        delete button.dataset.busyHtml;
        button.classList.remove('is-busy');
        button.removeAttribute('aria-disabled');
    };

    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        if (busyForms.has(form)) {
            event.preventDefault();
            return;
        }
        if (event.defaultPrevented) return;
        const submitter = event.submitter;
        const method = (submitter?.getAttribute('formmethod') || form.getAttribute('method') || 'get').toLowerCase();
        const target = submitter?.getAttribute('formtarget') || form.getAttribute('target') || '';
        if (method === 'get' || target === '_blank' || 'noBusy' in form.dataset) return;

        busyForms.add(form);
        if (submitter instanceof HTMLButtonElement && submitter.textContent.trim() !== '') {
            submitter.style.minWidth = `${submitter.offsetWidth}px`;
            submitter.dataset.busyHtml = submitter.innerHTML;
            submitter.classList.add('is-busy');
            submitter.setAttribute('aria-disabled', 'true');
            submitter.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Đang xử lý…';
        }
        // Trường hợp trang không đổi (tải tệp về, máy chủ chậm trả lời): mở lại sau 10 giây.
        window.setTimeout(() => {
            busyForms.delete(form);
            restore(submitter);
        }, 10000);
    });

    // Quay lại bằng nút "trở về" của trình duyệt: trang được lấy từ bộ nhớ, trả nút về như cũ.
    window.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        document.querySelectorAll('button.is-busy').forEach(restore);
    });
})();

// Ô mật khẩu ở trang đăng nhập, đăng ký, tài khoản: nút con mắt để xem lại mật khẩu vừa gõ.
document.querySelectorAll('.account-card input[type="password"], .account-main input[type="password"]').forEach((input) => {
    const wrap = document.createElement('div');
    wrap.className = 'password-field';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'password-toggle';
    toggle.setAttribute('aria-label', 'Hiện mật khẩu');
    toggle.innerHTML = '<i class="bi bi-eye" aria-hidden="true"></i>';
    toggle.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        toggle.setAttribute('aria-label', show ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        toggle.innerHTML = `<i class="bi ${show ? 'bi-eye-slash' : 'bi-eye'}" aria-hidden="true"></i>`;
    });
    wrap.appendChild(toggle);
});

// Bảng danh sách ở khu quản lý: trên điện thoại mỗi dòng hiện thành một thẻ dọc.
// Ghi tên cột vào từng ô để thẻ hiện "Tên cột: giá trị" mà không phải sửa từng trang.
document.querySelectorAll('table.table-cards').forEach((table) => {
    const headers = Array.from(table.querySelectorAll('thead th')).map((th) => th.textContent.trim());
    table.querySelectorAll('tbody tr').forEach((row) => {
        let column = 0;
        Array.from(row.children).forEach((cell) => {
            const span = Number(cell.getAttribute('colspan') || 1);
            if (span === 1 && !cell.querySelector(':scope > .table-cell-value')) {
                // Gói nội dung ô vào một khối để nhãn cột và nội dung luôn nằm thành hai cột gọn gàng.
                const value = document.createElement('div');
                value.className = 'table-cell-value';
                while (cell.firstChild) value.appendChild(cell.firstChild);
                cell.appendChild(value);
                if (headers[column]) cell.dataset.label = headers[column];
            }
            if (span > 1) cell.classList.add('is-full-row');
            column += span;
        });
    });
});

// Ô chọn ngày hiển thị theo ngôn ngữ của trình duyệt (máy cài tiếng Anh sẽ hiện tháng/ngày/năm).
// Ghi thêm ngày theo kiểu Việt Nam ngay dưới ô để không ai đọc nhầm, ví dụ "Thứ ba, 22/12/2026".
const vietnameseWeekdays = ['Chủ nhật', 'Thứ hai', 'Thứ ba', 'Thứ tư', 'Thứ năm', 'Thứ sáu', 'Thứ bảy'];
document.querySelectorAll('input[type="date"]:not([data-no-date-hint])').forEach((input) => {
    const hint = document.createElement('div');
    hint.className = 'form-text ys-date-hint';
    hint.setAttribute('aria-hidden', 'true');
    const render = () => {
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(input.value || '');
        if (!match) {
            hint.textContent = '';
            return;
        }
        const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
        hint.textContent = `${vietnameseWeekdays[date.getDay()]}, ${match[3]}/${match[2]}/${match[1]}`;
    };
    input.insertAdjacentElement('afterend', hint);
    input.addEventListener('input', render);
    input.addEventListener('change', render);
    render();
});

// Biểu mẫu đăng bài tin tức: xem trước thẻ bài ngay khi gõ, đếm chữ, ẩn ô ngày khi không phải sự kiện.
document.querySelectorAll('[data-news-form]').forEach((form) => {
    const field = (name) => form.elements.namedItem(name);
    const preview = form.querySelector('[data-news-preview]');
    const part = (name) => preview.querySelector(`[data-preview-${name}]`);
    const photo = part('photo');
    const savedImage = photo.getAttribute('src') || '';
    let chosenImage = '';

    const refresh = () => {
        const type = field('type').selectedOptions[0];
        const isEvent = type.value === 'event';
        const card = preview.querySelector('.news-card');
        card.classList.remove('is-news', 'is-event', 'is-notice');
        card.classList.add(`is-${type.value}`);
        part('type').textContent = type.textContent.trim();
        part('icon').className = `bi ${type.dataset.icon}`;
        part('title').textContent = field('title').value.trim() || 'Tiêu đề bài';
        part('summary').textContent = field('summary').value.trim() || 'Tóm tắt một hai câu sẽ hiện ở đây.';
        form.querySelectorAll('[data-event-only]').forEach((box) => { box.hidden = !isEvent; });

        const image = chosenImage || (field('remove_image')?.checked ? '' : savedImage);
        photo.hidden = image === '';
        if (image) photo.src = image;
        part('art').hidden = image !== '';
    };

    form.querySelectorAll('[data-count-for]').forEach((counter) => {
        const input = field(counter.dataset.countFor);
        const count = () => { counter.textContent = `${input.value.length}/${input.maxLength} chữ cái`; };
        input.addEventListener('input', count);
        count();
    });

    field('image').addEventListener('change', (event) => {
        const file = event.target.files[0];
        form.querySelector('[data-file-name]').textContent = file ? file.name : (savedImage ? 'Đang dùng ảnh đã lưu' : 'Chưa chọn ảnh');
        if (chosenImage) URL.revokeObjectURL(chosenImage);
        chosenImage = file && file.type.startsWith('image/') ? URL.createObjectURL(file) : '';
        refresh();
    });

    // Hai nút trên ô nội dung: thêm dấu đầu dòng cho những dòng đang chọn.
    form.querySelectorAll('[data-insert]').forEach((button) => {
        button.addEventListener('click', () => {
            const content = field('content');
            const mark = button.dataset.insert;
            const from = content.value.lastIndexOf('\n', content.selectionStart - 1) + 1;
            const nextBreak = content.value.indexOf('\n', content.selectionEnd);
            const to = nextBreak === -1 ? content.value.length : nextBreak;
            const lines = content.value.slice(from, to).split('\n')
                .map((line) => mark + line.replace(/^(#+|[-•])\s+/, ''))
                .join('\n');
            content.setRangeText(lines, from, to, 'end');
            content.focus();
        });
    });

    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    refresh();
});
