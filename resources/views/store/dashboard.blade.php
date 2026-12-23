@extends('layouts.app')

@section('title', 'Dashboard Gudang Store — SIGMA Armada')
@section('mobile_title', 'Dashboard Store')

@php
    $user = auth()->user();
    $canReadStok = $user?->can('store_stok.read') ?? false;
    $canCreatePenerimaan = $user?->can('store_penerimaan.create') ?? false;
    $canReadPenerimaan = ($user?->can('store_penerimaan.read') ?? false) || $canCreatePenerimaan;
    $canCreatePengeluaran = $user?->can('store_pengeluaran.create') ?? false;
    $canReadPengeluaran =
        ($user?->can('store_pengeluaran.read') ?? false) ||
        $canCreatePengeluaran ||
        ($user?->can('store_pengeluaran.update') ?? false);
    $hasQuickActions = $canCreatePenerimaan || $canCreatePengeluaran || $canReadStok;
@endphp

@section('content')
    <div class="store-dashboard" x-data="storeDashboard({ defaultTab: 'kritis' })" @resize.window="handleResize()">
        <header class="store-dashboard-header">
            <div class="store-dashboard-heading">
                <p class="store-dashboard-eyebrow">OPERASIONAL GUDANG</p>
                <h1>Dashboard Gudang Store</h1>
                <p class="store-dashboard-description">
                    Ringkasan persediaan, penerimaan, dan pengeluaran gudang Store.
                </p>
            </div>
        </header>

        <section class="store-dashboard-kpis" aria-label="Ringkasan Gudang Store">
            <button type="button" class="store-kpi store-kpi-critical store-kpi-interactive"
                @click="switchTab('kritis'); $el.closest('.store-dashboard').querySelector('#store-panel-kritis')?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'nearest' })"
                aria-label="Lihat {{ number_format($jumlahStokKritis) }} barang stok kritis">
                <span class="store-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="m10.3 3.9-7.8 13.5A2 2 0 0 0 4.2 20h15.6a2 2 0 0 0 1.7-2.6L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                        <path d="M12 9v4m0 3h.01" />
                    </svg>
                </span>
                <span class="store-kpi-heading">STOK KRITIS</span>
                <span class="store-kpi-value">{{ number_format($jumlahStokKritis) }}<small> Barang</small></span>
                <span class="store-kpi-foot">
                    <span class="store-kpi-tag tag-critical">PERLU DITINJAU</span>
                    <span class="store-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                </span>
            </button>

            @if ($canReadStok)
                <a href="{{ route('store.stok.index') }}" class="store-kpi store-kpi-stock store-kpi-interactive"
                    aria-label="Total harga stok Rp {{ number_format((float) $totalHargaStok, 0, ',', '.') }}, buka data stok">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <rect x="3" y="5" width="18" height="14" rx="2" />
                            <path d="M3 10h18M7 15h4" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">TOTAL HARGA STOK</span>
                    <span class="store-kpi-value store-kpi-value-money">
                        Rp {{ number_format((float) $totalHargaStok, 0, ',', '.') }}
                    </span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-neutral">{{ number_format($totalItemStok) }} ITEM AKTIF</span>
                        <span class="store-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                    </span>
                </a>
            @else
                <article class="store-kpi store-kpi-stock">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <rect x="3" y="5" width="18" height="14" rx="2" />
                            <path d="M3 10h18M7 15h4" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">TOTAL HARGA STOK</span>
                    <span class="store-kpi-value store-kpi-value-money">
                        Rp {{ number_format((float) $totalHargaStok, 0, ',', '.') }}
                    </span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-neutral">{{ number_format($totalItemStok) }} ITEM AKTIF</span>
                    </span>
                </article>
            @endif

            @if ($canReadPenerimaan)
                <a href="{{ route('store.penerimaan.index') }}" class="store-kpi store-kpi-incoming store-kpi-interactive"
                    aria-label="Penerimaan hari ini {{ number_format($totalPenerimaanHariIni) }} transaksi, buka penerimaan">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M8 2h8l5 5v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h3Z" />
                            <path d="M13 2v6h6M8 13h8M8 17h5" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">PENERIMAAN HARI INI</span>
                    <span class="store-kpi-value">{{ number_format($totalPenerimaanHariIni) }}<small>
                            Transaksi</small></span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-amber">BARANG MASUK</span>
                        <span class="store-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                    </span>
                </a>
            @else
                <article class="store-kpi store-kpi-incoming">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M8 2h8l5 5v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h3Z" />
                            <path d="M13 2v6h6M8 13h8M8 17h5" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">PENERIMAAN HARI INI</span>
                    <span class="store-kpi-value">{{ number_format($totalPenerimaanHariIni) }}<small>
                            Transaksi</small></span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-amber">BARANG MASUK</span>
                    </span>
                </article>
            @endif

            @if ($canReadPengeluaran)
                <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
                    class="store-kpi store-kpi-outgoing store-kpi-interactive"
                    aria-label="Pengeluaran hari ini {{ number_format($totalPengeluaranHariIni) }} transaksi, buka histori pengeluaran">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                            <circle cx="7.5" cy="19" r="2" />
                            <circle cx="17.5" cy="19" r="2" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">PENGELUARAN HARI INI</span>
                    <span class="store-kpi-value">{{ number_format($totalPengeluaranHariIni) }}<small>
                            Transaksi</small></span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-teal">BARANG KELUAR</span>
                        <span class="store-kpi-chevron" aria-hidden="true">&rsaquo;</span>
                    </span>
                </a>
            @else
                <article class="store-kpi store-kpi-outgoing">
                    <span class="store-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24">
                            <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                            <circle cx="7.5" cy="19" r="2" />
                            <circle cx="17.5" cy="19" r="2" />
                        </svg>
                    </span>
                    <span class="store-kpi-heading">PENGELUARAN HARI INI</span>
                    <span class="store-kpi-value">{{ number_format($totalPengeluaranHariIni) }}<small>
                            Transaksi</small></span>
                    <span class="store-kpi-foot">
                        <span class="store-kpi-tag tag-teal">BARANG KELUAR</span>
                    </span>
                </article>
            @endif
        </section>

        @if ($hasQuickActions)
            <nav class="store-quick-actions" aria-label="Aksi cepat gudang Store">
                @if ($canCreatePenerimaan)
                    <a href="{{ route('store.penerimaan.index') }}" class="store-quick-btn store-quick-btn-primary">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M12 5v14M5 12h14" />
                        </svg>
                        <span>Terima</span>
                    </a>
                @endif
                @if ($canCreatePengeluaran)
                    <a href="{{ route('store.pengeluaran.index') }}" class="store-quick-btn">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M5 12h14m-6-6 6 6-6 6" />
                        </svg>
                        <span>Keluar</span>
                    </a>
                @endif
                @if ($canReadStok)
                    <a href="{{ route('store.stok.index') }}" class="store-quick-btn">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <path
                                d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                            <path d="m3.3 7 8.7 5 8.7-5M12 22V12" />
                        </svg>
                        <span>Cek Stok</span>
                    </a>
                @endif
            </nav>
        @endif

        <div class="store-tabs" role="tablist" aria-label="Pilih rincian operasional">
            <button type="button" role="tab" id="store-tab-kritis" aria-controls="store-panel-kritis"
                :aria-selected="(activeTab === 'kritis').toString()" :class="{ 'is-active': activeTab === 'kritis' }"
                class="store-tab" @click="switchTab('kritis')">
                <span>Stok Kritis</span>
                <span class="store-tab-badge {{ $jumlahStokKritis > 0 ? 'badge-critical' : '' }}">
                    {{ number_format($jumlahStokKritis) }}
                </span>
            </button>
            <button type="button" role="tab" id="store-tab-pengeluaran" aria-controls="store-panel-pengeluaran"
                :aria-selected="(activeTab === 'pengeluaran').toString()"
                :class="{ 'is-active': activeTab === 'pengeluaran' }" class="store-tab"
                @click="switchTab('pengeluaran')">
                <span>Pengeluaran</span>
                <span class="store-tab-badge">{{ number_format($pengeluaranTerbaru->count()) }}</span>
            </button>
        </div>

        <section class="store-dashboard-panels" aria-label="Rincian operasional">
            <article id="store-panel-pengeluaran" role="tabpanel" aria-labelledby="store-tab-pengeluaran"
                :class="{ 'is-tab-active': activeTab === 'pengeluaran' }" class="store-panel store-panel-pengeluaran">
                <header class="store-panel-header">
                    <div>
                        <h2>Pengeluaran Store Terbaru</h2>
                        <p>Pengeluaran barang terbaru yang tercatat untuk unit Store ini.</p>
                    </div>
                    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}" class="store-panel-action">
                        Lihat Semua <span aria-hidden="true">→</span>
                    </a>
                </header>

                @if ($pengeluaranTerbaru->isEmpty())
                    <div class="store-empty-state">
                        <span class="store-empty-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                                <circle cx="7.5" cy="19" r="2" />
                                <circle cx="17.5" cy="19" r="2" />
                            </svg>
                        </span>
                        <strong>Belum ada pengeluaran Store</strong>
                        <span>Pengeluaran barang ke karyawan atau unit lain akan muncul di sini.</span>
                    </div>
                @else
                    <ul class="store-mobile-list" aria-label="Daftar pengeluaran terbaru">
                        @foreach ($pengeluaranTerbaru as $pengeluaran)
                            @php
                                $totalHarga = (float) ($pengeluaran->details_sum_nilai_pengeluaran ?? 0);
                                $totalHargaFormatted =
                                    $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—';
                                $tanggalFormatted = $pengeluaran->tanggal_pengeluaran?->format('d/m/Y') ?? '—';
                                $catatanFull = trim((string) ($pengeluaran->catatan ?? ''));
                                $penerimaLabel =
                                    (string) ($pengeluaran->getAttribute('penerima_label') ??
                                        $pengeluaran->penerimaLabel());
                                $petugasLabel =
                                    (string) ($pengeluaran->getAttribute('petugas_label') ??
                                        $pengeluaran->petugasLabel());
                                $pengeluaranPayload = [
                                    'nomor' => (string) $pengeluaran->nomor_pengeluaran,
                                    'tanggal' => $tanggalFormatted,
                                    'penerima' => $penerimaLabel,
                                    'petugas' => $petugasLabel,
                                    'jumlah_item' => number_format((int) $pengeluaran->details_count) . ' jenis barang',
                                    'total_harga' => $totalHargaFormatted,
                                    'catatan' => $catatanFull !== '' ? $catatanFull : 'Tidak ada catatan tambahan.',
                                ];
                            @endphp
                            <li>
                                <button type="button" class="store-list-card"
                                    @click="openPengeluaranDetail(@js($pengeluaranPayload))"
                                    aria-label="Lihat detail pengeluaran {{ $pengeluaran->nomor_pengeluaran }}">
                                    <div class="store-list-card-main">
                                        <div class="store-list-card-top">
                                            <strong
                                                class="store-document-number">{{ $pengeluaran->nomor_pengeluaran }}</strong>
                                            <span class="store-list-card-value tabular">{{ $totalHargaFormatted }}</span>
                                        </div>
                                        <div class="store-list-card-meta">
                                            <span>{{ $tanggalFormatted }}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{{ number_format((int) $pengeluaran->details_count) }} jenis
                                                barang</span>
                                        </div>
                                        <div class="store-list-card-meta">
                                            <span>Penerima: {{ $penerimaLabel }}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>Petugas: {{ $petugasLabel }}</span>
                                        </div>
                                        @if ($catatanFull !== '')
                                            <p class="store-list-card-note">
                                                {{ \Illuminate\Support\Str::limit($catatanFull, 72) }}
                                            </p>
                                        @endif
                                    </div>
                                    <span class="store-list-card-chevron" aria-hidden="true">&rsaquo;</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    <div class="store-table-wrap store-desktop-table">
                        <table class="store-table">
                            <thead>
                                <tr>
                                    <th>Nomor Pengeluaran</th>
                                    <th>Tanggal</th>
                                    <th>Jumlah Item</th>
                                    <th>Total harga</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pengeluaranTerbaru as $pengeluaran)
                                    @php
                                        $totalHarga = (float) ($pengeluaran->details_sum_nilai_pengeluaran ?? 0);
                                    @endphp
                                    <tr>
                                        <td>
                                            <strong
                                                class="store-document-number">{{ $pengeluaran->nomor_pengeluaran }}</strong>
                                            <small>Penerima:
                                                {{ $pengeluaran->getAttribute('penerima_label') ?? $pengeluaran->penerimaLabel() }}
                                                · Petugas:
                                                {{ $pengeluaran->getAttribute('petugas_label') ?? $pengeluaran->petugasLabel() }}
                                                @if (trim((string) ($pengeluaran->catatan ?? '')) !== '')
                                                    ·
                                                    {{ \Illuminate\Support\Str::limit((string) $pengeluaran->catatan, 40) }}
                                                @endif
                                            </small>
                                        </td>
                                        <td>{{ $pengeluaran->tanggal_pengeluaran?->format('d/m/Y') ?? '—' }}</td>
                                        <td>{{ number_format((int) $pengeluaran->details_count) }} jenis barang</td>
                                        <td class="tabular">
                                            <strong>{{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}</strong>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </article>

            <article id="store-panel-kritis" role="tabpanel" aria-labelledby="store-tab-kritis"
                :class="{ 'is-tab-active': activeTab === 'kritis' }" class="store-panel store-panel-kritis">
                <header class="store-panel-header">
                    <div>
                        <h2>Stok Mendekati Minimum</h2>
                        <p>Barang dengan saldo saat ini pada atau di bawah ambang minimum unit Store.</p>
                    </div>
                    <a href="{{ route('store.stok.index') }}" class="store-panel-action">
                        Lihat Stok <span aria-hidden="true">→</span>
                    </a>
                </header>

                @if ($stokKritis->isEmpty())
                    <div class="store-empty-state">
                        <span class="store-empty-icon store-empty-success" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="m5 12 4 4L19 6" />
                            </svg>
                        </span>
                        <strong>Stok dalam kondisi aman</strong>
                        <span>Tidak ada barang yang berada di bawah ambang minimum.</span>
                    </div>
                @else
                    <ul class="store-mobile-list" aria-label="Daftar barang stok kritis">
                        @foreach ($stokKritis as $barang)
                            @php
                                $hargaPerUnit = (float) ($barang->harga_per_unit ?? 0);
                                $totalHarga = (float) ($barang->total_harga ?? 0);
                                $satuanNama = (string) ($barang->satuan?->nama ?? '');
                                $hargaUnitFormatted =
                                    $hargaPerUnit > 0 ? 'Rp ' . number_format($hargaPerUnit, 0, ',', '.') : '—';
                                $totalHargaFormatted =
                                    $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—';
                                $stokPayload = [
                                    'nama' => (string) $barang->nama,
                                    'kode' => (string) $barang->kode,
                                    'kategori' => (string) ($barang->kategori?->nama ?? 'Umum'),
                                    'stok_aktual' => (int) $barang->stok_aktual,
                                    'minimum_stok' => (int) $barang->minimum_stok,
                                    'satuan' => $satuanNama,
                                    'harga_per_unit' => $hargaUnitFormatted,
                                    'total_harga' => $totalHargaFormatted,
                                ];
                            @endphp
                            <li>
                                <button type="button" class="store-list-card"
                                    @click="openStokDetail(@js($stokPayload))"
                                    aria-label="Lihat detail stok {{ $barang->nama }}">
                                    <div class="store-list-card-main">
                                        <div class="store-list-card-top">
                                            <strong class="store-document-number">{{ $barang->nama }}</strong>
                                            <span class="store-stock-pill">
                                                {{ number_format($barang->stok_aktual) }} /
                                                {{ number_format($barang->minimum_stok) }}
                                                {{ $satuanNama }}
                                            </span>
                                        </div>
                                        <div class="store-list-card-meta">
                                            <span>{{ $barang->kode }}</span>
                                            <span aria-hidden="true">·</span>
                                            <span>{{ $barang->kategori?->nama ?? 'Umum' }}</span>
                                        </div>
                                        <div class="store-list-card-foot">
                                            <span>Nilai: <strong
                                                    class="tabular">{{ $totalHargaFormatted }}</strong></span>
                                            <span class="store-list-card-hint">Ketuk detail</span>
                                        </div>
                                    </div>
                                    <span class="store-list-card-chevron" aria-hidden="true">&rsaquo;</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    <div class="store-table-wrap store-desktop-table">
                        <table class="store-table">
                            <thead>
                                <tr>
                                    <th>Barang</th>
                                    <th>Stok Saat Ini</th>
                                    <th>Minimum</th>
                                    <th>Harga per unit</th>
                                    <th>Total harga</th>
                                    @can('store_penerimaan.create')
                                        <th>Aksi</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($stokKritis as $barang)
                                    @php
                                        $hargaPerUnit = (float) ($barang->harga_per_unit ?? 0);
                                        $totalHarga = (float) ($barang->total_harga ?? 0);
                                    @endphp
                                    <tr>
                                        <td>
                                            <strong class="store-document-number">{{ $barang->nama }}</strong>
                                            <small>{{ $barang->kode }} ·
                                                {{ $barang->kategori?->nama ?? 'Umum' }}</small>
                                        </td>
                                        <td><span
                                                class="store-stock-value">{{ number_format($barang->stok_aktual) }}</span>
                                            {{ $barang->satuan?->nama }}</td>
                                        <td>{{ number_format($barang->minimum_stok) }} {{ $barang->satuan?->nama }}</td>
                                        <td class="tabular">
                                            {{ $hargaPerUnit > 0 ? 'Rp ' . number_format($hargaPerUnit, 0, ',', '.') : '—' }}
                                        </td>
                                        <td class="tabular">
                                            <strong>{{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}</strong>
                                        </td>
                                        @can('store_penerimaan.create')
                                            <td>
                                                <a href="{{ route('store.penerimaan.index') }}" class="store-row-action">
                                                    Tambah stok <span aria-hidden="true">→</span>
                                                </a>
                                            </td>
                                        @endcan
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
                @if ($jumlahStokKritis > $stokKritis->count())
                    <footer class="store-panel-footer">
                        Menampilkan {{ $stokKritis->count() }} dari {{ number_format($jumlahStokKritis) }} barang
                        kritis.
                    </footer>
                @endif
            </article>
        </section>

        <x-ui.bottom-sheet name="store-stok-detail" title="Detail Stok Kritis">
            <div class="store-sheet-detail" x-show="selectedStok">
                <div class="store-sheet-detail-head">
                    <div>
                        <p class="store-sheet-item-title" x-text="selectedStok?.nama"></p>
                        <p class="store-sheet-item-meta">
                            <span x-text="selectedStok?.kode"></span>
                            <span aria-hidden="true"> · </span>
                            <span x-text="selectedStok?.kategori"></span>
                        </p>
                    </div>
                    <span class="store-kpi-tag tag-critical">KRITIS</span>
                </div>

                <div class="store-stock-meter-box">
                    <div class="store-stock-meter-labels">
                        <span>Stok saat ini</span>
                        <strong class="store-stock-value tabular">
                            <span x-text="selectedStok?.stok_aktual"></span> /
                            <span x-text="selectedStok?.minimum_stok"></span>
                            <span x-text="selectedStok?.satuan"></span>
                        </strong>
                    </div>
                    <div class="store-stock-meter" role="presentation">
                        <div class="store-stock-meter-fill" :style="'width: ' + stockPercent(selectedStok) + '%'"></div>
                    </div>
                </div>

                <dl class="store-sheet-dl">
                    <div>
                        <dt>Harga per unit</dt>
                        <dd class="tabular" x-text="selectedStok?.harga_per_unit"></dd>
                    </div>
                    <div>
                        <dt>Total harga</dt>
                        <dd class="tabular"><strong x-text="selectedStok?.total_harga"></strong></dd>
                    </div>
                </dl>

                <div class="store-sheet-actions">
                    @can('store_penerimaan.create')
                        <a href="{{ route('store.penerimaan.index') }}" class="store-sheet-btn store-sheet-btn-primary">
                            Tambah Stok
                        </a>
                    @endcan
                    <a href="{{ route('store.stok.index') }}" class="store-sheet-btn store-sheet-btn-secondary">
                        Lihat Semua Stok
                    </a>
                </div>
            </div>
        </x-ui.bottom-sheet>

        <x-ui.bottom-sheet name="store-pengeluaran-detail" title="Detail Pengeluaran">
            <div class="store-sheet-detail" x-show="selectedPengeluaran">
                <div class="store-sheet-detail-head">
                    <div>
                        <p class="store-sheet-item-title" x-text="selectedPengeluaran?.nomor"></p>
                        <p class="store-sheet-item-meta" x-text="selectedPengeluaran?.tanggal"></p>
                    </div>
                    <span class="store-kpi-tag tag-teal">POSTED</span>
                </div>

                <dl class="store-sheet-dl">
                    <div>
                        <dt>Jumlah item</dt>
                        <dd x-text="selectedPengeluaran?.jumlah_item"></dd>
                    </div>
                    <div>
                        <dt>Total harga</dt>
                        <dd class="tabular"><strong x-text="selectedPengeluaran?.total_harga"></strong></dd>
                    </div>
                    <div>
                        <dt>Penerima</dt>
                        <dd x-text="selectedPengeluaran?.penerima"></dd>
                    </div>
                    <div>
                        <dt>Petugas</dt>
                        <dd x-text="selectedPengeluaran?.petugas"></dd>
                    </div>
                    <div class="store-sheet-dl-full">
                        <dt>Catatan</dt>
                        <dd x-text="selectedPengeluaran?.catatan"></dd>
                    </div>
                </dl>

                <div class="store-sheet-actions">
                    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
                        class="store-sheet-btn store-sheet-btn-primary">
                        Buka Histori Pengeluaran
                    </a>
                </div>
            </div>
        </x-ui.bottom-sheet>
    </div>

    @push('styles')
        @vite('resources/css/pages/store/dashboard.css')
    @endpush
@endsection
