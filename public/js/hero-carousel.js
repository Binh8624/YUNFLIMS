(() => {
    const root = document.querySelector('[data-hero-carousel]');
    if (!root) {
        return;
    }

    const slides = Array.from(root.querySelectorAll('[data-slide]'));
    if (slides.length < 2) {
        return;
    }

    const dots = Array.from(root.querySelectorAll('[data-hero-dot]'));
    const prevButton = root.querySelector('[data-hero-prev]');
    const nextButton = root.querySelector('[data-hero-next]');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const interval = 3000;
    let current = 0;
    let timer = null;
    let paused = false;

    const show = (index) => {
        current = (index + slides.length) % slides.length;

        slides.forEach((slide, slideIndex) => {
            const isActive = slideIndex === current;
            slide.classList.toggle('is-active', isActive);
            slide.setAttribute('aria-hidden', isActive ? 'false' : 'true');
            slide.inert = !isActive;
        });

        dots.forEach((dot, dotIndex) => {
            const isActive = dotIndex === current;
            dot.classList.toggle('is-active', isActive);
            dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
        });
    };

    const stop = () => {
        if (timer !== null) {
            window.clearInterval(timer);
            timer = null;
        }
    };

    const start = () => {
        stop();

        if (paused || document.hidden || reduceMotion.matches) {
            return;
        }

        timer = window.setInterval(() => show(current + 1), interval);
    };

    const go = (index) => {
        show(index);
        start();
    };

    prevButton?.addEventListener('click', () => go(current - 1));
    nextButton?.addEventListener('click', () => go(current + 1));
    dots.forEach((dot, index) => dot.addEventListener('click', () => go(index)));

    root.addEventListener('mouseenter', () => {
        paused = true;
        stop();
    });

    root.addEventListener('mouseleave', () => {
        paused = false;
        start();
    });

    root.addEventListener('focusin', () => {
        paused = true;
        stop();
    });

    root.addEventListener('focusout', (event) => {
        if (!root.contains(event.relatedTarget)) {
            paused = false;
            start();
        }
    });

    root.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            go(current - 1);
        }

        if (event.key === 'ArrowRight') {
            event.preventDefault();
            go(current + 1);
        }
    });

    let touchStartX = null;

    root.addEventListener('touchstart', (event) => {
        touchStartX = event.touches[0].clientX;
        stop();
    }, { passive: true });

    root.addEventListener('touchend', (event) => {
        if (touchStartX === null) {
            return;
        }

        const distance = event.changedTouches[0].clientX - touchStartX;
        touchStartX = null;

        if (Math.abs(distance) > 45) {
            show(current + (distance < 0 ? 1 : -1));
        }

        start();
    }, { passive: true });

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stop();
        } else {
            start();
        }
    });

    reduceMotion.addEventListener('change', start);

    show(0);
    start();
})();
