@extends('layouts.app')

@section('title', 'Stok & Import Data Awal Gudang Store — SIGMA Armada')
@section('mobile_title', 'Stok Store')

@push('styles')
    @vite('resources/css/pages/store/stok/index.css')
@endpush

@php
    $authUser = auth()->user();
    $canReadStoreStok = \App\Support\Authorization\PermissionAccess::allows($authUser, [
        'store_stok.read',
        'store.read',
    ]);
    $canCreateStoreStok = \App\Support\Authorization\PermissionAccess::allows($authUser, 'store_stok.create');
    $canQuickAddBarang =
        $canCreateStoreStok && \App\Support\Authorization\PermissionAccess::allows($authUser, 'barang.create');
    $canImportStoreStok = \App\Support\Authorization\PermissionAccess::allows($authUser, [
        'store_stok.create',
        'stok_awal.import',
    ]);
    $resolvedTab = !$canReadStoreStok && $canImportStoreStok ? 'import_data_awal' : $activeTab ?? 'stok_saat_ini';
    if ($errors->hasAny(['kode', 'nama', 'keterangan']) && $canReadStoreStok) {
        $resolvedTab = 'lokasi_penyimpanan';
    }
    $storeStockPageConfig = [
        'currentTab' => $resolvedTab,
        'defaultDate' => now()->format('Y-m-d'),
        'rackCreateAction' => route('store.lokasi.store'),
        'initialBarangSelectId' => 'store-initial-barang',
        'initialStockModalOpen' => $errors->hasAny(['qty', 'tanggal_acuan', 'minimum_stok', 'harga_awal']),
        'initialForm' => [
            'barang_id' => old('barang_id', ''),
            'qty' => old('qty', ''),
            'harga_awal' => old('harga_awal', ''),
            'lokasi_id' => old('lokasi_id', ''),
            'minimum_stok' => old('minimum_stok', ''),
            'tanggal_acuan' => old('tanggal_acuan', now()->format('Y-m-d')),
            'catatan' => old('catatan', ''),
        ],
    ];
@endphp

@section('content')
    <div class="store-stock-page" x-data="warehouseStockPage(@js($storeStockPageConfig))" @item-selected.window="handleQuickAddItemSelected($event.detail)"
        @quick-add-closed.window="handleQuickAddClosed($event.detail)">
        <header class="store-stock-header" :class="{ 'is-import-mode': currentTab === 'import_data_awal' }">
            <div class="store-stock-header-copy">
                <h1>Stok Gudang Store</h1>
                <p class="store-stock-description">
                    Pantau saldo stok real-time, kelola lokasi rak, dan impor stok awal.
                </p>
            </div>

            @if ($canCreateStoreStok || $canImportStoreStok)
                <div class="store-stock-create-toolbar"
                    :class="{ 'is-import-mode': currentTab === 'import_data_awal' }">
                    <template x-if="currentTab === 'import_data_awal'">
                        <div class="ssi-back-bar">
                            @if ($canReadStoreStok)
                                <button type="button" class="btn btn-outline ssi-back-btn"
                                    @click="currentTab = 'stok_saat_ini'">
                                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24"
                                        fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"
                                        stroke-linejoin="round">
                                        <path d="m15 18-6-6 6-6" />
                                    </svg>
                                    <span class="ssi-back-label-desktop">Kembali ke Stok Real-Time</span>
                                    <span class="ssi-back-label-mobile">Kembali</span>
                                </button>
                            @endif
                            <span class="ssi-mobile-page-title">Impor Stok Awal</span>
                        </div>
                    </template>

                    <template x-if="currentTab === 'stok_saat_ini'">
                        <div class="store-stock-create-actions">
                            @if ($canCreateStoreStok)
                                <button type="button" class="btn btn-primary" @click="openInitialStockModal()">
                                    <svg aria-hidden="true" class="icon-inline" width="16" height="16"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <line x1="12" y1="5" x2="12" y2="19" />
                                        <line x1="5" y1="12" x2="19" y2="12" />
                                    </svg>
                                    Tambah Stok Awal
                                </button>
                            @endif
                            @if ($canImportStoreStok)
                                <button type="button" class="btn btn-outline" @click="currentTab = 'import_data_awal'">
                                    Impor Stok Awal
                                </button>
                            @endif
                        </div>
                    </template>

                    <template x-if="currentTab === 'lokasi_penyimpanan'">
                        <div class="store-stock-create-actions store-stock-create-actions--single">
                            @if ($canCreateStoreStok)
                                <button type="button" class="btn btn-primary" @click="openCreateRackModal()">
                                    <svg aria-hidden="true" class="icon-inline" width="16" height="16"
                                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                                        <line x1="12" y1="5" x2="12" y2="19" />
                                        <line x1="5" y1="12" x2="19" y2="12" />
                                    </svg>
                                    Tambah Rak
                                </button>
                            @endif
                        </div>
                    </template>
                </div>
            @endif
        </header>

        @if (session('success'))
            <div class="store-stock-alert is-success" role="status">{{ session('success') }}</div>
        @endif
        @if (session('error'))
            <div class="store-stock-alert is-error" role="alert">{{ session('error') }}</div>
        @endif
        @if ($errors->any())
            <div class="store-stock-alert is-error" role="alert">
                <strong>Periksa kembali input:</strong> {{ $errors->first() }}
            </div>
        @endif


        <nav class="store-stock-tabs" :class="{ 'is-import-mode': currentTab === 'import_data_awal' }" role="tablist"
            aria-label="Bagian stok gudang">
            @if ($canReadStoreStok)
                <button id="store-stock-tab-current" type="button" class="btn" role="tab"
                    aria-controls="store-stock-panel-current"
                    :aria-selected="currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal'"
                    :class="(currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal') ? 'btn-primary' :
                    'btn-outline'"
                    @click="currentTab='stok_saat_ini'">
                    Stok Real-Time
                </button>
                <button id="store-stock-tab-lokasi" type="button" class="btn" role="tab"
                    aria-controls="store-stock-panel-lokasi" :aria-selected="currentTab === 'lokasi_penyimpanan'"
                    :class="currentTab === 'lokasi_penyimpanan' ? 'btn-primary' : 'btn-outline'"
                    @click="currentTab='lokasi_penyimpanan'">
                    Lokasi / Rak ({{ $lokasiAllList->count() }})
                </button>
            @endif
        </nav>

        @if ($canReadStoreStok)
            @include('store.stok._tab-current')
            @include('store.stok._tab-lokasi')
        @endif

        @include('store.stok._modals')


        @if ($canImportStoreStok)
            @include('store.stok._tab-import')
        @endif

        @if ($canQuickAddBarang)
            @include('components.quick-add-modal', [
                'kategoriList' => $kategoriList ?? null,
                'satuanList' => $satuanList ?? null,
                'unitBisnisId' => $activeUnit?->id,
                'scope' => 'store',
            ])
        @endif
    </div>
@endsection
