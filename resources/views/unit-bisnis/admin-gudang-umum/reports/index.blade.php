@extends('layouts.app')

@php
    $webTabs = [
        'mutasi' => 'Stok & HPP',
        'pembelian' => 'Pembelian / Masuk',
        'pengeluaran' => 'Pengeluaran / Keluar',
    ];
    $activeTab = array_key_exists($filters['tab'], $webTabs) ? $filters['tab'] : 'mutasi';
@endphp

@section('title', 'Rekap & Laporan — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Rekap GU')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/reports/index.css')
@endpush

@section('content')
    @php
        $tabBaseFilters = array_filter([
            'period' => $filters['period'] ?? null,
            'search' => $filters['search'] ?? null,
            'category_id' => $filters['category_id'] ?? null,
        ], static fn(mixed $value): bool => $value !== null && $value !== '');

        $formatQty = static fn(mixed $value): string => rtrim(
            rtrim(number_format((float) $value, 3, ',', '.'), '0'),
            ',',
        );
        $formatMoney = static fn(mixed $value): string => ((float) $value < 0 ? '-Rp ' : 'Rp ') .
            number_format(abs((float) $value), 0, ',', '.');
        $numClass = static fn(mixed $value): string => 'is-num' . ((float) $value === 0.0 ? ' is-zero' : '');
        $signedClass = static function (mixed $value): string {
            $num = (float) $value;
            if ($num > 0) {
                return 'is-num is-pos';
            }
            if ($num < 0) {
                return 'is-num is-neg';
            }
            return 'is-num is-zero';
        };
    @endphp

    <div class="rp-page">
        <header class="rp-header">
            <div class="rp-header-copy">
                <div class="rp-header-meta">
                    <span class="rp-badge rp-badge--unit">{{ $activeUnit->nama ?? 'Gudang Umum' }} · {{ $periodLabel }}</span>
                    <span class="rp-badge {{ ($isClosedPeriod ?? false) ? 'rp-badge--closed' : 'rp-badge--open' }}">
                        {{ $reportStatus }}
                    </span>
                </div>
                <h1 class="rp-header-title">Rekap &amp; Laporan Gudang</h1>
                <p class="rp-header-sub">Ringkasan stok, pembelian, dan pengeluaran dari transaksi selesai.</p>
            </div>
            <div class="rp-header-actions">
                @can('admin_gu.laporan.export')
                    <div class="rp-dropdown" x-data="{ open: false }" @click.outside="open = false"
                        @keydown.escape.window="open = false">
                        <button type="button" class="rp-btn rp-btn--outline" @click="open = !open"
                            :aria-expanded="open ? 'true' : 'false'" aria-haspopup="menu">
                            Unduh Excel <span aria-hidden="true">▾</span>
                        </button>
                        <div class="rp-dropdown-menu" x-show="open" x-cloak x-transition.opacity.duration.120ms role="menu">
                            <a role="menuitem"
                                href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', [...$tabBaseFilters, 'tab' => 'mutasi']) }}">
                                <strong>Stok Bulanan</strong>
                                <span>Awal, masuk, keluar, retur, opname &amp; HPP</span>
                            </a>
                            <a role="menuitem"
                                href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', [...$tabBaseFilters, 'tab' => 'pengeluaran_matrix', 'matrix_mode' => 'qty']) }}">
                                <strong>Rekap Pengeluaran Matrix (01–31)</strong>
                                <span>Format Excel harian per barang</span>
                            </a>
                            <a role="menuitem"
                                href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', [...$tabBaseFilters, 'tab' => 'pemasukan', 'view' => 'matrix', 'matrix_mode' => 'qty']) }}">
                                <strong>Rekap Pembelian Matrix (01–31)</strong>
                                <span>Barang masuk Store &amp; supplier</span>
                            </a>
                            <a role="menuitem"
                                href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', [...$tabBaseFilters, 'tab' => 'matriks', 'matrix_mode' => 'qty']) }}">
                                <strong>Pemakaian per Divisi</strong>
                                <span>Bersih (keluar − retur layak)</span>
                            </a>
                            <a role="menuitem"
                                href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', [...$tabBaseFilters, 'tab' => 'selisih']) }}">
                                <strong>Opname &amp; Barang Rusak</strong>
                                <span>Selisih opname &amp; retur status rusak</span>
                            </a>
                        </div>
                    </div>
                    <a href="{{ route('unit-bisnis.admin-gu.laporan.export-pdf', [...$tabBaseFilters, 'tab' => 'mutasi']) }}"
                        class="rp-btn rp-btn--primary">
                        Cetak PDF
                    </a>
                @endcan
            </div>
        </header>

        <x-search.filter-bar :action="route('unit-bisnis.admin-gu.laporan.index')" target="#gu-reports-results" :search-value="$filters['search']"
            placeholder="Cari kode / nama barang..." aria-label="Cari kode atau nama barang"
            :reset-url="route('unit-bisnis.admin-gu.laporan.index', ['tab' => $activeTab, 'period' => $filters['period']])"
            :hidden="['tab' => $activeTab]">
            <label class="sr-only" for="report-period-filter">Periode laporan</label>
            <input id="report-period-filter" type="month" name="period" value="{{ $filters['period'] }}" required
                data-filter-label="Periode" aria-label="Periode laporan">

            <label class="sr-only" for="report-category-filter">Kategori barang</label>
            <select id="report-category-filter" name="category_id" data-filter-label="Kategori"
                aria-label="Kategori barang">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->getKey() }}" @selected($filters['category_id'] === (int) $category->getKey())>
                        {{ $category->nama }}
                    </option>
                @endforeach
            </select>

            @if ($activeTab === 'pembelian')
                <label class="sr-only" for="report-source-filter">Sumber penerimaan</label>
                <select id="report-source-filter" name="source_type" data-filter-label="Sumber"
                    aria-label="Sumber penerimaan">
                    <option value="">Semua sumber</option>
                    <option value="store" @selected(($filters['source_type'] ?? null) === 'store')>Tamanhati Store</option>
                    <option value="direct_purchase" @selected(($filters['source_type'] ?? null) === 'direct_purchase')>Supplier Umum</option>
                </select>
            @endif

            @if ($activeTab === 'pengeluaran' && isset($divisions) && $divisions->isNotEmpty())
                <label class="sr-only" for="report-division-filter">Divisi penerima</label>
                <select id="report-division-filter" name="division_id" data-filter-label="Divisi"
                    aria-label="Divisi penerima">
                    <option value="">Semua divisi</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id_divisi_peminta }}" @selected(($filters['division_id'] ?? null) === (int) $division->id_divisi_peminta)>
                            {{ $division->nama }}
                        </option>
                    @endforeach
                </select>
            @endif
        </x-search.filter-bar>

        <div id="gu-reports-results">
            @if (isset($periodHasTransactions) && !$periodHasTransactions)
                <div class="rp-alert" role="status">
                    <span>
                        Belum ada transaksi di <strong>{{ $periodLabel }}</strong> untuk
                        <strong>{{ $activeUnit->nama ?? 'unit ini' }}</strong>.
                        @if (!empty($latestActivePeriodLabel))
                            Data terakhir tercatat pada <strong>{{ $latestActivePeriodLabel }}</strong>.
                        @endif
                    </span>
                    @if (!empty($latestActivePeriod))
                        <a class="rp-alert-link"
                            href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$tabBaseFilters, 'tab' => $activeTab, 'period' => $latestActivePeriod]) }}">
                            Lihat {{ $latestActivePeriodLabel }} →
                        </a>
                    @endif
                </div>
            @endif

            <nav class="rp-tabs" aria-label="Tab laporan">
                <div class="rp-tabs-list" role="tablist">
                    @foreach ($webTabs as $tabKey => $tabLabel)
                        <a href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$tabBaseFilters, 'tab' => $tabKey]) }}"
                            role="tab" aria-selected="{{ $activeTab === $tabKey ? 'true' : 'false' }}"
                            class="rp-tab">
                            {{ $tabLabel }}
                        </a>
                    @endforeach
                </div>
            </nav>

            <main class="rp-main">
                @switch($filters['tab'])
                    @case('pembelian')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pembelian')
                    @break

                    @case('pengeluaran')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pengeluaran')
                    @break

                    @case('pengeluaran_matrix')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pengeluaran-matrix')
                    @break

                    @case('matriks')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-matriks')
                    @break

                    @case('pemasukan')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pemasukan')
                    @break

                    @case('selisih')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-selisih')
                    @break

                    @default
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-mutasi')
                @endswitch
            </main>
        </div>
    </div>
@endsection
