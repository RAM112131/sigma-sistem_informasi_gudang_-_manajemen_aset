const prefersReducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

// 1. Hero Carousel (dots, prev/next, touch swipe, auto-rotate)
function initCarousel() {
    const stage = document.querySelector('[data-hero-carousel]');
    if (!stage) return;

    const slides = Array.from(stage.querySelectorAll('.warehouse-hero-image'));
    const dots = Array.from(stage.querySelectorAll('[data-carousel-dot]'));
    const prevBtn = stage.querySelector('[data-carousel-prev]');
    const nextBtn = stage.querySelector('[data-carousel-next]');
    if (slides.length < 2) return;

    slides.forEach((img) => {
        if (img.dataset.src) {
            img.src = img.dataset.src;
            delete img.dataset.src;
        }
    });

    let index = 0;
    let timer = null;
    let touchStartX = 0;

    const show = (nextIndex) => {
        index = (nextIndex + slides.length) % slides.length;
        slides.forEach((slide, i) => {
            const active = i === index;
            slide.classList.toggle('is-active', active);
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
        });
        dots.forEach((dot, i) => {
            const active = i === index;
            dot.classList.toggle('is-active', active);
            dot.setAttribute('aria-current', active ? 'true' : 'false');
        });
    };

    const start = () => {
        clearInterval(timer);
        if (!prefersReducedMotion() && !document.hidden) {
            timer = setInterval(() => show(index + 1), 6000);
        }
    };

    dots.forEach((dot, i) => {
        dot.addEventListener('click', () => {
            show(i);
            start();
        });
    });

    prevBtn?.addEventListener('click', () => {
        show(index - 1);
        start();
    });

    nextBtn?.addEventListener('click', () => {
        show(index + 1);
        start();
    });

    stage.addEventListener('touchstart', (e) => {
        touchStartX = e.changedTouches[0]?.clientX ?? 0;
    }, { passive: true });

    stage.addEventListener('touchend', (e) => {
        const diff = (e.changedTouches[0]?.clientX ?? 0) - touchStartX;
        if (Math.abs(diff) > 40) {
            show(diff < 0 ? index + 1 : index - 1);
            start();
        }
    }, { passive: true });

    document.addEventListener('visibilitychange', start);
    start();
}

// 2. Module Filter Chips & Bottom Sheet
function initModules() {
    const chips = Array.from(document.querySelectorAll('[data-module-filter]'));
    const cards = Array.from(document.querySelectorAll('[data-module-card]'));
    const backdrop = document.querySelector('[data-sheet-backdrop]');
    const closeBtns = Array.from(document.querySelectorAll('[data-sheet-close]'));
    const sheetTitle = document.querySelector('[data-sheet-title]');
    const sheetCategory = document.querySelector('[data-sheet-category]');
    const sheetDesc = document.querySelector('[data-sheet-description]');
    const sheetCta = document.querySelector('[data-sheet-cta]');
    let lastTrigger = null;

    chips.forEach((chip) => {
        chip.addEventListener('click', () => {
            const filter = chip.dataset.moduleFilter;
            chips.forEach((c) => {
                const active = c === chip;
                c.classList.toggle('is-active', active);
                c.setAttribute('aria-selected', String(active));
            });
            cards.forEach((card) => {
                const match = filter === 'semua' || card.dataset.category === filter;
                card.hidden = !match;
                card.classList.remove('is-filtering');
                if (match && !prefersReducedMotion()) {
                    void card.offsetWidth;
                    card.classList.add('is-filtering');
                }
            });
        });
    });

    const openSheet = (card) => {
        if (!backdrop) return;
        lastTrigger = card;
        sheetTitle.textContent = card.dataset.title || '';
        sheetCategory.textContent = card.dataset.categoryLabel || 'Modul';
        sheetDesc.textContent = card.dataset.description || '';
        sheetCta.href = card.dataset.href || '/login';
        sheetCta.textContent = card.dataset.cta || 'Masuk untuk Membuka';

        backdrop.hidden = false;
        requestAnimationFrame(() => backdrop.classList.add('is-open'));
        document.body.style.overflow = 'hidden';
        backdrop.querySelector('.sheet-close')?.focus();
    };

    const closeSheet = () => {
        if (!backdrop || backdrop.hidden) return;
        backdrop.classList.remove('is-open');
        document.body.style.overflow = '';
        setTimeout(() => {
            backdrop.hidden = true;
            lastTrigger?.focus();
        }, prefersReducedMotion() ? 0 : 180);
    };

    cards.forEach((card) => card.addEventListener('click', () => openSheet(card)));
    closeBtns.forEach((btn) => btn.addEventListener('click', closeSheet));
    backdrop?.addEventListener('click', (e) => {
        if (e.target === backdrop) closeSheet();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeSheet();
    });
}

