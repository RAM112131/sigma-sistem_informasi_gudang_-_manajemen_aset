<div id="unit-stock-panel-current" x-show="currentTab === 'stok_saat_ini'">
    <section class="physical-stock-metrics" aria-label="Ringkasan stok gudang unit">
        <article class="physical-stock-metric is-primary">
            <div>
                <span class="physical-stock-metric-title">Total Barang Terdaftar</span>
                <div class="physical-stock-metric-number">
                    {{ number_format($stockSummary['total_barang'] ?? 0, 0, ',', '.') }}
                    <small>Barang</small>
                </div>
                <span class="physical-stock-metric-note">Aktif di {{ $activeUnit?->nama ?? 'Gudang Unit' }}</span>
            </div>
            <span class="physical-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="m12 3 9 5-9 5-9-5 9-5Z" />
                    <path d="m3 12 9 5 9-5M3 16l9 5 9-5" />
                </svg>
            </span>
        </article>
        <article class="physical-stock-metric is-warning">
            <div>
                <span class="physical-stock-metric-title">Stok Menipis</span>
                <div class="physical-stock-metric-number">
                    {{ number_format($stockSummary['stok_menipis'] ?? 0, 0, ',', '.') }}
                    <small>Barang</small>
                </div>
                <span class="physical-stock-metric-note is-warning">Menyentuh / di bawah batas minimum</span>
            </div>
            <span class="physical-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M12 3 2.8 19a1.8 1.8 0 0 0 1.6 2.7h15.2a1.8 1.8 0 0 0 1.6-2.7L12 3Z" />
                    <path d="M12 9v4m0 3h.01" />
                </svg>
            </span>
        </article>
        <article class="physical-stock-metric is-critical">
            <div>
                <span class="physical-stock-metric-title">Stok Kosong (Habis)</span>
                <div class="physical-stock-metric-number">
                    {{ number_format($stockSummary['stok_habis'] ?? 0, 0, ',', '.') }}
                    <small>Barang</small>
                </div>
                <span class="physical-stock-metric-note is-critical">Perlu pengadaan atau stok awal</span>
            </div>
            <span class="physical-stock-metric-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <circle cx="12" cy="12" r="9" />
                    <path d="m9 9 6 6m0-6-6 6" />
                </svg>
            </span>
        </article>
    </section>

    <x-search.filter-bar :action="route('unit-bisnis.stok.index')" target="#unit-stock-results" :search-value="$search"
        placeholder="Cari Kode Barang atau Nama Barang (min. 3 karakter)..."
        aria-label="Cari kode barang atau nama barang" :reset-url="route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini'])" :min-length="3" :hidden="['tab' => 'stok_saat_ini']">
        <label for="physical-stock-category" class="sr-only">Filter kategori</label>
        <select id="physical-stock-category" name="kategori_id" data-filter-label="Kategori"
            aria-label="Filter kategori">
            <option value="">Semua Kategori</option>
            @foreach ($kategoriList as $kat)
                <option value="{{ $kat->getKey() }}"
                    {{ (string) $kategoriId === (string) $kat->getKey() ? 'selected' : '' }}>
                    {{ $kat->nama }}
                </option>
            @endforeach
        </select>

        <label for="physical-stock-status-filter" class="sr-only">Filter kondisi stok</label>
        <select id="physical-stock-status-filter" name="status" data-filter-label="Kondisi"
            aria-label="Filter kondisi stok">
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
    @error('barang')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror

    @php
        $highlightQuery = mb_strlen($search) >= 3 ? $search : '';
    @endphp

    <section id="unit-stock-results" class="physical-stock-table-card" aria-label="Daftar stok barang fisik">
        <header class="physical-stock-panel-header">
            <div>
                <h2 id="unit-stock-results-title">Persediaan &amp; Valuasi Unit</h2>
                <p>Saldo aktual, HPP berlaku, dan nilai persediaan pada
                    {{ $activeUnit?->nama ?? 'Gudang Unit' }}.</p>
            </div>
            <span class="physical-stock-result-count">{{ number_format($barangs->total(), 0, ',', '.') }} barang</span>
        </header>

        <div class="physical-stock-table-wrap">
            <table class="physical-stock-table">
                <thead>
                    <tr>
                        <th scope="col" style="width:42px;text-align:center;">No.</th>
                        <th scope="col">Kode Barang</th>
                        <th scope="col">Nama Barang</th>
                        <th scope="col">Kategori</th>
                        <th scope="col" style="text-align:right;">Stok</th>
                        <th scope="col" style="text-align:right;">Min. Stok</th>
                        <th scope="col" style="text-align:right;">HPP Rata-Rata</th>
                        <th scope="col" style="text-align:right;">Nilai Persediaan</th>
                        <th scope="col" style="text-align:center;">Kondisi</th>
                        <th scope="col" style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($barangs as $item)
                        @php
                            $brg = $item['model'];
                            $stokAktual = (float) ($item['stok_aktual'] ?? 0);
                            $minimumStok = (float) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                            $hppTerakhir = (float) ($item['hpp_terakhir'] ?? ($brg->harga_satuan ?? 0));
                            $nilaiPersediaan = (float) ($item['nilai_persediaan'] ?? $stokAktual * $hppTerakhir);
                            $statusCode =
                                $stokAktual <= 0 ? 'habis' : ($stokAktual <= $minimumStok ? 'menipis' : 'aman');
                            $statusLabel =
                                $statusCode === 'habis' ? 'Habis' : ($statusCode === 'menipis' ? 'Menipis' : 'Aman');
                            $statusClass =
                                $statusCode === 'habis'
                                    ? 'is-empty'
                                    : ($statusCode === 'menipis'
                                        ? 'is-low'
                                        : 'is-safe');
                            $quantityDecimals = fmod(abs($stokAktual), 1.0) > 0 ? 2 : 0;
                            $minimumDecimals = fmod(abs($minimumStok), 1.0) > 0 ? 2 : 0;
                            $qtyFmt = number_format($stokAktual, $quantityDecimals, ',', '.');
                        @endphp
                        <tr class="physical-stock-row" data-category="{{ $brg->kategori?->nama ?? 'Umum' }}"
                            data-name="{{ $brg->nama }}" data-sku="{{ $brg->kode }}"
                            data-status="{{ $statusCode }}">
                            <td class="physical-stock-number" style="text-align:center;color:var(--text-muted);">
                                {{ $barangs->firstItem() + $loop->index }}
                            </td>
                            <td style="white-space:nowrap;">
                                <span class="physical-stock-item-code">
                                    <x-search-highlight :value="$brg->kode" :query="$highlightQuery" />
                                </span>
                            </td>
                            <td class="physical-stock-name-cell">
                                <span class="physical-stock-item-name" title="{{ $brg->nama }}">
                                    <x-search-highlight :value="$brg->nama" :query="$highlightQuery" />
                                </span>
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
                            <td style="white-space:nowrap;">
                                <span
                                    class="physical-stock-category-chip">{{ $brg->kategori?->nama ?? 'Umum' }}</span>
                            </td>
                            <td class="physical-stock-number" style="text-align:right;">
                                <span class="physical-stock-current">{{ $qtyFmt }}</span>
                            </td>
                            <td class="physical-stock-number" style="text-align:right;color:var(--text-muted);">
                                {{ number_format($minimumStok, $minimumDecimals, ',', '.') }}
                            </td>
                            <td class="physical-stock-number" style="text-align:right;">
                                @if ($hppTerakhir > 0)
                                    <span class="physical-stock-price">Rp
                                        {{ number_format($hppTerakhir, 0, ',', '.') }}</span>
                                @else
                                    <span class="physical-stock-muted-inline">—</span>
                                @endif
                            </td>
                            <td class="physical-stock-number" style="text-align:right;">
                                @if ($nilaiPersediaan > 0)
                                    <span class="physical-stock-price">Rp
                                        {{ number_format($nilaiPersediaan, 0, ',', '.') }}</span>
                                @else
                                    <span class="physical-stock-muted-inline">Rp 0</span>
                                @endif
                            </td>
                            <td style="text-align:center;">
                                <span class="physical-stock-status {{ $statusClass }}">{{ $statusLabel }}</span>
                            </td>
                            <td>
                                <div class="physical-stock-actions">
                                    @if ($canAccessPengajuan && in_array($statusCode, ['habis', 'menipis'], true))
                                        <a class="physical-stock-action"
                                            href="{{ route('unit-bisnis.admin-gu.rekomendasi.index', ['barang_id' => $brg->id]) }}"
                                            aria-label="Ajukan pengadaan {{ $brg->nama }}"
                                            title="Ajukan kebutuhan barang ini">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="2">
                                                <path d="M12 5v14M5 12h14" />
                                            </svg>
                                            <span class="sr-only">Ajukan</span>
                                        </a>
                                    @endif
                                    <button class="physical-stock-action" type="button" title="Lihat Kartu Stok"
                                        aria-label="Lihat kartu stok {{ $brg->nama }}"
                                        @click="openStockHistory('{{ route('unit-bisnis.stok.kartu', ['barang' => $brg->id]) }}', $event.currentTarget)">
                                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                            stroke="currentColor" stroke-width="1.8">
                                            <path d="M6 3h9l4 4v14H6z" />
                                            <path d="M14 3v5h5M9 12h7m-7 4h7" />
                                        </svg>
                                        <span class="sr-only">Kartu Stok</span>
                                    </button>
                                    @if ($canEditStok)
                                        <button class="physical-stock-action" type="button"
                                            data-id="{{ $brg->id }}"
                                            data-action="{{ route('unit-bisnis.stok.update', ['barang' => $brg->id]) }}"
                                            data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                            data-kategori="{{ $brg->kategori?->nama ?? 'Umum' }}"
                                            data-satuan="{{ $brg->satuan?->nama ?? '—' }}"
                                            data-saldo="{{ $qtyFmt }}" data-minimum-stok="{{ $minimumStok }}"
                                            data-harga-satuan="{{ $hppTerakhir }}"
                                            aria-label="Edit parameter stok {{ $brg->nama }}"
                                            title="Edit parameter stok unit"
                                            @click="openStockEdit($event.currentTarget)">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="1.8">
                                                <path
                                                    d="m14 5 5 5M4 20l4.2-.8L19 8.4a2.1 2.1 0 0 0-3-3L5.2 16.2 4 20Z" />
                                            </svg>
                                            <span class="sr-only">Edit</span>
                                        </button>
                                    @endif
                                    @if ($canDeleteStok)
                                        <button class="physical-stock-action is-delete" type="button"
                                            data-action="{{ route('unit-bisnis.stok.destroy', ['barang' => $brg->id]) }}"
                                            data-name="{{ $brg->nama }}"
                                            aria-label="Hapus {{ $brg->nama }} dari daftar stok"
                                            title="Hapus barang dari daftar stok"
                                            @click="openStockDelete($event.currentTarget)">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="1.8">
                                                <path d="M4 7h16M10 11v6m4-6v6M6 7l1 14h10l1-14M9 7V4h6v3" />
                                            </svg>
                                            <span class="sr-only">Hapus</span>
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="physical-stock-empty">
                                <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                    stroke-width="1.6">
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M8 12h8" />
                                </svg>
                                <div>Tidak ada barang yang sesuai dengan pencarian atau filter.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>


        <div class="physical-stock-mobile-list" aria-label="Daftar stok unit bisnis versi mobile">
            @forelse($barangs as $item)
                @php
                    $brg = $item['model'];
                    $stokAktual = (float) ($item['stok_aktual'] ?? 0);
                    $minimumStok = (float) ($item['minimum_stok'] ?? ($brg->minimum_stok ?? 0));
                    $hppTerakhir = (float) ($item['hpp_terakhir'] ?? ($brg->harga_satuan ?? 0));
                    $nilaiPersediaan = (float) ($item['nilai_persediaan'] ?? $stokAktual * $hppTerakhir);
                    $statusCode = $stokAktual <= 0 ? 'habis' : ($stokAktual <= $minimumStok ? 'menipis' : 'aman');
                    $statusLabel = $statusCode === 'habis' ? 'Habis' : ($statusCode === 'menipis' ? 'Menipis' : 'Aman');
                    $statusClass =
                        $statusCode === 'habis' ? 'is-empty' : ($statusCode === 'menipis' ? 'is-low' : 'is-safe');
                    $quantityDecimals = fmod(abs($stokAktual), 1.0) > 0 ? 2 : 0;
                    $minimumDecimals = fmod(abs($minimumStok), 1.0) > 0 ? 2 : 0;
                    $qtyFmt = number_format($stokAktual, $quantityDecimals, ',', '.');
                    $minimumFmt = number_format($minimumStok, $minimumDecimals, ',', '.');
                    $detailPayload = [
                        'id' => (string) $brg->id,
                        'action' => route('unit-bisnis.stok.update', ['barang' => $brg->id]),
                        'delete_action' => route('unit-bisnis.stok.destroy', ['barang' => $brg->id]),
                        'history_url' => route('unit-bisnis.stok.kartu', ['barang' => $brg->id]),
                        'master_url' => route('master.barang.index', ['tab' => 'barang', 'search' => $brg->kode]),
                        'needs_completion' => $brg->needsMasterCompletion(),
                        'kode' => (string) $brg->kode,
                        'nama' => (string) $brg->nama,
                        'kategori' => (string) ($brg->kategori?->nama ?? 'Umum'),
                        'satuan' => (string) ($brg->satuan?->nama ?? '—'),
                        'saldo' => $qtyFmt,
                        'minimum_stok' => $minimumStok,
                        'minimum_fmt' => $minimumFmt,
                        'harga_satuan' => $hppTerakhir,
                        'hpp_fmt' => $hppTerakhir > 0 ? 'Rp ' . number_format($hppTerakhir, 0, ',', '.') : '—',
                        'nilai_fmt' =>
                            $nilaiPersediaan > 0 ? 'Rp ' . number_format($nilaiPersediaan, 0, ',', '.') : 'Rp 0',
                        'status_class' => $statusClass,
                        'status_label' => $statusLabel,
                    ];
                @endphp
                <button type="button" class="physical-stock-mobile-row"
                    @click="openStockDetail(@js($detailPayload))"
                    aria-label="Lihat detail {{ $brg->nama }}, stok {{ $qtyFmt }}">
                    <div class="physical-stock-row-main">
                        <span class="physical-stock-row-title">
                            <x-search-highlight :value="$brg->nama" :query="$highlightQuery" />
                        </span>
                        <span class="physical-stock-row-meta">
                            <span class="physical-stock-row-code">
                                <x-search-highlight :value="$brg->kode" :query="$highlightQuery" />
                            </span>
                            <span aria-hidden="true">·</span>
                            <span class="physical-stock-row-category">{{ $brg->kategori?->nama ?? 'Umum' }}</span>
                        </span>
                    </div>
                    <div class="physical-stock-row-side">
                        <strong class="physical-stock-row-qty physical-stock-number">{{ $qtyFmt }}</strong>
                        <span class="physical-stock-status {{ $statusClass }}">{{ $statusLabel }}</span>
                    </div>
                    <span class="physical-stock-row-chevron" aria-hidden="true">&rsaquo;</span>
                </button>
            @empty
                <div class="physical-stock-empty">
                    <div>Tidak ada barang yang sesuai dengan pencarian atau filter.</div>
                    @if (filled($search) || filled($kategoriId) || filled($statusFilter))
                        <div class="physical-stock-empty-action">
                            <a href="{{ route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']) }}"
                                class="btn btn-outline btn-sm">Reset Filter</a>
                        </div>
                    @endif
                </div>
            @endforelse
        </div>

        <x-ui.bottom-sheet name="unit-stock-detail" title="Detail Barang">
            <div class="physical-stock-sheet-detail" x-show="selectedStockDetail">
                <div class="physical-stock-sheet-head">
                    <div class="physical-stock-sheet-heading">
                        <span class="physical-stock-row-code" x-text="selectedStockDetail?.kode"></span>
                        <h3 class="physical-stock-sheet-title" x-text="selectedStockDetail?.nama"></h3>
                        <span class="physical-stock-unit" x-text="selectedStockDetail?.kategori"></span>
                    </div>
                    <span class="physical-stock-status" :class="selectedStockDetail?.status_class"
                        x-text="selectedStockDetail?.status_label"></span>
                </div>

                <dl class="physical-stock-sheet-grid">
                    <div>
                        <dt>Stok Saat Ini</dt>
                        <dd class="physical-stock-number">
                            <strong x-text="selectedStockDetail?.saldo"></strong>
                            <span class="physical-stock-unit" x-text="selectedStockDetail?.satuan"></span>
                        </dd>
                    </div>
                    <div>
                        <dt>Minimum Stok</dt>
                        <dd class="physical-stock-number" x-text="selectedStockDetail?.minimum_fmt"></dd>
                    </div>
                    <div>
                        <dt>HPP Rata-Rata</dt>
                        <dd class="physical-stock-number" x-text="selectedStockDetail?.hpp_fmt"></dd>
                    </div>
                    <div>
                        <dt>Nilai Persediaan</dt>
                        <dd class="physical-stock-number">
                            <strong x-text="selectedStockDetail?.nilai_fmt"></strong>
                        </dd>
                    </div>
                </dl>

                <div class="physical-stock-sheet-actions">
                    @can('barang.update')
                        <a x-show="selectedStockDetail?.needs_completion" x-cloak
                            :href="selectedStockDetail?.master_url" class="btn btn-outline">
                            Lengkapi di Master Barang
                        </a>
                    @endcan
                    <button type="button" class="btn btn-primary"
                        @click="openSelectedStockDetailHistory($event.currentTarget)">
                        Lihat Kartu Stok
                    </button>
                    @if ($canEditStok)
                        <button type="button" class="btn btn-outline" @click="editSelectedStockDetail()">
                            Edit Parameter Stok
                        </button>
                    @endif
                    @if ($canDeleteStok)
                        <button type="button" class="btn btn-outline physical-stock-sheet-delete"
                            @click="deleteSelectedStockDetail()">
                            Hapus Barang
                        </button>
                    @endif
                </div>
            </div>
        </x-ui.bottom-sheet>

        <footer class="physical-stock-pagination">
            <span>
                Menampilkan <strong>{{ $barangs->firstItem() ?? 0 }}–{{ $barangs->lastItem() ?? 0 }}</strong>
                dari <strong>{{ number_format($barangs->total(), 0, ',', '.') }}</strong> Barang
            </span>
            @if ($barangs->hasPages())
                {{ $barangs->links() }}
            @endif
        </footer>
    </section>
</div>
