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
        'admin_gu.stok.export',
        'admin_gu.stok.update',
        'admin_gu.stok.delete',
        'recording_gu.stok.read',
    ]);
    $canImportStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.import');
    $canQuickAddBarang = $canImportStok && \App\Support\Authorization\PermissionAccess::allows($u, 'barang.create');
    $canEditStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.update');
    $canDeleteStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.delete');
    $canExportStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.export');
    $canManageLokasi = $canImportStok || $canEditStok;

    $resolvedTab =
        !$canReadStok && $canImportStok
            ? 'import_data_awal'
            : (($activeTab ?? 'stok_saat_ini') === 'saldo_awal'
                ? 'stok_saat_ini'
                : $activeTab ?? 'stok_saat_ini');
    if ($errors->hasAny(['kode', 'nama', 'keterangan']) && $canReadStok) {
        $resolvedTab = 'lokasi_penyimpanan';
    }

    $unitStockPageConfig = [
        'currentTab' => $resolvedTab,
        'defaultDate' => now()->format('Y-m-d'),
        'rackCreateAction' => route('unit-bisnis.lokasi.store'),
        'initialBarangSelectId' => 'unit-initial-barang',
        'initialStockModalOpen' =>
            (($activeTab ?? null) === 'saldo_awal' && $canImportStok) ||
            ($errors->hasAny(['qty', 'tanggal_acuan', 'harga_awal', 'minimum_stok']) && old('_method') !== 'PUT'),
        'initialForm' => [
            'barang_id' => old('barang_id', ''),
            'qty' => old('qty', ''),
            'lokasi_id' => old('lokasi_id', ''),
            'minimum_stok' => old('minimum_stok', ''),
            'harga_awal' => old('harga_awal', ''),
            'tanggal_acuan' => old('tanggal_acuan', now()->format('Y-m-d')),
            'catatan' => old('catatan', ''),
        ],
    ];
@endphp

@section('content')
    <div class="physical-stock-page" x-data="warehouseStockPage(@js($unitStockPageConfig))" @item-selected.window="handleQuickAddItemSelected($event.detail)">
        <header class="physical-stock-header">
            <div>
                <div class="physical-stock-breadcrumb">
                    <span>UNIT BISNIS</span>
                    <span aria-hidden="true">·</span>
                    <strong>{{ $activeUnit?->nama ?? 'Gudang Unit' }}</strong>
                </div>
                <h1>{{ $resolvedTab === 'kartu_stok' ? 'Kartu Stok' : 'Stok Saat Ini' }}</h1>
                <p>
                    @if ($resolvedTab === 'kartu_stok')
                        Pilih barang untuk melihat mutasi masuk, keluar, dan saldo per barang.
                    @else
                        Kelola stok fisik, lokasi penyimpanan, HPP berlaku, dan stok awal pada
                        {{ $activeUnit?->nama ?? 'Gudang Unit' }}.
                    @endif
                </p>
            </div>
            <div class="physical-stock-header-actions">
                @if ($canExportStok)
                    <a href="{{ route('unit-bisnis.stok.export', request()->only(['search', 'q', 'kategori_id', 'lokasi_id', 'status'])) }}"
                        class="physical-stock-export" data-turbo="false">
                        <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                            <polyline points="7 10 12 15 17 10" />
                            <line x1="12" y1="15" x2="12" y2="3" />
                        </svg>
                        Export CSV
                    </a>
                @endif
            </div>
        </header>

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


        <nav class="physical-stock-tabs" role="tablist" aria-label="Bagian stok gudang unit">
            @if ($canReadStok)
                <button id="unit-stock-tab-current" type="button" class="btn" role="tab"
                    aria-controls="unit-stock-panel-current"
                    :aria-selected="currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal'"
                    :class="(currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal') ? 'btn-primary' :
                    'btn-outline'"
                    @click="currentTab='stok_saat_ini'">
                    Stok Saat Ini
                </button>
                <button id="unit-stock-tab-card" type="button" class="btn" role="tab"
                    aria-controls="unit-stock-panel-current" :aria-selected="currentTab === 'kartu_stok'"
                    :class="currentTab === 'kartu_stok' ? 'btn-primary' : 'btn-outline'" @click="currentTab='kartu_stok'">
                    Kartu Stok
                </button>
                <button id="unit-stock-tab-lokasi" type="button" class="btn" role="tab"
                    aria-controls="unit-stock-panel-lokasi" :aria-selected="currentTab === 'lokasi_penyimpanan'"
                    :class="currentTab === 'lokasi_penyimpanan' ? 'btn-primary' : 'btn-outline'"
                    @click="currentTab='lokasi_penyimpanan'">
                    Lokasi / Rak ({{ ($lokasiAllList ?? collect())->count() }})
                </button>
            @endif
        </nav>


        @if ($canManageLokasi)
            <div class="physical-stock-create-toolbar">
                <template x-if="currentTab === 'import_data_awal'">
                    <div>
                        @if ($canReadStok)
                            <button type="button" class="btn btn-outline" @click="currentTab = 'stok_saat_ini'">
                                Kembali ke Stok Saat Ini
                            </button>
                        @endif
                    </div>
                </template>

                <template x-if="currentTab === 'stok_saat_ini'">
                    <div class="physical-stock-create-actions">
                        @if ($canImportStok)
                            <button type="button" class="btn btn-primary" @click="openInitialStockModal()">
                                <svg aria-hidden="true" class="icon-inline" width="16" height="16"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                    <line x1="12" y1="5" x2="12" y2="19" />
                                    <line x1="5" y1="12" x2="19" y2="12" />
                                </svg>
                                Tambah Stok Awal
                            </button>
                            <button type="button" class="btn btn-outline" @click="currentTab = 'import_data_awal'">
                                Impor Stok Awal
                            </button>
                        @endif
                    </div>
                </template>

                <template x-if="currentTab === 'lokasi_penyimpanan'">
                    <div>
                        <button type="button" class="btn btn-primary" @click="openCreateRackModal()">
                            <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2.2">
                                <line x1="12" y1="5" x2="12" y2="19" />
                                <line x1="5" y1="12" x2="19" y2="12" />
                            </svg>
                            Tambah Lokasi / Rak
                        </button>
                    </div>
                </template>
            </div>
        @endif

        @if ($canReadStok)
            @include('unit-bisnis.stok._tab-current')
            @include('unit-bisnis.stok._tab-lokasi')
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
