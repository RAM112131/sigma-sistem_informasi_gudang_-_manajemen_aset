@extends('layouts.app')

@section('title', 'Dashboard Admin Gudang Umum — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Dashboard')

@section('content')
    <main class="gu-dashboard" data-admin-gu-dashboard>
        <script type="application/json" data-admin-gu-chart-data>@json($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

        <header class="gu-page-heading">
            <div class="gu-page-heading-copy">
                <h1>Dashboard Gudang Umum</h1>
                <p>Ringkasan penerimaan, pengeluaran, stok, dan catatan operasional gudang.</p>
            </div>
        </header>

        <section class="gu-kpi-grid" aria-label="Ringkasan angka gudang">
            <article class="gu-kpi-card gu-kpi-card--primary">
                <div class="gu-kpi-top">
                    <span class="gu-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="m12 3 8 4.5v9L12 21l-8-4.5v-9L12 3Z" />
                            <path d="m4 7.5 8 4.5 8-4.5M12 12v9" />
                        </svg>
                    </span>
                    <span class="gu-kpi-label">Jumlah item barang</span>
                </div>
                <strong class="gu-kpi-value">{{ number_format($stats['active_sku_count']) }}</strong>
                <span class="gu-kpi-foot">Barang aktif</span>
            </article>

            <article class="gu-kpi-card gu-kpi-card--warning">
                <div class="gu-kpi-top">
                    <span class="gu-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                            <circle cx="7.5" cy="18.5" r="1.5" />
                            <circle cx="17.5" cy="18.5" r="1.5" />
                        </svg>
                    </span>
                    <span class="gu-kpi-label">Barang belum diterima</span>
                </div>
                <strong class="gu-kpi-value">{{ number_format($stats['pending_receipt_count']) }}</strong>
                <span class="gu-kpi-foot">Dokumen penerimaan</span>
            </article>

            <article class="gu-kpi-card gu-kpi-card--critical">
                <div class="gu-kpi-top">
                    <span class="gu-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="m12 3 9 16H3L12 3Z" />
                            <path d="M12 9v4m0 3h.01" />
                        </svg>
                    </span>
                    <span class="gu-kpi-label">Stok kritis</span>
                </div>
                <strong class="gu-kpi-value">{{ number_format($stats['stock_attention_count']) }}</strong>
                <span class="gu-kpi-foot">
                    {{ number_format($stats['out_of_stock_count']) }} habis ·
                    {{ number_format($stats['low_stock_count']) }} menipis
                </span>
            </article>

            <article class="gu-kpi-card gu-kpi-card--primary">
                <div class="gu-kpi-top">
                    <span class="gu-kpi-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <circle cx="12" cy="12" r="9" />
                            <path
                                d="M15.5 8.5c-.7-.7-1.6-1-3-1-1.7 0-2.8.8-2.8 2s1 1.8 2.8 2.2 2.8 1 2.8 2.3-1.1 2.2-3 2.2c-1.3 0-2.5-.4-3.3-1.2M12.5 5.5v13" />
                        </svg>
                    </span>
                    <span class="gu-kpi-label">Nilai persediaan</span>
                </div>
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
                        Belum ada stok aktif pada unit ini
                    @elseif ($stats['unpriced_sku_count'] > 0)
                        HPP belum tercatat untuk {{ number_format($stats['unpriced_sku_count']) }} barang berstok
                    @else
                        Berdasarkan nilai persediaan unit ini
                    @endif
                </span>
            </article>
        </section>

        @php
            $todayData = $todaySummary ?? [
                'receipt_docs' => 0,
                'receipt_qty' => 0,
                'receipt_value' => 0,
                'issue_docs' => 0,
                'issue_qty' => 0,
                'issue_value' => 0,
            ];
            $formatCompactQty = static fn(mixed $val): string => rtrim(
                rtrim(number_format((float) $val, 4, ',', '.'), '0'),
                ',',
            );
        @endphp
        <section class="gu-today-strip" aria-label="Ringkasan transaksi hari ini">
            <article class="gu-card gu-today-card">
                <div class="gu-today-meta">
                    <span class="gu-today-label">Penerimaan Hari Ini (Posted)</span>
                    <strong class="gu-today-value">Rp
                        {{ number_format((float) $todayData['receipt_value'], 0, ',', '.') }}</strong>
                </div>
                <div class="gu-today-foot">
                    <span>{{ number_format((int) $todayData['receipt_docs']) }} dokumen</span>
                    <span>·</span>
                    <span>Qty {{ $formatCompactQty($todayData['receipt_qty']) }}</span>
                </div>
            </article>

            <article class="gu-card gu-today-card">
                <div class="gu-today-meta">
                    <span class="gu-today-label">Pengeluaran Hari Ini (Posted)</span>
                    <strong class="gu-today-value">Rp
                        {{ number_format((float) $todayData['issue_value'], 0, ',', '.') }}</strong>
                </div>
                <div class="gu-today-foot">
                    <span>{{ number_format((int) $todayData['issue_docs']) }} dokumen</span>
                    <span>·</span>
                    <span>Qty {{ $formatCompactQty($todayData['issue_qty']) }}</span>
                </div>
            </article>
        </section>

        <section class="gu-analytics-grid" aria-label="Ringkasan pergerakan barang">
            <div class="gu-chart-tabs" role="tablist" aria-label="Pilih grafik analitik">
                <button class="gu-chart-tab is-active" type="button" role="tab" id="gu-tab-movement"
                    aria-controls="gu-panel-movement" aria-selected="true" tabindex="0" data-gu-chart-tab="movement">
                    Tren Aktivitas Barang
                </button>
                <button class="gu-chart-tab" type="button" role="tab" id="gu-tab-division"
                    aria-controls="gu-panel-division" aria-selected="false" tabindex="-1" data-gu-chart-tab="division">
                    Per divisi
                </button>
            </div>

            <article class="gu-card gu-movement-chart-card gu-chart-panel is-tab-active" id="gu-panel-movement"
                role="tabpanel" aria-labelledby="gu-tab-movement" tabindex="0" data-gu-chart-panel="movement">
                <header class="gu-card-heading gu-movement-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Tren Aktivitas Barang</h2>
                    </div>
                    <form class="gu-chart-controls" method="GET" action="{{ route('unit-bisnis.admin-gu.dashboard') }}"
                        aria-label="Pilih rentang tanggal grafik" data-admin-gu-chart-form>
                        <input type="hidden" name="period" value="{{ $chartRange['period'] }}" data-chart-period>
                        <div class="gu-chart-presets" role="group" aria-label="Preset rentang waktu">
                            <button class="gu-preset-btn {{ $chartRange['period'] === 'week' ? 'is-active' : '' }}"
                                type="button" data-chart-preset="week">7H</button>
                            <button class="gu-preset-btn {{ $chartRange['period'] === 'month' ? 'is-active' : '' }}"
                                type="button" data-chart-preset="month">30H</button>
                        </div>
                        <div class="gu-chart-presets" role="group" aria-label="Metrik grafik">
                            <button class="gu-preset-btn is-active" type="button" data-chart-metric="qty"
                                aria-pressed="true">Qty</button>
                            <button class="gu-preset-btn" type="button" data-chart-metric="value"
                                aria-pressed="false">Nilai (Rp)</button>
                        </div>
                        <div class="gu-date-range">
                            <label class="gu-date-field">
                                <span class="gu-date-label">Tanggal mulai</span>
                                <input type="date" name="start_date" aria-label="Tanggal mulai"
                                    value="{{ $chartRange['start_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-start-date>
                            </label>
                            <span class="gu-date-separator" aria-hidden="true">—</span>
                            <label class="gu-date-field">
                                <span class="gu-date-label">Tanggal akhir</span>
                                <input type="date" name="end_date" aria-label="Tanggal akhir"
                                    value="{{ $chartRange['end_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-end-date>
                            </label>
                        </div>
                        <button class="gu-button gu-button-compact" type="submit" data-chart-apply>Terapkan</button>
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

                <div class="gu-chart-frame gu-chart-frame-wide" data-movement-chart-panel
                    @if (!$chartData['movements']['has_data']) hidden @endif>
                    <canvas data-admin-gu-movement-chart role="img"
                        aria-label="Kuantitas barang masuk dan keluar setiap hari"></canvas>
                </div>
                <div class="gu-chart-summary" data-movement-chart-footer @if (!$chartData['movements']['has_data']) hidden @endif>
                    <button class="gu-chart-legend-toggle is-active" type="button" aria-pressed="true"
                        aria-label="Sembunyikan data barang masuk" data-chart-dataset-toggle="0">
                        <span class="gu-legend-label">
                            <i class="gu-legend-dot gu-legend-incoming" aria-hidden="true"></i>
                            Masuk
                        </span>
                        <strong data-chart-incoming-total>
                            {{ rtrim(rtrim(number_format($chartData['movements']['incoming_total'], 4, ',', '.'), '0'), ',') }}
                        </strong>
                    </button>
                    <button class="gu-chart-legend-toggle is-active" type="button" aria-pressed="true"
                        aria-label="Sembunyikan data barang keluar" data-chart-dataset-toggle="1">
                        <span class="gu-legend-label">
                            <i class="gu-legend-dot gu-legend-outgoing" aria-hidden="true"></i>
                            Keluar
                        </span>
                        <strong data-chart-outgoing-total>
                            {{ rtrim(rtrim(number_format($chartData['movements']['outgoing_total'], 4, ',', '.'), '0'), ',') }}
                        </strong>
                    </button>
                </div>
                <p class="gu-chart-note" data-chart-metric-note>Jumlah barang masuk dan keluar per tanggal.</p>

                <div class="gu-empty-state" data-movement-chart-empty @if ($chartData['movements']['has_data']) hidden @endif>
                    <span class="gu-empty-state-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                        </svg>
                    </span>
                    <strong>Belum ada pergerakan barang</strong>
                    <span>Transaksi yang tercatat pada rentang tanggal ini akan muncul di sini.</span>
                </div>
            </article>

            <article class="gu-card gu-division-chart-card gu-chart-panel" id="gu-panel-division" role="tabpanel"
                aria-labelledby="gu-tab-division" tabindex="0" data-gu-chart-panel="division">
                <div class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Pengeluaran per divisi</h2>
                    </div>
                </div>
                <p class="gu-card-description">5 divisi dengan dokumen pengeluaran terbanyak sepanjang riwayat unit.</p>
                @if ($chartData['divisions']['has_data'])
                    <div class="gu-chart-frame gu-division-chart-frame">
                        <canvas data-admin-gu-division-chart role="img"
                            aria-label="Lima divisi dengan jumlah dokumen pengeluaran terbanyak"></canvas>
                    </div>
                @else
                    <div class="gu-empty-state">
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

        <section class="gu-work-grid" aria-label="Pekerjaan yang perlu diperhatikan">

            @if ($stats['pending_follow_up_count'] > 0)
                <article class="gu-card">
                    <header class="gu-card-heading">
                        <div class="gu-card-heading-copy">
                            <h2>Perlu ditindaklanjuti</h2>
                        </div>
                        <span class="gu-count-badge">{{ number_format($stats['pending_follow_up_count']) }} dokumen</span>
                    </header>

                    @if ($stats['pending_receipt_count'] > 0)
                        <section class="gu-queue-section" aria-labelledby="gu-store-receipts-title">
                            <div class="gu-subsection-heading">
                                <h3 id="gu-store-receipts-title">Kiriman Store belum diterima penuh</h3>
                                <span>{{ number_format($stats['pending_receipt_count']) }}</span>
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
                                <p class="gu-table-note">Menampilkan 3 kiriman terbaru.</p>
                            @endif
                        </section>
                    @endif

                    @if ($stats['draft_receipt_count'] > 0)
                        <section class="gu-queue-section" aria-labelledby="gu-draft-receipts-title">
                            <div class="gu-subsection-heading">
                                <h3 id="gu-draft-receipts-title">Draft penerimaan</h3>
                                <span>{{ number_format($stats['draft_receipt_count']) }}</span>
                            </div>
                            @forelse ($draftReceiptQueue as $receipt)
                                <div class="gu-queue-item">
                                    <div class="gu-queue-item-main">
                                        <strong>{{ $receipt['document'] }}</strong>
                                        <span>{{ $receipt['source'] }} · {{ $receipt['date'] }}</span>
                                    </div>
                                    <span
                                        class="gu-task-badge {{ $receipt['task'] === 'Siap dicatat' ? 'is-ready' : '' }}">
                                        {{ $receipt['task'] }}
                                    </span>
                                </div>
                            @empty
                                <p class="gu-empty-inline">Tidak ada draft penerimaan yang perlu diselesaikan.</p>
                            @endforelse
                            @if ($stats['draft_receipt_count'] > count($draftReceiptQueue))
                                <p class="gu-table-note">Menampilkan 3 draft terbaru.</p>
                            @endif
                        </section>
                    @endif

                    @if ($stats['pending_receipt_count'] + $stats['draft_receipt_count'] > 0)
                        @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                            <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">
                                <span>Buka daftar penerimaan</span>
                                <span class="gu-link-arrow" aria-hidden="true">→</span>
                            </a>
                        @endcanany
                    @endif

                    @if ($stats['pending_issue_count'] > 0)
                        <section class="gu-queue-section" aria-labelledby="gu-pending-issues-title">
                            <div class="gu-subsection-heading">
                                <h3 id="gu-pending-issues-title">Pengeluaran draft atau perlu rekonsiliasi</h3>
                                <span>{{ number_format($stats['pending_issue_count']) }}</span>
                            </div>
                            @forelse ($pendingIssueQueue as $issue)
                                <div class="gu-queue-item">
                                    <div class="gu-queue-item-main">
                                        <strong>{{ $issue['document'] }}</strong>
                                        <span>Dicatat oleh {{ $issue['recorder'] }} · {{ $issue['items_count'] }} jenis
                                            barang ·
                                            {{ $issue['date'] }}</span>
                                    </div>
                                    <span class="gu-task-badge">{{ $issue['task'] }}</span>
                                </div>
                            @empty
                                <p class="gu-empty-inline">Tidak ada pengeluaran yang menunggu pemeriksaan.</p>
                            @endforelse
                            @if ($stats['pending_issue_count'] > count($pendingIssueQueue))
                                <p class="gu-table-note">Menampilkan 3 pengeluaran terbaru.</p>
                            @endif
                            @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                                <a class="gu-text-link"
                                    href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.index') }}">
                                    <span>Buka daftar pengeluaran</span>
                                    <span class="gu-link-arrow" aria-hidden="true">→</span>
                                </a>
                            @endcanany
                        </section>
                    @endif

                    @if ($stats['pending_return_count'] > 0)
                        <section class="gu-queue-section" aria-labelledby="gu-pending-returns-title">
                            <div class="gu-subsection-heading">
                                <h3 id="gu-pending-returns-title">Pengembalian perlu diproses</h3>
                                <span>{{ number_format($stats['pending_return_count']) }}</span>
                            </div>
                            @forelse ($pendingReturnQueue as $return)
                                <div class="gu-queue-item">
                                    <div class="gu-queue-item-main">
                                        <strong>{{ $return['document'] }}</strong>
                                        <span>{{ $return['source'] }} · {{ $return['items_count'] }} jenis barang ·
                                            {{ $return['date'] }}</span>
                                    </div>
                                    <span class="gu-task-badge">{{ $return['task'] }}</span>
                                </div>
                            @empty
                                <p class="gu-empty-inline">Tidak ada pengembalian yang menunggu tindak lanjut.</p>
                            @endforelse
                            @if ($stats['pending_return_count'] > count($pendingReturnQueue))
                                <p class="gu-table-note">Menampilkan 3 pengembalian terbaru.</p>
                            @endif
                            @canany(['admin_gu.pengembalian.read', 'admin_gu.pengembalian.create'])
                                <a class="gu-text-link"
                                    href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.index') }}">
                                    <span>Buka daftar pengembalian</span>
                                    <span class="gu-link-arrow" aria-hidden="true">→</span>
                                </a>
                            @endcanany
                        </section>
                    @endif

                    @if (($stats['pending_opname_count'] ?? 0) > 0)
                        <section class="gu-queue-section" aria-labelledby="gu-pending-opnames-title">
                            <div class="gu-subsection-heading">
                                <h3 id="gu-pending-opnames-title">Stok opname menunggu keputusan</h3>
                                <span>{{ number_format($stats['pending_opname_count']) }}</span>
                            </div>
                            @forelse ($pendingOpnameQueue ?? [] as $opname)
                                <div class="gu-queue-item">
                                    <div class="gu-queue-item-main">
                                        <strong>{{ $opname['document'] }}</strong>
                                        <span>{{ $opname['period'] }} · {{ $opname['items_count'] }} barang ·
                                            Diajukan {{ $opname['date'] }}</span>
                                    </div>
                                    <span class="gu-task-badge">Menunggu keputusan</span>
                                </div>
                            @empty
                                <p class="gu-empty-inline">Tidak ada opname yang menunggu keputusan.</p>
                            @endforelse
                            @if ($stats['pending_opname_count'] > count($pendingOpnameQueue ?? []))
                                <p class="gu-table-note">Menampilkan 3 pengajuan opname terbaru.</p>
                            @endif
                            @can('admin_gu.stok_opname.read')
                                <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}">
                                    <span>Buka pengajuan opname</span>
                                    <span class="gu-link-arrow" aria-hidden="true">→</span>
                                </a>
                            @endcan
                        </section>
                    @endif

                </article>
            @endif

            <article class="gu-card gu-stock-card">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2>Stok yang perlu dicek</h2>
                    </div>
                    <span class="gu-count-badge">{{ number_format($stats['stock_attention_count']) }} barang</span>
                </header>
                <p class="gu-card-description">
                    Memantau {{ number_format($stats['active_sku_count']) }} barang aktif; batas minimum diambil dari
                    pencatatan unit ini.
                </p>

                <div class="gu-stock-table">
                    @if ($lowStockItems !== [])
                        <div class="gu-stock-table-head" aria-hidden="true">
                            <span>Barang</span><span>Stok tersisa</span><span>Batas minimum</span><span>Status</span>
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
                                        rtrim(number_format($item['stok_aktual'], 4, ',', '.'), '0'),
                                        ',',
                                    );
                                    $minimumDisplay = rtrim(
                                        rtrim(number_format($item['minimum_stok'], 4, ',', '.'), '0'),
                                        ',',
                                    );
                                @endphp
                                <div class="gu-stock-row">
                                    <div class="gu-stock-identity">
                                        <strong>{{ $item['nama'] }}</strong><span>{{ $item['kode'] }}</span>
                                    </div>
                                    <div class="gu-stock-cell gu-stock-cell--stock">
                                        <strong>{{ $stockDisplay }}</strong><span>{{ $item['satuan'] ?? 'unit' }}
                                            tersisa</span>
                                    </div>
                                    <div class="gu-stock-cell gu-stock-cell--min">
                                        @if ($item['minimum_stok'] > 0)
                                            <span>Batas {{ $minimumDisplay }} {{ $item['satuan'] ?? 'unit' }}</span>
                                        @else
                                            <span>Batas minimum belum diatur</span>
                                        @endif
                                    </div>
                                    <span
                                        class="gu-stock-state {{ $item['stok_aktual'] <= 0 ? 'is-critical' : 'is-warning' }}">{{ $item['stok_aktual'] <= 0 ? 'Habis' : 'Menipis' }}</span>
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
                @endif

                @canany(['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}">
                        <span>Buka stok opname</span>
                        <span class="gu-link-arrow" aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>
        </section>

        <section class="gu-operational-grid" aria-label="Pantauan operasional">
            <article class="gu-card gu-operational-card" aria-labelledby="gu-operational-kwh-title">
                <header class="gu-card-heading">
                    <div class="gu-card-heading-copy">
                        <h2 id="gu-operational-kwh-title">KWH hari ini</h2>
                    </div>
                </header>
                <div class="gu-operational-status">
                    <span class="gu-operational-value is-{{ $operationalStatus['kwh']['state'] }}">
                        {{ $operationalStatus['kwh']['label'] }}
                    </span>
                </div>
                @canany(['admin_gu.laporan.read', 'admin_gu.lembar_kerja.create'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.kwh.index') }}">
                        <span>Buka pencatatan KWH</span>
                        <span class="gu-link-arrow" aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>

            @canany(['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update'])
                <article class="gu-card gu-operational-card" aria-labelledby="gu-operational-opname-title">
                    <header class="gu-card-heading">
                        <div class="gu-card-heading-copy">
                            <h2 id="gu-operational-opname-title">Opname bulan ini</h2>
                        </div>
                    </header>
                    <div class="gu-operational-status">
                        <span class="gu-operational-value is-{{ $operationalStatus['opname']['state'] }}">
                            {{ $operationalStatus['opname']['label'] }}
                        </span>
                    </div>
                </article>
            @endcanany

            @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                <article class="gu-card gu-operational-card" aria-labelledby="gu-operational-evidence-title">
                    <header class="gu-card-heading">
                        <div class="gu-card-heading-copy">
                            <h2 id="gu-operational-evidence-title">Bukti fisik Recording GU</h2>
                        </div>
                    </header>
                    <div class="gu-operational-status">
                        <span
                            class="gu-operational-value {{ ($stats['open_physical_report_count'] ?? 0) > 0 ? 'is-pending' : 'is-complete' }}">
                            @if (($stats['open_physical_report_count'] ?? 0) > 0)
                                {{ number_format((int) $stats['open_physical_report_count']) }} menunggu tindak lanjut
                            @else
                                Tidak ada antrean
                            @endif
                        </span>
                    </div>
                    <a class="gu-text-link" href="{{ route('unit-bisnis.operasional-gu.index') }}">
                        <span>Buka bukti fisik</span>
                        <span class="gu-link-arrow" aria-hidden="true">→</span>
                    </a>
                </article>
            @endcanany
        </section>

    </main>

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/dashboard.css')
    @endpush
@endsection
