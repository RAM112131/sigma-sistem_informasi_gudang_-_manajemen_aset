@extends('layouts.app')

@section('title', 'Penerimaan Barang')
@section('mobile_title', 'Penerimaan Barang')

@push('styles')
    @vite('resources/css/pages/store/penerimaan/index.css')
@endpush

@php
    $barangsPayload = $barangs
        ->map(
            static fn($b): array => [
                'id' => $b->id,
                'kode' => (string) $b->kode,
                'nama' => (string) $b->nama,
                'satuan_id' => $b->satuan_id,
                'satuan_nama' => (string) ($b->satuan?->nama ?? 'unit'),
                'harga_satuan' => (float) ($b->harga_satuan ?? 0),
            ],
        )
        ->values();

    $storeShipmentsPayload = $pengeluarans
        ->map(static function ($pengeluaran): array {
            $remainingItems = $pengeluaran->details
                ->filter(static fn($d): bool => (float) $d->qty_sisa > 0)
                ->values()
                ->map(
                    static fn($d): array => [
                        'detail_pengeluaran_id' => $d->id,
                        'barang_id' => $d->barang_id,
                        'kode' => (string) ($d->barang?->kode ?? '—'),
                        'nama' => (string) ($d->barang?->nama ?? 'Barang tidak tersedia'),
                        'satuan' => (string) ($d->satuan?->nama ?? ($d->barang?->satuan?->nama ?? '—')),
                        'qty_kirim' => (float) $d->qty,
                        'qty_diterima_posted' => (float) ($d->qty_diterima ?? 0),
                        'qty_draft' => (float) ($d->qty_draft ?? 0),
                        'qty_return_prev' => (float) ($d->qty_return ?? 0),
                        'qty_sisa' => (float) $d->qty_sisa,
                        'cost_snapshot' => (float) ($d->cost_snapshot ?? 0),
                        'qty_fisik' => 0,
                        'qty_baik' => 0,
                        'qty_real' => 0,
                        'qty_ditahan' => 0,
                        'qty_kurang_po' => 0,
                        'kondisi' => 'Baik',
                        'qty_rusak' => '',
                        'qty_kurang' => '',
                        'qty_lebih' => '',
                        'qty_return' => 0,
                        'tindak_lanjut_return' => 'retur_store',
                        'catatan' => '',
                    ],
                )
                ->all();

            return [
                'id' => $pengeluaran->id,
                'nomor_pengeluaran' => (string) $pengeluaran->nomor_pengeluaran,
                'tanggal_kirim' => $pengeluaran->tanggal_pengeluaran?->format('d/m/Y') ?? '—',
                'unit_asal' => (string) ($pengeluaran->unitBisnis?->nama ?? 'Store'),
                'has_zero_cost' => (bool) $pengeluaran->getAttribute('has_zero_cost'),
                'items' => $remainingItems,
            ];
        })
        ->values();

    $blankItem = [
        'barang_id' => '',
        'barang_search' => '',
        'satuan_nama' => '—',
        'qty_receipt' => '',
        'qty_fisik' => 0,
        'qty_baik' => 0,
        'qty_real' => 0,
        'qty_ditahan' => 0,
        'qty_kurang_po' => 0,
        'kondisi' => 'Baik',
        'qty_rusak' => '',
        'qty_kurang' => '',
        'qty_lebih' => '',
        'qty_return' => 0,
        'cost' => 0,
        'catatan' => '',
    ];

    $oldItems = old('items');
    $oldSource = (string) ($defaultSource ?? old('sumber_penerimaan', 'lainnya'));
    if ($oldSource === 'supplier') {
        $oldSource = 'lainnya';
    }
    $initialItems = is_array($oldItems) && $oldSource !== 'store' ? array_values($oldItems) : [];
    foreach ($initialItems as &$oldRow) {
        $found = isset($oldRow['barang_id']) ? $barangsPayload->firstWhere('id', (int) $oldRow['barang_id']) : null;
        $oldQtyReturn = (float) ($oldRow['qty_return'] ?? 0);
        $oldNote = trim((string) ($oldRow['catatan'] ?? ''));
        $oldRow['barang_search'] = $found ? $found['kode'] . ' — ' . $found['nama'] : '';
        $oldRow['satuan_nama'] = $found ? $found['satuan_nama'] : '—';
        $oldRow['qty_receipt'] = $oldRow['qty_receipt'] ?? '';
        $oldRow['qty_fisik'] = $oldRow['qty_fisik'] ?? ($oldRow['qty_real'] ?? 0);
        $oldRow['qty_baik'] = $oldRow['qty_baik'] ?? 0;
        $oldRow['qty_real'] = $oldRow['qty_real'] ?? 0;
        $oldRow['qty_ditahan'] = $oldRow['qty_ditahan'] ?? 0;
        $oldRow['qty_kurang_po'] = $oldRow['qty_kurang_po'] ?? 0;
        $oldRow['qty_return'] = $oldQtyReturn;
        $oldRow['kondisi'] = (string) ($oldRow['kondisi'] ?? 'Baik');
        $oldRow['qty_rusak'] = isset($oldRow['qty_rusak']) && (float) $oldRow['qty_rusak'] > 0 ? (float) $oldRow['qty_rusak'] : '';
        $oldRow['qty_kurang'] = isset($oldRow['qty_kurang']) && (float) $oldRow['qty_kurang'] > 0 ? (float) $oldRow['qty_kurang'] : '';
        $oldRow['qty_lebih'] = isset($oldRow['qty_lebih']) && (float) $oldRow['qty_lebih'] > 0 ? (float) $oldRow['qty_lebih'] : '';
        $oldRow['cost'] = $oldRow['cost'] ?? 0;
        $oldRow['catatan'] = $oldNote;
    }
    unset($oldRow);

    while (count($initialItems) < 5) {
        $initialItems[] = $blankItem;
    }

    $currentStatus = (string) ($filters['status'] ?? '');
    $currentSumber = (string) ($filters['sumber'] ?? '');
    $search = trim((string) ($filters['q'] ?? ''));
    $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
    $statusLabel = static fn(string $status): string => match (strtolower($status)) {
        'draft' => 'Konsep',
        'posted' => 'Selesai',
        'reversed' => 'Dibatalkan (riwayat)',
        'dibatalkan' => 'Dibatalkan',
        'diperiksa' => 'Sudah Dicek',
        default => ucfirst($status),
    };
    $statusBadgeClass = static fn(string $status): string => match (strtolower($status)) {
        'posted' => 'badge-success',
        'draft', 'diperiksa' => 'badge-warning',
        'reversed', 'dibatalkan' => 'badge-critical',
        default => 'badge-neutral',
    };
    $highlight = static function (?string $value) use ($search): string {
        $text = (string) ($value ?? '');
        if (mb_strlen($search) < 2) {
            return e($text);
        }
        $parts = preg_split(
            '/(' . preg_quote($search, '/') . ')/iu',
            $text,
            -1,
            PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY,
        );
        if ($parts === false) {
            return e($text);
        }
        return implode(
            '',
            array_map(
                static fn(string $part): string => mb_strtolower($part) === mb_strtolower($search)
                    ? '<mark style="background:rgba(20,92,84,.2);color:var(--brand-primary);padding:0 2px;border-radius:2px;">' .
                        e($part) .
                        '</mark>'
                    : e($part),
                $parts,
            ),
        );
    };
    $canCreateSupplier = auth()->user()?->can('supplier.create') ?? false;

    $suppliersPayload = $suppliers
        ->map(
            static fn($s): array => [
                'id_supplier' => (int) $s->id_supplier,
                'nama' => (string) $s->nama,
            ],
        )
        ->values();
    $oldSupplierId = (string) old('supplier_id', '');
    $oldSupplierMatch =
        $oldSupplierId !== '' ? $suppliersPayload->firstWhere('id_supplier', (int) $oldSupplierId) : null;

    $initialStoreId = (string) old('pengeluaran_store_id', '');

    $guConfig = [
        'currentTab' => $activeTab,
        'source' => $oldSource,
        'selectedStoreId' => $initialStoreId,
        'storeShipments' => $storeShipmentsPayload,
        'suppliersList' => $suppliersPayload,
        'selectedSupplierId' => $oldSupplierId,
        'supplierQuery' => (string) ($oldSupplierMatch['nama'] ?? ''),
        'quickAddSupplierUrl' => url('/quick-add/supplier'),
        'csrfToken' => csrf_token(),
        'canCreateSupplier' => (bool) $canCreateSupplier,
        'barangsList' => $barangsPayload,
        'rows' => $initialItems,
        'expandItems' => $errors->any(),
        'showBaseUrl' => url('/unit-bisnis/admin-gu/transaksi/penerimaan'),
        'canCreate' => (bool) $canCreate,
    ];
@endphp

