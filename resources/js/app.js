import 'bootstrap/dist/js/bootstrap.bundle.min.js';
import './bootstrap';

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
        interval: 3000,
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
