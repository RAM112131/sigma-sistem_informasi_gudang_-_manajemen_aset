<nav class="bottom-nav" aria-label="Navigasi mobile">
    <a class="bottom-nav-item is-active" href="#beranda" data-nav-target="beranda" aria-current="page">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
            stroke-linejoin="round" aria-hidden="true">
            <path d="M3 10.5 12 3l9 7.5" />
            <path d="M5 9.5V20a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V9.5" />
        </svg>
        <span>Beranda</span>
    </a>
    <a class="bottom-nav-item" href="#modul" data-nav-target="modul">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
            stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7" rx="1.5" />
            <rect x="14" y="3" width="7" height="7" rx="1.5" />
            <rect x="3" y="14" width="7" height="7" rx="1.5" />
            <rect x="14" y="14" width="7" height="7" rx="1.5" />
        </svg>
        <span>Modul</span>
    </a>
    <a class="bottom-nav-item" href="#alur" data-nav-target="alur">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
            stroke-linejoin="round" aria-hidden="true">
            <circle cx="5" cy="12" r="2.5" />
            <circle cx="12" cy="12" r="2.5" />
            <circle cx="19" cy="12" r="2.5" />
            <path d="M7.5 12h2M14.5 12h2" />
        </svg>
        <span>Alur</span>
    </a>
    <a class="bottom-nav-item" href="{{ auth()->check() ? $dashboardRoute : route('login') }}">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
            stroke-linejoin="round" aria-hidden="true">
            <path d="M10 17l5-5-5-5M15 12H3" />
            <path d="M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" />
        </svg>
        <span>{{ auth()->check() ? 'Dashboard' : 'Masuk' }}</span>
    </a>
</nav>