// 3. Workflow Mobile Stepper
function initWorkflowStepper() {
    const tabs = Array.from(document.querySelectorAll('[data-step-tab]'));
    const panels = Array.from(document.querySelectorAll('[data-step-panel]'));
    const prevBtn = document.querySelector('[data-step-prev]');
    const nextBtn = document.querySelector('[data-step-next]');
    if (!tabs.length || !panels.length) return;

    let current = 0;

    const setStep = (step) => {
        current = Math.max(0, Math.min(panels.length - 1, step));
        tabs.forEach((tab, i) => {
            const active = i === current;
            tab.classList.toggle('is-active', active);
            tab.setAttribute('aria-selected', String(active));
        });
        panels.forEach((panel, i) => {
            panel.classList.toggle('is-active', i === current);
        });
        if (prevBtn) prevBtn.disabled = current === 0;
        if (nextBtn) nextBtn.disabled = current === panels.length - 1;
    };

    tabs.forEach((tab, i) => tab.addEventListener('click', () => setStep(i)));
    prevBtn?.addEventListener('click', () => setStep(current - 1));
    nextBtn?.addEventListener('click', () => setStep(current + 1));
    setStep(0);
}

// 4. Bottom Nav Active Section Spy
function initBottomNavSpy() {
    const navItems = Array.from(document.querySelectorAll('[data-nav-target]'));
    if (!navItems.length || !('IntersectionObserver' in window)) return;

    const sections = navItems
        .map((item) => document.getElementById(item.dataset.navTarget))
        .filter(Boolean);

    const observer = new IntersectionObserver(
        (entries) => {
            const visible = entries.find((entry) => entry.isIntersecting);
            if (!visible) return;
            navItems.forEach((item) => {
                const active = item.dataset.navTarget === visible.target.id;
                item.classList.toggle('is-active', active);
                if (active) item.setAttribute('aria-current', 'page');
                else item.removeAttribute('aria-current');
            });
        },
        { rootMargin: '-35% 0px -55% 0px', threshold: 0.05 },
    );

    sections.forEach((section) => observer.observe(section));
}

// 5. Lightweight scroll-reveal
function initScrollReveal() {
    if (prefersReducedMotion() || !('IntersectionObserver' in window)) return;
    const targets = document.querySelectorAll('[data-module-card], .workflow-panel');
    if (!targets.length) return;

    const observer = new IntersectionObserver(
        (entries, obs) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('is-visible');
                obs.unobserve(entry.target);
            });
        },
        { threshold: 0.1 },
    );

    targets.forEach((el, i) => {
        el.classList.add('reveal-ready');
        if (el.matches('[data-module-card]')) {
            el.style.transitionDelay = `${Math.min(i, 5) * 35}ms`;
        }
        observer.observe(el);
    });
}

// 0. Mobile Top Menu Drawer
function initMobileMenu() {
    const toggle = document.querySelector('[data-mobile-menu-toggle]');
    const drawer = document.querySelector('[data-mobile-menu-drawer]');
    const backdrop = document.querySelector('[data-mobile-menu-backdrop]');
    const links = Array.from(document.querySelectorAll('[data-mobile-menu-link]'));
    if (!toggle || !drawer || !backdrop) return;

    const closeMenu = () => {
        if (drawer.hidden) return;
        drawer.classList.remove('is-open');
        backdrop.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-label', 'Buka menu navigasi');
        document.body.style.overflow = '';
        setTimeout(() => {
            drawer.hidden = true;
            backdrop.hidden = true;
        }, prefersReducedMotion() ? 0 : 180);
    };

    const openMenu = () => {
        drawer.hidden = false;
        backdrop.hidden = false;
        toggle.setAttribute('aria-expanded', 'true');
        toggle.setAttribute('aria-label', 'Tutup menu navigasi');
        document.body.style.overflow = 'hidden';
        requestAnimationFrame(() => {
            drawer.classList.add('is-open');
            backdrop.classList.add('is-open');
        });
    };

    toggle.addEventListener('click', () => {
        if (drawer.hidden) openMenu();
        else closeMenu();
    });

    backdrop.addEventListener('click', closeMenu);
    links.forEach((link) => link.addEventListener('click', closeMenu));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') closeMenu();
    });
    window.addEventListener('resize', () => {
        if (window.matchMedia('(min-width: 901px)').matches) closeMenu();
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initMobileMenu();
    initCarousel();
    initModules();
    initWorkflowStepper();
    initBottomNavSpy();
    initScrollReveal();
});
