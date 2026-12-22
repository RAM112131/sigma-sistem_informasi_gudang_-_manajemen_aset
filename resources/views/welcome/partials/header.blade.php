<header class="site-header">
    <div class="header-inner">
        <a class="brand-pill" href="#beranda" aria-label="{{ $appName }} — Beranda">
            <svg class="brand-mark" viewBox="0 0 32 36" aria-hidden="true">
                <path d="M16 1 31 9.5 16 18 1 9.5Z" fill="#F5A12A" />
                <path d="M1 9.5 16 18v17L1 26.5Z" fill="#0A8877" />
                <path d="M31 9.5 16 18v17l15-8.5Z" fill="#07564E" />
            </svg>
            <span class="brand-name">{{ $appName }}</span>
            <span class="brand-divider" aria-hidden="true"></span>
            <span class="brand-description">Sistem Informasi Gudang &amp; Manajemen Aset</span>
        </a>

        <nav class="nav-pill" aria-label="Navigasi utama">
            <a class="nav-link" href="#modul">Modul Fitur</a>
            <a class="nav-link" href="#alur">Alur Kerja</a>
            @auth
                <a class="nav-login" href="{{ $dashboardRoute }}">Dashboard</a>
                <form method="POST" action="{{ route('logout') }}" class="nav-logout-form">
                    @csrf
                    <button type="submit" class="nav-logout-button">Keluar</button>
                </form>
            @else
                <a class="nav-login" href="{{ route('login') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                        stroke-linejoin="round" aria-hidden="true">
                        <path d="M10 17l5-5-5-5M15 12H3" />
                        <path d="M13 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6" />
                    </svg>
                    Masuk
                </a>
            @endauth
        </nav>

        <div class="header-mobile-actions">
            <a class="header-mobile-cta" href="{{ auth()->check() ? $dashboardRoute : route('login') }}">
                {{ auth()->check() ? 'Dashboard' : 'Masuk' }}
            </a>
            <button type="button" class="header-menu-toggle" data-mobile-menu-toggle aria-label="Buka menu navigasi"
                aria-controls="mobile-nav-drawer" aria-expanded="false">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                    stroke-linejoin="round" aria-hidden="true">
                    <line x1="4" y1="7" x2="20" y2="7" />
                    <line x1="4" y1="12" x2="20" y2="12" />
                    <line x1="4" y1="17" x2="20" y2="17" />
                </svg>
            </button>
        </div>
    </div>

    <div class="mobile-nav-backdrop" data-mobile-menu-backdrop hidden></div>
    <nav id="mobile-nav-drawer" class="mobile-nav-drawer" data-mobile-menu-drawer aria-label="Menu navigasi mobile"
        hidden>
        <div class="mobile-nav-links">
            <a class="mobile-nav-link is-active" href="#beranda" data-nav-target="beranda" data-mobile-menu-link
                aria-current="page">
                <span>Beranda</span>
                <span aria-hidden="true">&rsaquo;</span>
            </a>
            <a class="mobile-nav-link" href="#modul" data-nav-target="modul" data-mobile-menu-link>
                <span>Modul Fitur</span>
                <span aria-hidden="true">&rsaquo;</span>
            </a>
            <a class="mobile-nav-link" href="#alur" data-nav-target="alur" data-mobile-menu-link>
                <span>Alur Kerja</span>
                <span aria-hidden="true">&rsaquo;</span>
            </a>
        </div>
        <div class="mobile-nav-footer">
            @auth
                <a class="button button-primary mobile-nav-cta" href="{{ $dashboardRoute }}" data-mobile-menu-link>
                    Buka Dashboard
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="button button-secondary mobile-nav-cta">Keluar</button>
                </form>
            @else
                <a class="button button-primary mobile-nav-cta" href="{{ route('login') }}" data-mobile-menu-link>
                    Masuk ke Sistem
                </a>
            @endauth
        </div>
    </nav>
</header>
