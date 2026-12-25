@extends('layouts.app')

@section('title', 'Dashboard Admin Gudang Umum — ' . config('app.name', 'SIGMA'))

@section('content')
    <main class="gu-dashboard" data-admin-gu-dashboard>
        <script type="application/json" data-admin-gu-chart-data>@json($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

        <header class="gu-page-heading">
            <div>
                <span class="gu-eyebrow">Ringkasan gudang</span>
                <h1>Dashboard Gudang Umum</h1>
                <p>Pantau penerimaan, pengeluaran, stok, dan catatan gudang hari ini.</p>
            </div>
            <div class="gu-heading-meta">
                <span class="gu-unit-label">{{ $unit->nama }}</span>
                <span>{{ today()->translatedFormat('l, d F Y') }}</span>
                @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                    <a class="gu-button gu-button-primary"
                        href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'hpp']) }}">
                        Buka Lembar Kerja
                    </a>
                @endcanany
            </div>
        </header>

        <section class="gu-kpi-grid" aria-label="Ringkasan angka gudang">
            <article class="gu-kpi-card gu-kpi-process">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M6 3h8l4 4v14H6z" />
                        <path d="M14 3v5h5M9 13h6m-6 4h6" />
                    </svg>
                </span>
                <span class="gu-kpi-label">Pengeluaran perlu diproses</span>
                <strong class="gu-kpi-value">{{ number_format($stats['pending_issue_count']) }}</strong>
                <span class="gu-kpi-foot">Draft atau catatan yang perlu diperiksa</span>
            </article>

            <article class="gu-kpi-card gu-kpi-warning">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                        <circle cx="7.5" cy="18.5" r="1.5" />
                        <circle cx="17.5" cy="18.5" r="1.5" />
                    </svg>
                </span>
                <span class="gu-kpi-label">Kiriman Store</span>
                <strong class="gu-kpi-value">{{ number_format($stats['pending_receipt_count']) }}</strong>
                <span class="gu-kpi-foot">Dokumen yang belum diterima penuh</span>
            </article>

            <article class="gu-kpi-card gu-kpi-critical">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="m12 3 9 16H3L12 3Z" />
                        <path d="M12 9v4m0 3h.01" />
                    </svg>
                </span>
                <span class="gu-kpi-label">Stok perlu dicek</span>
                <strong class="gu-kpi-value">{{ number_format($stats['stock_attention_count']) }}</strong>
                <span class="gu-kpi-foot">
                    {{ number_format($stats['out_of_stock_count']) }} habis ·
                    {{ number_format($stats['low_stock_count']) }} mendekati batas minimum
                </span>
            </article>

            <article class="gu-kpi-card gu-kpi-primary">
                <span class="gu-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9" />
                        <path
                            d="M15.5 8.5c-.7-.7-1.6-1-3-1-1.7 0-2.8.8-2.8 2s1 1.8 2.8 2.2 2.8 1 2.8 2.3-1.1 2.2-3 2.2c-1.3 0-2.5-.4-3.3-1.2M12.5 5.5v13" />
                    </svg>
                </span>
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
                        Belum ada stok aktif pada unit ini
                    @elseif ($stats['unpriced_sku_count'] > 0)
                        HPP belum tercatat untuk {{ number_format($stats['unpriced_sku_count']) }} barang berstok
                    @else
                        Berdasarkan nilai persediaan unit ini
                    @endif
                </span>
            </article>
        </section>

        <section class="gu-analytics-grid" aria-label="Ringkasan pergerakan barang">
            <article class="gu-card gu-chart-card gu-movement-chart-card">
                <div class="gu-card-heading gu-movement-heading">
                    <div>
                        <span class="gu-eyebrow">Barang masuk dan keluar</span>
                        <h2>Pergerakan dokumen</h2>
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
                                <span class="sr-only">Tanggal mulai</span>
                                <input type="date" name="start_date" aria-label="Tanggal mulai"
                                    value="{{ $chartRange['start_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-start-date>
                            </label>
                            <span class="gu-date-separator" aria-hidden="true">sampai</span>
                            <label class="gu-date-field">
                                <span class="sr-only">Tanggal akhir</span>
                                <input type="date" name="end_date" aria-label="Tanggal akhir"
                                    value="{{ $chartRange['end_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-end-date>
                            </label>
                            <button class="gu-button gu-button-compact" type="submit" data-chart-apply>Terapkan</button>
                        </div>
                    </form>
                </div>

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
                        aria-label="Jumlah dokumen penerimaan dan pengeluaran berstatus posted per hari"></canvas>
                </div>
                <div class="gu-chart-summary" data-movement-chart-footer @if (!$chartData['movements']['has_data']) hidden @endif>
                    <span><i class="gu-legend-dot gu-legend-incoming" aria-hidden="true"></i>
                        Masuk <strong
                            data-chart-incoming-total>{{ number_format($chartData['movements']['incoming_total']) }}</strong>
                    </span>
                    <span><i class="gu-legend-dot gu-legend-outgoing" aria-hidden="true"></i>
                        Keluar <strong
                            data-chart-outgoing-total>{{ number_format($chartData['movements']['outgoing_total']) }}</strong>
                    </span>
                </div>
                <p class="gu-chart-note">Jumlah dokumen berstatus posted, dikelompokkan menurut tanggal dokumen.</p>

                <div class="gu-empty-state" data-movement-chart-empty @if ($chartData['movements']['has_data']) hidden @endif>
                    <span class="gu-empty-state-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                        </svg>
                    </span>
                    <strong>Belum ada pergerakan barang</strong>
                    <span>Dokumen posted pada rentang tanggal ini akan muncul di sini.</span>
                </div>
            </article>

            <article class="gu-card gu-chart-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Pemakaian gudang</span>
                        <h2>Area dengan pengeluaran terbanyak</h2>
                    </div>
                </div>
                <p class="gu-card-description">Jumlah dokumen pengeluaran sepanjang riwayat unit ini.</p>
                @if ($chartData['divisions']['has_data'])
                    <div class="gu-chart-frame gu-division-chart-frame">
                        <canvas data-admin-gu-division-chart role="img"
                            aria-label="Lima area dengan jumlah dokumen pengeluaran terbanyak"></canvas>
                    </div>
                @else
                    <div class="gu-empty-state">
                        <span class="gu-empty-state-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                            </svg>
                        </span>
                        <strong>Belum ada dokumen pengeluaran</strong>
                        <span>Ringkasan area akan muncul setelah pengeluaran dicatat.</span>
                    </div>
                @endif
            </article>
        </section>

        <section class="gu-work-grid" aria-label="Pekerjaan yang perlu diperhatikan">
            <article class="gu-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Tindak lanjut</span>
                        <h2>Antrean penerimaan</h2>
                    </div>
                    <span
                        class="gu-count-badge">{{ number_format($stats['pending_receipt_count'] + $stats['draft_receipt_count']) }}
                        dokumen</span>
                </div>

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
                        <p class="gu-table-note">Menampilkan 6 kiriman terbaru.</p>
                    @endif
                </section>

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

                @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                    <a class="gu-text-link"
                        href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan']) }}">
                        Buka penerimaan di Lembar Kerja <span aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>

            <article class="gu-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Tindak lanjut</span>
                        <h2>Pengeluaran &amp; laporan fisik</h2>
                    </div>
                </div>

                <section class="gu-queue-section" aria-labelledby="gu-pending-issues-title">
                    <div class="gu-subsection-heading">
                        <h3 id="gu-pending-issues-title">Pengeluaran draft atau perlu rekonsiliasi</h3>
                        <span>{{ number_format($stats['pending_issue_count']) }}</span>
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
                            Buka pengeluaran di Lembar Kerja <span aria-hidden="true">→</span>
                        </a>
                    @endcanany
                </section>

                <section class="gu-queue-section" aria-labelledby="gu-physical-reports-title">
                    <div class="gu-subsection-heading">
                        <h3 id="gu-physical-reports-title">Laporan fisik Recording belum ditutup</h3>
                        <span>{{ number_format($stats['open_physical_report_count']) }}</span>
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
                            Buka bukti fisik Recording <span aria-hidden="true">→</span>
                        </a>
                    @endcanany
                </section>
            </article>

            <article class="gu-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Persediaan unit</span>
                        <h2>Stok yang perlu dicek</h2>
                    </div>
                    <span class="gu-count-badge">{{ number_format($stats['stock_attention_count']) }} barang</span>
                </div>
                <p class="gu-card-description">
                    Memantau {{ number_format($stats['active_sku_count']) }} barang aktif; batas minimum diambil dari
                    pencatatan unit ini.
                </p>

                <div class="gu-stock-list">
                    @forelse ($lowStockItems as $item)
                        @php
                            $stockProgress =
                                $item['minimum_stok'] > 0
                                    ? min(100, (int) round(($item['stok_aktual'] / $item['minimum_stok']) * 100))
                                    : 0;
                            $stockDisplay = rtrim(rtrim(number_format($item['stok_aktual'], 3, ',', '.'), '0'), ',');
                            $minimumDisplay = rtrim(rtrim(number_format($item['minimum_stok'], 3, ',', '.'), '0'), ',');
                        @endphp
                        <div class="gu-stock-item">
                            <div class="gu-stock-item-heading">
                                <div>
                                    <strong>{{ $item['nama'] }}</strong>
                                    <span>{{ $item['kode'] }}</span>
                                </div>
                                <span
                                    class="gu-stock-state {{ $item['stok_aktual'] <= 0 ? 'is-critical' : 'is-warning' }}">
                                    {{ $item['stok_aktual'] <= 0 ? 'Habis' : 'Menipis' }}
                                </span>
                            </div>
                            <div class="gu-stock-level">
                                <span>{{ $stockDisplay }} {{ $item['satuan'] ?? 'unit' }} tersisa
                                    @if ($item['minimum_stok'] > 0)
                                        · batas {{ $minimumDisplay }} {{ $item['satuan'] ?? 'unit' }}
                                    @else
                                        · batas minimum belum diatur
                                    @endif
                                </span>
                                <div class="gu-progress-track" role="progressbar"
                                    aria-label="Perbandingan stok {{ $item['nama'] }} dengan batas minimum"
                                    aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $stockProgress }}">
                                    <span class="gu-progress-fill {{ $item['stok_aktual'] <= 0 ? 'is-critical' : '' }}"
                                        style="width: {{ $stockProgress }}%"></span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="gu-empty-inline">
                            @if ($stats['active_sku_count'] === 0)
                                Belum ada daftar barang aktif pada unit ini.
                            @elseif ($stats['minimum_configured_sku_count'] === 0)
                                Batas minimum belum diatur dan tidak ada barang yang stoknya habis.
                            @else
                                Tidak ada barang yang stoknya habis atau mencapai batas minimum.
                            @endif
                        </div>
                    @endforelse
                </div>
                @if ($stats['stock_attention_count'] > count($lowStockItems))
                    <p class="gu-table-note">Menampilkan 8 barang dengan stok paling mendesak.</p>
                @endif

                @canany(['admin_gu.stok_opname.read', 'admin_gu.stok_opname.create', 'admin_gu.stok_opname.update'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}">
                        Buka stok opname <span aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>
        </section>

        <section class="gu-bottom-grid" aria-label="Status pencatatan harian">
            <article class="gu-card gu-kwh-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Catatan hari ini</span>
                        <h2>Meter listrik (KWH)</h2>
                    </div>
                    <span class="gu-status-pill is-{{ $kwhStatus['state'] }}">{{ $kwhStatus['label'] }}</span>
                </div>
                <p class="gu-card-description">{{ $kwhStatus['description'] }}</p>
                @canany(['admin_gu.lembar_kerja.read', 'admin_gu.lembar_kerja.create'])
                    <a class="gu-text-link" href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'kwh']) }}">
                        Buka pencatatan KWH <span aria-hidden="true">→</span>
                    </a>
                @endcanany
            </article>

            <article class="gu-card gu-activity-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Aktivitas hari ini</span>
                        <h2>Barang masuk dan keluar</h2>
                    </div>
                    <span class="gu-period-badge">{{ today()->format('d/m/Y') }}</span>
                </div>
                <p class="gu-card-description">Penerimaan dan pengeluaran yang diposting hari ini.</p>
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
                <p class="gu-table-note">Daftar ini tidak mencakup retur.</p>
            </article>
        </section>
    </main>

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/dashboard.css')
    @endpush
@endsection
