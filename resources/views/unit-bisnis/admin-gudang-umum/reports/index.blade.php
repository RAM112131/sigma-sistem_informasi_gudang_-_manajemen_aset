@extends('layouts.app')

@php
    $tabs = [
        'mutasi' => 'Rekap Persediaan & HPP',
        'pengeluaran_matrix' => 'Rekap Pengeluaran Matrix',
        'matriks' => 'Rekap per Area / Pemakai',
        'pemasukan' => 'Rekap Pembelian & Penerimaan',
        'selisih' => 'Rekap Opname & Selisih',
    ];
    $pageTitle = $tabs[$filters['tab']] ?? $tabs['mutasi'];
    $tabDescriptions = [
        'mutasi' => 'Saldo, pergerakan barang, HPP unit, dan nilai persediaan per periode.',
        'pengeluaran_matrix' =>
            'Matriks pengeluaran harian (01–31) per barang lengkap dengan drill-down dokumen sumber.',
        'matriks' => 'Ringkasan pemakaian barang menurut area atau divisi pada periode terpilih.',
        'pemasukan' => 'Penerimaan dari Store dan supplier: daftar dokumen, rekap supplier, dan matrix 01–31.',
        'selisih' => 'Selisih opname yang diterapkan serta catatan barang rusak dari penerimaan.',
    ];
    $pageDescription = $tabDescriptions[$filters['tab']] ?? $tabDescriptions['mutasi'];
@endphp

@section('title', $pageTitle . ' — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Rekap GU')

