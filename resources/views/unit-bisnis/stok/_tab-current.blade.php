{{-- ═══════════════════════════════════════════ TAB 1: STOK REAL-TIME UNIT BISNIS ═══ --}}
<div id="unit-stock-panel-current" role="tabpanel" aria-labelledby="unit-stock-tab-current"
    x-show="currentTab === 'stok_saat_ini'">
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
                <option value="{{ $kat->id }}" {{ (string) $kategoriId === (string) $kat->id ? 'selected' : '' }}>
                    {{ $kat->nama }}
                </option>
            @endforeach
        </select>

        <label for="physical-stock-lokasi" class="sr-only">Filter lokasi rak</label>
        <select id="physical-stock-lokasi" name="lokasi_id" data-filter-label="Lokasi / Rak"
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
    @error('lokasi_id')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror
    @error('barang')
        <p class="form-error" role="alert">{{ $message }}</p>
    @enderror

    @php
        $highlightQuery = mb_strlen($search) >= 3 ? $search : '';
        $canViewValuation = $canViewValuation ?? \App\Support\Authorization\PermissionAccess::allows($u, [
            'admin_gu.stok.read',
            'admin_gu.stok.update',
            'admin_gu.laporan.read',
        ]);
    @endphp

    <section id="unit-stock-results" class="physical-stock-table-card" aria-label="Daftar stok barang fisik">
        <header class="physical-stock-panel-header">
            <div>
                <h2 id="unit-stock-results-title">
                    {{ $canViewValuation ? 'Persediaan, Lokasi & Valuasi Unit' : 'Persediaan & Lokasi Unit' }}
                </h2>
                <p>
                    {{ $canViewValuation
                        ? 'Saldo aktual, lokasi rak, HPP berlaku, dan nilai persediaan pada ' . ($activeUnit?->nama ?? 'Gudang Unit') . '.'
                        : 'Saldo aktual, lokasi rak, dan kondisi stok pada ' . ($activeUnit?->nama ?? 'Gudang Unit') . '.' }}
                </p>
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
                        <th scope="col">Lokasi / Rak</th>
                        <th scope="col" style="text-align:right;">Stok</th>
                        <th scope="col" style="text-align:right;">Min. Stok</th>
                        @if ($canViewValuation)
                            <th scope="col" style="text-align:right;">HPP Rata-Rata</th>
                            <th scope="col" style="text-align:right;">Nilai Persediaan</th>
                        @endif
                        <th scope="col" style="text-align:center;">Kondisi</th>
                        <th scope="col" style="text-align:right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($barangs as $item)
                        @php
                            $brg = $item['model'];
                            $lokasi = $item['lokasi'] ?? null;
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
                            </td>
                            <td style="white-space:nowrap;">
                                <span
                                    class="physical-stock-category-chip">{{ $brg->kategori?->nama ?? 'Umum' }}</span>
                            </td>
                            <td style="white-space:nowrap;">
                                @if ($lokasi)
                                    <span class="physical-rack-pill" title="{{ $lokasi->nama }}">
                                        <strong>{{ $lokasi->nama }}</strong>
                                    </span>
                                @else
                                    <span class="physical-rack-empty">Belum ditentukan</span>
                                @endif
                            </td>
                            <td class="physical-stock-number" style="text-align:right;">
                                <span class="physical-stock-current">{{ $qtyFmt }}</span>
                            </td>
                            <td class="physical-stock-number" style="text-align:right;color:var(--text-muted);">
                                {{ number_format($minimumStok, $minimumDecimals, ',', '.') }}
                            </td>
                            @if ($canViewValuation)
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
                            @endif
                            <td style="text-align:center;">
                                <span class="physical-stock-status {{ $statusClass }}">{{ $statusLabel }}</span>
                            </td>
                            <td>
                                <div class="physical-stock-actions">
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
                                            data-saldo="{{ $qtyFmt }}"
                                            data-lokasi-id="{{ $lokasi?->id ?? '' }}"
                                            data-minimum-stok="{{ $minimumStok }}"
                                            data-harga-satuan="{{ $hppTerakhir }}"
                                            aria-label="Edit parameter stok {{ $brg->nama }}"
                                            title="Edit parameter stok & lokasi unit"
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
                                    @if (
                                        $statusCode !== 'aman' &&
                                            \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.permintaan_barang.create'))
                                        <a class="physical-stock-action is-request"
                                            href="{{ route('unit-bisnis.admin-gu.permintaan.index') }}"
                                            aria-label="Minta stok {{ $brg->nama }}" title="Minta stok">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none"
                                                stroke="currentColor" stroke-width="1.8">
                                                <path d="M3 3h2l2.4 12.2a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L22 8H6" />
                                                <circle cx="10" cy="21" r="1" />
                                                <circle cx="18" cy="21" r="1" />
                                                <path d="M12 8v6m-3-3h6" />
                                            </svg>
                                            <span class="sr-only">Minta Stok</span>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $canViewValuation ? 11 : 9 }}" class="physical-stock-empty">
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

        {{-- Responsive Mobile Cards --}}
        <div class="physical-stock-mobile-list" aria-label="Daftar stok unit bisnis versi mobile">
            @forelse($barangs as $item)
                @php
                    $brg = $item['model'];
                    $lokasi = $item['lokasi'] ?? null;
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
                @endphp
                <article class="physical-stock-mobile-card">
                    <div class="physical-stock-mobile-head">
                        <div>
                            <span class="physical-stock-item-code">
                                <x-search-highlight :value="$brg->kode" :query="$highlightQuery" />
                            </span>
                            <span class="physical-stock-item-name">
                                <x-search-highlight :value="$brg->nama" :query="$highlightQuery" />
                            </span>
                            <div class="physical-stock-mobile-meta">
                                <span
                                    class="physical-stock-category-chip">{{ $brg->kategori?->nama ?? 'Umum' }}</span>
                                @if ($lokasi)
                                    <span class="physical-rack-pill"><strong>{{ $lokasi->nama }}</strong></span>
                                @endif
                            </div>
                        </div>
                        <span class="physical-stock-status {{ $statusClass }}">{{ $statusLabel }}</span>
                    </div>

                    <div class="physical-stock-mobile-stats">
                        <div>
                            <span>Stok Saat Ini</span>
                            <strong>{{ $qtyFmt }}</strong>
                            <small>Min: {{ number_format($minimumStok, $minimumDecimals, ',', '.') }}</small>
                        </div>
                        @if ($canViewValuation)
                            <div>
                                <span>HPP Rata-Rata</span>
                                @if ($hppTerakhir > 0)
                                    <strong>Rp {{ number_format($hppTerakhir, 0, ',', '.') }}</strong>
                                @else
                                    <strong class="is-muted">Belum diatur</strong>
                                @endif
                                <small>Nilai: Rp {{ number_format($nilaiPersediaan, 0, ',', '.') }}</small>
                            </div>
                        @endif
                    </div>

                    <div class="physical-stock-mobile-actions">
                        <button class="btn btn-sm btn-outline" type="button"
                            @click="openStockHistory('{{ route('unit-bisnis.stok.kartu', ['barang' => $brg->id]) }}', $event.currentTarget)">
                            Kartu Stok
                        </button>
                        @if ($canEditStok)
                            <button class="btn btn-sm btn-outline" type="button" data-id="{{ $brg->id }}"
                                data-action="{{ route('unit-bisnis.stok.update', ['barang' => $brg->id]) }}"
                                data-kode="{{ $brg->kode }}" data-nama="{{ $brg->nama }}"
                                data-kategori="{{ $brg->kategori?->nama ?? 'Umum' }}"
                                data-satuan="{{ $brg->satuan?->nama ?? '—' }}" data-saldo="{{ $qtyFmt }}"
                                data-lokasi-id="{{ $lokasi?->id ?? '' }}" data-minimum-stok="{{ $minimumStok }}"
                                data-harga-satuan="{{ $hppTerakhir }}" @click="openStockEdit($event.currentTarget)">
                                Edit
                            </button>
                        @endif
                        @if ($canDeleteStok)
                            <button class="btn btn-sm btn-outline is-delete" type="button"
                                data-action="{{ route('unit-bisnis.stok.destroy', ['barang' => $brg->id]) }}"
                                data-name="{{ $brg->nama }}" @click="openStockDelete($event.currentTarget)">
                                Hapus
                            </button>
                        @endif
                    </div>
                </article>
            @empty
                <div class="physical-stock-empty">
                    <div>Tidak ada barang yang sesuai dengan pencarian atau filter.</div>
                </div>
            @endforelse
        </div>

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
