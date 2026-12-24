@extends('layouts.app')

@section('title', 'Dashboard Admin Gudang Umum — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="gu-dashboard" data-admin-gu-dashboard>
        <header class="gu-page-heading">
            <h1>Dashboard</h1>
            <p>Pantau ringkasan stok, transaksi, dan aktivitas <strong>{{ $unit->nama }}</strong>.</p>
        </header>
        <script type="application/json" data-admin-gu-chart-data>@json($chartData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

        <section class="gu-kpi-grid" aria-label="Ringkasan gudang">
            <article class="gu-kpi-card gu-kpi-success">
                <span class="gu-kpi-icon gu-kpi-icon-primary" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="m12 3 9 5-9 5-9-5 9-5Z" />
                        <path d="m3 12 9 5 9-5M3 16l9 5 9-5" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Barang Aktif</span>
                    <strong class="gu-kpi-value">
                        @if ($stats['active_sku_count'] === 0)
                            Belum ada data
                        @else
                            {{ number_format($stats['active_sku_count']) }}
                        @endif
                    </strong>
                    <span class="gu-kpi-foot">SKU aktif di unit ini</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-warning">
                <span class="gu-kpi-icon gu-kpi-icon-warning" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z" />
                        <circle cx="7.5" cy="18.5" r="1.5" />
                        <circle cx="17.5" cy="18.5" r="1.5" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Kiriman Store terbuka</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['pending_receipt_count']) }}</strong>
                    <span class="gu-kpi-foot">Belum seluruhnya diterima GU</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-success">
                <span class="gu-kpi-icon gu-kpi-icon-primary" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M12 4v16m0-16 6 6m-6-6-6 6" />
                        <path d="M4 20h16" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Penerimaan hari ini</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['incoming_today_count']) }}</strong>
                    <span class="gu-kpi-foot">Tanggal penerimaan hari ini · posted</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-critical">
                <span class="gu-kpi-icon gu-kpi-icon-danger" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M12 20V4m0 16-6-6m6 6 6-6" />
                        <path d="M4 4h16" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Pengeluaran hari ini</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['outgoing_today_count']) }}</strong>
                    <span class="gu-kpi-foot">Tanggal pengeluaran hari ini · posted</span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-critical">
                <span class="gu-kpi-icon gu-kpi-icon-danger" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="m12 3 9 16H3L12 3Z" />
                        <path d="M12 9v4m0 3h.01" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Sinyal kebutuhan pengadaan</span>
                    <strong class="gu-kpi-value">{{ number_format($stats['low_stock_count']) }}</strong>
                    <span class="gu-kpi-foot">
                        @if ($stats['minimum_configured_sku_count'] === 0)
                            Batas minimum unit belum dikonfigurasi
                        @else
                            SKU dengan saldo di bawah atau sama dengan minimum
                        @endif
                    </span>
                </div>
            </article>

            <article class="gu-kpi-card gu-kpi-primary">
                <span class="gu-kpi-icon gu-kpi-icon-value" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <circle cx="12" cy="12" r="9" />
                        <path
                            d="M15.5 8.5c-.7-.7-1.6-1-3-1-1.7 0-2.8.8-2.8 2s1 1.8 2.8 2.2 2.8 1 2.8 2.3-1.1 2.2-3 2.2c-1.3 0-2.5-.4-3.3-1.2M12.5 5.5v13" />
                    </svg>
                </span>
                <div>
                    <span class="gu-kpi-label">Estimasi nilai persediaan</span>
                    <strong class="gu-kpi-value gu-kpi-value-money">
                        @if ($stats['active_sku_count'] === 0)
                            Belum ada data
                        @elseif($stats['estimated_inventory_value'] === null)
                            Belum tersedia
                        @else
                            Rp {{ number_format($stats['estimated_inventory_value'], 0, ',', '.') }}
                        @endif
                    </strong>
                    <span class="gu-kpi-foot">
                        @if ($stats['unpriced_sku_count'] > 0)
                            Harga belum tersedia untuk {{ number_format($stats['unpriced_sku_count']) }} SKU yang memiliki
                            stok
                        @else
                            Nilai dari saldo dan HPP unit ini
                        @endif
                    </span>
                </div>
            </article>
        </section>

        <section class="gu-analytics-grid" aria-label="Grafik transaksi dan divisi">
            <article class="gu-card gu-chart-card gu-movement-chart-card">
                <div class="gu-card-heading">
                    <h2>Pergerakan Transaksi</h2>
                    <form class="gu-chart-controls" method="GET" action="{{ route('unit-bisnis.admin-gu.dashboard') }}"
                        aria-label="Filter rentang grafik transaksi" data-admin-gu-chart-form>
                        <input type="hidden" name="period" value="custom" data-chart-period>
                        <div class="gu-chart-period-tabs" role="group" aria-label="Periode grafik">
                            <button class="gu-chart-period-button {{ $chartRange['period'] === 'week' ? 'is-active' : '' }}"
                                type="button" data-chart-week
                                aria-pressed="{{ $chartRange['period'] === 'week' ? 'true' : 'false' }}">7 Hari
                                Terakhir</button>
                        </div>
                        <div class="gu-date-range">
                            <label class="gu-date-field" for="gu-chart-start-date">
                                <input id="gu-chart-start-date" type="date" name="start_date" aria-label="Tanggal mulai"
                                    value="{{ $chartRange['start_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-start-date>
                            </label>
                            <span class="gu-date-separator" aria-hidden="true">&mdash;</span>
                            <label class="gu-date-field" for="gu-chart-end-date">
                                <input id="gu-chart-end-date" type="date" name="end_date" aria-label="Tanggal akhir"
                                    value="{{ $chartRange['end_date'] }}" max="{{ today()->toDateString() }}" required
                                    data-chart-end-date>
                            </label>
                        </div>
                    </form>
                </div>
                <div class="gu-chart-filter-error" role="alert" data-chart-filter-error
                    @if ($chartRange['errors'] === []) hidden @endif>
                    @if ($chartRange['errors'] !== [])
                        Rentang tanggal tidak valid. Filter direset ke 7 hari terakhir.
                        {{ implode(' ', $chartRange['errors']) }}
                    @endif
                </div>
                <p class="gu-chart-filter-status" role="status" aria-live="polite" data-chart-filter-status hidden></p>
                <div class="gu-chart-frame gu-chart-frame-wide" data-movement-chart-panel
                    @if (!$chartData['movements']['has_data']) hidden @endif>
                    <canvas data-admin-gu-movement-chart role="img"
                        aria-label="Grafik jumlah transaksi masuk dan keluar untuk periode terpilih"></canvas>
                </div>
                <div class="gu-chart-footer" data-movement-chart-footer @if (!$chartData['movements']['has_data']) hidden @endif>
                    <div class="gu-chart-average">
                        <span>Rata-rata transaksi keluar per hari:</span>
                        <strong
                            data-chart-average>{{ number_format($chartData['movements']['average_outgoing_transactions_per_day'], 1, ',', '.') }}
                            transaksi</strong>
                    </div>
                    <div class="gu-chart-legend" aria-label="Legenda grafik">
                        <span><i class="gu-legend-dot gu-legend-incoming" aria-hidden="true"></i>Transaksi Masuk</span>
                        <span><i class="gu-legend-dot gu-legend-outgoing" aria-hidden="true"></i>Transaksi Keluar</span>
                    </div>
                    <div class="gu-chart-ratio">
                        <span>Perubahan transaksi masuk vs keluar</span>
                        @if ($chartData['movements']['incoming_ratio'] === null)
                            <strong aria-label="Tidak tersedia" data-chart-ratio>-</strong>
                        @else
                            <strong
                                class="{{ $chartData['movements']['incoming_ratio'] >= 0 ? 'is-positive' : 'is-negative' }}"
                                data-chart-ratio>{{ $chartData['movements']['incoming_ratio'] > 0 ? '+' : '' }}{{ number_format($chartData['movements']['incoming_ratio'], 1, ',', '.') }}%</strong>
                        @endif
                    </div>
                </div>
                <div class="gu-empty-state" data-movement-chart-empty @if ($chartData['movements']['has_data']) hidden @endif>
                    <span class="gu-empty-state-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                        </svg>
                    </span>
                    <strong>Belum ada data transaksi</strong>
                    <span>Data mutasi masuk dan keluar untuk rentang yang dipilih belum tersedia.</span>
                </div>
            </article>

            <article class="gu-card gu-chart-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Pengeluaran barang</span>
                        <h2>Divisi dengan transaksi terbanyak</h2>
                    </div>
                </div>
                <p class="gu-card-description">Jumlah dokumen pengeluaran per divisi pada seluruh riwayat gudang ini.</p>
                @if ($chartData['divisions']['has_data'])
                    <div class="gu-chart-frame gu-division-chart-frame">
                        <canvas data-admin-gu-division-chart role="img"
                            aria-label="Peringkat lima divisi berdasarkan jumlah transaksi pengeluaran"></canvas>
                    </div>
                @else
                    <div class="gu-empty-state">
                        <span class="gu-empty-state-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                <path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-6" />
                            </svg>
                        </span>
                        <strong>Belum ada transaksi pengeluaran</strong>
                        <span>Transaksi per divisi akan muncul setelah dokumen pengeluaran tercatat.</span>
                    </div>
                @endif
            </article>
        </section>

        <section class="gu-work-grid {{ $canViewWorksheet ? '' : 'gu-work-grid-single' }}"
            aria-label="Sinyal kebutuhan pengadaan dan kontrol stok">
            @if ($canViewWorksheet)
                <article class="gu-card">
                    <div class="gu-card-heading">
                        <div>
                            <span class="gu-eyebrow">Perlu ditindaklanjuti</span>
                            <h2>Penerimaan Menunggu Posting</h2>
                        </div>
                        @if ($stats['draft_receipt_count'] > 0)
                            <span class="gu-count-badge">{{ number_format($stats['draft_receipt_count']) }} draft</span>
                        @endif
                    </div>
                    <p class="gu-card-description">
                        Draft belum mengubah saldo stok atau HPP. Tinjau dan posting melalui Lembar Kerja Harian.
                    </p>

                    <div class="gu-queue-table-wrap" role="region" aria-label="Daftar draft penerimaan" tabindex="0">
                        <table class="gu-queue-table">
                            <thead>
                                <tr>
                                    <th scope="col">No. Dokumen</th>
                                    <th scope="col">Sumber</th>
                                    <th scope="col">Tindak lanjut</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($draftReceipts as $receipt)
                                    <tr>
                                        <td><strong>{{ $receipt['document'] }}</strong></td>
                                        <td>{{ $receipt['source'] }}</td>
                                        <td><span class="gu-task-badge">{{ $receipt['task'] }}</span></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td class="gu-table-empty" colspan="3">
                                            Tidak ada draft penerimaan yang menunggu posting.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <a class="gu-text-link"
                        href="{{ route('unit-bisnis.admin-gu.lembar-kerja.index', ['tab' => 'penerimaan']) }}">
                        Buka Lembar Kerja Harian
                    </a>
                </article>
            @endif

            <article class="gu-card">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Bahan tinjauan kebutuhan</span>
                        <h2>Sinyal Kebutuhan Pengadaan</h2>
                    </div>
                </div>
                <p class="gu-card-description">
                    SKU dengan saldo tidak melebihi minimum unit. Ini indikator untuk ditinjau Admin GU, bukan PR/PO
                    otomatis.
                </p>

                <div class="gu-list gu-stock-list" role="region"
                    aria-label="Daftar stok di bawah minimum, gulir untuk melihat seluruh item" tabindex="0"
                    data-low-stock-scroll>
                    @forelse($lowStockItems as $item)
                        @php
                            $stockProgress =
                                $item['minimum_stok'] > 0
                                    ? min(100, (int) round(($item['stok_aktual'] / $item['minimum_stok']) * 100))
                                    : 0;
                            $stockDisplay = rtrim(rtrim(number_format($item['stok_aktual'], 3, ',', '.'), '0'), ',');
                        @endphp
                        <div class="gu-stock-item">
                            <div class="gu-stock-item-heading">
                                <div>
                                    <strong>{{ $item['nama'] }}</strong>
                                    <span>Kode Barang: {{ $item['kode'] }}</span>
                                </div>
                                <span
                                    class="gu-stock-state {{ $item['stok_aktual'] <= 0 ? 'is-critical' : 'is-warning' }}">
                                    {{ $item['stok_aktual'] <= 0 ? 'Stok habis' : 'Perlu restock' }}
                                </span>
                            </div>
                            <div class="gu-stock-level">
                                <span>Sisa {{ $stockDisplay }} {{ $item['satuan'] ?? 'unit' }} / Min
                                    {{ number_format($item['minimum_stok']) }} {{ $item['satuan'] ?? 'unit' }}</span>
                                <div class="gu-progress-track" role="progressbar"
                                    aria-label="Capaian stok minimum untuk {{ $item['nama'] }}" aria-valuemin="0"
                                    aria-valuemax="100" aria-valuenow="{{ $stockProgress }}">
                                    <span class="gu-progress-fill {{ $item['stok_aktual'] <= 0 ? 'is-critical' : '' }}"
                                        style="width: {{ $stockProgress }}%"></span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="gu-empty-inline">
                            @if ($stats['active_sku_count'] === 0)
                                Belum ada barang aktif pada unit ini.
                            @elseif($stats['minimum_configured_sku_count'] === 0)
                                Batas stok minimum unit belum dikonfigurasi.
                            @else
                                Tidak ada SKU yang mencapai atau berada di bawah minimum.
                            @endif
                        </div>
                    @endforelse
                </div>
            </article>
        </section>

        @if ($canViewWorksheet)
            <section class="gu-card gu-activity-card" aria-labelledby="gu-activity-title">
                <div class="gu-card-heading">
                    <div>
                        <span class="gu-eyebrow">Aktivitas stok</span>
                        <h2 id="gu-activity-title">Penerimaan &amp; Pengeluaran Hari Ini</h2>
                    </div>
                    <span class="gu-period-badge">Transaksi posted</span>
                </div>
                <div class="gu-table-wrap" role="region" aria-label="Aktivitas transaksi posted hari ini"
                    tabindex="0">
                    <table class="gu-history-table">
                        <thead>
                            <tr>
                                <th scope="col">Waktu Posting</th>
                                <th scope="col">No. Dokumen</th>
                                <th scope="col">Jenis</th>
                                <th scope="col">Rincian Dampak</th>
                                <th scope="col">Status Stok</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($activity as $transaction)
                                <tr>
                                    <td>{{ $transaction['occurred_at'] }}</td>
                                    <td><strong>{{ $transaction['reference'] }}</strong></td>
                                    <td><span class="gu-activity-type">{{ $transaction['type'] }}</span></td>
                                    <td class="gu-history-impact">{{ $transaction['impact'] }}</td>
                                    <td><span class="gu-verified-badge">{{ $transaction['status'] }}</span></td>
                                </tr>
                            @empty
                                <tr>
                                    <td class="gu-table-empty" colspan="5">
                                        Belum ada penerimaan atau pengeluaran yang diposting hari ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/dashboard.css')
    @endpush
@endsection
