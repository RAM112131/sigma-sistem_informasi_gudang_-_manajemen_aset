@extends('layouts.app')

@php
    $webTabs = [
        'mutasi' => 'Laporan Persediaan',
        'pemasukan' => 'Rekap Penerimaan',
        'matriks' => 'Rekap Pemakaian',
        'selisih' => 'Stok Opname',
    ];
    $tabTitles = [
        'mutasi' => 'Laporan Persediaan',
        'pemasukan' => 'Rekap Penerimaan',
        'matriks' => 'Rekap Pemakaian per Divisi',
        'selisih' => 'Laporan Stok Opname',
    ];
    $tabSubtitles = [
        'mutasi' => 'Saldo awal, masuk, keluar, qty kembali, HPP historis, dan nilai akhir persediaan',
        'pemasukan' => 'Ringkasan penerimaan per barang & rekap harian 01–31',
        'matriks' => 'Pemakaian bersih per divisi & rekap pengeluaran harian 01–31',
        'selisih' => 'Perbandingan stok sistem vs fisik, hasil selisih (Kurang / Lebih / Sesuai), nilai dampak, dan status persetujuan',
    ];
    $activeTab = array_key_exists($filters['tab'], $webTabs) ? $filters['tab'] : 'mutasi';
    if ($activeTab === 'pengeluaran_matrix') {
        $activeTab = 'matriks';
    }
    $activeTitle = $tabTitles[$activeTab] ?? $tabTitles['mutasi'];
    $activeSubtitle = $tabSubtitles[$activeTab] ?? $tabSubtitles['mutasi'];
    $exportTabMap = [
        'mutasi' => 'mutasi',
        'pemasukan' => 'pemasukan',
        'matriks' => 'matriks',
        'selisih' => 'selisih',
    ];
    $currentExportTab = $filters['tab'] === 'pengeluaran_matrix'
        ? 'pengeluaran_matrix'
        : ($exportTabMap[$activeTab] ?? 'mutasi');
    $currentExportView = $activeTab === 'pemasukan' ? ($filters['view'] ?? 'supplier') : null;
    $excelHint = match ($activeTab) {
        'pemasukan' => 'Ringkasan Barang, Penerimaan Harian & sheet per tanggal (01–31)',
        'matriks' => 'Ringkasan Rekap & sheet Per Divisi per tanggal (01–31)',
        default => $activeTitle,
    };
@endphp

@section('title', 'Laporan Gudang Umum — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Laporan GU')

