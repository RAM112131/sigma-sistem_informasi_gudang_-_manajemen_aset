{{-- ═══════════════════════════════════════════ TAB 1: STOK REAL-TIME STORE ═══ --}}
<div id="store-stock-panel-current" role="tabpanel" aria-labelledby="store-stock-tab-current"
    x-show="currentTab === 'stok_saat_ini'">
    <section class="store-stock-metrics" aria-label="Ringkasan stok gudang store">
        <article class="store-stock-metric is-primary">
            <div>
                <span class="store-stock-metric-title">Total Barang Terdaftar</span>
                <div class="store-stock-metric-value">
                    {{ number_format($stockSummary['total_barang'] ?? 0, 0, ',', '.') }}
                    <small>SKU</small>
                </div>
                <span class="store-stock-metric-note">Aktif di {{ $activeUnit?->nama ?? 'Gudang Store' }}</span>
            </div>
            <span class="store-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="m12 3 9 5-9 5-9-5 9-5Z" />
                    <path d="m3 12 9 5 9-5M3 16l9 5 9-5" />
                </svg>
            </span>
        </article>
        <article class="store-stock-metric is-warning">
            <div>
                <span class="store-stock-metric-title">Stok Menipis</span>
                <div class="store-stock-metric-value">
                    {{ number_format($stockSummary['stok_menipis'] ?? 0, 0, ',', '.') }}
                    <small>SKU</small>
                </div>
                <span class="store-stock-metric-note is-warning">Menyentuh / di bawah batas minimum</span>
            </div>
            <span class="store-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M12 3 2.8 19a1.8 1.8 0 0 0 1.6 2.7h15.2a1.8 1.8 0 0 0 1.6-2.7L12 3Z" />
                    <path d="M12 9v4m0 3h.01" />
                </svg>
            </span>
        </article>
        <article class="store-stock-metric is-critical">
            <div>
                <span class="store-stock-metric-title">Stok Kosong (Habis)</span>
                <div class="store-stock-metric-value">
                    {{ number_format($stockSummary['stok_habis'] ?? 0, 0, ',', '.') }}
                    <small>SKU</small>
                </div>
                <span class="store-stock-metric-note is-critical">Perlu pengadaan atau stok awal</span>
            </div>
            <span class="store-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="12" cy="12" r="9" />
                    <path d="m9 9 6 6m0-6-6 6" />
                </svg>
            </span>
        </article>
    </section>

    <x-search.filter-bar :action="route('store.stok.index')" target="#store-stock-results" :search-value="$search"
        placeholder="Cari nama atau kode (min. 3 karakter)..." aria-label="Cari stok barang" :reset-url="route('store.stok.index', ['tab' => 'stok_saat_ini'])"
        :min-length="3" :hidden="['tab' => 'stok_saat_ini']">
        <label for="store-stock-category" class="sr-only">Filter kategori barang</label>
        <select id="store-stock-category" name="kategori_id" data-filter-label="Kategori"
            aria-label="Filter kategori barang">
            <option value="">Semua Kategori</option>
            @foreach ($kategoriList as $kat)
                <option value="{{ $kat->id }}" {{ (string) $kategoriId === (string) $kat->id ? 'selected' : '' }}>
                    {{ $kat->nama }}
                </option>
            @endforeach
        </select>

        <label for="store-stock-lokasi" class="sr-only">Filter lokasi rak</label>
        <select id="store-stock-lokasi" name="lokasi_id" data-filter-label="Lokasi / Rak"
            aria-label="Filter lokasi rak">
            <option value="">Semua Rak / Lokasi</option>
            <option value="none" {{ (string) ($lokasiId ?? '') === 'none' ? 'selected' : '' }}>Belum Masuk Rak</option>
            @foreach ($lokasiList as $loc)
                <option value="{{ $loc->id }}"
                    {{ (string) ($lokasiId ?? '') === (string) $loc->id ? 'selected' : '' }}>
                    {{ $loc->kode }} — {{ $loc->nama }}
                </option>
            @endforeach
        </select>

        <label for="store-stock-status" class="sr-only">Filter kondisi stok</label>
        <select id="store-stock-status" name="status" data-filter-label="Kondisi" aria-label="Filter kondisi stok">
            <option value="">Semua Kondisi</option>
            <option value="aman" {{ $statusFilter === 'aman' ? 'selected' : '' }}>Stok Aman</option>
            <option value="warning" {{ $statusFilter === 'warning' ? 'selected' : '' }}>Mendekati Minimum</option>
            <option value="kritis" {{ $statusFilter === 'kritis' ? 'selected' : '' }}>Stok Habis / Kritis</option>
        </select>
    </x-search.filter-bar>

    @error('search')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror
    @error('q')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror
    @error('lokasi_id')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror

    @php
        $rackFilterQuery = array_filter([
            'tab' => 'stok_saat_ini',
            'search' => $search !== '' ? $search : null,
            'kategori_id' => $kategoriId ?: null,
            'status' => $statusFilter ?: null,
        ]);
        $activeRackFilter = (string) ($lokasiId ?? '');
    @endphp
    <nav class="store-rack-strip" aria-label="Filter cepat rak gudang store">
        <a href="{{ route('store.stok.index', $rackFilterQuery) }}"
            class="store-rack-chip {{ $activeRackFilter === '' ? 'is-active' : '' }}">
            <span>Semua Rak</span>
            <span class="store-rack-chip-count">{{ number_format($stockSummary['total_barang'] ?? 0, 0, ',', '.') }}</span>
        </a>
        @foreach ($lokasiAllList->where('is_aktif', true) as $rackItem)
            <a href="{{ route('store.stok.index', [...$rackFilterQuery, 'lokasi_id' => $rackItem->id]) }}"
                class="store-rack-chip {{ $activeRackFilter === (string) $rackItem->id ? 'is-active' : '' }}"
                title="{{ $rackItem->keterangan ?? $rackItem->nama }}">
                <strong>{{ $rackItem->kode }}</strong>
                <span>{{ $rackItem->nama }}</span>
                <span class="store-rack-chip-count">{{ number_format((int) ($rackItem->stok_items_count ?? 0), 0, ',', '.') }}</span>
            </a>
        @endforeach
        <a href="{{ route('store.stok.index', [...$rackFilterQuery, 'lokasi_id' => 'none']) }}"
            class="store-rack-chip {{ $activeRackFilter === 'none' ? 'is-active' : '' }}">
            <span>Belum Masuk Rak</span>
            <span class="store-rack-chip-count">{{ number_format($unassignedRackCount ?? 0, 0, ',', '.') }}</span>
        </a>
    </nav>

    @php
        $highlightStockSearch = static function (string $value) use ($search): \Illuminate\Support\HtmlString {
            if (mb_strlen($search) < 3) {
                return new \Illuminate\Support\HtmlString(e($value));
            }

            $parts = preg_split('/(' . preg_quote($search, '/') . ')/iu', $value, -1, PREG_SPLIT_DELIM_CAPTURE);
            $html = '';

            foreach ($parts ?: [$value] as $index => $part) {
                $escapedPart = e($part);
                $html .=
                    $index % 2 === 1 ? '<mark class="store-stock-match">' . $escapedPart . '</mark>' : $escapedPart;
            }

            return new \Illuminate\Support\HtmlString($html);
        };
    @endphp

    <div id="store-stock-results">
        <section class="store-stock-panel" aria-labelledby="store-stock-results-title">
            <header class="store-stock-panel-header">
                <div>
                    <h2 id="store-stock-results-title">Persediaan &amp; Penempatan Rak</h2>
                    <p>Saldo aktual, rak penyimpanan utama, dan kondisi stok pada
                        {{ $activeUnit?->nama ?? 'Gudang Store' }}.</p>
                </div>
                <span class="store-stock-result-count">{{ number_format($barangs->total(), 0, ',', '.') }}
                    barang</span>
            </header>

            {{-- Desktop Table --}}
            <div class="table-responsive store-stock-desktop-table">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th>Kategori</th>
                            <th>Lokasi / Rak</th>
                            <th>Total Masuk</th>
                            <th>Total Keluar</th>
                            <th>Stok Saat Ini</th>
                            <th>Kondisi</th>
                            <th class="text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($barangs as $item)
                            @php
                                $brg = $item['model'];
                                $lokasi = $item['lokasi'] ?? null;
                                $stokAktual = (float) ($item['stok_aktual'] ?? 0);
                                $minimumStok = (int) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                                $badge = $item['badge'];
                                $statusText = $item['status_text'];
                                $totalMasuk = (float) ($item['total_masuk'] ?? 0);
                                $totalKeluar = (float) ($item['total_keluar'] ?? 0);
                                $qtyFmt =
                                    fmod(abs($stokAktual), 1.0) > 0
                                        ? number_format($stokAktual, 2, ',', '.')
                                        : number_format($stokAktual, 0, ',', '.');
                            @endphp
                            <tr>
                                <td><span class="store-stock-code">{!! $highlightStockSearch($brg->kode) !!}</span></td>
                                <td>
                                    <strong>{!! $highlightStockSearch($brg->nama) !!}</strong>
                                    <div class="store-stock-subline">Min:
                                        {{ number_format($minimumStok, 0, ',', '.') }} {{ $brg->satuan?->nama }}</div>
                                </td>
                                <td>{{ $brg->kategori?->nama ?? 'Umum' }}</td>
                                <td>
                                    @if ($lokasi)
                                        <span class="store-rack-pill" title="{{ $lokasi->nama }}">
                                            <strong>{{ $lokasi->kode }}</strong>
                                            <span>{{ $lokasi->nama }}</span>
                                        </span>
                                    @else
                                        <span class="store-rack-empty">Belum ditentukan</span>
                                    @endif
                                </td>
                                <td>
                                    <span
                                        class="store-stock-amount is-in">+{{ number_format($totalMasuk, 0, ',', '.') }}</span>
                                    <span class="store-stock-unit">{{ $brg->satuan?->nama }}</span>
                                </td>
                                <td>
                                    <span
                                        class="store-stock-amount is-out">-{{ number_format($totalKeluar, 0, ',', '.') }}</span>
                                    <span class="store-stock-unit">{{ $brg->satuan?->nama }}</span>
                                </td>
                                <td>
                                    <span class="store-stock-current">{{ $qtyFmt }}</span>
                                    <span class="store-stock-unit">{{ $brg->satuan?->nama }}</span>
                                </td>
                                <td><span class="badge {{ $badge }}">{{ $statusText }}</span></td>
                                <td>
                                    <div class="store-stock-row-actions">
                                        @if ($canCreateStoreStok)
                                            <button type="button" class="btn btn-sm btn-outline"
                                                data-action="{{ route('store.stok.lokasi.update', $brg->id) }}"
                                                data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                                data-lokasi-id="{{ $lokasi?->id ?? '' }}"
                                                data-minimum-stok="{{ $minimumStok }}"
                                                @click="openLokasiAssignModal($event.currentTarget)">
                                                Atur Rak
                                            </button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-outline"
                                            data-history-url="{{ route('store.stok.kartu', $brg->id) }}"
                                            @click="stockHistoryReturnFocus=$event.currentTarget; openStockHistory($event.currentTarget.dataset.historyUrl)">
                                            Kartu Stok <span aria-hidden="true">→</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="store-stock-empty-cell">Tidak ada data stok ditemukan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Mobile Card List --}}
            <div class="store-stock-mobile-list" aria-label="Daftar stok gudang versi mobile">
                @forelse($barangs as $item)
                    @php
                        $brg = $item['model'];
                        $lokasi = $item['lokasi'] ?? null;
                        $stokAktual = (float) ($item['stok_aktual'] ?? 0);
                        $minimumStok = (int) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                        $badge = $item['badge'];
                        $statusText = $item['status_text'];
                        $totalMasuk = (float) ($item['total_masuk'] ?? 0);
                        $totalKeluar = (float) ($item['total_keluar'] ?? 0);
                        $qtyFmt =
                            fmod(abs($stokAktual), 1.0) > 0
                                ? number_format($stokAktual, 2, ',', '.')
                                : number_format($stokAktual, 0, ',', '.');
                    @endphp
                    <article class="store-stock-mobile-card">
                        <div class="store-stock-mobile-head">
                            <div>
                                <span class="store-stock-code">{!! $highlightStockSearch($brg->kode) !!}</span>
                                <h3>{!! $highlightStockSearch($brg->nama) !!}</h3>
                                <span class="store-stock-unit">{{ $brg->kategori?->nama ?? 'Umum' }} ·
                                    {{ $brg->satuan?->nama ?? '-' }}</span>
                            </div>
                            <span class="badge {{ $badge }}">{{ $statusText }}</span>
                        </div>

                        <div class="store-stock-mobile-grid">
                            <div class="store-stock-mobile-stat">
                                <span>Stok Saat Ini</span>
                                <strong>{{ $qtyFmt }} <small>{{ $brg->satuan?->nama }}</small></strong>
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Lokasi / Rak</span>
                                @if ($lokasi)
                                    <strong>{{ $lokasi->kode }} · {{ $lokasi->nama }}</strong>
                                @else
                                    <strong class="is-muted">Belum ditentukan</strong>
                                @endif
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Masuk / Keluar</span>
                                <strong>+{{ number_format($totalMasuk, 0, ',', '.') }} /
                                    -{{ number_format($totalKeluar, 0, ',', '.') }}</strong>
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Minimum</span>
                                <strong>{{ number_format($minimumStok, 0, ',', '.') }}
                                    {{ $brg->satuan?->nama }}</strong>
                            </div>
                        </div>

                        <div class="store-stock-mobile-actions">
                            @if ($canCreateStoreStok)
                                <button type="button" class="btn btn-sm btn-outline"
                                    data-action="{{ route('store.stok.lokasi.update', $brg->id) }}"
                                    data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                    data-lokasi-id="{{ $lokasi?->id ?? '' }}"
                                    data-minimum-stok="{{ $minimumStok }}"
                                    @click="openLokasiAssignModal($event.currentTarget)">
                                    Atur Rak
                                </button>
                            @endif
                            <button type="button" class="btn btn-sm btn-primary"
                                data-history-url="{{ route('store.stok.kartu', $brg->id) }}"
                                @click="stockHistoryReturnFocus=$event.currentTarget; openStockHistory($event.currentTarget.dataset.historyUrl)">
                                Kartu Stok
                            </button>
                        </div>
                    </article>
                @empty
                    <div class="store-stock-empty-cell">Tidak ada data stok ditemukan.</div>
                @endforelse
            </div>

            <div class="store-stock-pagination">{{ $barangs->links() }}</div>
        </section>
    </div>
</div>
