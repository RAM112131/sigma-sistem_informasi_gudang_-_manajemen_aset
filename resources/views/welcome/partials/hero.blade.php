<section class="hero" id="beranda">
    <div class="hero-inner">
        <div class="hero-copy">
            <div class="hero-eyebrow">
                <span class="eyebrow-dot" aria-hidden="true"></span>
                Solusi Manajemen Gudang Modern
            </div>
            <h1>
                Satu sistem untuk <span class="highlight">seluruh <span class="underline-word">pencatatan<svg
                            viewBox="0 0 220 18" preserveAspectRatio="none" aria-hidden="true">
                            <path d="M3 13C58 2 145 2 217 11" fill="none" stroke="#FF941F" stroke-width="5"
                                stroke-linecap="round" />
                        </svg></span></span> gudang
            </h1>
            <p class="hero-description">
                SIGMA memudahkan alur kerja harian tim gudang mulai dari proses penerimaan &amp; pengeluaran barang,
                cetak label produk, hingga reminder stok minimum &amp; kedaluwarsa tanpa kertas, tanpa entri ganda.
            </p>
            <div class="hero-actions">
                <a class="button button-primary" href="{{ auth()->check() ? $dashboardRoute : route('login') }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="m3 11 18-8-8 18-2-8-8-2Z" />
                        <path d="m11 13 5-5" />
                    </svg>
                    {{ auth()->check() ? 'Buka Dashboard' : 'Masuk ke Sistem' }}
                </a>
                <a class="button button-secondary" href="#modul">
                    Lihat Modul
                </a>
            </div>
        </div>

        <div class="hero-visual">
            <div class="hero-image-stage" data-hero-carousel role="region" aria-roledescription="carousel"
                aria-label="Foto suasana operasional gudang SIGMA">
                <img class="warehouse-hero-image is-active" src="{{ asset('images/image2.avif') }}"
                    alt="Area gudang dengan rak, palet, dan forklift" width="1024" height="572" loading="eager"
                    fetchpriority="high" decoding="async">
                <img class="warehouse-hero-image" data-src="{{ asset('images/image1.avif') }}"
                    alt="Tim memproses produk di area produksi yang tertata" width="1024" height="559"
                    decoding="async" aria-hidden="true">
                <img class="warehouse-hero-image" data-src="{{ asset('images/image3.avif') }}"
                    alt="Petugas mencatat persediaan gudang menggunakan tablet" width="1024" height="559"
                    decoding="async" aria-hidden="true">

                <div class="module-stat" aria-label="{{ $activeModuleCount }} modul aktif">
                    <svg class="stat-cube" viewBox="0 0 36 40" fill="none" aria-hidden="true">
                        <path d="M18 2 32 10v18L18 36 4 28V10L18 2Z" stroke="currentColor" stroke-width="3" />
                        <path d="M4 10 18 18 32 10M18 18v18M18 2v16" stroke="currentColor" stroke-width="3" />
                    </svg>
                    <div class="stat-text">
                        <strong class="stat-number">{{ $activeModuleCount }}</strong>
                        <span class="stat-label">Modul Aktif</span>
                    </div>
                </div>

                <div class="hero-carousel-controls">
                    <button class="carousel-arrow" type="button" data-carousel-prev aria-label="Foto sebelumnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m15 18-6-6 6-6" />
                        </svg>
                    </button>
                    <div class="hero-dots" role="tablist" aria-label="Pilih foto gudang">
                        <button type="button" class="hero-dot is-active" data-carousel-dot="0"
                            aria-label="Foto 1 dari 3" aria-current="true"></button>
                        <button type="button" class="hero-dot" data-carousel-dot="1" aria-label="Foto 2 dari 3"
                            aria-current="false"></button>
                        <button type="button" class="hero-dot" data-carousel-dot="2" aria-label="Foto 3 dari 3"
                            aria-current="false"></button>
                    </div>
                    <button class="carousel-arrow" type="button" data-carousel-next aria-label="Foto berikutnya">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                            stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m9 18 6-6-6-6" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>