@push('styles')
    @vite('resources/css/pages/store/laporan/index.css')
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

    <header class="laporan-page-header">
        <h1 class="laporan-page-title">Laporan Gudang Umum</h1>
    </header>

    <section class="laporan-page gu-laporan-page" data-gu-laporan-root
        x-data="guLaporanPage({ initialUrl: @js(request()->fullUrl()) })"
        @click.capture="handleNavClick($event)">
        <div class="laporan-toolbar" data-gu-laporan-toolbar>
            <div class="laporan-toolbar-top">
                <form method="GET" action="{{ route('unit-bisnis.admin-gu.laporan.index') }}"
                    class="laporan-period-field" @submit.prevent>
                    <input type="hidden" name="tab" value="{{ $activeTab }}">
                    @if (!empty($filters['search']))
                        <input type="hidden" name="search" value="{{ $filters['search'] }}">
                    @endif
                    @if (!empty($filters['category_id']))
                        <input type="hidden" name="category_id" value="{{ $filters['category_id'] }}">
                    @endif
                    @if ($currentExportView !== null)
                        <input type="hidden" name="view" value="{{ $currentExportView }}">
                    @endif
                    <label class="sr-only" for="laporan-periode">Periode laporan</label>
                    <input id="laporan-periode" type="month" name="period"
                        class="form-control laporan-period-input" value="{{ $filters['period'] }}"
                        max="{{ now()->format('Y-m') }}" @change="handlePeriodChange($event)" required>
                </form>

                <div class="laporan-tabs" role="tablist" aria-label="Jenis laporan">
                    @foreach ($webTabs as $tabKey => $tabLabel)
                        <a href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$tabBaseFilters, 'tab' => $tabKey]) }}"
                            class="laporan-tab{{ $activeTab === $tabKey ? ' is-active' : '' }}" role="tab"
                            aria-selected="{{ $activeTab === $tabKey ? 'true' : 'false' }}">
                            {{ $tabLabel }}
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="laporan-toolbar-actions">
                @can('admin_gu.laporan.export')
                    <div class="laporan-export-area">
                        <a class="btn btn-primary laporan-export-toggle"
                            data-turbo="false"
                            title="{{ $excelHint }}"
                            href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', array_filter([...$tabBaseFilters, 'tab' => $currentExportTab, 'view' => $currentExportView, 'movement' => $activeTab === 'mutasi' ? ($filters['movement'] ?? null) : null, 'matrix_mode' => $filters['matrix_mode'] ?? 'qty'])) }}">
                            <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none"
                                stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                                stroke-linejoin="round">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                <path d="m7 10 5 5 5-5" />
                                <path d="M12 15V3" />
                            </svg>
                            <span>Export Excel</span>
                        </a>
                    </div>
                @endcan
            </div>
        </div>

        <section class="card laporan-preview-panel" aria-label="Pratinjau laporan"
            :class="{ 'is-loading': loading }" :aria-busy="loading ? 'true' : 'false'">
            <div class="laporan-preview-heading" data-gu-laporan-heading>
                <div class="laporan-preview-copy">
                    <h2 class="laporan-preview-title">{{ $activeTitle }}</h2>
                    <p class="laporan-preview-meta">{{ $activeSubtitle }} · Unit {{ $activeUnit->nama ?? 'Gudang Umum' }}</p>
                </div>
                <span class="laporan-sheet-badge">{{ $periodLabel }}</span>
            </div>

            <div class="gu-laporan-error" x-show="errorMessage" x-cloak role="alert">
                <span x-text="errorMessage"></span>
                <button type="button" class="btn btn-outline btn-sm" @click="retry()">Coba lagi</button>
            </div>

            <div class="gu-laporan-filter-wrap" data-gu-laporan-filter>
                <x-search.filter-bar :action="route('unit-bisnis.admin-gu.laporan.index')" target="#gu-laporan-results"
                    :search-value="$filters['search']" placeholder="Cari kode / nama barang..."
                    aria-label="Cari kode atau nama barang"
                    :reset-url="route('unit-bisnis.admin-gu.laporan.index', array_filter(['tab' => $activeTab, 'period' => $filters['period'], 'view' => $currentExportView]))"
                    :hidden="array_filter(['tab' => $activeTab, 'period' => $filters['period'], 'view' => $currentExportView, 'matrix_mode' => $filters['matrix_mode'] ?? null])">
                    <label class="sr-only" for="gu-report-category">Kategori barang</label>
                    <select id="gu-report-category" name="category_id" data-filter-label="Kategori"
                        aria-label="Kategori barang">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->getKey() }}" @selected($filters['category_id'] === (int) $category->getKey())>
                                {{ $category->nama }}
                            </option>
                        @endforeach
                    </select>

                    @if ($activeTab === 'mutasi')
                        <label class="sr-only" for="gu-report-movement">Status pergerakan barang</label>
                        <select id="gu-report-movement" name="movement" data-filter-label="Pergerakan"
                            aria-label="Status pergerakan barang">
                            <option value="">Semua barang</option>
                            <option value="moving" @selected(($filters['movement'] ?? null) === 'moving')>Ada pergerakan</option>
                            <option value="dead_stock" @selected(($filters['movement'] ?? null) === 'dead_stock')>Tidak bergerak</option>
                        </select>
                    @endif

                    @if ($activeTab === 'pemasukan')
                        <label class="sr-only" for="gu-report-source">Sumber pemasukan</label>
                        <select id="gu-report-source" name="source_type" data-filter-label="Sumber"
                            aria-label="Sumber pemasukan">
                            <option value="">Semua sumber</option>
                            <option value="store" @selected(($filters['source_type'] ?? null) === 'store')>Store</option>
                            <option value="direct_purchase" @selected(($filters['source_type'] ?? null) === 'direct_purchase')>Supplier</option>
                        </select>
                    @endif
                </x-search.filter-bar>
            </div>

            <div id="gu-laporan-results">
                @switch($filters['tab'])
                    @case('pemasukan')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pemasukan')
                    @break

                    @case('matriks')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-matriks')
                    @break

                    @case('selisih')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-selisih')
                    @break

                    @case('pembelian')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pembelian')
                    @break

                    @case('pengeluaran')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pengeluaran')
                    @break

                    @case('pengeluaran_matrix')
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-pengeluaran-matrix')
                    @break

                    @default
                        @include('unit-bisnis.admin-gudang-umum.reports._tab-mutasi')
                @endswitch
            </div>
        </section>
    </section>
@endsection