@section('content')
    @php
        $queryFilters = array_filter($filters, static fn(mixed $value): bool => $value !== null && $value !== '');
        $formatQty = static fn(mixed $value): string => rtrim(
            rtrim(number_format((float) $value, 3, ',', '.'), '0'),
            ',',
        );
        $formatMoney = static fn(mixed $value): string => ((float) $value < 0 ? '-Rp ' : 'Rp ') .
            number_format(abs((float) $value), 0, ',', '.');
        $numberClass = static fn(mixed $value): string => 'tabular-nums text-right ' .
            ((float) $value === 0.0 ? 'text-slate-400' : 'text-slate-700');
    @endphp

    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/reports/index.css')
    @endpush

    <div class="report-dashboard mx-auto max-w-[1600px] pb-10">
        <header
            class="report-surface report-page-header flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6 xl:flex-row xl:items-end xl:justify-between">
            <div class="min-w-0">
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span
                        class="report-context-badge rounded-full bg-[#145C54]/10 px-3 py-1 text-[11px] font-bold uppercase tracking-wide text-[#145C54]">Gudang
                        Umum · Rekap &amp; Laporan</span>
                    <span
                        class="report-status-badge rounded-full px-3 py-1 text-xs font-semibold {{ ($isClosedPeriod ?? false) ? 'is-closed' : '' }}">{{ $reportStatus }}</span>
                </div>
                <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $pageTitle }}</h1>
                <p class="report-location mt-1 text-sm text-slate-600">
                    {{ $activeUnit->nama ?? 'Unit Bisnis' }} <span class="mx-1 text-slate-300">·</span>
                    {{ $periodLabel }}
                </p>
                <p class="report-description mt-1 max-w-3xl text-xs leading-relaxed text-slate-500">
                    {{ $pageDescription }} Ringkasan hanya membaca transaksi terverifikasi dan penyesuaian opname
                    yang sudah diterapkan.
                </p>
            </div>
            <div class="report-actions flex flex-wrap gap-2">
                @can('admin_gu.laporan.export')
                    <a href="{{ route('unit-bisnis.admin-gu.laporan.export-center') }}"
                        class="report-action report-action-secondary inline-flex min-h-11 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                        Pusat Ekspor
                    </a>
                    <a href="{{ route('unit-bisnis.admin-gu.laporan.export-excel', $queryFilters) }}"
                        class="report-action report-action-secondary inline-flex min-h-11 items-center justify-center rounded-lg border border-[#145C54] bg-white px-4 text-sm font-semibold text-[#145C54] transition hover:bg-[#145C54]/5 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#145C54]/40">
                        Unduh Excel
                    </a>
                    <a href="{{ route('unit-bisnis.admin-gu.laporan.export-pdf', $queryFilters) }}"
                        class="report-action report-action-primary inline-flex min-h-11 items-center justify-center rounded-lg bg-[#145C54] px-4 text-sm font-semibold text-white transition hover:bg-[#0F4740] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#145C54]/40">
                        Cetak PDF Resmi
                    </a>
                @endcan
            </div>
        </header>

        <x-search.filter-bar :action="route('unit-bisnis.admin-gu.laporan.index')" target="#gu-reports-results" :search-value="$filters['search']"
            placeholder="Cari kode / nama SKU..." aria-label="Cari kode atau nama SKU" :reset-url="route('unit-bisnis.admin-gu.laporan.index', [
                'tab' => $filters['tab'],
                'period' => $filters['period'],
                'matrix_mode' => $filters['matrix_mode'],
            ])" :hidden="array_filter([
                'tab' => $filters['tab'],
                'view' => $filters['view'] ?? null,
                'matrix_mode' => $filters['matrix_mode'],
                'source_type' => $filters['source_type'],
            ])">
            <label class="sr-only" for="report-period-filter">Periode laporan</label>
            <input id="report-period-filter" type="month" name="period" value="{{ $filters['period'] }}" required
                data-filter-label="Periode" aria-label="Periode laporan">

            <label class="sr-only" for="report-category-filter">Kategori barang</label>
            <select id="report-category-filter" name="category_id" data-filter-label="Kategori"
                aria-label="Kategori barang">
                <option value="">Semua kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->getKey() }}" @selected($filters['category_id'] === (int) $category->getKey())>{{ $category->nama }}
                    </option>
                @endforeach
            </select>

            @if ($filters['tab'] === 'pengeluaran_matrix' && isset($divisions) && $divisions->isNotEmpty())
                <label class="sr-only" for="report-division-filter">Area / Pemakai</label>
                <select id="report-division-filter" name="division_id" data-filter-label="Area"
                    aria-label="Area atau pemakai">
                    <option value="">Semua area</option>
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id_divisi_peminta }}" @selected(($filters['division_id'] ?? null) === (int) $division->id_divisi_peminta)>
                            {{ $division->nama }}
                        </option>
                    @endforeach
                </select>
            @endif
        </x-search.filter-bar>

        <div id="gu-reports-results">
            @if (isset($usageBreakdown) && $usageBreakdown->isNotEmpty())
                <section class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
                    @foreach ($usageBreakdown as $usage)
                        <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                            <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                {{ str_replace('_', ' ', $usage->kategori) }}</p>
                            <p class="mt-1 text-base font-bold text-slate-900">{{ $formatMoney($usage->total_nilai) }}</p>
                            <p class="text-xs text-slate-500">Qty: {{ $formatQty($usage->total_qty) }}</p>
                        </div>
                    @endforeach
                </section>
            @endif

            <nav class="report-tabs overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm"
                aria-label="Tab laporan">
                <div class="report-tabs-list flex min-w-max gap-1 p-1.5" role="tablist">
                    @foreach ($tabs as $tab => $label)
                        <a href="{{ route('unit-bisnis.admin-gu.laporan.index', [...$queryFilters, 'tab' => $tab]) }}"
                            role="tab" aria-selected="{{ $filters['tab'] === $tab ? 'true' : 'false' }}"
                            class="report-tab inline-flex min-h-11 items-center rounded-lg px-4 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#145C54]/40 {{ $filters['tab'] === $tab ? 'bg-[#145C54] text-white' : 'text-slate-600 hover:bg-slate-100 hover:text-[#145C54]' }}">
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </nav>

            <main class="report-main min-w-0">
                @switch($filters['tab'])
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
