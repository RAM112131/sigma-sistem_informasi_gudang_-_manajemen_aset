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
                                $hargaPerUnit = (float) ($item['hpp_terakhir'] ?? 0);
                                $totalHarga = (float) ($item['nilai_persediaan'] ?? 0);
                                $minimumStok = (int) ($item['minimum_stok'] ?? 0);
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
                                    @if ($brg->needsMasterCompletion())
                                        @can('barang.update')
                                            <a href="{{ route('master.barang.index', ['tab' => 'barang', 'search' => $brg->kode]) }}"
                                                class="badge badge-warning"
                                                title="Lengkapi kategori & satuan di Master Barang">Lengkapi Master</a>
                                        @else
                                            <span class="badge badge-warning">Belum Lengkap</span>
                                        @endcan
                                    @endif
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
                        $hargaPerUnit = (float) ($item['hpp_terakhir'] ?? 0);
                        $totalHarga = (float) ($item['nilai_persediaan'] ?? 0);
                        $minimumStok = (int) ($item['minimum_stok'] ?? 0);
                        $badge = $item['badge'];
                        $statusText = $item['status_text'];
                        $qtyFmt =
                            fmod(abs($stokAktual), 1.0) > 0
                                ? number_format($stokAktual, 2, ',', '.')
                                : number_format($stokAktual, 0, ',', '.');
                        $detailPayload = [
                            'id' => (string) $brg->id,
                            'action' => route('store.stok.lokasi.update', $brg->id),
                            'history_url' => route('store.stok.kartu', $brg->id),
                            'master_url' => route('master.barang.index', ['tab' => 'barang', 'search' => $brg->kode]),
                            'needs_completion' => $brg->needsMasterCompletion(),
                            'kode' => (string) $brg->kode,
                            'nama' => (string) $brg->nama,
                            'kategori' => (string) ($brg->kategori?->nama ?? 'Umum'),
                            'satuan' => (string) ($brg->satuan?->nama ?? '—'),
                            'saldo' => $qtyFmt,
                            'lokasi_id' => (string) ($lokasi?->id ?? ''),
                            'lokasi_nama' => $lokasi ? (string) $lokasi->nama : 'Belum ditentukan',
                            'minimum_stok' => $minimumStok,
                            'harga_satuan' => $hargaPerUnit,
                            'harga_fmt' => $hargaPerUnit > 0 ? 'Rp ' . number_format($hargaPerUnit, 0, ',', '.') : '—',
                            'total_fmt' => $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—',
                            'badge' => (string) $badge,
                            'status_text' => (string) $statusText,
                        ];
                    @endphp
                    <button type="button" class="store-stock-mobile-row"
                        @click="openStockDetail(@js($detailPayload))"
                        aria-label="Lihat detail {{ $brg->nama }}, stok {{ $qtyFmt }}">
                        <div class="store-stock-row-main">
                            <span class="store-stock-row-title"><x-search-highlight :value="$brg->nama"
                                    :query="$highlightQuery" /></span>
                            <span class="store-stock-row-meta">
                                <span class="store-stock-code"><x-search-highlight :value="$brg->kode"
                                        :query="$highlightQuery" /></span>
                                <span aria-hidden="true">·</span>
                                <span class="{{ $lokasi ? '' : 'is-muted' }}">
                                    {{ $lokasi ? $lokasi->nama : 'Belum ada rak' }}
                                </span>
                            </span>
                        </div>
                        <div class="store-stock-row-side">
                            <strong class="store-stock-row-qty tabular-nums">{{ $qtyFmt }}</strong>
                            <span class="badge {{ $badge }}">{{ $statusText }}</span>
                        </div>
                        <span class="store-stock-row-chevron" aria-hidden="true">&rsaquo;</span>
                    </button>
                @empty
                    <div class="store-stock-empty-cell">Tidak ada data stok ditemukan.</div>
                @endforelse
            </div>

            <x-ui.bottom-sheet name="store-stock-detail" title="Detail Barang">
                <div class="store-stock-sheet-detail" x-show="selectedStockDetail">
                    <div class="store-stock-sheet-head">
                        <div class="min-w-0">
                            <span class="store-stock-code" x-text="selectedStockDetail?.kode"></span>
                            <h3 class="store-stock-sheet-title" x-text="selectedStockDetail?.nama"></h3>
                            <span class="store-stock-unit" x-text="selectedStockDetail?.kategori"></span>
                        </div>
                        <span class="badge" :class="selectedStockDetail?.badge"
                            x-text="selectedStockDetail?.status_text"></span>
                    </div>

                    <dl class="store-stock-sheet-grid">
                        <div>
                            <dt>Stok Saat Ini</dt>
                            <dd class="tabular-nums">
                                <strong x-text="selectedStockDetail?.saldo"></strong>
                                <span class="store-stock-unit" x-text="selectedStockDetail?.satuan"></span>
                            </dd>
                        </div>
                        <div>
                            <dt>Lokasi / Rak</dt>
                            <dd x-text="selectedStockDetail?.lokasi_nama"></dd>
                        </div>
                        <div>
                            <dt>Minimum Stok</dt>
                            <dd class="tabular-nums" x-text="selectedStockDetail?.minimum_stok"></dd>
                        </div>
                        <div>
                            <dt>Harga per unit</dt>
                            <dd class="tabular-nums" x-text="selectedStockDetail?.harga_fmt"></dd>
                        </div>
                        <div class="store-stock-sheet-full">
                            <dt>Total harga</dt>
                            <dd class="tabular-nums"><strong x-text="selectedStockDetail?.total_fmt"></strong></dd>
                        </div>
                    </dl>

                    <div class="store-stock-sheet-actions">
                        @can('barang.update')
                            <a x-show="selectedStockDetail?.needs_completion" x-cloak
                                :href="selectedStockDetail?.master_url" class="btn btn-outline">
                                Lengkapi di Master Barang
                            </a>
                        @endcan
                        @if ($canCreateStoreStok)
                            <button type="button" class="btn btn-outline" @click="editSelectedStockDetail()">
                                Edit Stok / Rak
                            </button>
                        @endif
                        <button type="button" class="btn btn-primary"
                            @click="openSelectedStockDetailHistory($event.currentTarget)">
                            Lihat Kartu Stok
                        </button>
                    </div>
                </div>
            </x-ui.bottom-sheet>

            <div class="store-stock-pagination">{{ $barangs->links() }}</div>
        </section>
    </div>
</div>
