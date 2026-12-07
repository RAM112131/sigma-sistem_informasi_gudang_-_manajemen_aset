@extends('layouts.app')

@section('title', 'Stok Barang Gudang Unit — ' . config('app.name', 'SIGMA'))

@push('styles')
    @vite('resources/css/pages/unit-bisnis/stok/index.css')
@endpush

@php
    $u = auth()->user();
    $canReadStok = \App\Support\Authorization\PermissionAccess::allows($u, [
        'admin_gu.stok.read',
        'recording_gu.stok.read',
    ]);
    $canImportStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.import');
    $canEditStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.update');
    $canDeleteStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.delete');
    $canExportStok = \App\Support\Authorization\PermissionAccess::allows($u, 'admin_gu.stok.export');
@endphp



@section('content')
    <div x-data="{
        currentTab: '{{ !$canReadStok && $canImportStok ? 'import_data_awal' : $activeTab ?? 'stok_saat_ini' }}',
        stockCardOpen: false,
        stockCardLoading: false,
        stockCardError: '',
        stockCard: null,
        unitInitialStockModalOpen: {{ $errors->hasAny(['qty', 'tanggal_acuan', 'harga_awal', 'minimum_stok']) && old('_method') !== 'PUT' ? 'true' : 'false' }},
        unitInitialStockForm: {
            barang_id: '{{ old('barang_id', '') }}',
            qty: '{{ old('qty', '') }}',
            minimum_stok: '{{ old('minimum_stok', '') }}',
            harga_awal: '{{ old('harga_awal', '') }}',
            tanggal_acuan: '{{ old('tanggal_acuan', now()->format('Y-m-d')) }}',
            catatan: '{{ old('catatan', '') }}'
        },
        openUnitInitialStockModal() {
            this.unitInitialStockModalOpen = true;
        },
        closeUnitInitialStockModal() {
            this.unitInitialStockModalOpen = false;
        },
        onUnitInitialBarangChange() {
            const select = document.getElementById('unit-initial-barang');
            const opt = select?.selectedOptions?.[0];
            if (!opt) return;
            if (this.unitInitialStockForm.minimum_stok === '' && opt.dataset.minimum !== undefined) {
                this.unitInitialStockForm.minimum_stok = opt.dataset.minimum;
            }
            if (!this.unitInitialStockForm.harga_awal && Number(opt.dataset.harga || 0) > 0) {
                this.unitInitialStockForm.harga_awal = opt.dataset.harga;
            }
        },
        stockEditOpen: false,
        stockEditTrigger: null,
        stockDeleteOpen: false,
        stockDeleteTrigger: null,
        stockDeleteForm: {
            action: '',
            name: ''
        },
        stockEditForm: {
            id: '',
            action: '',
            kode: '',
            nama: '',
            kategori: '',
            satuan: '',
            saldo: '0',
            minimum_stok: '',
            harga_satuan: ''
        },
        openStockEdit(source) {
            const data = source.dataset;
            this.stockEditForm = {
                id: data.id || '',
                action: data.action || '',
                kode: data.kode || '',
                nama: data.nama || '',
                kategori: data.kategori || 'Umum',
                satuan: data.satuan || '—',
                saldo: data.saldo || '0',
                minimum_stok: data.minimumStok || '',
                harga_satuan: data.hargaSatuan || ''
            };
            this.stockEditTrigger = source.matches('.physical-stock-action') ? source : null;
            this.stockEditOpen = true;
            this.$nextTick(() => this.$refs.stockEditMinimum?.focus());
        },
        closeStockEdit() {
            const trigger = this.stockEditTrigger;
            this.stockEditOpen = false;
            this.stockEditTrigger = null;
            this.$nextTick(() => trigger?.focus());
        },
        openStockDelete(source) {
            this.stockDeleteForm = {
                action: source.dataset.action || '',
                name: source.dataset.name || 'barang'
            };
            this.stockDeleteTrigger = source;
            this.stockDeleteOpen = true;
            this.$nextTick(() => this.$refs.stockDeleteCancel?.focus());
        },
        closeStockDelete() {
            const trigger = this.stockDeleteTrigger;
            this.stockDeleteOpen = false;
            this.stockDeleteTrigger = null;
            this.$nextTick(() => trigger?.focus());
        },
        async openStockCard(url) {
            this.stockCardOpen = true;
            this.stockCardLoading = true;
            this.stockCardError = '';
            this.stockCard = null;
            await this.$nextTick();
            this.$refs.stockCardClose?.focus();
    
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) throw new Error(`Kartu stok gagal dimuat (HTTP ${response.status}).`);
    
                const payload = await response.json();
                if (!payload.barang || !Array.isArray(payload.mutasi)) {
                    throw new Error('Data kartu stok tidak lengkap.');
                }
    
                this.stockCard = payload;
            } catch (error) {
                this.stockCardError = error.message || 'Kartu stok gagal dimuat. Silakan coba lagi.';
            } finally {
                this.stockCardLoading = false;
            }
        },
        closeStockCard() {
            this.stockCardOpen = false;
            this.stockCard = null;
            this.stockCardError = '';
        },
        formatStockCardDate(value) {
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) return value;
    
            return new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
        },
        formatStockCardQuantity(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(Number(value) || 0);
        }
    }">

        <header class="physical-stock-header">
            <div>
                <div class="physical-stock-breadcrumb">
                    <span>UNIT BISNIS</span>
                    <span aria-hidden="true">·</span>
                    <strong>{{ $activeUnit?->nama ?? 'Gudang Unit' }}</strong>
                </div>
                <h1>Stok Barang Fisik</h1>
                <p>Kelola stok fisik, HPP berlaku, dan stok awal pada {{ $activeUnit?->nama ?? 'Gudang Unit' }}.</p>
            </div>
            <div class="physical-stock-header-actions">
                @if ($canExportStok)
                    <a href="{{ route('unit-bisnis.stok.export', request()->only(['search', 'q', 'kategori_id', 'status'])) }}"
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

        {{-- Tab Navigation --}}
        <nav class="physical-stock-tabs" role="tablist" aria-label="Bagian stok gudang unit">
            @if ($canReadStok)
                <button type="button" class="btn" role="tab"
                    :aria-selected="currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal'"
                    :class="(currentTab === 'stok_saat_ini' || currentTab === 'import_data_awal') ? 'btn-primary' :
                    'btn-outline'"
                    @click="currentTab='stok_saat_ini'">
                    Stok Real-Time
                </button>
            @endif
        </nav>

        {{-- Action Toolbar (di bawah menu tab sebelah kanan, sesuai Master Data) --}}
        @if ($canImportStok)
            <div class="physical-stock-create-toolbar">
                <template x-if="currentTab === 'import_data_awal'">
                    <div>
                        @if ($canReadStok)
                            <button type="button" class="btn btn-outline" @click="currentTab = 'stok_saat_ini'">
                                Kembali ke Stok Real-Time
                            </button>
                        @endif
                    </div>
                </template>
                <template x-if="currentTab === 'stok_saat_ini'">
                    <div class="physical-stock-create-actions">
                        <button type="button" class="btn btn-primary" @click="openUnitInitialStockModal()">
                            <svg aria-hidden="true" class="icon-inline" width="16" height="16" viewBox="0 0 24 24"
                                fill="none" stroke="currentColor" stroke-width="2.2">
                                <line x1="12" y1="5" x2="12" y2="19" />
                                <line x1="5" y1="12" x2="19" y2="12" />
                            </svg>
                            Tambah Stok Awal
                        </button>
                        <button type="button" class="btn btn-outline" @click="currentTab = 'import_data_awal'">
                            Impor Stok Awal
                        </button>
                    </div>
                </template>
            </div>
        @endif

        {{-- Tab Stok Real-Time --}}
        @include('unit-bisnis.stok.realtime')

        {{-- ═══════════════════════════════════════════ TAB 2: IMPORT STOK AWAL ═══ --}}
        @if ($canImportStok)
            @include('unit-bisnis.stok._tab-import')
        @endif
    </div>
@endsection
