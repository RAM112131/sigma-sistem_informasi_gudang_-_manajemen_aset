@extends('layouts.app')

@section('title', 'HPP Barang — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'HPP Barang')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/stok/hpp-harian.css')
@endpush

@section('content')
    @php
        $activeMode = $mode ?? 'harian';
        $activeMonth = $bulan ?? substr($tanggal, 0, 7);
        $searchQuery = (string) ($filters['q'] ?? '');
        $formatQuantity = static fn(mixed $value): string => rtrim(
            rtrim(number_format((float) $value, 4, ',', '.'), '0'),
            ',',
        ) ?: '0';
        $formatMoney = static fn(mixed $value, int $decimals = 0): string => number_format(
            (float) $value,
            $decimals,
            ',',
            '.',
        );
        $exportParams = null;

        $modeChips = [
            [
                'key' => 'harian',
                'label' => 'Harian',
                'url' => route(
                    'unit-bisnis.stok.hpp-harian',
                    array_filter([
                        'mode' => 'harian',
                        'tanggal' => $tanggal,
                        'q' => $searchQuery !== '' ? $searchQuery : null,
                        'kategori_id' => $filters['kategori_id'] ?? null,
                    ]),
                ),
            ],
            [
                'key' => 'bulanan',
                'label' => 'Rekap Bulanan (01–31)',
                'url' => route(
                    'unit-bisnis.stok.hpp-harian',
                    array_filter([
                        'mode' => 'bulanan',
                        'bulan' => $activeMonth,
                        'q' => $searchQuery !== '' ? $searchQuery : null,
                        'kategori_id' => $filters['kategori_id'] ?? null,
                    ]),
                ),
            ],
        ];

        $dateLabel = \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y');
        $monthLabel = \Illuminate\Support\Carbon::createFromFormat('Y-m-d', $activeMonth . '-01')
            ->locale('id')
            ->translatedFormat('F Y');
        $monthDays = $monthlyReport['days'] ?? [];
        $monthTotals = $monthlyReport['totals'] ?? [
            'sku_mutasi_total' => 0,
            'qty_beli' => 0,
            'nilai_beli' => 0,
            'qty_koreksi' => 0,
            'nilai_koreksi' => 0,
            'qty_keluar' => 0,
            'nilai_keluar' => 0,
            'warning_count' => 0,
        ];

        if ($activeMode === 'bulanan') {
            $panelTitle = 'Rekap Harian — ' . $monthLabel;
            $panelCount = count($monthDays) . ' tanggal';
        } else {
            $panelTitle = 'Perhitungan ' . $dateLabel;
            $panelCount = number_format($histories?->total() ?? 0, 0, ',', '.') . ' barang';
        }
    @endphp

    <div class="hpp-audit-page" x-data="hppAuditPage">
        <header class="hpp-audit-heading">
            <div>
                <h1>HPP Barang</h1>
                <p>Perhitungan otomatis dari penerimaan &amp; pengeluaran berstatus posted (rata-rata tertimbang harian).</p>
            </div>
        </header>

        @if (($unsyncedStock['count'] ?? 0) > 0)
            <x-ui.alert type="warning"
                :title="$unsyncedStock['count'] . ' barang aktif belum tercatat di riwayat HPP'">
                <div class="hpp-audit-sync-alert">
                    <p>
                        Total nilai stok yang belum masuk audit HPP:
                        <strong>Rp {{ $formatMoney($unsyncedStock['total_nilai_missing'] ?? 0) }}</strong>
                        @if (!empty($unsyncedStock['sample_codes']))
                            ({{ implode(', ', $unsyncedStock['sample_codes']) }}{{ ($unsyncedStock['count'] ?? 0) > count($unsyncedStock['sample_codes']) ? ', …' : '' }})
                        @endif
                        . Angka HPP tidak diinput manual — jalankan sinkronisasi otomatis dari dokumen &amp; mutasi stok.
                    </p>
                    @if ($canRecalculate)
                        <form action="{{ route('unit-bisnis.stok.hpp-harian.sync') }}" method="POST"
                            @submit="if (!confirm('Sinkronkan seluruh barang bermutasi yang belum punya riwayat HPP dari mutasi stok?')) $event.preventDefault()">
                            @csrf
                            <input type="hidden" name="tanggal" value="{{ $tanggal }}">
                            <button type="submit" class="btn btn-primary btn-sm">
                                Sinkronkan dari Mutasi
                            </button>
                        </form>
                    @else
                        <span class="hpp-audit-recalc-note">Izin ubah stok diperlukan untuk sinkronisasi.</span>
                    @endif
                </div>
            </x-ui.alert>
        @endif

        <nav class="hpp-audit-tabs" aria-label="Mode tampilan Audit HPP">
            @foreach ($modeChips as $chip)
                <a href="{{ $chip['url'] }}"
                    class="btn {{ $activeMode === $chip['key'] ? 'btn-primary' : 'btn-outline' }}"
                    @if ($activeMode === $chip['key']) aria-current="page" @endif>
                    {{ $chip['label'] }}
                </a>
            @endforeach
        </nav>

        <div id="hpp-audit-kpis">
            @if ($activeMode === 'harian' && $histories->isNotEmpty())
                <section class="hpp-kpi-grid" aria-label="Ringkasan nilai persediaan">
                    <article class="hpp-kpi-card hpp-kpi-neutral">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                <path d="m3.3 7 8.7 5 8.7-5M12 22V12" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Saldo Awal</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($summary['nilai_awal'] ?? 0) }}</strong>
                            <span class="hpp-kpi-foot">{{ number_format($summary['awal_count'] ?? 0, 0, ',', '.') }} barang</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-success">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 5v14m0 0-5-5m5 5 5-5M5 5h14" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Masuk</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($summary['nilai_beli'] ?? 0) }}</strong>
                            <span class="hpp-kpi-foot">{{ number_format($summary['masuk_count'] ?? 0, 0, ',', '.') }} barang masuk</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-warning">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 19V5m0 0-5 5m5-5 5 5M5 19h14" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Keluar (HPP)</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($summary['nilai_keluar'] ?? 0) }}</strong>
                            <span class="hpp-kpi-foot">{{ number_format($summary['keluar_count'] ?? 0, 0, ',', '.') }} barang keluar</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-primary">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Saldo Akhir</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($summary['nilai_akhir'] ?? 0) }}</strong>
                            <span class="hpp-kpi-foot">{{ number_format($summary['barang_count'] ?? 0, 0, ',', '.') }} barang aktif</span>
                        </div>
                    </article>
                </section>
            @elseif ($activeMode === 'bulanan' && $monthDays !== [])
                <section class="hpp-kpi-grid" aria-label="Total bulanan">
                    <article class="hpp-kpi-card hpp-kpi-success">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 5v14m0 0-5-5m5 5 5-5M5 5h14" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Total Masuk</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($monthTotals['nilai_beli']) }}</strong>
                            <span class="hpp-kpi-foot">{{ number_format($monthTotals['sku_mutasi_total'] ?? 0, 0, ',', '.') }} baris mutasi</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-neutral">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M3 12a9 9 0 1 0 3-6.7M3 4v5h5" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Total Koreksi</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($monthTotals['nilai_koreksi']) }}</strong>
                            <span class="hpp-kpi-foot">Akumulasi nilai</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-warning">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 19V5m0 0-5 5m5-5 5 5M5 19h14" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Total Keluar</span>
                            <strong class="hpp-kpi-value">Rp {{ $formatMoney($monthTotals['nilai_keluar']) }}</strong>
                            <span class="hpp-kpi-foot">Nilai HPP keluar</span>
                        </div>
                    </article>

                    <article class="hpp-kpi-card hpp-kpi-accent">
                        <span class="hpp-kpi-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z" />
                            </svg>
                        </span>
                        <div class="hpp-kpi-copy">
                            <span class="hpp-kpi-label">Multi-Harga</span>
                            <strong class="hpp-kpi-value">{{ number_format($monthTotals['warning_count']) }} SKU</strong>
                            <span class="hpp-kpi-foot">{{ count($monthDays) }} tanggal aktif</span>
                        </div>
                    </article>
                </section>
            @endif
        </div>

        <section class="hpp-audit-panel" aria-labelledby="hpp-audit-panel-title">
            <header id="hpp-audit-panel-heading" class="hpp-audit-panel-heading">
                <h2 id="hpp-audit-panel-title">{{ $panelTitle }}</h2>
                <span class="hpp-audit-count">{{ $panelCount }}</span>
            </header>

            <x-search.filter-bar :action="route('unit-bisnis.stok.hpp-harian')" target="#hpp-audit-results"
                sync-targets="#hpp-audit-panel-heading, #hpp-audit-kpis" search-name="q"
                :search-value="$searchQuery" placeholder="Cari kode atau nama barang..."
                aria-label="Cari kode atau nama barang"
                :reset-url="route('unit-bisnis.stok.hpp-harian', $activeMode === 'bulanan' ? ['mode' => 'bulanan', 'bulan' => $activeMonth] : ['tanggal' => $tanggal])"
                :suggest-endpoint="route('unit-bisnis.stok.hpp-harian.search')" :suggest-min-length="2" :min-length="0"
                :hidden="['mode' => $activeMode]">
                @if ($activeMode === 'bulanan')
                    <label class="sr-only" for="hpp-audit-month">Bulan</label>
                    <input id="hpp-audit-month" class="sf-control" type="month" name="bulan"
                        value="{{ $activeMonth }}" data-filter-label="Bulan"
                        data-ignore-chip-value="{{ $activeMonth }}" aria-label="Filter bulan">
                @else
                    <label class="sr-only" for="hpp-audit-date">Tanggal</label>
                    <input id="hpp-audit-date" class="sf-control" type="date" name="tanggal"
                        value="{{ $tanggal }}" data-filter-label="Tanggal"
                        data-ignore-chip-value="{{ $tanggal }}" aria-label="Filter tanggal">
                @endif

                <label class="sr-only" for="hpp-audit-category">Kategori</label>
                <select id="hpp-audit-category" name="kategori_id" data-filter-label="Kategori"
                    aria-label="Filter kategori">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->getKey() }}" @selected(($filters['kategori_id'] ?? null) === (int) $category->getKey())>
                            {{ $category->nama }}
                        </option>
                    @endforeach
                </select>

                @if ($activeMode === 'harian')
                    <label class="sr-only" for="hpp-audit-view">Tampilan</label>
                    <select id="hpp-audit-view" name="tampilan" data-filter-label="Tampilan"
                        data-ignore-chip-value="semua" aria-label="Filter tampilan">
                        <option value="semua" @selected(($filters['tampilan'] ?? 'semua') === 'semua')>Semua saldo aktif</option>
                        <option value="bermutasi" @selected(($filters['tampilan'] ?? 'semua') === 'bermutasi')>Bermutasi hari ini</option>
                        <option value="peringatan" @selected(($filters['tampilan'] ?? 'semua') === 'peringatan')>Multi-harga</option>
                    </select>
                @endif
            </x-search.filter-bar>

            <div id="hpp-audit-results">
                @if ($activeMode === 'bulanan')
                    @include('unit-bisnis.stok._hpp-monthly-table')
                @else
                    @include('unit-bisnis.stok._hpp-daily-table')
                @endif
            </div>
        </section>

        @include('unit-bisnis.stok._hpp-history-detail')
    </div>
@endsection
