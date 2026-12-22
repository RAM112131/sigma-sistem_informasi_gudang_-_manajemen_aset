@php
    $categoryLabels = [
        'semua' => 'Semua',
        'katalog' => 'Katalog & Stok',
        'transaksi' => 'Transaksi',
        'kontrol' => 'Kontrol & Laporan',
    ];
    $categoryCounts = ['semua' => count($modules)];
    foreach ($modules as $item) {
        $cat = $item['kategori'] ?? 'katalog';
        $categoryCounts[$cat] = ($categoryCounts[$cat] ?? 0) + 1;
    }
@endphp

<section class="modules-section" id="modul">
    <div class="section-inner">
        <div class="section-heading">
            <div class="section-kicker">Fitur Sistem</div>
            <h2>Modul yang Tersedia</h2>
        </div>

        <div class="filter-chips" role="tablist" aria-label="Filter kategori modul">
            @foreach ($categoryLabels as $key => $label)
                @if (($categoryCounts[$key] ?? 0) > 0)
                    <button type="button" class="filter-chip {{ $key === 'semua' ? 'is-active' : '' }}"
                        data-module-filter="{{ $key }}" role="tab"
                        aria-selected="{{ $key === 'semua' ? 'true' : 'false' }}">
                        {{ $label }}
                        <span class="chip-count">{{ $categoryCounts[$key] }}</span>
                    </button>
                @endif
            @endforeach
        </div>

        <div class="module-grid" data-module-grid>
            @foreach ($modules as $module)
                @php
                    $category = $module['kategori'] ?? 'unit_bisnis';
                    $categoryLabel = $categoryLabels[$category] ?? 'Modul';
                    $href = route($module['route']);
                @endphp
                <button type="button" class="module-card" data-module-card data-category="{{ $category }}"
                    data-category-label="{{ $categoryLabel }}" data-title="{{ $module['nama'] }}"
                    data-description="{{ $module['deskripsi'] }}" data-href="{{ $href }}"
                    data-cta="{{ auth()->check() ? 'Buka Modul' : 'Masuk untuk Membuka' }}">
                    <div class="module-card-top">
                        <div class="module-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                @switch ($module['ikon'])
                                    @case('database')
                                        <ellipse cx="12" cy="5" rx="8.5" ry="3" />
                                        <path
                                            d="M3.5 5v14c0 1.7 17 1.7 17 0V5M3.5 10c0 1.7 17 1.7 17 0M3.5 15c0 1.7 17 1.7 17 0" />
                                    @break

                                    @case('store')
                                        <path d="M3 9 4.5 4h15L21 9" />
                                        <path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0" />
                                        <path d="M5 12v8h14v-8M9 20v-5h6v5" />
                                    @break

                                    @case('layers')
                                        <path d="m12 3 9 4.5-9 4.5-9-4.5L12 3Z" />
                                        <path d="m3 12 9 4.5 9-4.5M3 16.5 12 21l9-4.5" />
                                    @break

                                    @case('clipboard-check')
                                        <rect x="5" y="4" width="14" height="17" rx="2" />
                                        <path d="M9 4.5h6v3H9zM9 13l2 2 4-4" />
                                    @break

                                    @case('truck-incoming')
                                        <path d="M2 6h13v12H2zM15 10h4l3 4v4h-7z" />
                                        <circle cx="6" cy="19" r="2" />
                                        <circle cx="18" cy="19" r="2" />
                                    @break

                                    @case('truck-outgoing')
                                        <path d="m12 2 9 5v10l-9 5-9-5V7l9-5Z" />
                                        <path d="m3 7 9 5 9-5M12 12v10" />
                                    @break

                                    @case('return')
                                        <path d="M4 12a8 8 0 1 0 2.3-5.6L4 9" />
                                        <path d="M4 4v5h5" />
                                    @break

                                    @case('checklist')
                                        <path d="M9 6h11M9 12h11M9 18h11" />
                                        <path d="m4 6 1.5 1.5L7.5 5M4 12l1.5 1.5L7.5 11M4 18l1.5 1.5L7.5 17" />
                                    @break

                                    @case('chart-bar')
                                        <path d="M3 20h18M6 17V9M11 17V4M16 17v-6M21 17V7" />
                                    @break

                                    @default
                                        <path d="m12 2 9 5v10l-9 5-9-5V7l9-5Z" />
                                        <path d="m3 7 9 5 9-5M12 12v10" />
                                @endswitch
                            </svg>
                        </div>
                        <span class="card-arrow" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                                stroke-linecap="round">
                                <path d="M5 12h13m-5-5 5 5-5 5" />
                            </svg>
                        </span>
                    </div>
                    <h3>{{ $module['nama'] }}</h3>
                    <p>{{ $module['deskripsi'] }}</p>
                </button>
            @endforeach
        </div>
    </div>

    <div class="module-sheet-backdrop" data-sheet-backdrop hidden>
        <section class="module-sheet" role="dialog" aria-modal="true" aria-labelledby="module-sheet-title"
            data-module-sheet>
            <div class="sheet-handle" aria-hidden="true"></div>
            <div class="sheet-header">
                <span class="sheet-badge" data-sheet-category>Modul</span>
                <button type="button" class="sheet-close" data-sheet-close aria-label="Tutup detail modul">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"
                        stroke-linecap="round" aria-hidden="true">
                        <path d="M18 6 6 18M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <h3 id="module-sheet-title" class="sheet-title" data-sheet-title></h3>
            <p class="sheet-description" data-sheet-description></p>
            <div class="sheet-actions">
                <a class="button button-primary" href="{{ route('login') }}" data-sheet-cta>Masuk untuk Membuka</a>
                <button type="button" class="button button-secondary" data-sheet-close>Tutup</button>
            </div>
        </section>
    </div>
</section>
