@extends('layouts.app')

@section('title', 'Dashboard Admin Gudang Umum — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Dashboard')

@section('content')
    <main class="gu-dashboard" data-admin-gu-dashboard>
        <script type="application/json" data-admin-gu-chart-data>@json($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

        <header class="gu-page-heading">
            <div class="gu-page-heading-copy">
                <h1>Dashboard Admin Gudang Umum</h1>
                <p>Ringkasan penerimaan, pengeluaran, stok, dan catatan operasional gudang.</p>
            </div>
        </header>

        <section class="gu-kpi-grid" aria-label="Ringkasan angka gudang">
            <article class="gu-kpi-card gu-kpi-card--process">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M6 3h8l4 4v14H6z" />
                        <path d="M14 3v5h5M9 13h6m-6 4h6" />
                    </svg>
                </span>
                <div class="gu-kpi-copy">
                    <span class="gu-kpi-label">Pengeluaran perlu diproses</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['pending_issue_count']) }}</strong>
                    <span class="gu-kpi-foot">Draft / rekonsiliasi</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-card--store">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                        <circle cx="7.5" cy="18.5" r="1.5" />
                        <circle cx="17.5" cy="18.5" r="1.5" />
                    </svg>
                </span>
                <div class="gu-kpi-copy">
                    <span class="gu-kpi-label">Kiriman Store</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['pending_receipt_count']) }}</strong>
                    <span class="gu-kpi-foot">Belum diterima penuh</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-card--critical">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="m12 3 9 16H3L12 3Z" />
                        <path d="M12 9v4m0 3h.01" />
                    </svg>
                </span>
                <div class="gu-kpi-copy">
                    <span class="gu-kpi-label">Stok perlu dicek</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['stock_attention_count']) }}</strong>
                    <span class="gu-kpi-foot">
                        {{ number_format($stats['out_of_stock_count']) }} habis ·
                        {{ number_format($stats['low_stock_count']) }} menipis
                    </span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-card--inventory">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9" />
                        <path
                            d="M15.5 8.5c-.7-.7-1.6-1-3-1-1.7 0-2.8.8-2.8 2s1 1.8 2.8 2.2 2.8 1 2.8 2.3-1.1 2.2-3 2.2c-1.3 0-2.5-.4-3.3-1.2M12.5 5.5v13" />
                    </svg>
                </span>
                <div class="gu-kpi-copy">
                    <span class="gu-kpi-label">Nilai persediaan</span>
                    <strong class="gu-kpi-value gu-kpi-value-money">
                        @if ($stats['active_sku_count'] === 0)
                            Belum ada data
                        @elseif ($stats['estimated_inventory_value'] === null)
                            Belum tersedia
                        @else
                            Rp {{ number_format($stats['estimated_inventory_value'], 0, ',', '.') }}
                        @endif
                    </strong>
                    <span class="gu-kpi-foot">
                        @if ($stats['active_sku_count'] === 0)
                            Belum ada stok aktif
                        @elseif ($stats['unpriced_sku_count'] > 0)
                            HPP belum lengkap · {{ number_format($stats['unpriced_sku_count']) }} barang
                        @else
                            Nilai persediaan unit
                        @endif
                    </span>
                </div>
            </article>
        </section>

        <section class="gu-analytics-grid" aria-label="Analitik gudang">
            <article class="gu-card gu-movement-card">
                <header class="gu-card-heading gu-movement-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Pergerakan dokumen</h2>
                        <p>Jumlah dokumen posted per tanggal.</p>
                    </div>

                    <form class="gu-chart-controls" method="GET" action="{{ route('unit-bisnis.admin-gu.dashboard') }}"
                        aria-label="Pilih periode grafik" data-admin-gu-chart-form>
                        <input type="hidden" name="period" value="{{ $chartRange['period'] }}" data-chart-period>
                        <a class="gu-chart-period-button {{ $chartRange['period'] === 'week' ? 'is-active' : '' }}"
                            href="{{ route('unit-bisnis.admin-gu.dashboard', ['period' => 'week']) }}" data-chart-week
                            @if ($chartRange['period'] === 'week') aria-current="page" @endif>
                            7 hari
                        </a>
                        <div class="gu-date-range">
                            <label class="gu-date-field">
                                <span>Tanggal mulai</span>
                                <input type="date" name="start_date" aria-label="Tanggal mulai"
                                    value="{{ $chartRange['start_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-start-date>
                            </label>
                            <span class="gu-date-separator" aria-hidden="true">—</span>
                            <label class="gu-date-field">
                                <span>Tanggal akhir</span>
                                <input type="date" name="end_date" aria-label="Tanggal akhir"
                                    value="{{ $chartRange['end_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-end-date>
                            </label>
                        </div>
                        <button class="gu-button gu-button-primary gu-chart-apply" type="submit"
                            data-chart-apply>Terapkan</button>
                    </form>
                </header>

                <div class="gu-chart-filter-error" role="alert" data-chart-filter-error
                    @if ($chartRange['errors'] === []) hidden @endif>
                    @if ($chartRange['errors'] !== [])
                        Rentang tanggal tidak valid. Grafik ditampilkan untuk 7 hari terakhir.
                        {{ implode(' ', $chartRange['errors']) }}
                    @endif
                </div>
                <p class="gu-chart-filter-status" role="status" aria-live="polite" data-chart-filter-status hidden></p>

                <div class="gu-chart-frame gu-chart-frame--movement" data-movement-chart-panel
                    @if (!$chartData['movements']['has_data']) hidden @endif>
                    <canvas data-admin-gu-movement-chart role="img"
                        aria-label="Jumlah dokumen penerimaan dan pengeluaran berstatus posted per hari"></canvas>
                </div>
                <div class="gu-chart-legend" data-movement-chart-footer
                    @if (!$chartData['movements']['has_data']) hidden @endif>
                    <button class="gu-chart-legend-toggle is-active" type="button" aria-pressed="true"
                        aria-label="Sembunyikan data barang masuk" data-chart-dataset-toggle="0">
                        <span class="gu-legend-label">
                            <i class="gu-legend-dot gu-legend-incoming" aria-hidden="true"></i>
                            Masuk
                        </span>
                        <strong
                            data-chart-incoming-total>{{ number_format($chartData['movements']['incoming_total']) }}</strong>
                    </button>
                    <button class="gu-chart-legend-toggle is-active" type="button" aria-pressed="true"
                        aria-label="Sembunyikan data barang keluar" data-chart-dataset-toggle="1">
                        <span class="gu-legend-label">
                            <i class="gu-legend-dot gu-legend-outgoing" aria-hidden="true"></i>
                            Keluar
                        </span>
                        <strong
                            data-chart-outgoing-total>{{ number_format($chartData['movements']['outgoing_total']) }}</strong>
                    </button>
                </div>
                <p class="gu-chart-note">Jumlah dokumen berstatus posted, dikelompokkan menurut tanggal dokumen.</p>

                <div class="gu-empty-state gu-empty-state--chart" data-movement-chart-empty
                    @if ($chartData['movements']['has_data']) hidden @endif>
                    <span class="gu-empty-state-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                        </svg>
                    </span>
                    <strong>Belum ada pergerakan barang</strong>
                    <span>Dokumen posted pada rentang tanggal ini akan muncul di sini.</span>
                </div>
            </article>

            <article class="gu-card gu-division-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Pengeluaran per divisi</h2>
                        <p>5 divisi dengan dokumen pengeluaran terbanyak sepanjang riwayat unit.</p>
                    </div>
                </header>
                @if ($chartData['divisions']['has_data'])
                    <div class="gu-chart-frame gu-division-chart-frame">
                        <canvas data-admin-gu-division-chart role="img"
                            aria-label="Lima divisi dengan jumlah dokumen pengeluaran terbanyak"></canvas>
                    </div>
                @else
                    <div class="gu-empty-state gu-empty-state--chart">
                        <span class="gu-empty-state-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M5 20V10m7 10V4m7 16v-7" />
                            </svg>
                        </span>
                        <strong>Belum ada dokumen pengeluaran</strong>
                        <span>Ringkasan divisi akan muncul setelah pengeluaran dicatat.</span>
                    </div>
                @endif
            </article>
        </section>

        <section class="gu-work-grid" aria-label="Tindak lanjut operasional">
            <article class="gu-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Antrean penerimaan</h2>
                        <p>Kiriman Store dan draft penerimaan yang perlu ditindaklanjuti.</p>
                    </div>
                    <span
                        class="gu-count-pill">{{ number_format($stats['pending_receipt_count'] + $stats['draft_receipt_count']) }}
                        dokumen</span>
                </header>

                @if ($stats['pending_receipt_count'] + $stats['draft_receipt_count'] > 0)
                    <section class="gu-subsection" aria-labelledby="gu-store-receipts-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-store-receipts-title">Kiriman Store belum diterima penuh</h3>
                            <span class="gu-count-pill">{{ number_format($stats['pending_receipt_count']) }}</span>
                        </div>
                        @forelse ($pendingStoreReceiptQueue as $receipt)
                            <div class="gu-queue-item">
                                <div class="gu-queue-item-main">
                                    <strong>{{ $receipt['document'] }}</strong>
                                    <span>{{ $receipt['source'] }} · {{ $receipt['items_count'] }} jenis barang ·
                                        {{ $receipt['date'] }}</span>
                                </div>
                                <span class="gu-task-badge">Periksa penerimaan</span>
                            </div>
                        @empty
                            <p class="gu-empty-inline">Tidak ada kiriman Store yang menunggu penerimaan.</p>
                        @endforelse
                        @if ($stats['pending_receipt_count'] > count($pendingStoreReceiptQueue))
                            <p class="gu-table-note">Menampilkan 6 kiriman terbaru.</p>
                        @endif
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link"
                                href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan']) }}">
                                <span>Buka penerimaan di Lembar Kerja</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    </section>

                    <section class="gu-subsection" aria-labelledby="gu-draft-receipts-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-draft-receipts-title">Draft penerimaan</h3>
                            <span class="gu-count-pill">{{ number_format($stats['draft_receipt_count']) }}</span>
                        </div>
                        @forelse ($draftReceiptQueue as $receipt)
                            <div class="gu-queue-item">
                                <div class="gu-queue-item-main">
                                    <strong>{{ $receipt['document'] }}</strong>
                                    <span>{{ $receipt['source'] }} · {{ $receipt['date'] }}</span>
                                </div>
                                <span class="gu-task-badge {{ $receipt['task'] === 'Siap diposting' ? 'is-ready' : '' }}">
                                    {{ $receipt['task'] }}
                                </span>
                            </div>
                        @empty
                            <p class="gu-empty-inline">Tidak ada draft penerimaan yang perlu diselesaikan.</p>
                        @endforelse
                        @if ($stats['draft_receipt_count'] > count($draftReceiptQueue))
                            <p class="gu-table-note">Menampilkan 8 draft terbaru.</p>
                        @endif
                    </section>
                @else
                    <div class="gu-cleared-state">
                        <span class="gu-cleared-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m5 12 4.5 4.5L19 7" />
                            </svg>
                        </span>
                        <div class="gu-cleared-copy">
                            <strong>Antrean penerimaan bersih</strong>
                            <span>Tidak ada kiriman Store atau draft penerimaan yang menunggu diproses.</span>
                        </div>
                    </div>

                    <section class="gu-subsection" aria-labelledby="gu-recent-receipts-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-recent-receipts-title">Penerimaan terakhir diposting</h3>
                            <span class="gu-count-pill">{{ number_format(count($recentReceiptQueue)) }}</span>
                        </div>
                        @forelse ($recentReceiptQueue as $receipt)
                            <div class="gu-queue-item">
                                <div class="gu-queue-item-main">
                                    <strong>{{ $receipt['document'] }}</strong>
                                    <span>{{ $receipt['source'] }} · {{ $receipt['items_count'] }} jenis barang ·
                                        {{ $receipt['date'] }}</span>
                                </div>
                                <span class="gu-task-badge is-ready">Diposting</span>
                            </div>
                        @empty
                            <p class="gu-empty-inline">Belum ada penerimaan berstatus posted pada unit ini.</p>
                        @endforelse
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link"
                                href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan']) }}">
                                <span>Buka penerimaan di Lembar Kerja</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    </section>
                @endif
            </article>

            <article class="gu-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Pengeluaran &amp; laporan fisik</h2>
                        <p>Pengeluaran draft, rekonsiliasi, dan laporan fisik Recording.</p>
                    </div>
                </header>

                @if ($stats['pending_issue_count'] + $stats['open_physical_report_count'] > 0)
                    <section class="gu-subsection" aria-labelledby="gu-pending-issues-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-pending-issues-title">Pengeluaran draft atau perlu rekonsiliasi</h3>
                            <span class="gu-count-pill">{{ number_format($stats['pending_issue_count']) }}</span>
                        </div>
                        @forelse ($pendingIssueQueue as $issue)
                            <div class="gu-queue-item">
                                <div class="gu-queue-item-main">
                                    <strong>{{ $issue['document'] }}</strong>
                                    <span>{{ $issue['source'] }} · {{ $issue['items_count'] }} jenis barang ·
                                        {{ $issue['date'] }}</span>
                                </div>
                                <span class="gu-task-badge">{{ $issue['task'] }}</span>
                            </div>
                        @empty
                            <p class="gu-empty-inline">Tidak ada pengeluaran yang menunggu pemeriksaan.</p>
                        @endforelse
                        @if ($stats['pending_issue_count'] > count($pendingIssueQueue))
                            <p class="gu-table-note">Menampilkan 6 pengeluaran terbaru.</p>
                        @endif
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link"
                                href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'pengeluaran']) }}">
                                <span>Buka pengeluaran di Lembar Kerja</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    </section>

                    <section class="gu-subsection" aria-labelledby="gu-physical-reports-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-physical-reports-title">Laporan fisik Recording belum ditutup</h3>
                            <span class="gu-count-pill">{{ number_format($stats['open_physical_report_count']) }}</span>
                        </div>
                        @if ($stats['open_physical_report_count'] > 0)
                            <p class="gu-empty-inline">
                                Tinjau laporan Recording dan cocokkan dengan transaksi resmi WMS sebelum menutupnya.
                            </p>
                        @else
                            <p class="gu-empty-inline">Tidak ada laporan fisik yang menunggu tindak lanjut.</p>
                        @endif
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link"
                                href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'bukti_fisik']) }}">
                                <span>Buka bukti fisik Recording</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    </section>
                @else
                    <div class="gu-cleared-state">
                        <span class="gu-cleared-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="m5 12 4.5 4.5L19 7" />
                            </svg>
                        </span>
                        <div class="gu-cleared-copy">
                            <strong>Tidak ada tunggakan tindak lanjut</strong>
                            <span>Semua pengeluaran draft dan laporan fisik Recording sudah ditangani.</span>
                        </div>
                    </div>

                    <section class="gu-subsection" aria-labelledby="gu-recent-issues-title">
                        <div class="gu-subsection-head">
                            <h3 id="gu-recent-issues-title">Pengeluaran terakhir diposting</h3>
                            <span class="gu-count-pill">{{ number_format(count($recentIssueQueue)) }}</span>
                        </div>
                        @forelse ($recentIssueQueue as $issue)
                            <div class="gu-queue-item">
                                <div class="gu-queue-item-main">
                                    <strong>{{ $issue['document'] }}</strong>
                                    <span>{{ $issue['source'] }} · {{ $issue['items_count'] }} jenis barang ·
                                        {{ $issue['date'] }}</span>
                                </div>
                                <span class="gu-task-badge is-ready">Diposting</span>
                            </div>
                        @empty
                            <p class="gu-empty-inline">Belum ada pengeluaran berstatus posted pada unit ini.</p>
                        @endforelse
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link"
                                href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'pengeluaran']) }}">
                                <span>Buka pengeluaran di Lembar Kerja</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    </section>

                    @if ($recentPhysicalReportQueue !== [])
                        <section class="gu-subsection" aria-labelledby="gu-recent-physical-reports-title">
                            <div class="gu-subsection-head">
                                <h3 id="gu-recent-physical-reports-title">Laporan fisik Recording terakhir</h3>
                                <span class="gu-count-pill">{{ number_format(count($recentPhysicalReportQueue)) }}</span>
                            </div>
                            @foreach ($recentPhysicalReportQueue as $report)
                                <div class="gu-queue-item">
                                    <div class="gu-queue-item-main">
                                        <strong>{{ $report['document'] }}</strong>
                                        <span>{{ $report['source'] }} · {{ $report['date'] }}</span>
                                    </div>
                                    <span
                                        class="gu-task-badge gu-task-badge--wide {{ in_array($report['status'], ['ditolak', 'selesai_dicatat'], true) ? 'is-ready' : '' }}">
                                        {{ $report['status_label'] }}
                                    </span>
                                </div>
                            @endforeach
                            @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                                <a class="gu-text-link"
                                    href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'bukti_fisik']) }}">
                                    <span>Buka bukti fisik Recording</span>
                                    <span class="gu-link-arrow" aria-hidden="true">→</span>
                                </a>
                            @endcanany
                        </section>
                    @endif
                @endif
            </article>

            <article class="gu-card gu-stock-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Stok yang perlu dicek</h2>
                        <p>Memantau {{ number_format($stats['active_sku_count']) }} barang aktif; batas minimum
                            mengikuti pencatatan unit ini.</p>
                    </div>
                    <span class="gu-count-pill">{{ number_format($stats['stock_attention_count']) }} barang</span>
                </header>

                <div class="gu-stock-table">
                    @if ($lowStockItems !== [])
                        <div class="gu-stock-table-head" aria-hidden="true">
                            <span>Barang</span>
                            <span>Stok tersisa</span>
                            <span>Batas minimum</span>
                            <span>Status</span>
                        </div>
                        <div class="gu-stock-scroll" role="region" aria-label="Daftar barang yang perlu dicek"
                            tabindex="0">
                            @foreach ($lowStockItems as $item)
                                @php
                                    $stockProgress =
                                        $item['minimum_stok'] > 0
                                            ? min(
                                                100,
                                                (int) round(($item['stok_aktual'] / $item['minimum_stok']) * 100),
                                            )
                                            : 0;
                                    $stockDisplay = rtrim(
                                        rtrim(number_format($item['stok_aktual'], 3, ',', '.'), '0'),
                                        ',',
                                    );
                                    $minimumDisplay = rtrim(
                                        rtrim(number_format($item['minimum_stok'], 3, ',', '.'), '0'),
                                        ',',
                                    );
                                @endphp
                                <div class="gu-stock-row">
                                    <div class="gu-stock-identity">
                                        <strong>{{ $item['nama'] }}</strong>
                                        <span>{{ $item['kode'] }}</span>
                                    </div>
                                    <div class="gu-stock-cell gu-stock-cell--stock">
                                        <strong>{{ $stockDisplay }}</strong>
                                        <span>{{ $item['satuan'] ?? 'unit' }} tersisa</span>
                                    </div>
                                    <div class="gu-stock-cell gu-stock-cell--min">
                                        @if ($item['minimum_stok'] > 0)
                                            <span>Batas {{ $minimumDisplay }} {{ $item['satuan'] ?? 'unit' }}</span>
                                        @else
                                            <span>Batas minimum belum diatur</span>
                                        @endif
                                    </div>
                                    <span
                                        class="gu-stock-state {{ $item['stok_aktual'] <= 0 ? 'is-critical' : 'is-warning' }}">
                                        {{ $item['stok_aktual'] <= 0 ? 'Habis' : 'Menipis' }}
                                    </span>
                                    <div class="gu-progress-track" role="progressbar"
                                        aria-label="Perbandingan stok {{ $item['nama'] }} dengan batas minimum"
                                        aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $stockProgress }}">
                                        <span
                                            class="gu-progress-fill {{ $item['stok_aktual'] <= 0 ? 'is-critical' : '' }}"
                                            style="width: {{ $stockProgress }}%"></span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="gu-empty-inline gu-stock-empty">
                            @if ($stats['active_sku_count'] === 0)
                                Belum ada daftar barang aktif pada unit ini.
                            @elseif ($stats['minimum_configured_sku_count'] === 0)
                                Batas minimum belum diatur dan tidak ada barang yang stoknya habis.
                            @else
                                Tidak ada barang yang stoknya habis atau mencapai batas minimum.
                            @endif
                        </p>
                    @endif
                </div>
                @if ($stats['stock_attention_count'] > count($lowStockItems))
                    <p class="gu-table-note">
                        Menampilkan {{ number_format(count($lowStockItems)) }} dari
                        {{ number_format($stats['stock_attention_count']) }} barang dengan stok paling mendesak.
                    </p>
                @elseif (count($lowStockItems) > 6)
                    <p class="gu-table-note">Gulir daftar untuk melihat semua
                        {{ number_format(count($lowStockItems)) }} barang.</p>
                @endif

                @canany(['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}">
                        <span>Buka stok opname</span>
                        <span class="gu-link-arrow" aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>
        </section>

        <section class="gu-bottom-grid" aria-label="Status pencatatan harian">
            <article class="gu-card gu-kwh-card is-{{ $kwhStatus['state'] }}">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Status pencatatan KWH</h2>
                        <p>Pembacaan meter listrik harian unit ini.</p>
                    </div>
                    <span class="gu-period-badge">Hari ini</span>
                </header>

                <div class="gu-kwh-panel">
                    <span class="gu-kwh-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z" />
                        </svg>
                    </span>
                    <div class="gu-kwh-copy">
                        <strong>{{ $kwhStatus['label'] }}</strong>
                        <p>{{ $kwhStatus['description'] }}</p>
                    </div>
                </div>

                @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'kwh']) }}">
                        <span>Buka pencatatan KWH</span>
                        <span class="gu-link-arrow" aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>

            <article class="gu-card gu-activity-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Aktivitas hari ini</h2>
                        <p>Penerimaan dan pengeluaran yang diposting hari ini.</p>
                    </div>
                    <span class="gu-period-badge">{{ today()->format('d/m/Y') }}</span>
                </header>

                <div class="gu-activity-list">
                    @forelse ($todayActivity as $activity)
                        <div class="gu-activity-item">
                            <time>{{ $activity['occurred_at'] }}</time>
                            <span
                                class="gu-activity-type {{ $activity['type'] === 'Barang keluar' ? 'is-outgoing' : '' }}">
                                {{ $activity['type'] }}
                            </span>
                            <div class="gu-activity-main">
                                <strong>{{ $activity['reference'] }}</strong>
                                <span>{{ $activity['summary'] }}</span>
                            </div>
                        </div>
                    @empty
                        <p class="gu-empty-inline">Belum ada penerimaan atau pengeluaran yang diposting hari ini.</p>
                    @endforelse
                </div>
                <p class="gu-chart-note">Daftar ini tidak mencakup retur.</p>
            </article>
        </section>
    </main>

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/dashboard.css')
    @endpush
@endsection