@section('content')
    <script>
        (function() {
            const config = @json($guConfig);

            function guPenerimaanApp() {
                return {
                    currentTab: config.currentTab || 'riwayat',
                    source: config.source || 'lainnya',
                    selectedStoreId: String(config.selectedStoreId || ''),
                    storeShipments: Array.isArray(config.storeShipments) ? JSON.parse(JSON.stringify(config
                        .storeShipments)) : [],
                    storeItems: [],
                    suppliersList: Array.isArray(config.suppliersList) ? [...config.suppliersList] : [],
                    selectedSupplierId: String(config.selectedSupplierId || ''),
                    supplierQuery: String(config.supplierQuery || ''),
                    supplierDropdownOpen: false,
                    supplierCreating: false,
                    supplierError: '',
                    canCreateSupplier: Boolean(config.canCreateSupplier),
                    barangsList: Array.isArray(config.barangsList) ? [...config.barangsList] : [],
                    rows: Array.isArray(config.rows) ? JSON.parse(JSON.stringify(config.rows)) : [],
                    expandItems: Boolean(config.expandItems),
                    isMobileLayout: false,
                    mobileLayoutMedia: null,
                    mobileLayoutChangeHandler: null,
                    dropdownOpen: false,
                    dropdownRow: null,
                    dropdownAnchor: null,
                    dropdownStyle: {},
                    modalDetailOpen: false,
                    selectedDetail: null,
                    clientError: '',
                    isSubmitting: false,

                    init() {
                        this.mobileLayoutMedia = window.matchMedia('(max-width: 767px)');
                        this.isMobileLayout = this.mobileLayoutMedia.matches;
                        this.mobileLayoutChangeHandler = event => {
                            this.isMobileLayout = event.matches;
                        };
                        this.mobileLayoutMedia.addEventListener('change', this.mobileLayoutChangeHandler);
                        this.rows.forEach(row => {
                            row.detailsExpanded = this.expandItems;
                        });
                        this.dropdownScrollHandler = () => this.refreshDropdownPosition();
                        document.addEventListener('scroll', this.dropdownScrollHandler, true);
                        if (this.source === 'store' && this.selectedStoreId) {
                            this.loadStoreShipment(this.selectedStoreId);
                        }
                    },

                    destroy() {
                        this.mobileLayoutMedia?.removeEventListener('change', this.mobileLayoutChangeHandler);
                        document.removeEventListener('scroll', this.dropdownScrollHandler, true);
                    },

                    switchTab(tab) {
                        this.currentTab = tab;
                        const url = new URL(window.location.href);
                        url.searchParams.set('tab', tab);
                        if (tab === 'penerimaan_baru') {
                            ['q', 'status', 'sumber', 'dari', 'sampai', 'page'].forEach(param => url.searchParams.delete(param));
                        }
                        window.history.replaceState(null, '', url.toString());
                    },

                    selectedStoreDoc() {
                        if (!this.selectedStoreId) return null;
                        return this.storeShipments.find(doc => String(doc.id) === String(this.selectedStoreId)) || null;
                    },

                    handleSourceChange() {
                        this.clientError = '';
                        if (this.source === 'store') {
                            this.loadStoreShipment(this.selectedStoreId);
                        } else {
                            this.storeItems = [];
                        }
                    },

                    loadStoreShipment(id) {
                        this.clientError = '';
                        const doc = this.storeShipments.find(item => String(item.id) === String(id));
                        this.storeItems = doc ?
                            doc.items.map(item => ({
                                ...item,
                                detailsExpanded: this.expandItems
                            })) : [];
                    },

                    blankRow() {
                        return {
                            barang_id: '',
                            barang_search: '',
                            satuan_nama: '—',
                            qty_receipt: '',
                            qty_fisik: 0,
                            qty_baik: 0,
                            qty_real: 0,
                            qty_ditahan: 0,
                            qty_kurang_po: 0,
                            kondisi: 'Baik',
                            qty_rusak: '',
                            qty_kurang: '',
                            qty_lebih: '',
                            qty_return: 0,
                            cost: 0,
                            catatan: '',
                        };
                    },

                    addRow() {
                        this.rows.forEach(row => {
                            row.detailsExpanded = false;
                        });
                        this.rows.push({
                            ...this.blankRow(),
                            detailsExpanded: true
                        });
                    },

                    removeRow(index) {
                        if (this.rows.length > 1) {
                            this.rows.splice(index, 1);
                        } else {
                            this.rows[0] = {
                                ...this.blankRow(),
                                detailsExpanded: true
                            };
                        }
                        this.clientError = '';
                    },

                    hasQtyDiff(row) {
                        const docQty = Number(row.qty_receipt);
                        const realQty = Number(row.qty_real);
                        return row.qty_receipt !== '' && Number.isFinite(docQty) && docQty > 0 && Math.abs(docQty -
                            realQty) > 0.0001;
                    },

                    showDiscrepancy(row) {
                        return row.kondisi === 'selisih' || this.hasQtyDiff(row);
                    },

                    syncConditionFromQty(row, isStore = false) {
                        const refRaw = isStore ? row.qty_sisa : row.qty_receipt;
                        const sj = refRaw !== '' && refRaw !== null && Number.isFinite(Number(refRaw))
                            ? Math.max(0, Number(refRaw))
                            : 0;
                        const fisikRaw = row.qty_fisik !== '' && row.qty_fisik !== undefined && row.qty_fisik !== null
                            ? row.qty_fisik
                            : row.qty_real;
                        const fisik = Math.max(0, Number(fisikRaw) || 0);
                        const rusak = Math.min(fisik, Math.max(0, Number(row.qty_rusak) || 0));

                        const baik = Math.max(0, Math.round((fisik - rusak) * 10000) / 10000);
                        const kurang = sj > 0 ? Math.max(0, Math.round((sj - fisik) * 10000) / 10000) : 0;
                        const lebih = sj > 0 ? Math.max(0, Math.round((fisik - sj) * 10000) / 10000) : 0;
                        const masukStok = sj > 0 ? Math.min(baik, sj) : baik;
                        const ditahan = sj > 0 ? Math.max(0, Math.round((baik - sj) * 10000) / 10000) : 0;
                        const kurangPo = sj > 0 ? Math.max(0, Math.round((sj - baik) * 10000) / 10000) : 0;

                        row.qty_fisik = fisik;
                        row.qty_baik = baik;
                        row.qty_kurang = kurang > 0 ? kurang : '';
                        row.qty_lebih = lebih > 0 ? lebih : '';
                        row.qty_real = masukStok;
                        row.qty_ditahan = ditahan;
                        row.qty_kurang_po = kurangPo;

                        const hasRusak = rusak > 0.0001;
                        const hasKurang = kurang > 0.0001;
                        const hasLebih = lebih > 0.0001;

                        if (hasRusak && hasKurang) {
                            row.kondisi = 'Rusak dan Kurang';
                        } else if (hasRusak && hasLebih) {
                            row.kondisi = 'Rusak dan Lebih';
                        } else if (hasRusak) {
                            row.kondisi = 'Rusak';
                        } else if (hasKurang) {
                            row.kondisi = 'Kurang';
                        } else if (hasLebih) {
                            row.kondisi = 'Lebih';
                        } else {
                            row.kondisi = 'Baik';
                            row.qty_return = 0;
                        }
                    },

                    handleConditionChange(row) {
                        if (!['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi)) {
                            row.qty_rusak = '';
                        }
                        if (!['Kurang', 'Rusak dan Kurang'].includes(row.kondisi)) {
                            row.qty_kurang = '';
                        }
                        if (!['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)) {
                            row.qty_lebih = '';
                        }
                        if (row.kondisi === 'Baik') {
                            row.qty_return = 0;
                        }
                    },

                    needsRusak(row) {
                        return ['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi);
                    },

                    needsKurang(row) {
                        return ['Kurang', 'Rusak dan Kurang'].includes(row.kondisi);
                    },

                    needsLebih(row) {
                        return ['Lebih', 'Rusak dan Lebih'].includes(row.kondisi);
                    },

                    kondisiStatusClass(kondisi) {
                        const k = String(kondisi || 'Baik');
                        if (k === 'Baik') return 'is-success';
                        if (k.includes('Rusak')) return 'is-critical';
                        return 'is-warning';
                    },

                    kondisiBadgeClass(kondisi) {
                        const k = String(kondisi || 'Baik');
                        if (k === 'Baik') return 'badge-success';
                        if (k.includes('Rusak')) return 'badge-critical';
                        return 'badge-warning';
                    },

                    hasStoreQtyDiff(item) {
                        const sisa = Number(item.qty_sisa) || 0;
                        const real = Number(item.qty_real) || 0;
                        return Math.abs(sisa - real) > 0.0001;
                    },

                    showStoreDiscrepancy(item) {
                        return item.kondisi !== 'Baik' || this.hasStoreQtyDiff(item) || (Number(item.qty_return) || 0) >
                            0;
                    },

                    handleStoreConditionChange(item) {
                        this.handleConditionChange(item);
                    },

                    filledRowCount() {
                        if (this.source === 'store') {
                            return this.storeItems.filter(r => (Number(r.qty_real) || 0) > 0 || (Number(r.qty_return) ||
                                0) > 0).length;
                        }
                        return this.rows.filter(r => String(r.barang_id || '').trim() !== '').length;
                    },

                    totalQtyForm() {
                        if (this.source === 'store') {
                            return this.storeItems.reduce((sum, r) => sum + (Number(r.qty_real) || 0), 0);
                        }
                        return this.rows.reduce((sum, r) => {
                            if (!r.barang_id) return sum;
                            return sum + (Number(r.qty_real) || 0);
                        }, 0);
                    },

                    totalNettoForm() {
                        if (this.source === 'store') {
                            return this.storeItems.reduce((sum, r) => sum + ((Number(r.qty_real) || 0) * (Number(r
                                .cost_snapshot) || 0)), 0);
                        }
                        return this.rows.reduce((sum, r) => {
                            if (!r.barang_id) return sum;
                            return sum + ((Number(r.qty_real) || 0) * (Number(r.cost) || 0));
                        }, 0);
                    },

                    normalizeSearch(val) {
                        return String(val ?? '').trim().toLocaleLowerCase('id-ID');
                    },

                    filteredBarangs(query) {
                        const q = this.normalizeSearch(query);
                        if (!q) return this.barangsList.slice(0, 12);
                        return this.barangsList.filter(b =>
                            this.normalizeSearch(b.nama).includes(q) ||
                            this.normalizeSearch(b.kode).includes(q)
                        ).slice(0, 12);
                    },

                    highlightMatch(value, query) {
                        const text = String(value ?? '');
                        const esc = s => String(s).replace(/[&<>"']/g, ch => ({
                            '&': '&amp;',
                            '<': '&lt;',
                            '>': '&gt;',
                            '"': '&quot;',
                            "'": '&#039;',
                        })[ch]);
                        const q = String(query ?? '').trim();
                        if (!q) return esc(text);
                        const escRe = s => s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        const re = new RegExp('(' + escRe(q) + ')', 'gi');
                        return text.split(re).map((part, idx) =>
                            idx % 2 === 1 ?
                            '<mark style="padding:0 1px;border-radius:2px;background:rgba(245,190,66,.38);color:inherit;">' +
                            esc(part) + '</mark>' :
                            esc(part)
                        ).join('');
                    },

                    openBarangDropdown(row, event) {
                        this.dropdownRow = row;
                        this.dropdownAnchor = event.currentTarget;
                        this.dropdownOpen = true;
                        this.$nextTick(() => this.refreshDropdownPosition());
                    },

                    refreshDropdownPosition() {
                        if (!this.dropdownOpen || !this.dropdownAnchor?.isConnected) return;
                        const rect = this.dropdownAnchor.getBoundingClientRect();
                        const pad = 8;
                        const width = Math.min(Math.max(rect.width, 280), window.innerWidth - (pad * 2));
                        const left = Math.max(pad, Math.min(rect.left, window.innerWidth - width - pad));
                        const below = window.innerHeight - rect.bottom - pad;
                        const above = rect.top - pad;
                        const openAbove = below < 180 && above > below;
                        this.dropdownStyle = {
                            position: 'fixed',
                            left: `${left}px`,
                            width: `${width}px`,
                            top: openAbove ? 'auto' : `${rect.bottom + 2}px`,
                            bottom: openAbove ? `${window.innerHeight - rect.top + 2}px` : 'auto',
                            maxHeight: `${Math.max(120, Math.min(260, openAbove ? above : below))}px`,
                            zIndex: 100000,
                        };
                    },

                    selectBarang(row, brg) {
                        row.barang_id = brg.id;
                        row.barang_search = brg.kode + ' — ' + brg.nama;
                        row.satuan_nama = brg.satuan_nama || '—';
                        if (!Number(row.cost) && Number(brg.harga_satuan) > 0) {
                            row.cost = Number(brg.harga_satuan);
                        }
                        this.clientError = '';
                        this.closeBarangDropdown();
                    },

                    closeBarangDropdown() {
                        this.dropdownOpen = false;
                        this.dropdownRow = null;
                        this.dropdownAnchor = null;
                    },

                    handleWindowClick(event) {
                        if (!event.target.closest('[data-gu-receipt-autocomplete]')) {
                            this.closeBarangDropdown();
                        }
                        if (!event.target.closest('[data-gu-supplier-autocomplete]')) {
                            this.supplierDropdownOpen = false;
                        }
                    },

                    filteredSuppliers() {
                        const q = this.normalizeSearch(this.supplierQuery);
                        if (!q) return this.suppliersList.slice(0, 12);
                        return this.suppliersList
                            .filter(s => this.normalizeSearch(s.nama).includes(q))
                            .slice(0, 12);
                    },

                    hasExactSupplierMatch() {
                        const q = this.normalizeSearch(this.supplierQuery);
                        if (!q) return true;
                        return this.suppliersList.some(s => this.normalizeSearch(s.nama) === q);
                    },

                    selectSupplier(supplier) {
                        this.selectedSupplierId = String(supplier.id_supplier);
                        this.supplierQuery = String(supplier.nama);
                        this.supplierError = '';
                        this.supplierDropdownOpen = false;
                    },

                    clearSupplier() {
                        this.selectedSupplierId = '';
                        this.supplierQuery = '';
                        this.supplierError = '';
                        this.supplierDropdownOpen = false;
                    },

                    async quickAddSupplier() {
                        const nama = String(this.supplierQuery || '').trim();
                        if (nama.length < 2 || this.supplierCreating) return;

                        this.supplierCreating = true;
                        this.supplierError = '';

                        try {
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute(
                                'content') || config.csrfToken;
                            const response = await fetch(config.quickAddSupplierUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify({
                                    nama
                                }),
                            });
                            const data = await response.json();
                            if (!response.ok || !data.success || !data.supplier) {
                                this.supplierError = data.message || 'Supplier gagal ditambahkan.';
                                return;
                            }

                            const created = {
                                id_supplier: Number(data.supplier.id_supplier),
                                nama: String(data.supplier.nama),
                            };
                            if (!this.suppliersList.some(item => Number(item.id_supplier) === created
                                    .id_supplier)) {
                                this.suppliersList.push(created);
                            }
                            this.selectSupplier(created);
                        } catch {
                            this.supplierError = 'Terjadi kesalahan saat menambahkan supplier. Silakan coba lagi.';
                        } finally {
                            this.supplierCreating = false;
                        }
                    },

                    openDetail(payload) {
                        this.selectedDetail = payload;
                        this.modalDetailOpen = true;
                    },

                    detailHasZeroCost(detail) {
                        if (!detail || String(detail.sumber || '').toLowerCase() !== 'store') return false;
                        return (detail.details || []).some(dt => Number(dt.qty_real) > 0 && Number(dt.cost) <= 0);
                    },

                    formatMoney(value) {
                        return new Intl.NumberFormat('id-ID', {
                            style: 'currency',
                            currency: 'IDR',
                            maximumFractionDigits: 0,
                        }).format(Number(value || 0));
                    },

                    formatQty(value) {
                        return new Intl.NumberFormat('id-ID', {
                            maximumFractionDigits: 3,
                        }).format(Number(value || 0));
                    },

                    rowSummary(row) {
                        if (!row.barang_id) return 'Belum memilih barang · ketuk untuk mengisi';
                        const total = (Number(row.qty_real) || 0) * (Number(row.cost) || 0);
                        return `${this.formatQty(row.qty_real)} ${row.satuan_nama || 'unit'} · ${this.formatMoney(total)}`;
                    },

                    storeRowSummary(item) {
                        const total = (Number(item.qty_real) || 0) * (Number(item.cost_snapshot) || 0);
                        return `Diterima ${this.formatQty(item.qty_real)} dari ${this.formatQty(item.qty_sisa)} ${item.satuan || 'unit'} · ${this.formatMoney(total)}`;
                    },

                    showClientError(message) {
                        this.clientError = message;
                        this.$nextTick(() => {
                            const alert = this.$refs.clientFeedback;
                            if (!alert) return;

                            alert.focus({
                                preventScroll: true
                            });
                            alert.scrollIntoView({
                                behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                                    .matches ? 'auto' : 'smooth',
                                block: 'center',
                            });
                        });
                    },

                    statusText(status) {
                        const map = {
                            draft: 'Konsep',
                            posted: 'Selesai',
                            reversed: 'Dibatalkan (riwayat)',
                            dibatalkan: 'Dibatalkan',
                            diperiksa: 'Sudah Dicek',
                        };
                        return map[String(status || '').toLowerCase()] || String(status || '—');
                    },

                    detailUrl(id) {
                        return `${config.showBaseUrl}/${id}`;
                    },

                    submitForm(event) {
                        this.clientError = '';

                        if (this.source === 'store') {
                            if (!this.selectedStoreId || this.storeItems.length === 0) {
                                this.showClientError('Pilih nomor pengeluaran Store yang akan diterima.');
                                return;
                            }

                            const activeItems = this.storeItems.filter(r => (Number(r.qty_real) || 0) > 0);
                            if (activeItems.length === 0) {
                                this.showClientError(
                                    'Isi minimal satu barang dengan Qty Diterima lebih dari 0.');
                                return;
                            }

                            for (const item of activeItems) {
                                const qtyReal = Number(item.qty_real) || 0;
                                item.qty_return = 0;
                                if (qtyReal > Number(item.qty_sisa) + 0.0001) {
                                    this.showClientError(
                                        `Qty Diterima untuk ${item.nama} melebihi sisa (${item.qty_sisa}).`
                                    );
                                    return;
                                }
                            }

                            this.isSubmitting = true;
                            this.$nextTick(() => event.target.submit());
                            return;
                        }

                        const filled = this.rows.filter(r => String(r.barang_id || '').trim() !== '');

                        if (filled.length === 0) {
                            this.showClientError('Pilih minimal satu barang terlebih dahulu sebelum menyimpan draft.');
                            return;
                        }

                        const invalidQty = filled.find(r => !(Number(r.qty_real) > 0));
                        if (invalidQty) {
                            this.showClientError('Qty diterima harus lebih dari 0 untuk setiap barang yang dipilih.');
                            return;
                        }

                        this.rows = filled;
                        this.isSubmitting = true;
                        this.$nextTick(() => event.target.submit());
                    },
                };
            }

            window.guPenerimaanApp = guPenerimaanApp;
            if (window.Alpine) {
                window.Alpine.data('guPenerimaanApp', guPenerimaanApp);
            }
            document.addEventListener('alpine:init', function() {
                Alpine.data('guPenerimaanApp', guPenerimaanApp);
            });
        })();
    </script>

    <div class="gu-receipt-page" x-data="guPenerimaanApp()" @click.window="handleWindowClick($event)"
        @keydown.escape.window="closeBarangDropdown(); supplierDropdownOpen = false; modalDetailOpen = false"
        @resize.window="refreshDropdownPosition()">

        <div class="page-header">
            <div>
                <h1 class="page-title">Penerimaan Barang</h1>
                <p class="page-subtitle">Satu pintu barang masuk dari Supplier, Kiriman Store, maupun Lainnya.</p>
            </div>
        </div>

        @if (session('warning'))
            <div role="alert" class="gu-receipt-feedback gu-receipt-feedback--warning"
                style="background: #fffbeb; border: 1px solid #f59e0b; border-radius: 8px; padding: 10px 14px; margin-bottom: 14px; color: #92400e; font-size: .85rem;">
                <strong>Perhatian:</strong> {{ session('warning') }}
            </div>
        @endif

        @if ($errors->any())
            <div role="alert" class="gu-receipt-feedback gu-receipt-feedback--server"
                style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 12px 16px; margin-bottom: 14px; color: var(--status-critical); font-size: .85rem;">
                <strong>Periksa kembali data penerimaan:</strong>
                <ul style="list-style: disc; margin: 6px 0 0 20px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 2 TAB SERAGAM DENGAN ADMIN STORE (aman di layar 360px HP maupun desktop) --}}
        <div class="receipt-tabs">
            <div class="receipt-tab-buttons" role="tablist" aria-label="Menu penerimaan barang Gudang Umum">
                @if ($canCreate)
                    <button type="button" role="tab" :aria-selected="currentTab === 'penerimaan_baru'" class="btn"
                        :class="currentTab === 'penerimaan_baru' ? 'btn-primary' : 'btn-outline'"
                        @click="switchTab('penerimaan_baru')"
                        style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                        <span aria-hidden="true">＋</span> Form Penerimaan
                        @if ($storeQueueCount > 0)
                            <span class="badge"
                                :style="currentTab === 'penerimaan_baru'
                                    ?
                                    'margin-left:4px;background:rgba(255,255,255,.26);color:#fff;font-variant-numeric:tabular-nums;' :
                                    'margin-left:4px;background:var(--brand-primary);color:#fff;font-variant-numeric:tabular-nums;'"
                                title="{{ $storeQueueCount }} kiriman Store menunggu diterima">{{ $storeQueueCount }}</span>
                        @endif
                    </button>
                @endif
                <button type="button" role="tab" :aria-selected="currentTab === 'riwayat'" class="btn"
                    :class="currentTab === 'riwayat' ? 'btn-primary' : 'btn-outline'" @click="switchTab('riwayat')"
                    style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                    <span aria-hidden="true">◷</span> Riwayat Penerimaan
                </button>
            </div>

            <div class="receipt-date-strip" x-show="currentTab === 'penerimaan_baru'" x-cloak>
                <div class="receipt-date-field">
                    <label for="gu-tanggal-penerimaan" class="receipt-date-label">Tanggal Terima</label>
                    <input id="gu-tanggal-penerimaan" type="date" name="tanggal_penerimaan"
                        value="{{ old('tanggal_penerimaan', $tanggal) }}" form="gu-penerimaan-form"
                        class="receipt-date-input" required>
                </div>
            </div>
        </div>

        {{-- TAB 1: FORM PENERIMAAN BARU (Supplier, Lainnya, dan Kiriman Store dalam 1 form) --}}
        @if ($canCreate)
            <div x-show="currentTab === 'penerimaan_baru'" x-cloak class="receipt-form-panel">
                <div x-show="clientError !== ''" x-cloak x-ref="clientFeedback" tabindex="-1" role="alert"
                    class="gu-receipt-feedback"
                    style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: var(--status-critical); font-size: .85rem;"
                    x-text="clientError"></div>

                <form id="gu-penerimaan-form" method="POST"
                    action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store') }}" novalidate
                    @submit.prevent="submitForm($event)">
                    @csrf
                    <section class="receipt-source-card">
                        <header class="receipt-source-head">
                            <span class="receipt-source-number">1</span>
                            <strong style="font-size:.9rem;color:var(--text-primary);">Informasi Dokumen
                                Penerimaan</strong>
                            <span class="gu-receipt-inline-summary" aria-live="polite"
                                x-text="'Total harga ' + formatMoney(totalNettoForm())"></span>
                        </header>

                        <div class="receipt-source-content">
                            <div class="receipt-meta-grid"
                                style="grid-template-columns: repeat(auto-fit, minmax(175px, 1fr));">
                                <div class="form-group">
                                    <label class="form-label" for="gu-nomor-penerimaan">No. Penerimaan (Otomatis)</label>
                                    <input id="gu-nomor-penerimaan" type="text" class="form-control tabular"
                                        value="{{ $nomorPenerimaanPreview }}" readonly
                                        style="background:var(--surface-base);color:var(--brand-primary);font-weight:700;"
                                        aria-label="Nomor penerimaan otomatis"
                                        title="Nomor final digenerate otomatis saat disimpan agar tidak bentrok">
                                </div>

                                <div class="form-group">
                                    <label class="form-label" for="gu-sumber">Sumber Barang <span
                                            style="color:var(--status-critical);">*</span></label>
                                    <select id="gu-sumber" name="sumber_penerimaan" x-model="source"
                                        @change="handleSourceChange()" class="form-control" required>
                                        <option value="store">
                                            {{ $storeUnitName }}{{ $storeQueueCount > 0 ? " ({$storeQueueCount})" : '' }}
                                        </option>
                                        <option value="lainnya">Lainnya</option>
                                    </select>
                                </div>

                                <div class="form-group" x-show="source === 'store'" x-cloak>
                                    <label class="form-label" for="gu-store-doc">No. Pengeluaran Store <span
                                            style="color:var(--status-critical);">*</span></label>
                                    <select id="gu-store-doc" name="pengeluaran_store_id" x-model="selectedStoreId"
                                        @change="loadStoreShipment(selectedStoreId)" class="form-control"
                                        :disabled="source !== 'store'" :required="source === 'store'">
                                        <option value="">Pilih kiriman Store...</option>
                                        @foreach ($pengeluarans as $pengeluaran)
                                            <option value="{{ $pengeluaran->id }}">
                                                {{ $pengeluaran->nomor_pengeluaran }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="form-group" x-show="source !== 'store'">
                                    <label class="form-label" for="gu-nomor-surat-jalan">Nomor Surat Jalan
                                        (Opsional)</label>
                                    <input id="gu-nomor-surat-jalan" type="text" name="nomor_po_eksternal"
                                        value="{{ old('nomor_po_eksternal') }}" maxlength="80" class="form-control"
                                        :disabled="source === 'store'" placeholder="Opsional">
                                </div>

                                <div class="form-group" x-show="source !== 'store'" data-gu-supplier-autocomplete
                                    style="position:relative;">
                                    <label class="form-label" for="gu-supplier-search">Nama Supplier</label>
                                    <input type="hidden" name="supplier_id" :value="selectedSupplierId"
                                        :disabled="source === 'store'">
                                    <div style="display:flex;align-items:center;gap:4px;">
                                        <input id="gu-supplier-search" type="text" class="form-control"
                                            x-model="supplierQuery" :disabled="source === 'store'"
                                            @focus="supplierDropdownOpen = true"
                                            @input="selectedSupplierId = ''; supplierError = ''; supplierDropdownOpen = true"
                                            placeholder="Ketik / pilih supplier (opsional)" autocomplete="off">
                                        <button type="button" class="btn btn-outline"
                                            x-show="supplierQuery !== '' || selectedSupplierId !== ''" x-cloak
                                            @click="clearSupplier()"
                                            style="padding:4px 8px;min-height:34px;color:var(--text-muted);"
                                            aria-label="Hapus supplier pilihan">×</button>
                                    </div>
                                    <div x-show="supplierDropdownOpen" x-cloak
                                        style="position:absolute;left:0;right:0;top:100%;margin-top:2px;max-height:240px;overflow-y:auto;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:7px;box-shadow:0 12px 28px rgba(0,0,0,.18);z-index:1000;">
                                        <template x-for="sup in filteredSuppliers()" :key="sup.id_supplier">
                                            <button type="button" class="receipt-picker-option"
                                                style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;border-bottom:1px solid var(--surface-border);background:var(--surface-card);cursor:pointer;min-height:40px;"
                                                @mousedown.prevent @click="selectSupplier(sup)">
                                                <span x-html="highlightMatch(sup.nama, supplierQuery)"></span>
                                            </button>
                                        </template>
                                        <div x-show="filteredSuppliers().length === 0 && !canCreateSupplier"
                                            style="padding:9px 10px;color:var(--text-muted);font-size:.78rem;">
                                            Supplier tidak ditemukan.
                                        </div>
                                        <template
                                            x-if="canCreateSupplier && supplierQuery.trim().length >= 2 && !hasExactSupplierMatch()">
                                            <button type="button"
                                                style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;background:var(--surface-base);color:var(--brand-primary);cursor:pointer;font-weight:700;font-size:.8rem;min-height:42px;"
                                                @mousedown.prevent @click="quickAddSupplier()"
                                                :disabled="supplierCreating">
                                                <span x-show="!supplierCreating">+ Tambah Supplier “<span
                                                        x-text="supplierQuery.trim()"></span>”</span>
                                                <span x-show="supplierCreating">Menyimpan supplier...</span>
                                            </button>
                                        </template>
                                        <p x-show="supplierError" x-cloak role="alert"
                                            style="margin:0;padding:8px 10px;color:var(--status-critical);font-size:.74rem;"
                                            x-text="supplierError"></p>
                                    </div>
                                </div>
                            </div>

                            {{-- MODE A: SUPPLIER / LAINNYA --}}
                            <template x-if="source !== 'store'">
                                <div>
                                    <template x-if="isMobileLayout">
                                        <div class="gu-receipt-item-list" style="margin-top:12px;">
                                            <template x-for="(row, index) in rows" :key="index">
                                                <article class="gu-receipt-item">
                                                    <div class="gu-receipt-item-summary">
                                                        <button type="button" class="gu-receipt-item-toggle"
                                                            @click="row.detailsExpanded = !row.detailsExpanded"
                                                            :aria-expanded="row.detailsExpanded ? 'true' : 'false'"
                                                            :aria-controls="'gu-manual-item-details-' + index"
                                                            :aria-label="(String(row.barang_search || '').trim() || ('Barang ' + (
                                                                index +
                                                                1))) + ', ' + (row.detailsExpanded ? 'tutup rincian' :
                                                                'buka rincian')">
                                                            <span class="gu-receipt-item-index" x-text="index + 1"></span>
                                                            <span class="gu-receipt-item-main">
                                                                <strong
                                                                    x-text="String(row.barang_search || '').trim() || ('Pilih barang #' + (index + 1))"></strong>
                                                                <small x-text="rowSummary(row)"></small>
                                                            </span>
                                                            <span class="gu-receipt-item-status"
                                                                :class="!row.barang_id ? 'is-neutral' : kondisiStatusClass(row.kondisi)"
                                                                x-text="!row.barang_id ? 'Belum dipilih' : (row.kondisi || 'Baik')"></span>
                                                            <span class="gu-receipt-item-chevron" aria-hidden="true"
                                                                x-text="row.detailsExpanded ? '⌄' : '›'"></span>
                                                        </button>
                                                        <button type="button" class="gu-receipt-item-delete"
                                                            @click.stop="removeRow(index)" aria-label="Hapus baris barang"
                                                            title="Hapus barang">×</button>
                                                    </div>
                                                    <div class="gu-receipt-item-details" x-show="row.detailsExpanded"
                                                        x-cloak :id="'gu-manual-item-details-' + index">
                                                        <div class="gu-receipt-item-fields">
                                                            <div class="gu-receipt-item-field is-wide">
                                                                <label :for="'gu-manual-barang-' + index">Barang</label>
                                                                <input type="hidden"
                                                                    :name="'items[' + index + '][barang_id]'"
                                                                    x-model="row.barang_id">
                                                                <input :id="'gu-manual-barang-' + index" type="text"
                                                                    x-model="row.barang_search"
                                                                    data-gu-receipt-autocomplete
                                                                    @focus="openBarangDropdown(row, $event)"
                                                                    @input="row.barang_id = ''; openBarangDropdown(row, $event)"
                                                                    placeholder="Cari nama atau kode barang..."
                                                                    class="form-control" autocomplete="off">
                                                            </div>
                                                            <div class="gu-receipt-item-field">
                                                                <span class="gu-receipt-item-label">Satuan</span>
                                                                <span class="gu-receipt-item-value"
                                                                    x-text="row.satuan_nama || '—'"></span>
                                                            </div>
                                                            <div class="gu-receipt-item-field">
                                                                <label :for="'gu-manual-qty-receipt-' + index">Qty di
                                                                    dokumen</label>
                                                                <input :id="'gu-manual-qty-receipt-' + index"
                                                                    type="number" min="0" step="0.0001"
                                                                    inputmode="decimal"
                                                                    :name="'items[' + index + '][qty_receipt]'"
                                                                    x-model="row.qty_receipt"
                                                                    @input="syncConditionFromQty(row, false)"
                                                                    class="form-control tabular"
                                                                    placeholder="Opsional">
                                                            </div>
                                                            <div class="gu-receipt-item-field">
                                                                <label :for="'gu-manual-qty-real-' + index">Qty
                                                                    fisik</label>
                                                                <input type="hidden"
                                                                    :name="'items[' + index + '][qty_real]'"
                                                                    :value="row.qty_real">
                                                                <input :id="'gu-manual-qty-real-' + index" type="number"
                                                                    min="0" step="0.0001" inputmode="decimal"
                                                                    :name="'items[' + index + '][qty_fisik]'"
                                                                    x-model="row.qty_fisik"
                                                                    @input="syncConditionFromQty(row, false)"
                                                                    class="form-control tabular">
                                                            </div>
                                                            <div class="gu-receipt-item-field">
                                                                <label :for="'gu-manual-cost-' + index">Harga
                                                                    satuan</label>
                                                                <input :id="'gu-manual-cost-' + index" type="number"
                                                                    min="0" step="0.01" inputmode="decimal"
                                                                    :name="'items[' + index + '][cost]'"
                                                                    x-model="row.cost" class="form-control tabular"
                                                                    placeholder="0">
                                                            </div>
                                                            <div class="gu-receipt-item-field is-wide">
                                                                <label :for="'gu-manual-kondisi-' + index">Kondisi</label>
                                                                <div
                                                                    :style="row.kondisi === 'Baik' ? { display: 'grid', gap: '6px', gridTemplateColumns: '138px' } : (needsRusak(row) && (needsKurang(row) || needsLebih(row)) ? { display: 'grid', gap: '4px', gridTemplateColumns: 'minmax(0, 1fr) 78px 78px', alignItems: 'center' } : { display: 'grid', gap: '6px', gridTemplateColumns: '138px 86px', alignItems: 'center' })">
                                                                    <select :id="'gu-manual-kondisi-' + index"
                                                                        class="form-control"
                                                                        :name="'items[' + index + '][kondisi]'"
                                                                        x-model="row.kondisi"
                                                                        @change="handleConditionChange(row)">
                                                                        <option value="Baik">Baik</option>
                                                                        <option value="Rusak">Rusak</option>
                                                                        <option value="Kurang">Kurang</option>
                                                                        <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                                        <option value="Lebih">Lebih</option>
                                                                        <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                                    </select>
                                                                    <input x-show="needsRusak(row)" x-cloak
                                                                        :id="'gu-manual-qty-rusak-' + index"
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal"
                                                                        :name="'items[' + index + '][qty_rusak]'"
                                                                        x-model="row.qty_rusak"
                                                                        @input="syncConditionFromQty(row, false)"
                                                                        class="form-control tabular"
                                                                        placeholder="Isi rusak"
                                                                        aria-label="Qty rusak">
                                                                    <input x-show="needsKurang(row)" x-cloak
                                                                        :id="'gu-manual-qty-kurang-' + index"
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal" readonly
                                                                        :name="'items[' + index + '][qty_kurang]'"
                                                                        x-model="row.qty_kurang" class="form-control tabular"
                                                                        placeholder="Otomatis"
                                                                        aria-label="Qty kurang">
                                                                    <input x-show="needsLebih(row)" x-cloak
                                                                        :id="'gu-manual-qty-lebih-' + index"
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal" readonly
                                                                        :name="'items[' + index + '][qty_lebih]'"
                                                                        x-model="row.qty_lebih" class="form-control tabular"
                                                                        placeholder="Otomatis"
                                                                        aria-label="Qty lebih">
                                                                </div>
                                                                <div style="margin-top:4px;text-align:right;">
                                                                    <span class="gu-receipt-item-total"
                                                                        x-text="'Total ' + formatMoney((Number(row.qty_real) || 0) * (Number(row.cost) || 0))"></span>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </article>
                                            </template>
                                        </div>
                                    </template>

                                    <template x-if="!isMobileLayout">
                                        <div class="receipt-items-wrap gu-receipt-desktop-items" style="margin-top:12px;">
                                            <table class="data-table receipt-items-table">
                                                <colgroup>
                                                    <col style="width:19%;">
                                                    <col style="width:9%;">
                                                    <col style="width:9%;">
                                                    <col style="width:9%;">
                                                    <col style="width:10%;">
                                                    <col style="width:10%;">
                                                    <col style="width:30%;">
                                                    <col style="width:4%;">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>Barang</th>
                                                        <th>Satuan</th>
                                                        <th>Qty Dikirim</th>
                                                        <th>Qty Diterima</th>
                                                        <th>Harga Satuan</th>
                                                        <th>Total Harga</th>
                                                        <th>Kondisi</th>
                                                        <th></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <template x-for="(row, index) in rows" :key="index">
                                                        <tr :class="{ 'm-row-collapsed': !row.mobileExpanded }">
                                                            <td colspan="8" class="m-row-head">
                                                                <button type="button" class="gu-mobile-item-toggle"
                                                                    @click="row.mobileExpanded = !row.mobileExpanded"
                                                                    :aria-expanded="row.mobileExpanded ? 'true' : 'false'">
                                                                    <span class="m-row-index" x-text="index + 1"></span>
                                                                    <span class="m-row-head-text">
                                                                        <strong
                                                                            x-text="String(row.barang_search || '').trim() || ('Barang #' + (index + 1))"></strong>
                                                                        <small x-text="rowSummary(row)"></small>
                                                                    </span>
                                                                    <span class="m-row-chevron"
                                                                        x-text="row.mobileExpanded ? '⌄' : '›'"></span>
                                                                </button>
                                                                <button type="button" class="gu-mobile-item-delete"
                                                                    @click.stop="removeRow(index)"
                                                                    aria-label="Hapus baris barang">×</button>
                                                            </td>
                                                            <td data-label="Barang" class="m-td-barang">
                                                                <input type="hidden"
                                                                    :name="'items[' + index + '][barang_id]'"
                                                                    x-model="row.barang_id">
                                                                <input type="text" x-model="row.barang_search"
                                                                    data-gu-receipt-autocomplete
                                                                    @focus="openBarangDropdown(row, $event)"
                                                                    @input="row.barang_id = ''; openBarangDropdown(row, $event)"
                                                                    placeholder="Cari nama/kode barang..."
                                                                    class="form-control" autocomplete="off">
                                                            </td>
                                                            <td data-label="Satuan" class="m-td-satuan">
                                                                <span class="badge badge-neutral"
                                                                    style="max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle;"
                                                                    :title="row.satuan_nama || '—'"
                                                                    x-text="row.satuan_nama || '—'"></span>
                                                            </td>
                                                            <td data-label="Qty Dikirim">
                                                                <input type="number" min="0" step="0.0001"
                                                                    inputmode="decimal"
                                                                    :name="'items[' + index + '][qty_receipt]'"
                                                                    x-model="row.qty_receipt"
                                                                    @input="syncConditionFromQty(row, false)"
                                                                    class="form-control tabular"
                                                                    placeholder="Opsional">
                                                            </td>
                                                            <td data-label="Qty Fisik" class="m-td-qty">
                                                                <input type="hidden"
                                                                    :name="'items[' + index + '][qty_real]'"
                                                                    :value="row.qty_real">
                                                                <input type="number" min="0" step="0.0001"
                                                                    inputmode="decimal"
                                                                    :name="'items[' + index + '][qty_fisik]'"
                                                                    x-model="row.qty_fisik"
                                                                    @input="syncConditionFromQty(row, false)"
                                                                    class="form-control tabular">
                                                            </td>
                                                            <td data-label="Harga Satuan" class="m-td-harga">
                                                                <input type="number" min="0" step="0.01"
                                                                    inputmode="decimal"
                                                                    :name="'items[' + index + '][cost]'"
                                                                    x-model="row.cost" class="form-control tabular"
                                                                    placeholder="0">
                                                            </td>
                                                            <td data-label="Total Harga" class="m-td-total">
                                                                <span class="tabular"
                                                                    style="font-size:.8rem;font-weight:700;"
                                                                    x-text="formatMoney((Number(row.qty_real) || 0) * (Number(row.cost) || 0))"></span>
                                                            </td>
                                                            <td data-label="Kondisi" class="m-td-kondisi">
                                                                <div
                                                                    :style="row.kondisi === 'Baik' ? { display: 'grid', gap: '4px', gridTemplateColumns: '138px' } : (needsRusak(row) && (needsKurang(row) || needsLebih(row)) ? { display: 'grid', gap: '4px', gridTemplateColumns: '138px 82px 82px', alignItems: 'center' } : { display: 'grid', gap: '4px', gridTemplateColumns: '138px 86px', alignItems: 'center' })">
                                                                    <select class="form-control"
                                                                        :name="'items[' + index + '][kondisi]'"
                                                                        x-model="row.kondisi"
                                                                        @change="handleConditionChange(row)">
                                                                        <option value="Baik">Baik</option>
                                                                        <option value="Rusak">Rusak</option>
                                                                        <option value="Kurang">Kurang</option>
                                                                        <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                                        <option value="Lebih">Lebih</option>
                                                                        <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                                    </select>
                                                                    <input x-show="needsRusak(row)" x-cloak
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal"
                                                                        :name="'items[' + index + '][qty_rusak]'"
                                                                        x-model="row.qty_rusak"
                                                                        @input="syncConditionFromQty(row, false)"
                                                                        class="form-control tabular"
                                                                        placeholder="Isi rusak"
                                                                        aria-label="Qty rusak">
                                                                    <input x-show="needsKurang(row)" x-cloak
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal" readonly
                                                                        :name="'items[' + index + '][qty_kurang]'"
                                                                        x-model="row.qty_kurang"
                                                                        class="form-control tabular"
                                                                        placeholder="Otomatis"
                                                                        aria-label="Qty kurang">
                                                                    <input x-show="needsLebih(row)" x-cloak
                                                                        type="number" min="0" step="0.0001"
                                                                        inputmode="decimal" readonly
                                                                        :name="'items[' + index + '][qty_lebih]'"
                                                                        x-model="row.qty_lebih"
                                                                        class="form-control tabular"
                                                                        placeholder="Isi lebih"
                                                                        aria-label="Qty lebih">
                                                                </div>
                                                            </td>
                                                            <td style="text-align:center;">
                                                                <button type="button" class="btn btn-outline"
                                                                    @click="removeRow(index)"
                                                                    style="padding:3px 7px;color:var(--text-muted);"
                                                                    aria-label="Hapus baris">×</button>
                                                            </td>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>
                                    </template>

                                    <button type="button" class="btn receipt-add-button" @click="addRow()">+ Tambah
                                        Barang</button>
                                </div>
                            </template>

                            {{-- MODE B: KIRIMAN STORE (Auto-populated di form yang sama) --}}
                            <template x-if="source === 'store'">
                                <div style="margin-top:12px;">
                                    <template x-if="storeShipments.length === 0">
                                        <div class="card receipt-history-empty" style="margin:0;">
                                            Tidak ada kiriman dari Store yang menunggu diterima saat ini.
                                        </div>
                                    </template>

                                    <template x-if="storeShipments.length > 0 && !selectedStoreDoc()">
                                        <div class="card receipt-history-empty" style="margin:0;">
                                            Pilih <strong>No. Pengeluaran Store</strong> di atas untuk memuat daftar barang
                                            secara otomatis.
                                        </div>
                                    </template>

                                    <template x-if="selectedStoreDoc()">
                                        <div>
                                            <template x-if="selectedStoreDoc().has_zero_cost">
                                                <div role="alert"
                                                    style="background:#fffbeb;border:1px solid #f59e0b;border-radius:7px;padding:9px 12px;margin-bottom:10px;color:#92400e;font-size:.8rem;">
                                                    <strong>Peringatan HPP Rp 0:</strong> Salah satu barang belum memiliki
                                                    nilai HPP di Store. Saat Posting nanti, Anda wajib mengisi harga acuan
                                                    atau mengonfirmasi barang bonus/gratis.
                                                </div>
                                            </template>

                                            <template x-if="isMobileLayout">
                                                <div class="gu-receipt-item-list">
                                                    <template x-for="(item, idx) in storeItems"
                                                        :key="item.detail_pengeluaran_id">
                                                        <article class="gu-receipt-item">
                                                            <div class="gu-receipt-item-summary">
                                                                <button type="button" class="gu-receipt-item-toggle"
                                                                    @click="item.detailsExpanded = !item.detailsExpanded"
                                                                    :aria-expanded="item.detailsExpanded ? 'true' : 'false'"
                                                                    :aria-controls="'gu-store-item-details-' + idx"
                                                                    :aria-label="(item.nama || 'Barang') + ', ' + (item
                                                                        .detailsExpanded ?
                                                                        'tutup rincian' : 'buka rincian')">
                                                                    <span class="gu-receipt-item-index"
                                                                        x-text="idx + 1"></span>
                                                                    <span class="gu-receipt-item-main">
                                                                        <strong x-text="item.nama"></strong>
                                                                        <small x-text="storeRowSummary(item)"></small>
                                                                    </span>
                                                                    <span class="gu-receipt-item-status"
                                                                        :class="kondisiStatusClass(item.kondisi)"
                                                                        x-text="item.kondisi || 'Baik'"></span>
                                                                    <span class="gu-receipt-item-chevron"
                                                                        aria-hidden="true"
                                                                        x-text="item.detailsExpanded ? '⌄' : '›'"></span>
                                                                </button>
                                                            </div>
                                                            <div class="gu-receipt-item-details"
                                                                x-show="item.detailsExpanded" x-cloak
                                                                :id="'gu-store-item-details-' + idx">
                                                                <input type="hidden"
                                                                    :name="'items[' + idx + '][detail_pengeluaran_id]'"
                                                                    :value="item.detail_pengeluaran_id">
                                                                <input type="hidden"
                                                                    :name="'items[' + idx + '][barang_id]'"
                                                                    :value="item.barang_id">
                                                                <div class="gu-receipt-item-fields">
                                                                    <div class="gu-receipt-item-field">
                                                                        <span class="gu-receipt-item-label">Qty tersisa
                                                                            dikirim</span>
                                                                        <span class="gu-receipt-item-value tabular"
                                                                            x-text="formatQty(item.qty_sisa) + ' ' + (item.satuan || 'unit')"></span>
                                                                    </div>
                                                                    <div class="gu-receipt-item-field">
                                                                        <label :for="'gu-store-qty-real-' + idx">Qty
                                                                            fisik</label>
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][qty_real]'"
                                                                            :value="item.qty_real">
                                                                        <input :id="'gu-store-qty-real-' + idx"
                                                                            class="form-control tabular" type="number"
                                                                            inputmode="decimal"
                                                                            :name="'items[' + idx + '][qty_fisik]'"
                                                                            min="0"
                                                                            step="0.0001"
                                                                            x-model="item.qty_fisik"
                                                                            @input="syncConditionFromQty(item, true)">
                                                                    </div>
                                                                    <div class="gu-receipt-item-field">
                                                                        <span class="gu-receipt-item-label">Harga
                                                                            satuan</span>
                                                                        <span class="gu-receipt-item-value tabular"
                                                                            x-text="formatMoney(item.cost_snapshot) + ' · HPP Store'"></span>
                                                                    </div>
                                                                    <div class="gu-receipt-item-field">
                                                                        <span class="gu-receipt-item-label">Total
                                                                            harga</span>
                                                                        <span
                                                                            class="gu-receipt-item-value gu-receipt-item-total tabular"
                                                                            x-text="formatMoney((Number(item.qty_real) || 0) * (Number(item.cost_snapshot) || 0))"></span>
                                                                    </div>
                                                                    <div class="gu-receipt-item-field is-wide">
                                                                        <label :for="'gu-store-kondisi-' + idx">Kondisi</label>
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][qty_return]'"
                                                                            value="0">
                                                                        <div
                                                                            :style="item.kondisi === 'Baik' ? { display: 'grid', gap: '6px', gridTemplateColumns: '138px' } : (needsRusak(item) && (needsKurang(item) || needsLebih(item)) ? { display: 'grid', gap: '4px', gridTemplateColumns: 'minmax(0, 1fr) 78px 78px', alignItems: 'center' } : { display: 'grid', gap: '6px', gridTemplateColumns: '138px 86px', alignItems: 'center' })">
                                                                            <select :id="'gu-store-kondisi-' + idx"
                                                                                class="form-control"
                                                                                :name="'items[' + idx + '][kondisi]'"
                                                                                x-model="item.kondisi"
                                                                                @change="handleStoreConditionChange(item)">
                                                                                <option value="Baik">Baik</option>
                                                                                <option value="Rusak">Rusak</option>
                                                                                <option value="Kurang">Kurang</option>
                                                                                <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                                                <option value="Lebih">Lebih</option>
                                                                                <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                                            </select>
                                                                            <input x-show="needsRusak(item)" x-cloak
                                                                                :id="'gu-store-qty-rusak-' + idx"
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal"
                                                                                :name="'items[' + idx + '][qty_rusak]'"
                                                                                min="0" :max="item.qty_fisik"
                                                                                step="0.0001"
                                                                                x-model="item.qty_rusak"
                                                                                @input="syncConditionFromQty(item, true)"
                                                                                placeholder="Isi rusak"
                                                                                aria-label="Qty rusak">
                                                                            <input x-show="needsKurang(item)" x-cloak
                                                                                :id="'gu-store-qty-kurang-' + idx"
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal" readonly
                                                                                :name="'items[' + idx + '][qty_kurang]'"
                                                                                min="0" step="0.0001"
                                                                                x-model="item.qty_kurang"
                                                                                placeholder="Otomatis"
                                                                                aria-label="Qty kurang">
                                                                            <input x-show="needsLebih(item)" x-cloak
                                                                                :id="'gu-store-qty-lebih-' + idx"
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal"
                                                                                :name="'items[' + idx + '][qty_lebih]'"
                                                                                min="0" step="0.0001" readonly
                                                                                x-model="item.qty_lebih"
                                                                                placeholder="Otomatis"
                                                                                aria-label="Qty lebih">
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </article>
                                                    </template>
                                                </div>
                                            </template>

                                            <template x-if="!isMobileLayout">
                                                <div class="receipt-items-wrap" style="margin-top:12px;">
                                                    <table class="data-table receipt-items-table">
                                                        <colgroup>
                                                            <col style="width:21%;">
                                                            <col style="width:9%;">
                                                            <col style="width:8%;">
                                                            <col style="width:9%;">
                                                            <col style="width:11%;">
                                                            <col style="width:11%;">
                                                            <col style="width:31%;">
                                                        </colgroup>
                                                        <thead>
                                                            <tr>
                                                                <th>Barang</th>
                                                                <th>Satuan</th>
                                                                <th>Qty Dikirim</th>
                                                                <th>Qty Diterima</th>
                                                                <th>Harga Satuan</th>
                                                                <th>Total Harga</th>
                                                                <th>Kondisi</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <template x-for="(item, idx) in storeItems"
                                                                :key="item.detail_pengeluaran_id">
                                                                <tr>
                                                                    <td data-label="Barang" class="m-td-barang">
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][detail_pengeluaran_id]'"
                                                                            :value="item.detail_pengeluaran_id">
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][barang_id]'"
                                                                            :value="item.barang_id">
                                                                        <strong x-text="item.nama"></strong>
                                                                        <div style="font-size:.72rem;color:var(--text-muted);"
                                                                            x-text="item.kode + ' · dikirim ' + formatQty(item.qty_kirim) + (item.qty_diterima_posted > 0 ? ' · diposting ' + formatQty(item.qty_diterima_posted) : '') + (item.qty_draft > 0 ? ' · draft ' + formatQty(item.qty_draft) : '')">
                                                                        </div>
                                                                    </td>
                                                                    <td data-label="Satuan" class="m-td-satuan">
                                                                        <span class="badge badge-neutral"
                                                                            style="max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:inline-block;vertical-align:middle;"
                                                                            :title="item.satuan || '—'"
                                                                            x-text="item.satuan || '—'"></span>
                                                                    </td>
                                                                    <td data-label="Qty Dikirim">
                                                                        <span class="badge badge-neutral tabular"
                                                                            x-text="formatQty(item.qty_sisa)"
                                                                            title="Sisa kiriman Store"></span>
                                                                    </td>
                                                                    <td data-label="Qty Fisik" class="m-td-qty">
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][qty_real]'"
                                                                            :value="item.qty_real">
                                                                        <input class="form-control tabular" type="number"
                                                                            inputmode="decimal"
                                                                            :name="'items[' + idx + '][qty_fisik]'"
                                                                            min="0"
                                                                            step="0.0001"
                                                                            x-model="item.qty_fisik"
                                                                            @input="syncConditionFromQty(item, true)">
                                                                    </td>
                                                                    <td data-label="Harga Satuan"
                                                                        class="m-td-harga tabular">
                                                                        <span
                                                                            x-text="formatMoney(item.cost_snapshot)"></span>
                                                                        <small
                                                                            style="display:block;color:var(--text-muted);font-size:.66rem;">HPP
                                                                            Store</small>
                                                                    </td>
                                                                    <td data-label="Total Harga" class="m-td-total">
                                                                        <span class="tabular"
                                                                            style="font-size:.8rem;font-weight:700;"
                                                                            x-text="formatMoney((Number(item.qty_real) || 0) * (Number(item.cost_snapshot) || 0))"></span>
                                                                    </td>
                                                                    <td data-label="Kondisi"
                                                                        class="m-td-kondisi">
                                                                        <input type="hidden"
                                                                            :name="'items[' + idx + '][qty_return]'"
                                                                            value="0">
                                                                        <div
                                                                            :style="item.kondisi === 'Baik' ? { display: 'grid', gap: '4px', gridTemplateColumns: '138px' } : (needsRusak(item) && (needsKurang(item) || needsLebih(item)) ? { display: 'grid', gap: '4px', gridTemplateColumns: '138px 82px 82px', alignItems: 'center' } : { display: 'grid', gap: '4px', gridTemplateColumns: '138px 86px', alignItems: 'center' })">
                                                                            <select class="form-control"
                                                                                :name="'items[' + idx + '][kondisi]'"
                                                                                x-model="item.kondisi"
                                                                                @change="handleStoreConditionChange(item)">
                                                                                <option value="Baik">Baik</option>
                                                                                <option value="Rusak">Rusak</option>
                                                                                <option value="Kurang">Kurang</option>
                                                                                <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                                                <option value="Lebih">Lebih</option>
                                                                                <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                                            </select>
                                                                            <input x-show="needsRusak(item)" x-cloak
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal"
                                                                                :name="'items[' + idx + '][qty_rusak]'"
                                                                                min="0" :max="item.qty_fisik"
                                                                                step="0.0001"
                                                                                x-model="item.qty_rusak"
                                                                                @input="syncConditionFromQty(item, true)"
                                                                                placeholder="Isi rusak"
                                                                                aria-label="Qty rusak">
                                                                            <input x-show="needsKurang(item)" x-cloak
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal" readonly
                                                                                :name="'items[' + idx + '][qty_kurang]'"
                                                                                min="0" step="0.0001"
                                                                                x-model="item.qty_kurang"
                                                                                placeholder="Otomatis"
                                                                                aria-label="Qty kurang">
                                                                            <input x-show="needsLebih(item)" x-cloak
                                                                                class="form-control tabular"
                                                                                type="number" inputmode="decimal"
                                                                                :name="'items[' + idx + '][qty_lebih]'"
                                                                                min="0" step="0.0001" readonly
                                                                                x-model="item.qty_lebih"
                                                                                placeholder="Otomatis"
                                                                                aria-label="Qty lebih">
                                                                        </div>
                                                                    </td>
                                                                </tr>
                                                            </template>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </template>

                            <div style="margin-top:14px;padding-top:12px;border-top:1px solid var(--surface-border);">
                                <label class="form-label" for="gu-catatan-umum" style="font-size:.75rem;">Catatan
                                    Umum</label>
                                <textarea id="gu-catatan-umum" name="catatan" rows="2" maxlength="1000" class="form-control"
                                    placeholder="Catatan tambahan penerimaan (opsional)...">{{ old('catatan') }}</textarea>
                            </div>
                        </div>
                    </section>

                    <div class="gu-receipt-actions"
                        style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:24px;padding-bottom:env(safe-area-inset-bottom);">
                        <p style="margin:0;color:var(--text-muted);font-size:.8rem;">
                            Dokumen langsung diposting. Stok dan HPP Gudang Umum akan langsung bertambah saat disimpan.
                        </p>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <button type="button" class="btn btn-outline" @click="switchTab('riwayat')">Batal</button>
                            <button type="submit" class="btn btn-primary"
                                style="padding:9px 22px;font-weight:800;min-height:44px;"
                                :disabled="isSubmitting || (source === 'store' && !selectedStoreDoc())">
                                <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan'"></span>
                            </button>
                        </div>
                    </div>
                </form>

                <div x-show="dropdownOpen && dropdownRow" x-cloak data-gu-receipt-autocomplete :style="dropdownStyle"
                    style="overflow-y:auto;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:7px;box-shadow:0 12px 28px rgba(0,0,0,.22);">
                    <template x-for="brg in filteredBarangs(dropdownRow?.barang_search)" :key="brg.id">
                        <button type="button" class="receipt-picker-option"
                            style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;border-bottom:1px solid var(--surface-border);background:var(--surface-card);cursor:pointer;min-height:44px;"
                            @mousedown.prevent @click="selectBarang(dropdownRow, brg)">
                            <strong style="font-size:.82rem;">
                                <span x-html="highlightMatch(brg.kode, dropdownRow?.barang_search)"></span> —
                                <span x-html="highlightMatch(brg.nama, dropdownRow?.barang_search)"></span>
                            </strong>
                            <small style="display:block;color:var(--text-muted);font-size:.72rem;"
                                x-text="'Satuan: ' + (brg.satuan_nama || '—')"></small>
                        </button>
                    </template>
                    <div x-show="filteredBarangs(dropdownRow?.barang_search).length === 0"
                        style="padding:10px;color:var(--text-muted);font-size:.8rem;">
                        Barang tidak ditemukan di stok aktif {{ $unit->nama }}.
                    </div>
                </div>
            </div>
        @endif

        {{-- TAB 2: RIWAYAT PENERIMAAN --}}
        <div x-show="currentTab === 'riwayat'" x-cloak>
            <div class="receipt-dashboard">
                <x-search.filter-bar :action="route('unit-bisnis.admin-gu.transaksi.penerimaan.index')" target="#gu-receipt-history-results" :search-value="$search"
                    search-name="q" placeholder="Cari nomor penerimaan, PO, barang, atau supplier..."
                    aria-label="Cari riwayat penerimaan" :reset-url="route('unit-bisnis.admin-gu.transaksi.penerimaan.index', ['tab' => 'riwayat'])" :hidden="['tab' => 'riwayat']">
                    <label for="gu-status-filter" class="sr-only">Status</label>
                    <select id="gu-status-filter" name="status" data-filter-label="Status" aria-label="Status">
                        <option value="">Semua status</option>
                        @foreach (['draft' => 'Draft', 'posted' => 'Posted', 'reversed' => 'Dibatalkan (riwayat)', 'dibatalkan' => 'Dibatalkan'] as $value => $label)
                            <option value="{{ $value }}" @selected($currentStatus === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <label for="gu-source-filter" class="sr-only">Sumber</label>
                    <select id="gu-source-filter" name="sumber" data-filter-label="Sumber" aria-label="Sumber">
                        <option value="">Semua sumber</option>
                        @foreach (['supplier' => 'Supplier', 'store' => 'Store', 'lainnya' => 'Lainnya'] as $value => $label)
                            <option value="{{ $value }}" @selected($currentSumber === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <label for="gu-date-from" class="sr-only">Dari tanggal</label>
                    <input id="gu-date-from" type="date" name="dari" value="{{ $filters['dari'] ?? '' }}"
                        data-filter-label="Dari" aria-label="Dari tanggal">

                    <label for="gu-date-to" class="sr-only">Sampai tanggal</label>
                    <input id="gu-date-to" type="date" name="sampai" value="{{ $filters['sampai'] ?? '' }}"
                        data-filter-label="Sampai" aria-label="Sampai tanggal">
                </x-search.filter-bar>

                <div id="gu-receipt-history-results">
                    <section>
                        <div class="receipt-history-section-title">
                            <h3>Dokumen Penerimaan</h3>
                            <span>{{ number_format($penerimaans->total(), 0, ',', '.') }} dokumen</span>
                        </div>

                        @if ($penerimaans->count())
                            @php
                                $grouped = $penerimaans
                                    ->getCollection()
                                    ->groupBy(
                                        static fn($item): string => $item->tanggal_penerimaan?->format('Y-m-d') ??
                                            'tanpa-tanggal',
                                    );
                            @endphp

                            {{-- Mobile-only compact date-grouped list --}}
                            <div class="m-history-list">
                                @foreach ($grouped as $dateKey => $dayReceipts)
                                    @php
                                        $dateLabel =
                                            $dateKey !== 'tanpa-tanggal'
                                                ? \Carbon\Carbon::parse($dateKey)->translatedFormat('d M Y')
                                                : 'Tanpa tanggal';
                                    @endphp
                                    <div class="m-hgroup">
                                        <div class="m-hgroup-date">
                                            <span>{{ $dateLabel }}</span>
                                            <span>{{ $dayReceipts->count() }} dok</span>
                                        </div>
                                        @foreach ($dayReceipts as $p)
                                            @php
                                                $mVal = (float) $p->details->sum(
                                                    static fn($d): float => (float) ((float) ($d->total_netto ?? 0) > 0
                                                        ? $d->total_netto
                                                        : (float) $d->qty_real * (float) $d->cost),
                                                );
                                                $mQty = (float) $p->details->sum('qty_real');
                                                $mHasZeroCost =
                                                    $p->sumber_penerimaan === 'store' &&
                                                    $p->details->contains(
                                                        static fn($d): bool => (float) $d->qty_real > 0 &&
                                                            (float) ($d->cost ?? 0) <= 0,
                                                    );
                                                $mPayload = [
                                                    'id' => $p->id,
                                                    'nomor_penerimaan' => $p->nomor_penerimaan,
                                                    'tanggal' =>
                                                        $p->tanggal_penerimaan?->translatedFormat('d M Y') ?? '—',
                                                    'tanggal_kirim_store' => $p->pengeluaranStore?->tanggal_pengeluaran?->translatedFormat(
                                                        'd M Y',
                                                    ),
                                                    'unit' => $p->unitBisnis?->nama ?? $unit->nama,
                                                    'sumber_key' => (string) ($p->sumber_penerimaan ?? 'lainnya'),
                                                    'sumber' =>
                                                        $p->sumber_penerimaan === 'store'
                                                            ? ($p->pengeluaranStore?->unitBisnis?->nama ?? $storeUnitName)
                                                            : 'Lainnya',
                                                    'supplier_label' =>
                                                        $p->sumber_penerimaan === 'store'
                                                            ? ($p->pengeluaranStore?->nomor_pengeluaran ?? '—')
                                                            : ($p->supplier?->nama ?? 'Lainnya'),
                                                    'supplier_nama' => $p->supplier?->nama ?: '—',
                                                    'nomor_pengeluaran_store' => $p->pengeluaranStore?->nomor_pengeluaran ?: '—',
                                                    'nomor_surat_jalan' => $p->nomor_po_eksternal ?: '—',
                                                    'pencatat' => $p->pencatat?->name ?? '—',
                                                    'posted_by' => $p->postedBy?->name,
                                                    'status' => $p->status,
                                                    'has_zero_cost' => $mHasZeroCost,
                                                    'catatan' => $p->catatan,
                                                    'cancellation_reason' => $p->reversal_reason,
                                                    'total_netto' => $mVal,
                                                    'total_qty' => $mQty,
                                                    'post_url' =>
                                                        $p->status === 'draft' && $canCreate
                                                            ? route(
                                                                'unit-bisnis.admin-gu.transaksi.penerimaan.post',
                                                                $p,
                                                            )
                                                            : null,
                                                    'delete_url' =>
                                                        $p->status === 'draft' && $canCreate
                                                            ? route(
                                                                'unit-bisnis.admin-gu.transaksi.penerimaan.destroy',
                                                                $p,
                                                            )
                                                            : null,
                                                    'details' => $p->details
                                                        ->map(
                                                            static fn($d): array => [
                                                                'id' => $d->id,
                                                                'kode' => $d->barang?->kode ?? '—',
                                                                'nama' => $d->barang?->nama ?? $d->deskripsi_barang,
                                                                'satuan' =>
                                                                    $d->satuan?->nama ??
                                                                    ($d->barang?->satuan?->nama ?? '—'),
                                                                'qty_receipt' =>
                                                                    (float) ($d->qty_receipt ?? $d->qty_real),
                                                                'qty_real' => (float) $d->qty_real,
                                                                'kondisi' => (string) ($d->kondisi ?? 'Baik'),
                                                                'qty_rusak' => (float) ($d->qty_rusak ?? 0),
                                                                'qty_kurang' => (float) ($d->qty_kurang ?? 0),
                                                                'qty_lebih' => (float) ($d->qty_lebih ?? 0),
                                                                'cost' => (float) ($d->cost ?? 0),
                                                                'total_netto' =>
                                                                    (float) ((float) ($d->total_netto ?? 0) > 0
                                                                        ? $d->total_netto
                                                                        : (float) $d->qty_real * (float) $d->cost),
                                                            ],
                                                        )
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <button type="button" class="m-hrow"
                                                @click="openDetail(@js($mPayload))">
                                                <div class="m-hrow-main">
                                                    <div class="m-hrow-top">
                                                        <span class="receipt-rcv">{!! $highlight($p->nomor_penerimaan) !!}</span>
                                                        <span
                                                            class="badge {{ $statusBadgeClass($p->status) }}">{{ $statusLabel($p->status) }}</span>
                                                        @if ($mHasZeroCost)
                                                            <span class="badge badge-warning">HPP perlu dicek</span>
                                                        @endif
                                                    </div>
                                                    <div class="m-hrow-sub">
                                                        {{ ucfirst($p->sumber_penerimaan ?? 'lainnya') }}
                                                        @if ($p->supplier)
                                                            · {!! $highlight($p->supplier->nama) !!}
                                                        @elseif ($p->pengeluaranStore)
                                                            · {!! $highlight($p->pengeluaranStore->nomor_pengeluaran) !!}
                                                        @endif
                                                    </div>
                                                </div>
                                                <div class="m-hrow-right">
                                                    <strong class="tabular">Rp {{ $fmtMoney($mVal) }}</strong>
                                                    <span class="tabular">{{ $fmtQty($mQty) }} qty ·
                                                        {{ $p->details->count() }} brg</span>
                                                </div>
                                                <span class="m-hrow-chevron" aria-hidden="true">›</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>

                            {{-- Desktop table --}}
                            <div class="receipt-history-table-wrap">
                                <table class="receipt-history-table">
                                    <thead>
                                        <tr>
                                            <th style="width:44px;text-align:center;">No</th>
                                            <th>No. Penerimaan</th>
                                            <th>Tanggal</th>
                                            <th>Sumber / Supplier</th>
                                            <th>Total Harga</th>
                                            <th>Status</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($penerimaans as $p)
                                            @php
                                                $rowVal = (float) $p->details->sum(
                                                    static fn($d): float => (float) ((float) ($d->total_netto ?? 0) > 0
                                                        ? $d->total_netto
                                                        : (float) $d->qty_real * (float) $d->cost),
                                                );
                                                $rowQty = (float) $p->details->sum('qty_real');
                                                $rowHasZeroCost =
                                                    $p->sumber_penerimaan === 'store' &&
                                                    $p->details->contains(
                                                        static fn($d): bool => (float) $d->qty_real > 0 &&
                                                            (float) ($d->cost ?? 0) <= 0,
                                                    );
                                                $rowPayload = [
                                                    'id' => $p->id,
                                                    'nomor_penerimaan' => $p->nomor_penerimaan,
                                                    'tanggal' =>
                                                        $p->tanggal_penerimaan?->translatedFormat('d M Y') ?? '—',
                                                    'tanggal_kirim_store' => $p->pengeluaranStore?->tanggal_pengeluaran?->translatedFormat(
                                                        'd M Y',
                                                    ),
                                                    'unit' => $p->unitBisnis?->nama ?? $unit->nama,
                                                    'sumber_key' => (string) ($p->sumber_penerimaan ?? 'lainnya'),
                                                    'sumber' =>
                                                        $p->sumber_penerimaan === 'store'
                                                            ? ($p->pengeluaranStore?->unitBisnis?->nama ?? $storeUnitName)
                                                            : 'Lainnya',
                                                    'supplier_label' =>
                                                        $p->sumber_penerimaan === 'store'
                                                            ? ($p->pengeluaranStore?->nomor_pengeluaran ?? '—')
                                                            : ($p->supplier?->nama ?? 'Lainnya'),
                                                    'supplier_nama' => $p->supplier?->nama ?: '—',
                                                    'nomor_pengeluaran_store' => $p->pengeluaranStore?->nomor_pengeluaran ?: '—',
                                                    'nomor_surat_jalan' => $p->nomor_po_eksternal ?: '—',
                                                    'pencatat' => $p->pencatat?->name ?? '—',
                                                    'posted_by' => $p->postedBy?->name,
                                                    'status' => $p->status,
                                                    'has_zero_cost' => $rowHasZeroCost,
                                                    'catatan' => $p->catatan,
                                                    'cancellation_reason' => $p->reversal_reason,
                                                    'total_netto' => $rowVal,
                                                    'total_qty' => $rowQty,
                                                    'post_url' =>
                                                        $p->status === 'draft' && $canCreate
                                                            ? route(
                                                                'unit-bisnis.admin-gu.transaksi.penerimaan.post',
                                                                $p,
                                                            )
                                                            : null,
                                                    'delete_url' =>
                                                        $p->status === 'draft' && $canCreate
                                                            ? route(
                                                                'unit-bisnis.admin-gu.transaksi.penerimaan.destroy',
                                                                $p,
                                                            )
                                                            : null,
                                                    'details' => $p->details
                                                        ->map(
                                                            static fn($d): array => [
                                                                'id' => $d->id,
                                                                'kode' => $d->barang?->kode ?? '—',
                                                                'nama' => $d->barang?->nama ?? $d->deskripsi_barang,
                                                                'satuan' =>
                                                                    $d->satuan?->nama ??
                                                                    ($d->barang?->satuan?->nama ?? '—'),
                                                                'qty_receipt' =>
                                                                    (float) ($d->qty_receipt ?? $d->qty_real),
                                                                'qty_real' => (float) $d->qty_real,
                                                                'kondisi' => (string) ($d->kondisi ?? 'Baik'),
                                                                'qty_rusak' => (float) ($d->qty_rusak ?? 0),
                                                                'qty_kurang' => (float) ($d->qty_kurang ?? 0),
                                                                'qty_lebih' => (float) ($d->qty_lebih ?? 0),
                                                                'cost' => (float) ($d->cost ?? 0),
                                                                'total_netto' =>
                                                                    (float) ((float) ($d->total_netto ?? 0) > 0
                                                                        ? $d->total_netto
                                                                        : (float) $d->qty_real * (float) $d->cost),
                                                            ],
                                                        )
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <tr>
                                                <td class="tabular"
                                                    style="text-align:center;color:var(--text-muted);font-weight:700;">
                                                    {{ ($penerimaans->firstItem() ?? 1) + $loop->index }}
                                                </td>
                                                <td>
                                                    <span class="receipt-rcv">{!! $highlight($p->nomor_penerimaan) !!}</span>
                                                    @if ($p->nomor_po_eksternal)
                                                        <div style="font-size:.72rem;color:var(--text-muted);">SJ:
                                                            {{ $p->nomor_po_eksternal }}</div>
                                                    @endif
                                                </td>
                                                <td>{{ $p->tanggal_penerimaan?->translatedFormat('d M Y') ?? '—' }}</td>
                                                <td>
                                                    {{ ucfirst($p->sumber_penerimaan ?? 'lainnya') }}
                                                    @if ($p->supplier)
                                                        <div style="font-size:.74rem;color:var(--text-muted);">
                                                            {!! $highlight($p->supplier->nama) !!}</div>
                                                    @elseif ($p->pengeluaranStore)
                                                        <div style="font-size:.74rem;color:var(--text-muted);">
                                                            {!! $highlight($p->pengeluaranStore->nomor_pengeluaran) !!}</div>
                                                    @endif
                                                </td>
                                                <td class="tabular" style="font-weight:700;">Rp {{ $fmtMoney($rowVal) }}
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge {{ $statusBadgeClass($p->status) }}">{{ $statusLabel($p->status) }}</span>
                                                </td>
                                                <td>
                                                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                                        <button type="button" class="btn btn-outline"
                                                            style="padding:5px 8px;font-size:.72rem;"
                                                            @click="openDetail(@js($rowPayload))">Detail</button>
                                                        @if ($p->status === 'draft' && $canCreate)
                                                            @if ($rowHasZeroCost)
                                                                <button type="button" class="btn btn-primary"
                                                                    style="padding:5px 8px;font-size:.72rem;"
                                                                    @click="openDetail(@js($rowPayload))">Verifikasi
                                                                    &amp; Posting</button>
                                                            @else
                                                                <form method="POST"
                                                                    action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $p) }}">
                                                                    @csrf
                                                                    <button type="submit" class="btn btn-primary"
                                                                        style="padding:5px 8px;font-size:.72rem;">Posting</button>
                                                                </form>
                                                            @endif
                                                            <form method="POST"
                                                                action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.destroy', $p) }}"
                                                                onsubmit="return confirm('Hapus draft penerimaan ini? Jika berasal dari kiriman Store, qty akan kembali ke antrean.');">
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="btn btn-outline"
                                                                    style="padding:5px 8px;font-size:.72rem;color:var(--status-critical);border-color:var(--status-critical);">Hapus</button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div style="margin-top:12px;">{{ $penerimaans->links() }}</div>
                        @else
                            <div class="card receipt-history-empty">
                                Belum ada dokumen penerimaan yang sesuai.
                                @if ($canCreate)
                                    <button type="button" class="btn btn-primary"
                                        style="margin-left:8px;padding:5px 10px;font-size:.75rem;"
                                        @click="switchTab('penerimaan_baru')">Catat penerimaan</button>
                                @endif
                            </div>
                        @endif
                    </section>
                </div>
            </div>
        </div>

        {{-- DETAIL MODAL --}}
        <div class="modal-backdrop" x-show="modalDetailOpen" x-cloak x-transition.opacity>
            <div class="modal-card receipt-detail-modal">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title">Detail Penerimaan</h3>
                        <div class="receipt-detail-number" x-text="selectedDetail?.nomor_penerimaan || ''"></div>
                    </div>
                    <button type="button" class="modal-close" aria-label="Tutup detail"
                        @click="modalDetailOpen = false">&times;</button>
                </div>
                <div class="modal-body" x-show="selectedDetail">
                    <div class="receipt-detail-facts">
                        <div><span>Tanggal</span><strong x-text="selectedDetail?.tanggal || '—'"></strong></div>
                        <div><span>Unit</span><strong x-text="selectedDetail?.unit || '—'"></strong></div>
                        <div><span>Pencatat</span><strong x-text="selectedDetail?.pencatat || '—'"></strong></div>
                        <div><span>Status</span><strong x-text="statusText(selectedDetail?.status)"></strong></div>
                    </div>

                    <section class="receipt-detail-supplier">
                        <header class="receipt-detail-supplier-head">
                            <span class="receipt-detail-supplier-index">1</span>
                            <strong x-text="selectedDetail?.supplier_label || selectedDetail?.sumber || '—'"></strong>
                        </header>
                        <div class="receipt-detail-group-meta">
                            <div>
                                <span>Sumber Barang</span>
                                <strong x-text="selectedDetail?.sumber || '—'"></strong>
                            </div>
                            <template x-if="selectedDetail?.sumber_key === 'store'">
                                <div>
                                    <span>No. Pengeluaran Store</span>
                                    <strong x-text="selectedDetail?.nomor_pengeluaran_store || '—'"></strong>
                                </div>
                            </template>
                            <template x-if="selectedDetail?.sumber_key === 'store'">
                                <div>
                                    <span>Tgl Kirim Store</span>
                                    <strong x-text="selectedDetail?.tanggal_kirim_store || '—'"></strong>
                                </div>
                            </template>
                            <template x-if="selectedDetail?.sumber_key !== 'store'">
                                <div>
                                    <span>Nama Supplier</span>
                                    <strong x-text="selectedDetail?.supplier_nama || '—'"></strong>
                                </div>
                            </template>
                            <template x-if="selectedDetail?.sumber_key !== 'store'">
                                <div>
                                    <span>Nomor Surat Jalan</span>
                                    <strong x-text="selectedDetail?.nomor_surat_jalan || '—'"></strong>
                                </div>
                            </template>
                        </div>
                        <p class="receipt-detail-group-note" x-show="selectedDetail?.catatan">
                            Catatan: <span x-text="selectedDetail?.catatan"></span>
                        </p>
                        <p class="receipt-detail-group-note" x-show="selectedDetail?.cancellation_reason">
                            Alasan pembatalan: <span x-text="selectedDetail?.cancellation_reason"></span>
                        </p>

                        <div x-show="selectedDetail?.status === 'draft' && detailHasZeroCost(selectedDetail)" x-cloak
                            role="alert"
                            style="background:#fffbeb;border:1px solid #f59e0b;border-radius:7px;padding:9px 12px;margin-bottom:10px;color:#92400e;font-size:.78rem;">
                            <strong>Verifikasi HPP Rp 0 sebelum Posting:</strong> Barang dari Store berikut belum memiliki
                            HPP. Isi <strong>Harga Acuan</strong> pada kolom harga atau centang konfirmasi bonus/gratis di
                            bawah sebelum klik <strong>Posting ke Stok</strong>.
                        </div>

                        <form id="gu-modal-post-form" method="POST" :action="selectedDetail?.post_url || '#'">
                            @csrf
                            <div class="receipt-detail-table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Barang</th>
                                            <th>Satuan</th>
                                            <th>Qty Dikirim</th>
                                            <th>Qty Diterima</th>
                                            <th>Harga Satuan</th>
                                            <th>Total Harga</th>
                                            <th>Kondisi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="dt in (selectedDetail?.details || [])" :key="dt.id">
                                            <tr>
                                                <td data-label="Barang">
                                                    <div style="font-weight:700;" x-text="dt.nama"></div>
                                                    <div style="font-size:.68rem;color:var(--text-muted);"
                                                        x-text="dt.kode"></div>
                                                </td>
                                                <td data-label="Satuan">
                                                    <span class="badge badge-neutral"
                                                        x-text="dt.satuan || '—'"></span>
                                                </td>
                                                <td data-label="Qty Dikirim" class="tabular"
                                                    x-text="formatQty(dt.qty_receipt)"></td>
                                                <td data-label="Qty Diterima" class="tabular"
                                                    x-text="formatQty(dt.qty_real)"></td>
                                                <td data-label="Harga Satuan" class="tabular">
                                                    <template
                                                        x-if="selectedDetail?.status === 'draft' && selectedDetail?.sumber_key === 'store' && Number(dt.qty_real) > 0 && Number(dt.cost) <= 0">
                                                        <input type="number" min="0" step="0.01"
                                                            :name="'override_costs[' + dt.id + ']'"
                                                            class="form-control tabular"
                                                            style="min-width:110px;padding:4px 6px;font-size:.74rem;"
                                                            placeholder="Harga acuan">
                                                    </template>
                                                    <template
                                                        x-if="!(selectedDetail?.status === 'draft' && selectedDetail?.sumber_key === 'store' && Number(dt.qty_real) > 0 && Number(dt.cost) <= 0)">
                                                        <span x-text="formatMoney(dt.cost)"></span>
                                                    </template>
                                                </td>
                                                <td data-label="Total Harga" class="tabular"
                                                    x-text="formatMoney(dt.total_netto)"></td>
                                                <td data-label="Kondisi">
                                                    <span class="badge"
                                                        :class="(dt.kondisi || 'Baik') === 'Baik' ? 'badge-success' : 'badge-warning'"
                                                        x-text="dt.kondisi || 'Baik'"></span>
                                                    <div x-show="dt.qty_rusak > 0 || dt.qty_kurang > 0 || dt.qty_lebih > 0"
                                                        style="font-size:.68rem;color:var(--text-muted);margin-top:2px;">
                                                        <span x-show="dt.qty_rusak > 0"
                                                            x-text="'Rusak ' + formatQty(dt.qty_rusak)"></span>
                                                        <span x-show="dt.qty_rusak > 0 && (dt.qty_kurang > 0 || dt.qty_lebih > 0)"> · </span>
                                                        <span x-show="dt.qty_kurang > 0"
                                                            x-text="'Kurang ' + formatQty(dt.qty_kurang)"></span>
                                                        <span x-show="dt.qty_kurang > 0 && dt.qty_lebih > 0"> · </span>
                                                        <span x-show="dt.qty_lebih > 0"
                                                            x-text="'Lebih ' + formatQty(dt.qty_lebih)"></span>
                                                    </div>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                                <div class="receipt-detail-subtotal">
                                    <span>Subtotal Harga</span>
                                    <strong x-text="formatMoney(selectedDetail?.total_netto || 0)"></strong>
                                </div>
                            </div>

                            <label x-show="selectedDetail?.status === 'draft' && detailHasZeroCost(selectedDetail)" x-cloak
                                style="display:flex;align-items:center;gap:8px;margin-top:10px;font-size:.78rem;color:var(--text-primary);cursor:pointer;">
                                <input type="checkbox" name="confirm_zero_cost" value="1">
                                Saya konfirmasi barang dengan HPP Rp 0 memang bonus/gratis.
                            </label>
                        </form>
                    </section>
                </div>
                <div class="modal-footer" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
                    <a x-show="selectedDetail?.id" :href="detailUrl(selectedDetail?.id)" class="btn btn-outline">Cetak
                        Bukti</a>
                    <template x-if="selectedDetail?.delete_url">
                        <form method="POST" :action="selectedDetail.delete_url"
                            onsubmit="return confirm('Hapus draft penerimaan ini? Jika berasal dari kiriman Store, qty akan kembali ke antrean.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline"
                                style="color:var(--status-critical);border-color:var(--status-critical);">Hapus
                                Draft</button>
                        </form>
                    </template>
                    <template x-if="selectedDetail?.post_url">
                        <button type="submit" form="gu-modal-post-form" class="btn btn-primary">Posting ke Stok</button>
                    </template>
                    <button type="button" class="btn btn-outline" @click="modalDetailOpen = false">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection
