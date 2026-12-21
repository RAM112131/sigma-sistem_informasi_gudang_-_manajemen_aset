<div id="store-stock-panel-current" role="tabpanel" aria-labelledby="store-stock-tab-current"
    x-show="currentTab === 'stok_saat_ini'">
    <section class="store-stock-metrics" aria-label="Ringkasan stok gudang store">
        <article class="store-stock-metric is-primary">
            <div>
                <span class="store-stock-metric-title">Total Barang Terdaftar</span>
                <div class="store-stock-metric-value">
                    {{ number_format($stockSummary['total_barang'] ?? 0, 0, ',', '.') }}
                    <small>Barang</small>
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
                    <small>Barang</small>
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
                    <small>Barang</small>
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
                <option value="{{ $kat->getKey() }}"
                    {{ (string) $kategoriId === (string) $kat->getKey() ? 'selected' : '' }}>
                    {{ $kat->nama }}
                </option>
            @endforeach
        </select>

        <label for="store-stock-lokasi" class="sr-only">Filter lokasi rak</label>
        <select id="store-stock-lokasi" name="lokasi_id" data-filter-label="Lokasi / Rak"
            aria-label="Filter lokasi rak">
            <option value="">Semua Rak / Lokasi</option>
            <option value="none" {{ (string) ($lokasiId ?? '') === 'none' ? 'selected' : '' }}>Belum Masuk Rak
            </option>
            @foreach ($lokasiList as $loc)
                <option value="{{ $loc->id }}"
                    {{ (string) ($lokasiId ?? '') === (string) $loc->id ? 'selected' : '' }}>
                    {{ $loc->nama }}
                </option>
            @endforeach
        </select>

        <label for="store-stock-status" class="sr-only">Filter kondisi stok</label>
        <select id="store-stock-status" name="status" data-filter-label="Kondisi" aria-label="Filter kondisi stok">
            <option value="">Semua Kondisi</option>
            <option value="aman" {{ $statusFilter === 'aman' ? 'selected' : '' }}>Aman</option>
            <option value="warning" {{ $statusFilter === 'warning' ? 'selected' : '' }}>Menipis</option>
            <option value="kritis" {{ $statusFilter === 'kritis' ? 'selected' : '' }}>Habis</option>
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
        $highlightQuery = mb_strlen($search) >= 3 ? $search : '';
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


            <div class="table-responsive store-stock-desktop-table">
                <table class="data-table store-stock-realtime-table">
                    <thead>
                        <tr>
                            <th style="width:40px;text-align:center;">No.</th>
                            <th>Kode Barang</th>
                            <th>Nama Barang</th>
                            <th>Kategori</th>
                            <th>Lokasi / Rak</th>
                            <th class="text-right">Stok Saat Ini</th>
                            <th class="text-right">Harga per unit</th>
                            <th class="text-right">Total harga</th>
                            <th class="text-right">Min. Stok</th>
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
                                $hargaPerUnit = (float) ($item['hpp_terakhir'] ?? ($brg->harga_satuan ?? 0));
                                $totalHarga =
                                    (float) ($item['nilai_persediaan'] ?? round($stokAktual * $hargaPerUnit, 2));
                                $minimumStok = (int) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                                $badge = $item['badge'];
                                $statusText = $item['status_text'];
                                $qtyFmt =
                                    fmod(abs($stokAktual), 1.0) > 0
                                        ? number_format($stokAktual, 2, ',', '.')
                                        : number_format($stokAktual, 0, ',', '.');
                            @endphp
                            <tr>
                                <td style="text-align:center;color:var(--text-muted);">
                                    {{ $barangs->firstItem() + $loop->index }}
                                </td>
                                <td>
                                    <span class="store-stock-code"><x-search-highlight :value="$brg->kode"
                                            :query="$highlightQuery" /></span>
                                </td>
                                <td class="store-stock-name-cell">
                                    <strong><x-search-highlight :value="$brg->nama" :query="$highlightQuery" /></strong>
                                </td>
                                <td>{{ $brg->kategori?->nama ?? 'Umum' }}</td>
                                <td>
                                    @if ($lokasi)
                                        <span class="store-rack-pill" title="{{ $lokasi->nama }}">
                                            <strong>{{ $lokasi->nama }}</strong>
                                        </span>
                                    @else
                                        <span class="store-rack-empty">Belum ditentukan</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <span class="store-stock-current">{{ $qtyFmt }}</span>
                                </td>
                                <td class="text-right">
                                    <span class="store-stock-amount">
                                        {{ $hargaPerUnit > 0 ? 'Rp ' . number_format($hargaPerUnit, 0, ',', '.') : '—' }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    <span class="store-stock-amount">
                                        {{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}
                                    </span>
                                </td>
                                <td class="text-right">
                                    <span
                                        class="store-stock-amount">{{ number_format($minimumStok, 0, ',', '.') }}</span>
                                </td>
                                <td><span class="badge {{ $badge }}">{{ $statusText }}</span></td>
                                <td>
                                    <div class="store-stock-row-actions">
                                        @if ($canCreateStoreStok)
                                            <button type="button" class="btn btn-sm btn-outline"
                                                data-action="{{ route('store.stok.lokasi.update', $brg->id) }}"
                                                data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                                data-kategori="{{ $brg->kategori?->nama ?? 'Umum' }}"
                                                data-satuan="{{ $brg->satuan?->nama ?? '—' }}"
                                                data-saldo="{{ $qtyFmt }}"
                                                data-lokasi-id="{{ $lokasi?->id ?? '' }}"
                                                data-minimum-stok="{{ $minimumStok }}"
                                                data-harga-satuan="{{ $hargaPerUnit }}"
                                                @click="openStockEdit($event.currentTarget)">
                                                Edit
                                            </button>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-outline"
                                            data-history-url="{{ route('store.stok.kartu', $brg->id) }}"
                                            @click="openStockHistory($event.currentTarget.dataset.historyUrl, $event.currentTarget)">
                                            Kartu Stok
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="11" class="store-stock-empty-cell">Tidak ada data stok ditemukan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>


            <div class="store-stock-mobile-list" aria-label="Daftar stok gudang versi mobile">
                @forelse($barangs as $item)
                    @php
                        $brg = $item['model'];
                        $lokasi = $item['lokasi'] ?? null;
                        $stokAktual = (float) ($item['stok_aktual'] ?? 0);
                        $hargaPerUnit = (float) ($item['hpp_terakhir'] ?? ($brg->harga_satuan ?? 0));
                        $totalHarga = (float) ($item['nilai_persediaan'] ?? round($stokAktual * $hargaPerUnit, 2));
                        $minimumStok = (int) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                        $badge = $item['badge'];
                        $statusText = $item['status_text'];
                        $qtyFmt =
                            fmod(abs($stokAktual), 1.0) > 0
                                ? number_format($stokAktual, 2, ',', '.')
                                : number_format($stokAktual, 0, ',', '.');
                    @endphp
                    <article class="store-stock-mobile-card">
                        <div class="store-stock-mobile-head">
                            <div>
                                <span class="store-stock-code"><x-search-highlight :value="$brg->kode"
                                        :query="$highlightQuery" /></span>
                                <h3><x-search-highlight :value="$brg->nama" :query="$highlightQuery" /></h3>
                                <span class="store-stock-unit">{{ $brg->kategori?->nama ?? 'Umum' }}</span>
                            </div>
                            <span class="badge {{ $badge }}">{{ $statusText }}</span>
                        </div>

                        <div class="store-stock-mobile-grid">
                            <div class="store-stock-mobile-stat">
                                <span>Stok Saat Ini</span>
                                <strong>{{ $qtyFmt }}</strong>
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Lokasi / Rak</span>
                                @if ($lokasi)
                                    <strong>{{ $lokasi->nama }}</strong>
                                @else
                                    <strong class="is-muted">Belum ditentukan</strong>
                                @endif
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Minimum</span>
                                <strong>{{ number_format($minimumStok, 0, ',', '.') }}</strong>
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Harga per unit</span>
                                <strong>{{ $hargaPerUnit > 0 ? 'Rp ' . number_format($hargaPerUnit, 0, ',', '.') : '—' }}</strong>
                            </div>
                            <div class="store-stock-mobile-stat">
                                <span>Total harga</span>
                                <strong>{{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}</strong>
                            </div>
                        </div>

                        <div class="store-stock-mobile-actions">
                            @if ($canCreateStoreStok)
                                <button type="button" class="btn btn-sm btn-outline"
                                    data-action="{{ route('store.stok.lokasi.update', $brg->id) }}"
                                    data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                    data-kategori="{{ $brg->kategori?->nama ?? 'Umum' }}"
                                    data-satuan="{{ $brg->satuan?->nama ?? '—' }}" data-saldo="{{ $qtyFmt }}"
                                    data-lokasi-id="{{ $lokasi?->id ?? '' }}"
                                    data-minimum-stok="{{ $minimumStok }}" data-harga-satuan="{{ $hargaPerUnit }}"
                                    @click="openStockEdit($event.currentTarget)">
                                    Edit
                                </button>
                            @endif
                            <button type="button" class="btn btn-sm btn-primary"
                                data-history-url="{{ route('store.stok.kartu', $brg->id) }}"
                                @click="openStockHistory($event.currentTarget.dataset.historyUrl, $event.currentTarget)">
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
