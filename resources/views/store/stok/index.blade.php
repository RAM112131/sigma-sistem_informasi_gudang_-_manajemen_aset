@extends('layouts.app')

@section('title', 'Stok & Import Data Awal Gudang Store — SIGMA Armada')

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
    $canImportStoreStok = \App\Support\Authorization\PermissionAccess::allows($authUser, [
        'store_stok.create',
        'stok_awal.import',
    ]);
    $resolvedTab = !$canReadStoreStok && $canImportStoreStok ? 'import_data_awal' : $activeTab ?? 'stok_saat_ini';
    if ($errors->hasAny(['kode', 'nama', 'keterangan']) && $canReadStoreStok) {
        $resolvedTab = 'lokasi_penyimpanan';
    }
@endphp

@section('content')
    <div class="store-stock-page" x-data="{
        currentTab: '{{ $resolvedTab }}',
        stockHistoryOpen: false,
        stockHistoryLoading: false,
        stockHistoryError: '',
        stockHistoryBarang: null,
        stockHistoryMutations: [],
        stockHistoryUrl: '',
        stockHistoryController: null,
        stockHistoryReturnFocus: null,
        initialStockModalOpen: {{ $errors->hasAny(['qty', 'tanggal_acuan', 'minimum_stok']) ? 'true' : 'false' }},
        initialStockForm: {
            barang_id: '{{ old('barang_id', '') }}',
            qty: '{{ old('qty', '') }}',
            lokasi_id: '{{ old('lokasi_id', '') }}',
            minimum_stok: '{{ old('minimum_stok', '') }}',
            tanggal_acuan: '{{ old('tanggal_acuan', now()->format('Y-m-d')) }}',
            catatan: '{{ old('catatan', '') }}'
        },
        lokasiAssignModalOpen: false,
        lokasiAssignForm: {
            action: '',
            barang_kode: '',
            barang_nama: '',
            kategori: '',
            satuan: '',
            saldo: '0',
            lokasi_id: '',
            minimum_stok: '0'
        },
        rackModalOpen: false,
        rackForm: {
            mode: 'create',
            action: '{{ route('store.lokasi.store') }}',
            kode: '',
            nama: '',
            keterangan: '',
            is_aktif: true
        },
        openInitialStockModal() {
            this.initialStockModalOpen = true;
        },
        closeInitialStockModal() {
            this.initialStockModalOpen = false;
        },
        onInitialBarangChange() {
            const select = document.getElementById('store-initial-barang');
            const opt = select?.selectedOptions?.[0];
            if (!opt) return;
            if (!this.initialStockForm.lokasi_id && opt.dataset.lokasi) {
                this.initialStockForm.lokasi_id = opt.dataset.lokasi;
            }
            if (this.initialStockForm.minimum_stok === '' && opt.dataset.minimum !== undefined) {
                this.initialStockForm.minimum_stok = opt.dataset.minimum;
            }
        },
        openLokasiAssignModal(button) {
            const d = button.dataset;
            this.lokasiAssignForm = {
                action: d.action || '',
                barang_kode: d.kode || '',
                barang_nama: d.nama || '',
                kategori: d.kategori || 'Umum',
                satuan: d.satuan || '—',
                saldo: d.saldo || '0',
                lokasi_id: d.lokasiId || '',
                minimum_stok: d.minimumStok || '0'
            };
            this.lokasiAssignModalOpen = true;
        },
        closeLokasiAssignModal() {
            this.lokasiAssignModalOpen = false;
        },
        openCreateRackModal() {
            this.rackForm = {
                mode: 'create',
                action: '{{ route('store.lokasi.store') }}',
                kode: '',
                nama: '',
                keterangan: '',
                is_aktif: true
            };
            this.rackModalOpen = true;
        },
        openEditRackModal(button) {
            const d = button.dataset;
            this.rackForm = {
                mode: 'edit',
                action: d.action || '',
                kode: d.kode || '',
                nama: d.nama || '',
                keterangan: d.keterangan || '',
                is_aktif: d.aktif === '1'
            };
            this.rackModalOpen = true;
        },
        closeRackModal() {
            this.rackModalOpen = false;
        },
        async openStockHistory(url) {
            this.stockHistoryController?.abort();
            const controller = new AbortController();
            this.stockHistoryController = controller;
            this.stockHistoryOpen = true;
            this.stockHistoryUrl = url;
            this.stockHistoryLoading = true;
            this.stockHistoryError = '';
            this.stockHistoryBarang = null;
            this.stockHistoryMutations = [];
            this.stockHistoryUrl = '';
    
            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: controller.signal,
                });
                if (!response.ok) throw new Error('Riwayat kartu stok gagal dimuat.');
                const result = await response.json();
                this.stockHistoryBarang = result.barang;
                this.stockHistoryMutations = result.mutasi;
                this.$nextTick(() => this.$refs.stockHistoryClose?.focus());
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.stockHistoryError = error.message || 'Terjadi kesalahan saat memuat kartu stok.';
                }
            } finally {
                if (this.stockHistoryController === controller) {
                    this.stockHistoryLoading = false;
                    this.stockHistoryController = null;
                }
            }
        },
        closeStockHistory() {
            this.stockHistoryController?.abort();
            this.stockHistoryController = null;
            this.stockHistoryOpen = false;
            this.stockHistoryLoading = false;
            this.stockHistoryError = '';
            this.stockHistoryBarang = null;
            this.stockHistoryMutations = [];
            this.$nextTick(() => this.stockHistoryReturnFocus?.focus());
        },
        trapStockHistoryFocus(event) {
            const focusable = this.$refs.stockHistoryDialog?.querySelectorAll(
                'button:not([disabled]), a[href], input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex=&quot;-1&quot;])'
            );
            if (!focusable?.length) return;
    
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        },
        formatStockHistoryDate(value) {
            const date = new Date(value);
            return Number.isNaN(date.getTime()) ?
                value :
                new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' }).format(date);
        }
    }">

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

        {{-- Tab Navigation --}}
        <nav class="store-stock-tabs" role="tablist" aria-label="Bagian stok gudang">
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

        {{-- Action Toolbar (di bawah menu tab sebelah kanan, sesuai Master Data) --}}
        @if ($canCreateStoreStok || $canImportStoreStok)
            <div class="store-stock-create-toolbar">
                <template x-if="currentTab === 'import_data_awal'">
                    <div>
                        @if ($canReadStoreStok)
                            <button type="button" class="btn btn-outline" @click="currentTab = 'stok_saat_ini'">
                                Kembali ke Stok Real-Time
                            </button>
                        @endif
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
                    <div>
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

        @if ($canReadStoreStok)
            @include('store.stok._tab-current')
            @include('store.stok._tab-lokasi')
        @endif

        @include('store.stok._modals')

        {{-- ═══════════════════════════════════════════ TAB 2: IMPORT STOK AWAL ═══ --}}
        @if ($canImportStoreStok)
            @include('store.stok._tab-import')
        @endif
    </div>{{-- end main tab wrapper --}}
@endsection
