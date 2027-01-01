@extends('layouts.app')

@section('title', 'Stok Barang Gudang Unit — ' . config('app.name', 'SIGMA'))

@push('styles')
    @vite('resources/css/pages/unit-bisnis/stok/index.css')
    @vite('resources/css/pages/unit-bisnis/stok/realtime.css')
@endpush

@php
    $u = auth()->user();
    $canReadStok = \App\Support\Authorization\PermissionAccess::allows($u, [
        'admin_gu.stok.read',
        'admin_gu.stok.update',
        'admin_gu.stok.delete',
        'recording_gu.stok.read',
    ]);
    $canImportStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.import');
    $canQuickAddBarang = $canImportStok && \App\Support\Authorization\PermissionAccess::allows($u, 'barang.create');
    $canEditStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.update');
    $canDeleteStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.delete');
    $canAccessPengajuan = \App\Support\Authorization\PermissionAccess::allows($u, [
        'admin_gu.stok.read',
        'admin_gu.stok.update',
    ]);
    $requestedTab = $activeTab ?? 'stok_saat_ini';
    $resolvedTab =
        !$canReadStok && $canImportStok
            ? 'import_data_awal'
            : (in_array($requestedTab, ['saldo_awal', 'kartu_stok', 'lokasi_penyimpanan'], true)
                ? 'stok_saat_ini'
                : $requestedTab);

    $unitStockPageConfig = [
        'currentTab' => $resolvedTab,
        'defaultDate' => now()->format('Y-m-d'),
        'detailSheetName' => 'unit-stock-detail',
        'initialBarangSelectId' => 'unit-initial-barang',
        'initialStockModalOpen' =>
            (($activeTab ?? null) === 'saldo_awal' && $canImportStok) ||
            ($errors->hasAny(['qty', 'tanggal_acuan', 'harga_awal', 'minimum_stok']) && old('_method') !== 'PUT'),
        'initialForm' => [
            'barang_id' => old('barang_id', ''),
            'qty' => old('qty', ''),
            'minimum_stok' => old('minimum_stok', ''),
            'harga_awal' => old('harga_awal', ''),
            'tanggal_acuan' => old('tanggal_acuan', now()->format('Y-m-d')),
            'catatan' => old('catatan', ''),
        ],
    ];
@endphp

@section('content')
    <div class="physical-stock-page" x-data="warehouseStockPage(@js($unitStockPageConfig))" @item-selected.window="handleQuickAddItemSelected($event.detail)"
        @quick-add-closed.window="handleQuickAddClosed($event.detail)">
        <x-ui.page-header title="Stok Saat Ini" subtitle="Saldo fisik, HPP berlaku, dan nilai persediaan pada unit ini."
            :badge="$activeUnit?->nama">
            @if (($canImportStok || $canAccessPengajuan) && $canReadStok)
                <x-slot:actions>
                    <div class="unit-stock-page-actions" x-show="currentTab === 'stok_saat_ini'" x-cloak>
                        @if ($canAccessPengajuan)
                            <a href="{{ route('unit-bisnis.admin-gu.rekomendasi.index') }}"
                                class="sigma-btn sigma-btn-secondary">
                                Pengajuan Barang
                            </a>
                        @endif
                        @if ($canImportStok)
                            <button type="button" class="sigma-btn sigma-btn-primary" @click="openInitialStockModal()">
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none"
                                    stroke="currentColor" stroke-width="2.2">
                                    <line x1="12" y1="5" x2="12" y2="19" />
                                    <line x1="5" y1="12" x2="19" y2="12" />
                                </svg>
                                Tambah Stok Awal
                            </button>
                            <button type="button" class="sigma-btn sigma-btn-secondary"
                                @click="currentTab = 'import_data_awal'">
                                Impor Stok Awal
                            </button>
                        @endif
                    </div>
                    @if ($canImportStok)
                        <div class="unit-stock-page-actions" x-show="currentTab === 'import_data_awal'" x-cloak>
                            <button type="button" class="sigma-btn sigma-btn-secondary"
                                @click="currentTab = 'stok_saat_ini'">
                                Kembali ke Stok Saat Ini
                            </button>
                        </div>
                    @endif
                </x-slot:actions>
            @endif
        </x-ui.page-header>

        @if (session('success'))
            <div class="physical-stock-alert is-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="physical-stock-alert is-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="physical-stock-alert is-error" role="alert">
                <strong>Periksa kembali input:</strong> {{ $errors->first() }}
            </div>
        @endif

        @if ($canReadStok)
            @include('unit-bisnis.stok._tab-current')
        @endif

        @include('unit-bisnis.stok._modals')

        @if ($canImportStok)
            @include('unit-bisnis.stok._tab-import')
        @endif

        @if ($canQuickAddBarang)
            @include('components.quick-add-modal', [
                'kategoriList' => $kategoriList ?? null,
                'satuanList' => $satuanList ?? null,
                'unitBisnisId' => $activeUnit?->id,
                'scope' => 'unit_bisnis',
            ])
        @endif
    </div>
@endsection
