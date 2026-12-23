@extends('layouts.app')

@section('title', 'Penerimaan Barang — SIGMA Store')
@section('mobile_title', 'Penerimaan Barang')

@push('styles')
    @vite('resources/css/pages/store/penerimaan/index.css')
@endpush

@section('content')
    @php
        $barangsPayload = $barangs->map(function ($b) {
            return [
                'id' => $b->id,
                'kode' => $b->kode,
                'nama' => $b->nama,
                'kategori_nama' => $b->kategori?->nama ?? 'Umum',
                'satuan_id' => $b->satuan_id,
                'satuan_nama' => $b->satuan?->nama ?? 'unit',
            ];
        });

        $oldItems = old('items');
        $blankItem = [
            'barang_id' => '',
            'barang_search' => '',
            'kategori_nama' => '-',
            'satuan_id' => '',
            'satuan_nama' => '-',
            'qty_diterima' => 0,
            'kondisi' => 'Baik',
            'qty_rusak' => 0,
            'qty_kurang' => 0,
            'qty_lebih' => 0,
            'pemakai' => '',
            'harga_satuan' => 0,
            'total_harga' => 0,
            'catatan' => '',
            'showDropdown' => false,
            'showOptional' => false,
            'expanded' => true,
        ];
        $initialItems = is_array($oldItems) && count($oldItems) > 0 ? array_values($oldItems) : [$blankItem];

        $oldSourceGroups = old('source_groups');
        if (is_array($oldSourceGroups) && count($oldSourceGroups) > 0) {
            $initialSourceGroups = array_values($oldSourceGroups);
            foreach ($initialSourceGroups as $groupIndex => &$sourceGroup) {
                if (!isset($sourceGroup['items']) || !is_array($sourceGroup['items']) || count($sourceGroup['items']) === 0) {
                    $sourceGroup['items'] = $groupIndex === 0 && is_array($oldItems) && count($oldItems) > 0 ? $oldItems : [$blankItem];
                }
            }
            unset($sourceGroup);
        } else {
            $initialSourceGroups = [
                [
                    'sumber_supplier' => old('sumber_supplier'),
                    'pemesan' => old('pemesan'),
                    'pengambil_barang' => old('pengambil_barang'),
                    'metode_pembayaran' => old('metode_pembayaran', ''),
                    'catatan_rekap' => old('catatan_rekap'),
                    'tanpa_surat_jalan' => old('tanpa_surat_jalan', 'ada'),
                    'alasan_tanpa_sj' => old('alasan_tanpa_sj'),
                    'items' => $initialItems,
                ],
            ];
        }

        $canCreateStorePenerimaan =
            auth()
                ->user()
                ?->canAny(['store_penerimaan.create', 'store.create', 'store.penerimaan']) ?? false;
        $canCreateBarangMaster = auth()->user()?->can('barang.create') ?? false;
        $canCreateSatuanMaster = auth()->user()?->can('satuan.create') ?? false;
        $hasActiveHistoryFilter = trim((string) $search) !== '' || trim((string) $supplier) !== '' || ($dateFrom ?? '') !== '' || ($dateTo ?? '') !== '';

        $penerimaanConfig = [
            'currentTab' => !$canCreateStorePenerimaan
                ? 'riwayat_penerimaan'
                : ($errors->has('search') || $errors->has('q')
                    ? 'riwayat_penerimaan'
                    : ($errors->any() || old('items') || old('source_groups')
                        ? 'penerimaan_baru'
                        : $activeTab ?? 'penerimaan_baru')),
            'validationErrors' => $errors->getMessages(),
            'barangsList' => $barangsPayload,
            'satuansList' => $satuans
                ->map(
                    fn($s) => [
                        'id_satuan' => $s->id_satuan,
                        'nama' => $s->nama,
                        'nama_panjang' => $s->nama_panjang,
                    ],
                )
                ->values(),
            'historyDateFrom' => $dateFrom,
            'historyDateTo' => $dateTo,
            'sourceGroups' => $initialSourceGroups,
            'nomorRcvDatePrefix' => $nomorRcvDatePrefix,
            'receiptSupplierPrefixes' => $receiptSupplierPrefixes,
            'receiptNextSequence' => (int) $receiptNextSequence,
            'receiptUsedTokens' => array_values($receiptUsedTokens),
            'quickAddSatuanUrl' => '/quick-add/satuan',
            'csrfToken' => csrf_token(),
        ];
    @endphp

    <script>
        (function() {
            const config = @json($penerimaanConfig);

            function storePenerimaanApp() {
                return {
                    currentTab: config.currentTab,
                    validationErrors: config.validationErrors,
                    clientErrors: {},
                    barangsList: Array.isArray(config.barangsList) ? [...config.barangsList] : [],
                    satuansList: Array.isArray(config.satuansList) ? [...config.satuansList] : [],
                    isMobile: window.matchMedia('(max-width: 767px)').matches,
                    activeRowIndex: null,
                    activeGroupIndex: null,
                    dropdownOpen: false,
                    dropdownRow: null,
                    dropdownAnchor: null,
                    dropdownStyle: {},
                    unitDropdownOpen: false,
                    unitDropdownRow: null,
                    unitDropdownAnchor: null,
                    unitDropdownStyle: {},
                    unitDropdownError: '',
                    unitCreating: false,
                    selectedDetailPenerimaan: null,
                    modalDetailOpen: false,
                    isSubmitting: false,
                    historyDateFrom: config.historyDateFrom,
                    historyDateTo: config.historyDateTo,
                    sourceGroups: Array.isArray(config.sourceGroups) ? JSON.parse(JSON.stringify(config.sourceGroups)) : [],
                    nomorRcvDatePrefix: config.nomorRcvDatePrefix,
                    receiptSupplierPrefixes: config.receiptSupplierPrefixes || {},
                    receiptNextSequence: config.receiptNextSequence || 1,
                    receiptUsedTokens: config.receiptUsedTokens || [],
                    receiptTokenBySupplier: {},
                    receiptTokenOwners: {},
                    receiptTokensInUse: new Set(),
                    duplicateBarangMessage: 'Barang yang sama hanya boleh dimasukkan satu kali dalam supplier ini.',

                    init() {
                        this.viewportQuery = window.matchMedia('(max-width: 767px)');
                        this.viewportHandler = (event) => {
                            this.isMobile = event.matches;
                            this.syncBodyScrollLock();
                            if (!this.isMobile) {
                                this.refreshDropdownPosition();
                                this.refreshUnitDropdownPosition();
                            }
                        };
                        this.viewportQuery.addEventListener('change', this.viewportHandler);

                        this.dropdownScrollHandler = () => {
                            if (this.isMobile) return;
                            this.refreshDropdownPosition();
                            this.refreshUnitDropdownPosition();
                        };
                        document.addEventListener('scroll', this.dropdownScrollHandler, true);

                        this.turboBeforeCacheHandler = () => {
                            document.body.classList.remove('sheet-open');
                        };
                        document.addEventListener('turbo:before-cache', this.turboBeforeCacheHandler);

                        this.sourceGroups.forEach(group => {
                            if (typeof group.expanded === 'undefined') group.expanded = true;
                            if (typeof group.metaExpanded === 'undefined') group.metaExpanded = true;
                            if (typeof group.itemFilter === 'undefined') group.itemFilter = '';
                            group.tanpa_surat_jalan = ['belum_ada', true, 1, '1', 'true', 'on', 'yes'].includes(
                                group.tanpa_surat_jalan) ? 'belum_ada' : 'ada';
                            if (typeof group.alasan_tanpa_sj === 'undefined') group.alasan_tanpa_sj = '';
                            if (!Array.isArray(group.items) || group.items.length === 0) {
                                group.items = [this.defaultItem()];
                            }
                            group.items.forEach((row, idx) => {
                                if (row.barang_id) {
                                    const found = this.barangsList.find(b => String(b.id) === String(row.barang_id));
                                    if (found) {
                                        row.barang_search = found.kode + ' — ' + found.nama;
                                        row.kategori_nama = found.kategori_nama;
                                        row.satuan_id = row.satuan_id || found.satuan_id;
                                        row.satuan_nama = found.satuan_nama;
                                    }
                                }
                                const satuan = this.satuansList.find(item => String(item.id_satuan) === String(row.satuan_id));
                                row.satuan_search = row.satuan_id ? (satuan?.nama || row.satuan_nama || '') : '';
                                row.showDropdown = false;
                                row.showOptional = Boolean(row.showOptional || String(row.pemakai || '').trim() || Number(row.harga_satuan || 0) > 0);
                                row.expanded = typeof row.expanded === 'boolean'
                                    ? row.expanded
                                    : (group.items.length === 1 || idx === group.items.length - 1);
                            });
                        });
                        this.initializeReceiptNumbers();
                    },

                    destroy() {
                        this.viewportQuery?.removeEventListener('change', this.viewportHandler);
                        document.removeEventListener('scroll', this.dropdownScrollHandler, true);
                        document.removeEventListener('turbo:before-cache', this.turboBeforeCacheHandler);
                        document.body.classList.remove('sheet-open');
                    },

                    syncBodyScrollLock() {
                        const shouldLock = this.modalDetailOpen || (this.isMobile && (this.dropdownOpen || this.unitDropdownOpen));
                        document.body.classList.toggle('sheet-open', shouldLock);
                    },

                    openDetailModal(receipt) {
                        this.selectedDetailPenerimaan = receipt;
                        this.modalDetailOpen = true;
                        this.syncBodyScrollLock();
                    },

                    closeDetailModal() {
                        this.modalDetailOpen = false;
                        this.syncBodyScrollLock();
                    },

                    receiptNumberPreview(groupIndex) {
                        const group = this.sourceGroups[groupIndex];
                        return group?.nomor_rcv_prefix ?
                            this.receiptNumberForGroup(groupIndex, group.nomor_rcv_prefix) :
                            'Token RCV habis';
                    },

                    supplierReceiptKey(supplier) {
                        return '$' + String(supplier || '');
                    },

                    initializeReceiptNumbers() {
                        this.receiptTokenBySupplier = {};
                        this.receiptTokenOwners = {};
                        this.receiptTokensInUse = new Set((this.receiptUsedTokens || []).map(String));

                        Object.entries(this.receiptSupplierPrefixes || {}).forEach(([supplier, prefix]) => {
                            const token = prefix.slice(this.nomorRcvDatePrefix.length, -1);
                            this.receiptTokenBySupplier[this.supplierReceiptKey(supplier)] = token;
                            this.receiptTokenOwners[token] = supplier;
                            this.receiptTokensInUse.add(token);
                        });

                        this.sourceGroups.forEach(group => {
                            group.nomor_rcv_prefix = '';
                            group.nomor_penerimaan_preview = '';
                        });
                        this.sourceGroups.forEach((group, index) => {
                            if (String(group.sumber_supplier || '').trim()) {
                                this.assignReceiptToken(index);
                            } else {
                                this.ensureReceiptToken(index);
                            }
                        });
                    },

                    ensureReceiptToken(groupIndex) {
                        const group = this.sourceGroups[groupIndex];
                        if (group?.nomor_rcv_prefix) return;

                        const token = this.allocateReceiptToken();
                        if (!token) {
                            group.nomor_rcv_prefix = '';
                            group.nomor_penerimaan_preview = '';
                            return;
                        }

                        group.nomor_rcv_prefix = this.nomorRcvDatePrefix + token + '-';
                        group.nomor_penerimaan_preview = this.receiptNumberForGroup(groupIndex, group.nomor_rcv_prefix);
                    },

                    assignReceiptToken(groupIndex) {
                        const group = this.sourceGroups[groupIndex];
                        const supplier = String(group?.sumber_supplier || '').trim();
                        this.ensureReceiptToken(groupIndex);
                        if (!supplier || !group.nomor_rcv_prefix) return;

                        const key = this.supplierReceiptKey(supplier);
                        const existingPrefix = this.receiptSupplierPrefixes[supplier];
                        const sameSupplierGroup = this.sourceGroups.find((candidate, index) =>
                            index !== groupIndex &&
                            String(candidate.sumber_supplier || '').trim() === supplier &&
                            candidate.nomor_rcv_prefix
                        );
                        const desiredPrefix = existingPrefix || sameSupplierGroup?.nomor_rcv_prefix || group.nomor_rcv_prefix;
                        const oldToken = group.nomor_rcv_prefix.slice(this.nomorRcvDatePrefix.length, -1);
                        let token = desiredPrefix.slice(this.nomorRcvDatePrefix.length, -1);
                        const tokenOwner = this.receiptTokenOwners[token];

                        if (tokenOwner && tokenOwner !== supplier) {
                            token = this.allocateReceiptToken();
                            if (!token) {
                                group.nomor_rcv_prefix = '';
                                group.nomor_penerimaan_preview = '';
                                return;
                            }
                        }

                        if (oldToken !== token &&
                            !this.receiptTokenOwners[oldToken] &&
                            !this.receiptUsedTokens.includes(oldToken) &&
                            !this.sourceGroups.some((candidate, index) =>
                                index !== groupIndex && candidate.nomor_rcv_prefix?.endsWith(oldToken + '-')
                            )) {
                            this.receiptTokensInUse.delete(oldToken);
                        }

                        this.receiptTokensInUse.add(token);
                        this.receiptTokenOwners[token] = supplier;
                        this.receiptTokenBySupplier[key] = token;
                        group.nomor_rcv_prefix = this.nomorRcvDatePrefix + token + '-';
                        group.nomor_penerimaan_preview = this.receiptNumberForGroup(groupIndex, group.nomor_rcv_prefix);
                    },

                    allocateReceiptToken() {
                        let token = '';
                        const randomValues = new Uint32Array(1);
                        for (let attempt = 0; attempt < 1000 && !token; attempt += 1) {
                            window.crypto.getRandomValues(randomValues);
                            const candidate = String(randomValues[0] % 1000).padStart(3, '0');
                            if (!this.receiptTokensInUse.has(candidate)) token = candidate;
                        }
                        if (!token) {
                            for (let candidate = 0; candidate < 1000; candidate += 1) {
                                const available = String(candidate).padStart(3, '0');
                                if (!this.receiptTokensInUse.has(available)) {
                                    token = available;
                                    break;
                                }
                            }
                        }
                        if (token) this.receiptTokensInUse.add(token);
                        return token;
                    },

                    receiptNumberForGroup(groupIndex, prefix) {
                        const nextSequence = this.receiptNextSequence + groupIndex;
                        return prefix + String(nextSequence).padStart(4, '0');
                    },

                    receiptDetails(receipt) {
                        return Array.isArray(receipt?.details) && receipt.details.length > 0 ? receipt.details : [];
                    },

                    receiptQty(receipt, field) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + Number(item[field] ?? (
                            field === 'qty_real' ? item.qty_diterima : 0) ?? 0), 0);
                    },

                    receiptLineValue(item) {
                        return Number(item.total_netto ?? item.total_harga ?? (Number(item.qty_real ?? item.qty_diterima ?? 0) * Number(item.cost ?? item.harga_satuan ?? 0)));
                    },

                    receiptValue(receipt) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + this.receiptLineValue(item), 0);
                    },

                    receiptIssueValue(receipt, field) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + Number(item[field] || 0) * Number(item.cost ?? item.harga_satuan ?? 0), 0);
                    },

                    receiptUsableValue(receipt) {
                        return Math.max(0, this.receiptValue(receipt) - this.receiptIssueValue(receipt, 'qty_return'));
                    },

                    receiptMoney(value) {
                        return 'Rp' + new Intl.NumberFormat('id-ID').format(Number(value || 0));
                    },

                    receiptDate(value) {
                        if (!value) return '—';
                        const date = new Date(value);
                        return Number.isNaN(date.getTime()) ? value : new Intl.DateTimeFormat('id-ID', {
                            day: 'numeric',
                            month: 'short',
                            year: 'numeric'
                        }).format(date);
                    },

                    defaultItem() {
                        return {
                            barang_id: '',
                            barang_search: '',
                            kategori_nama: '-',
                            satuan_id: '',
                            satuan_nama: '-',
                            satuan_search: '',
                            qty_diterima: 0,
                            kondisi: 'Baik',
                            qty_rusak: 0,
                            qty_kurang: 0,
                            qty_lebih: 0,
                            pemakai: '',
                            harga_satuan: 0,
                            total_harga: 0,
                            catatan: '',
                            showDropdown: false,
                            showOptional: false,
                            expanded: true,
                        };
                    },

                    defaultSourceGroup() {
                        return {
                            sumber_supplier: '',
                            pemesan: '',
                            pengambil_barang: '',
                            metode_pembayaran: '',
                            catatan_rekap: '',
                            tanpa_surat_jalan: 'ada',
                            alasan_tanpa_sj: '',
                            items: [this.defaultItem()],
                            expanded: true,
                            metaExpanded: true,
                            itemFilter: '',
                        };
                    },

                    addSourceGroup() {
                        this.sourceGroups.push(this.defaultSourceGroup());
                        this.ensureReceiptToken(this.sourceGroups.length - 1);
                    },

                    removeSourceGroup(index) {
                        if (this.sourceGroups.length > 1) {
                            this.sourceGroups.splice(index, 1);
                        }
                    },

                    addRow(groupIndex) {
                        const group = this.sourceGroups[groupIndex];
                        if (this.isMobile) {
                            (group.items || []).forEach(r => {
                                if (r.barang_id && !this.rowHasError(groupIndex, group.items.indexOf(r))) {
                                    r.expanded = false;
                                }
                            });
                        }
                        const newRow = this.defaultItem();
                        group.items.push(newRow);
                        group.itemFilter = '';
                        delete this.clientErrors[`source_groups.${groupIndex}.items`];
                    },

                    rowHasError(groupIndex, itemIndex) {
                        const prefix = `source_groups.${groupIndex}.items.${itemIndex}.`;
                        return Object.keys(this.clientErrors).some(k => k.startsWith(prefix)) ||
                            Object.keys(this.validationErrors || {}).some(k => k.startsWith(prefix));
                    },

                    matchesItemFilter(group, row) {
                        const q = this.normalizeSearch(group.itemFilter);
                        if (!q || row.expanded) return true;
                        return this.normalizeSearch(row.barang_search).includes(q) ||
                            this.normalizeSearch(row.kategori_nama).includes(q) ||
                            this.normalizeSearch(row.pemakai).includes(q);
                    },

                    itemCardSubmeta(row) {
                        const parts = [];
                        if (Number(row.qty_diterima || 0) > 0) {
                            parts.push(row.qty_diterima + ' ' + (row.satuan_nama && row.satuan_nama !== '-' ? row.satuan_nama : 'unit'));
                        }
                        if (row.kondisi && row.kondisi !== 'Baik') parts.push(row.kondisi);
                        const subtotal = Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0);
                        if (subtotal > 0) parts.push(this.receiptMoney(subtotal));
                        return parts.join(' · ') || 'Ketuk untuk lengkapi';
                    },

                    metaSummaryText(group) {
                        const parts = [
                            group.metode_pembayaran || 'Pembayaran belum dipilih',
                            group.pemesan ? 'Pemesan: ' + group.pemesan : '',
                            group.tanpa_surat_jalan === 'belum_ada' ? 'SJ belum ada' : 'SJ ada',
                        ].filter(Boolean);
                        return parts.join(' · ');
                    },

                    removeRow(groupIndex, itemIndex) {
                        const rows = this.sourceGroups[groupIndex].items;
                        if (rows.length > 1) {
                            rows.splice(itemIndex, 1);
                        } else {
                            rows.splice(0, 1, this.defaultItem());
                        }
                        this.clearDuplicateBarangErrors(groupIndex);
                    },

                    stepQty(row, delta, groupIndex, itemIndex) {
                        const next = Math.max(0, Number(row.qty_diterima || 0) + delta);
                        row.qty_diterima = next;
                        this.clearError(`source_groups.${groupIndex}.items.${itemIndex}.qty_diterima`);
                    },

                    groupQty(group) {
                        return (group.items || []).reduce((total, row) => total + Number(row.qty_diterima || 0), 0);
                    },

                    groupTotal(group) {
                        return (group.items || []).reduce((total, row) => total + (Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0)), 0);
                    },

                    totalFilledItems() {
                        return this.sourceGroups.reduce((total, group) =>
                            total + (group.items || []).filter(row => !this.isBlankItem(row)).length, 0);
                    },

                    totalQtyAllGroups() {
                        return this.sourceGroups.reduce((total, group) => total + this.groupQty(group), 0);
                    },

                    itemCardTitle(row, itemIndex) {
                        const label = String(row.barang_search || '').trim();
                        return label || ('Barang #' + (itemIndex + 1));
                    },

                    isBlankItem(row) {
                        return !row.barang_id &&
                            !String(row.barang_search || '').trim() &&
                            Number(row.qty_diterima || 0) === 0 &&
                            !row.satuan_id &&
                            (row.kondisi || 'Baik') === 'Baik' &&
                            Number(row.qty_rusak || 0) === 0 &&
                            Number(row.qty_kurang || 0) === 0 &&
                            Number(row.qty_lebih || 0) === 0 &&
                            !String(row.pemakai || '').trim() &&
                            Number(row.harga_satuan || 0) === 0 &&
                            !String(row.catatan || '').trim();
                    },

                    fieldError(field) {
                        return this.clientErrors[field] || this.validationErrors[field]?.[0] || '';
                    },

                    clearError(field) {
                        delete this.clientErrors[field];
                        if (this.validationErrors && Array.isArray(this.validationErrors[field])) {
                            delete this.validationErrors[field];
                        }
                    },

                    suratJalanLabel(receipt) {
                        return receipt?.tanpa_surat_jalan ? 'Belum ada' : 'Ada';
                    },

                    validateReceipt(event) {
                        if (this.isSubmitting) return;

                        const form = event.target;
                        const errors = {};
                        const tanggal = document.getElementById('receipt-tanggal-diterima');
                        const tanggalValue = String(tanggal?.value || '');
                        const maxTanggal = String(tanggal?.getAttribute('max') || '');

                        this.sourceGroups.forEach((group, index) => this.assignReceiptToken(index));

                        if (!tanggalValue) {
                            errors.tanggal_diterima = 'Tanggal penerimaan wajib diisi.';
                        } else if (maxTanggal && tanggalValue > maxTanggal) {
                            errors.tanggal_diterima = 'Tanggal penerimaan tidak boleh melebihi hari ini.';
                        }

                        this.sourceGroups.forEach((group, index) => {
                            const prefix = `source_groups.${index}`;
                            [
                                ['sumber_supplier', 'Nama supplier wajib diisi pada setiap kelompok sumber.'],
                                ['pemesan', 'Nama pemesan / order wajib diisi pada kelompok sumber.'],
                                ['pengambil_barang', 'Nama pengambil barang / ekspedisi wajib diisi pada kelompok sumber.'],
                                ['metode_pembayaran', 'Metode pembayaran wajib dipilih pada kelompok sumber.'],
                            ].forEach(([name, message]) => {
                                if (!String(group?.[name] ?? '').trim()) {
                                    errors[`${prefix}.${name}`] = message;
                                }
                            });
                            if (group.tanpa_surat_jalan === 'belum_ada' && String(group.alasan_tanpa_sj || '').trim().length < 3) {
                                errors[`${prefix}.alasan_tanpa_sj`] = 'Catatan surat jalan menyusul wajib diisi minimal 3 karakter.';
                            }
                        });

                        this.sourceGroups.forEach((group, groupIndex) => {
                            const filledRows = (group.items || []).filter(row => !this.isBlankItem(row));
                            if (filledRows.length === 0) {
                                errors[`source_groups.${groupIndex}.items`] = 'Tambahkan minimal satu barang untuk supplier ini.';
                            }

                            const selectedBarangIds = new Set();
                            (group.items || []).forEach((row, itemIndex) => {
                                if (this.isBlankItem(row)) return;

                                const prefix = `source_groups.${groupIndex}.items.${itemIndex}`;
                                if (!row.barang_id) {
                                    errors[`${prefix}.barang_id`] = 'Pilih barang dari daftar hasil pencarian.';
                                } else if (selectedBarangIds.has(String(row.barang_id))) {
                                    errors[`${prefix}.barang_id`] = this.duplicateBarangMessage;
                                } else {
                                    selectedBarangIds.add(String(row.barang_id));
                                }
                                if (!Number.isInteger(Number(row.qty_diterima)) || Number(row.qty_diterima) < 1) {
                                    errors[`${prefix}.qty_diterima`] = 'Qty diterima wajib diisi minimal 1.';
                                }
                                if (!row.satuan_id) {
                                    errors[`${prefix}.satuan_id`] = 'Satuan barang wajib dipilih.';
                                }
                                if (['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi) &&
                                    (!Number.isInteger(Number(row.qty_rusak)) || Number(row.qty_rusak) < 1 || Number(row.qty_rusak) > Number(row.qty_diterima))) {
                                    errors[`${prefix}.qty_rusak`] = 'Qty rusak harus minimal 1 dan tidak melebihi qty diterima.';
                                }
                                if (['Kurang', 'Rusak dan Kurang'].includes(row.kondisi) &&
                                    (!Number.isInteger(Number(row.qty_kurang)) || Number(row.qty_kurang) < 1)) {
                                    errors[`${prefix}.qty_kurang`] = 'Isi jumlah barang yang kurang minimal 1.';
                                }
                                if (['Lebih', 'Rusak dan Lebih'].includes(row.kondisi) &&
                                    (!Number.isInteger(Number(row.qty_lebih)) || Number(row.qty_lebih) < 1 || Number(row.qty_lebih) > Number(row.qty_diterima))) {
                                    errors[`${prefix}.qty_lebih`] = 'Qty lebih harus minimal 1 dan tidak melebihi qty diterima.';
                                }
                            });
                        });

                        this.clientErrors = errors;
                        if (Object.keys(errors).length > 0) {
                            this.isSubmitting = false;
                            this.currentTab = 'penerimaan_baru';
                            const firstError = Object.keys(errors)[0];
                            const groupMatch = firstError.match(/^source_groups\.(\d+)\./);
                            if (groupMatch && this.sourceGroups[Number(groupMatch[1])]) {
                                const errGroup = this.sourceGroups[Number(groupMatch[1])];
                                errGroup.expanded = true;
                                const itemMatch = firstError.match(/^source_groups\.\d+\.items\.(\d+)\./);
                                if (itemMatch && errGroup.items?.[Number(itemMatch[1])]) {
                                    errGroup.items[Number(itemMatch[1])].expanded = true;
                                } else {
                                    errGroup.metaExpanded = true;
                                }
                            }
                            this.$nextTick(() => {
                                const field = document.querySelector(`[data-field="${firstError}"]`);
                                field?.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'center'
                                });
                                field?.focus({
                                    preventScroll: true
                                });
                            });
                            return;
                        }

                        this.isSubmitting = true;
                        this.$nextTick(() => form.submit());
                    },

                    selectBarang(row, brg) {
                        const groupIndex = this.sourceGroups.findIndex(group => group.items.includes(row));
                        const itemIndex = this.sourceGroups[groupIndex].items.indexOf(row);
                        if (this.isBarangSelectedInGroup(groupIndex, row, brg.id)) {
                            this.clientErrors[`source_groups.${groupIndex}.items.${itemIndex}.barang_id`] = this.duplicateBarangMessage;
                            return;
                        }

                        row.barang_id = brg.id;
                        delete this.clientErrors[`source_groups.${groupIndex}.items.${itemIndex}.barang_id`];
                        this.clearDuplicateBarangErrors(groupIndex);
                        row.barang_search = brg.kode + ' — ' + brg.nama;
                        row.kategori_nama = brg.kategori_nama;
                        row.satuan_id = brg.satuan_id;
                        row.satuan_nama = brg.satuan_nama;
                        row.satuan_search = brg.satuan_nama;
                        row.showDropdown = false;
                        this.closeBarangDropdown();
                    },

                    openBarangDropdown(row, groupIndex, itemIndex, event) {
                        this.closeUnitDropdown();
                        this.dropdownRow = row;
                        this.activeGroupIndex = groupIndex;
                        this.activeRowIndex = itemIndex;
                        this.dropdownAnchor = event.currentTarget;
                        this.dropdownOpen = true;
                        this.syncBodyScrollLock();
                        this.$nextTick(() => {
                            if (this.isMobile) {
                                this.$refs.barangSheetSearch?.focus({ preventScroll: true });
                            } else {
                                this.refreshDropdownPosition();
                            }
                        });
                    },

                    refreshDropdownPosition() {
                        if (!this.dropdownOpen || this.isMobile || !this.dropdownAnchor?.isConnected) return;
                        const rect = this.dropdownAnchor.getBoundingClientRect();
                        const pad = 8;
                        const width = Math.min(Math.max(rect.width, 260), window.innerWidth - pad * 2);
                        const left = Math.max(pad, Math.min(rect.left, window.innerWidth - width - pad));
                        const below = window.innerHeight - rect.bottom - pad;
                        const above = rect.top - pad;
                        const openAbove = below < 180 && above > below;
                        const maxHeight = Math.max(120, Math.min(260, openAbove ? above : below));

                        this.dropdownStyle = {
                            position: 'fixed',
                            left: `${left}px`,
                            width: `${width}px`,
                            top: openAbove ? 'auto' : `${rect.bottom + 2}px`,
                            bottom: openAbove ? `${window.innerHeight - rect.top + 2}px` : 'auto',
                            maxHeight: `${maxHeight}px`,
                            zIndex: 100000,
                        };
                    },

                    closeBarangDropdown() {
                        this.dropdownOpen = false;
                        this.dropdownRow = null;
                        this.dropdownAnchor = null;
                        this.dropdownStyle = {};
                        this.syncBodyScrollLock();
                    },

                    openUnitDropdown(row, event) {
                        this.closeBarangDropdown();
                        this.unitDropdownRow = row;
                        this.unitDropdownAnchor = event.currentTarget;
                        this.unitDropdownError = '';
                        this.unitDropdownOpen = true;
                        this.syncBodyScrollLock();
                        this.$nextTick(() => {
                            if (this.isMobile) {
                                this.$refs.unitSheetSearch?.focus({ preventScroll: true });
                            } else {
                                this.refreshUnitDropdownPosition();
                            }
                        });
                    },

                    refreshUnitDropdownPosition() {
                        if (!this.unitDropdownOpen || this.isMobile || !this.unitDropdownAnchor?.isConnected) return;
                        const rect = this.unitDropdownAnchor.getBoundingClientRect();
                        const pad = 8;
                        const width = Math.min(Math.max(rect.width, 160), window.innerWidth - pad * 2);
                        const left = Math.max(pad, Math.min(rect.left, window.innerWidth - width - pad));
                        const availableBelow = Math.max(100, window.innerHeight - rect.bottom - pad);

                        this.unitDropdownStyle = {
                            position: 'fixed',
                            left: `${left}px`,
                            top: `${rect.bottom + 2}px`,
                            width: `${width}px`,
                            maxHeight: `${Math.min(260, availableBelow)}px`,
                            zIndex: 100001,
                        };
                    },

                    chooseUnit(row, satuan) {
                        row.satuan_id = satuan.id_satuan;
                        row.satuan_nama = satuan.nama;
                        row.satuan_search = satuan.nama;
                        const groupIndex = this.sourceGroups.findIndex(group => group.items.includes(row));
                        if (groupIndex >= 0) {
                            const itemIndex = this.sourceGroups[groupIndex].items.indexOf(row);
                            delete this.clientErrors[`source_groups.${groupIndex}.items.${itemIndex}.satuan_id`];
                        }
                        this.closeUnitDropdown();
                    },

                    closeUnitDropdown() {
                        this.unitDropdownOpen = false;
                        this.unitDropdownRow = null;
                        this.unitDropdownAnchor = null;
                        this.unitDropdownError = '';
                        this.unitDropdownStyle = {};
                        this.syncBodyScrollLock();
                    },

                    filteredReceiptSatuans(query) {
                        const normalizedQuery = this.normalizeSearch(query);
                        if (!normalizedQuery) return this.satuansList.slice(0, 15);
                        return this.satuansList.filter(satuan =>
                            this.normalizeSearch(satuan.nama).includes(normalizedQuery) ||
                            this.normalizeSearch(satuan.nama_panjang || '').includes(normalizedQuery)
                        ).slice(0, 15);
                    },

                    async addReceiptSatuan(row) {
                        const nama = String(row.satuan_search || '').trim();
                        if (!nama || this.unitCreating) return;

                        const existing = this.satuansList.find(satuan =>
                            this.normalizeSearch(satuan.nama) === this.normalizeSearch(nama) ||
                            this.normalizeSearch(satuan.nama_panjang || '') === this.normalizeSearch(nama)
                        );
                        if (existing) {
                            this.chooseUnit(row, existing);
                            return;
                        }

                        this.unitCreating = true;
                        this.unitDropdownError = '';
                        try {
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || config.csrfToken;
                            const response = await fetch(config.quickAddSatuanUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify({ nama, nama_panjang: nama }),
                            });
                            const data = await response.json();
                            if (!response.ok || !data.success || !data.satuan) {
                                this.unitDropdownError = data.message || 'Satuan gagal ditambahkan.';
                                return;
                            }
                            const satuan = {
                                id_satuan: data.satuan.id_satuan,
                                nama: data.satuan.nama,
                                nama_panjang: data.satuan.nama_panjang,
                            };
                            if (!this.satuansList.some(item => String(item.id_satuan) === String(satuan.id_satuan))) {
                                this.satuansList.push(satuan);
                            }
                            this.chooseUnit(row, satuan);
                        } catch {
                            this.unitDropdownError = 'Terjadi kesalahan saat menambahkan satuan. Silakan coba lagi.';
                        } finally {
                            this.unitCreating = false;
                        }
                    },

                    normalizeSearch(value) {
                        return String(value ?? '').trim().toLocaleLowerCase('id-ID');
                    },

                    normalizeCode(value) {
                        return String(value ?? '').toLocaleLowerCase('id-ID').replace(/[^a-z0-9]/g, '');
                    },

                    isBarangSelectedInGroup(groupIndex, currentRow, barangId) {
                        return (this.sourceGroups[groupIndex]?.items || []).some(row =>
                            row !== currentRow && String(row.barang_id || '') === String(barangId)
                        );
                    },

                    clearDuplicateBarangErrors(groupIndex) {
                        const prefix = `source_groups.${groupIndex}.items.`;
                        Object.keys(this.clientErrors).forEach(field => {
                            if (field.startsWith(prefix) && field.endsWith('.barang_id') &&
                                this.clientErrors[field] === this.duplicateBarangMessage) {
                                delete this.clientErrors[field];
                            }
                        });
                    },

                    matchesBarangSearch(barang, query) {
                        const q = this.normalizeSearch(query);
                        if (!q) return true;
                        const normalizedQuery = this.normalizeCode(q);
                        const nama = this.normalizeSearch(barang.nama);
                        const kode = this.normalizeSearch(barang.kode);
                        const normalizedKode = this.normalizeCode(barang.kode);
                        const normalizedLabel = this.normalizeCode(`${barang.kode} ${barang.nama}`);
                        const queryParts = q.split(/\s+[—–-]\s+/).map(part => part.trim()).filter(Boolean);
                        const matchesParts = queryParts.length > 1 && queryParts.every(part =>
                            kode.includes(part) || nama.includes(part)
                        );
                        return nama.includes(q) || kode.includes(q) ||
                            (normalizedQuery !== '' && (normalizedKode.includes(normalizedQuery) || normalizedLabel.includes(normalizedQuery))) ||
                            matchesParts;
                    },

                    hasMatchingBarangAlreadySelected(query, groupIndex, currentRow) {
                        return this.barangsList.some(barang =>
                            this.matchesBarangSearch(barang, query) &&
                            this.isBarangSelectedInGroup(groupIndex, currentRow, barang.id)
                        );
                    },

                    filteredBarangs(query, groupIndex = this.activeGroupIndex, currentRow = this.dropdownRow) {
                        const q = this.normalizeSearch(query);
                        return this.barangsList
                            .filter(barang => this.matchesBarangSearch(barang, q))
                            .filter(barang => !this.isBarangSelectedInGroup(groupIndex, currentRow, barang.id))
                            .slice(0, 15);
                    },

                    highlightBarangMatch(value, query) {
                        const text = String(value ?? '');
                        const terms = String(query ?? '').trim().split(/\s+/).filter(Boolean);
                        const escapeHtml = val => String(val).replace(/[&<>"']/g, ch => ({
                            '&': '&amp;',
                            '<': '&lt;',
                            '>': '&gt;',
                            '"': '&quot;',
                            "'": '&#039;',
                        })[ch]);

                        if (terms.length === 0) return escapeHtml(text);
                        const escapeRegExp = val => val.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        const matcher = new RegExp(terms.sort((a, b) => b.length - a.length).map(escapeRegExp).join('|'), 'gi');
                        let html = '';
                        let lastIndex = 0;
                        let match;
                        while ((match = matcher.exec(text)) !== null) {
                            html += escapeHtml(text.slice(lastIndex, match.index));
                            html += `<mark class="receipt-search-mark">${escapeHtml(match[0])}</mark>`;
                            lastIndex = match.index + match[0].length;
                        }
                        return html + escapeHtml(text.slice(lastIndex));
                    },

                    formatCurrency(value) {
                        return new Intl.NumberFormat('id-ID', {
                            style: 'currency',
                            currency: 'IDR',
                            maximumFractionDigits: 0,
                        }).format(Number(value || 0));
                    },

                    openQuickAdd(row, groupIndex, index) {
                        this.activeRowIndex = index;
                        this.activeGroupIndex = groupIndex;
                        row.showDropdown = false;
                        this.closeBarangDropdown();
                        const query = String(row.barang_search || '').trim();
                        const looksLikeCode = /^(?=.*\d)[a-z0-9]+(?:[-_/][a-z0-9]+)*$/i.test(query);
                        const payload = {
                            kode: looksLikeCode ? query.toUpperCase() : '',
                            nama: looksLikeCode ? '' : query,
                        };
                        if (typeof this.$dispatch === 'function') {
                            this.$dispatch('open-quick-add', payload);
                        } else {
                            window.dispatchEvent(new CustomEvent('open-quick-add', { detail: payload }));
                        }
                    },

                    handleItemSelected(detail) {
                        const newBrg = {
                            id: detail.id,
                            kode: detail.kode,
                            nama: detail.nama,
                            kategori_nama: detail.kategori_nama || 'Umum',
                            satuan_id: detail.satuan_id,
                            satuan_nama: detail.satuan_nama || 'unit',
                        };
                        this.barangsList.push(newBrg);
                        if (this.activeGroupIndex !== null && this.activeRowIndex !== null &&
                            this.sourceGroups[this.activeGroupIndex]?.items?.[this.activeRowIndex]) {
                            this.selectBarang(this.sourceGroups[this.activeGroupIndex].items[this.activeRowIndex], newBrg);
                        }
                    },

                    handleWindowClick(event) {
                        if (this.isMobile) return;
                        if (!event.target.closest('[data-receipt-autocomplete]')) this.closeBarangDropdown();
                        if (!event.target.closest('[data-receipt-unit]')) this.closeUnitDropdown();
                    },
                };
            }

            window.storePenerimaanApp = storePenerimaanApp;
            if (window.Alpine) {
                window.Alpine.data('storePenerimaanApp', storePenerimaanApp);
            }
            document.addEventListener('alpine:init', function() {
                Alpine.data('storePenerimaanApp', storePenerimaanApp);
            });
        })();
    </script>

    <div x-data="storePenerimaanApp()" @item-selected.window="handleItemSelected($event.detail)"
        @click.window="handleWindowClick($event)"
        @keydown.escape.window="closeBarangDropdown(); closeUnitDropdown(); closeDetailModal()"
        @resize.window="refreshDropdownPosition(); refreshUnitDropdownPosition()">

        <div class="page-header">
            <div>
                <h1 class="page-title">Penerimaan Barang Store</h1>
                <p class="page-subtitle">Catat penerimaan barang per supplier dan pantau riwayatnya.</p>
            </div>
        </div>

        <div class="receipt-tabs">
            <div class="receipt-tab-buttons" role="tablist" aria-label="Menu penerimaan barang">
                @if ($canCreateStorePenerimaan)
                    <button type="button" role="tab" :aria-selected="currentTab === 'penerimaan_baru'" class="btn"
                        :class="currentTab === 'penerimaan_baru' ? 'btn-primary' : 'btn-outline'"
                        @click="currentTab = 'penerimaan_baru'">
                        <span aria-hidden="true">＋</span>
                        <span>Form Baru</span>
                    </button>
                @endif
                <button type="button" role="tab" :aria-selected="currentTab === 'riwayat_penerimaan'" class="btn"
                    :class="currentTab === 'riwayat_penerimaan' ? 'btn-primary' : 'btn-outline'"
                    @click="currentTab = 'riwayat_penerimaan'">
                    <span aria-hidden="true">◷</span>
                    <span>Riwayat</span>
                </button>
            </div>
            <div class="receipt-date-strip" x-show="currentTab === 'penerimaan_baru'" x-cloak>
                <div class="receipt-date-field">
                    <label for="receipt-tanggal-diterima" class="receipt-date-label">Tanggal Terima</label>
                    <input id="receipt-tanggal-diterima" type="date" name="tanggal_diterima"
                        value="{{ old('tanggal_diterima', now()->toDateString()) }}" max="{{ now()->toDateString() }}"
                        form="store-penerimaan-form" class="receipt-date-input" data-field="tanggal_diterima" required
                        @input="clearError('tanggal_diterima')">
                </div>
                <span x-show="fieldError('tanggal_diterima')" x-cloak class="receipt-date-error"
                    x-text="fieldError('tanggal_diterima')"></span>
            </div>
        </div>

        {{-- TAB 1: FORM PENERIMAAN BARU --}}
        <div x-show="currentTab === 'penerimaan_baru'" x-cloak class="receipt-form-panel">
            <form id="store-penerimaan-form" action="{{ route('store.penerimaan.store') }}" method="POST"
                enctype="multipart/form-data" novalidate @submit.prevent="validateReceipt($event)">
                @csrf

                @if ($errors->any())
                    <div role="alert" class="receipt-alert">
                        <strong>Periksa kembali data penerimaan:</strong>
                        <ul>
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div x-show="Object.keys(clientErrors).length > 0" x-cloak role="alert" class="receipt-alert">
                    <strong>Masih ada data wajib yang belum lengkap.</strong>
                    <span>Periksa pesan merah pada field yang ditandai.</span>
                </div>

                <template x-for="(group, groupIndex) in sourceGroups" :key="groupIndex">
                    <section class="receipt-source-card">
                        <header class="receipt-source-head">
                            <div class="receipt-source-head-main">
                                <span class="receipt-source-number" x-text="groupIndex + 1"></span>
                                <div class="receipt-source-heading">
                                    <strong x-text="String(group.sumber_supplier || '').trim() || ('Supplier #' + (groupIndex + 1))"></strong>
                                    <span x-text="(group.items || []).length + ' barang · ' + groupQty(group) + ' qty · ' + receiptMoney(groupTotal(group))"></span>
                                </div>
                                <div class="receipt-source-actions">
                                    <button type="button" class="receipt-icon-btn" @click="group.expanded = !group.expanded"
                                        :aria-expanded="group.expanded"
                                        :aria-label="group.expanded ? 'Ciutkan supplier' : 'Buka supplier'">
                                        <span aria-hidden="true" x-text="group.expanded ? '⌄' : '›'"></span>
                                    </button>
                                    <button type="button" class="receipt-icon-btn is-danger" x-show="sourceGroups.length > 1"
                                        @click="removeSourceGroup(groupIndex)" aria-label="Hapus supplier">
                                        <span aria-hidden="true">×</span>
                                    </button>
                                </div>
                            </div>
                        </header>

                        <div class="receipt-source-content" x-show="group.expanded" x-transition>
                            <input type="hidden" :name="'source_groups[' + groupIndex + '][nomor_rcv_prefix]'"
                                x-model="group.nomor_rcv_prefix">
                            <input type="hidden" :name="'source_groups[' + groupIndex + '][nomor_penerimaan_preview]'"
                                :value="receiptNumberPreview(groupIndex)">

                            <div class="receipt-meta-summary" x-show="String(group.sumber_supplier || '').trim()">
                                <span class="receipt-meta-summary-text">
                                    <strong x-text="group.sumber_supplier"></strong> ·
                                    <span x-text="metaSummaryText(group)"></span>
                                </span>
                                <button type="button" class="btn btn-outline receipt-meta-toggle-btn"
                                    @click="group.metaExpanded = !group.metaExpanded"
                                    x-text="group.metaExpanded ? 'Ringkas' : 'Ubah Info'"></button>
                            </div>

                            <div class="receipt-meta-fields-wrap" x-show="group.metaExpanded">
                            <div class="receipt-supplier-field">
                                <label class="form-label">Nama Supplier <span class="receipt-required">*</span></label>
                                <input type="text" class="form-control"
                                    :name="'source_groups[' + groupIndex + '][sumber_supplier]'"
                                    x-model="group.sumber_supplier" placeholder="Contoh: CV Maju Jaya" required
                                    :data-field="'source_groups.' + groupIndex + '.sumber_supplier'"
                                    @input="clearError('source_groups.' + groupIndex + '.sumber_supplier')"
                                    @blur="assignReceiptToken(groupIndex)">
                                <span x-show="fieldError('source_groups.' + groupIndex + '.sumber_supplier')" x-cloak
                                    class="receipt-field-error"
                                    x-text="fieldError('source_groups.' + groupIndex + '.sumber_supplier')"></span>
                            </div>

                            <div class="receipt-meta-grid">
                                <div class="form-group">
                                    <label class="form-label">No Penerimaan</label>
                                    <input type="text" class="form-control" :value="receiptNumberPreview(groupIndex)"
                                        readonly aria-label="No Penerimaan otomatis">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Pembayaran <span class="receipt-required">*</span></label>
                                    <select :name="'source_groups[' + groupIndex + '][metode_pembayaran]'"
                                        x-model="group.metode_pembayaran" class="form-control"
                                        :data-field="'source_groups.' + groupIndex + '.metode_pembayaran'" required
                                        @change="clearError('source_groups.' + groupIndex + '.metode_pembayaran')">
                                        <option value="">Pilih</option>
                                        <option value="Tunai">Tunai</option>
                                        <option value="Transfer">Transfer</option>
                                        <option value="Kredit">Kredit</option>
                                        <option value="Debit">Debit</option>
                                    </select>
                                    <span x-show="fieldError('source_groups.' + groupIndex + '.metode_pembayaran')" x-cloak
                                        class="receipt-field-error"
                                        x-text="fieldError('source_groups.' + groupIndex + '.metode_pembayaran')"></span>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Pemesan <span class="receipt-required">*</span></label>
                                    <input type="text" :name="'source_groups[' + groupIndex + '][pemesan]'"
                                        x-model="group.pemesan" class="form-control" placeholder="Nama pemesan"
                                        :data-field="'source_groups.' + groupIndex + '.pemesan'" required
                                        @input="clearError('source_groups.' + groupIndex + '.pemesan')">
                                    <span x-show="fieldError('source_groups.' + groupIndex + '.pemesan')" x-cloak
                                        class="receipt-field-error"
                                        x-text="fieldError('source_groups.' + groupIndex + '.pemesan')"></span>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Pengambil / Kurir <span class="receipt-required">*</span></label>
                                    <input type="text" :name="'source_groups[' + groupIndex + '][pengambil_barang]'"
                                        x-model="group.pengambil_barang" class="form-control" placeholder="Nama kurir / pengambil"
                                        :data-field="'source_groups.' + groupIndex + '.pengambil_barang'" required
                                        @input="clearError('source_groups.' + groupIndex + '.pengambil_barang')">
                                    <span x-show="fieldError('source_groups.' + groupIndex + '.pengambil_barang')" x-cloak
                                        class="receipt-field-error"
                                        x-text="fieldError('source_groups.' + groupIndex + '.pengambil_barang')"></span>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Surat Jalan <span class="receipt-required">*</span></label>
                                    <select :name="'source_groups[' + groupIndex + '][tanpa_surat_jalan]'"
                                        x-model="group.tanpa_surat_jalan" class="form-control">
                                        <option value="ada">Ada</option>
                                        <option value="belum_ada">Belum ada</option>
                                    </select>
                                </div>
                            </div>

                            <div class="receipt-extra-field" x-show="group.tanpa_surat_jalan === 'belum_ada'" x-cloak>
                                <label class="form-label">Catatan tindak lanjut surat jalan <span class="receipt-required">*</span></label>
                                <input type="text" :name="'source_groups[' + groupIndex + '][alasan_tanpa_sj]'"
                                    x-model="group.alasan_tanpa_sj" class="form-control"
                                    :data-field="'source_groups.' + groupIndex + '.alasan_tanpa_sj'"
                                    placeholder="Contoh: surat jalan menyusul dari supplier">
                                <span x-show="fieldError('source_groups.' + groupIndex + '.alasan_tanpa_sj')" x-cloak
                                    class="receipt-field-error"
                                    x-text="fieldError('source_groups.' + groupIndex + '.alasan_tanpa_sj')"></span>
                            </div>

                            <div class="receipt-extra-field">
                                <label class="form-label">Catatan Supplier</label>
                                <input type="text" :name="'source_groups[' + groupIndex + '][catatan_rekap]'"
                                    x-model="group.catatan_rekap" class="form-control" placeholder="Opsional">
                            </div>
                            </div>

                            {{-- SINGLE-DOM ITEMS: accordion compact rows on mobile (<1024px), spreadsheet grid on desktop (>=1024px) --}}
                            <div class="receipt-items-section">
                                <div class="receipt-items-toolbar">
                                    <span class="receipt-items-toolbar-title" x-text="'Daftar Barang (' + (group.items || []).length + ')'"></span>
                                    <input type="search" class="form-control receipt-items-filter"
                                        x-show="(group.items || []).length >= 6" x-model="group.itemFilter"
                                        placeholder="Cari di daftar..." aria-label="Cari barang di daftar supplier">
                                </div>

                                <div class="receipt-items-header" aria-hidden="true">
                                    <span>Nama Barang</span>
                                    <span>Kategori</span>
                                    <span>Satuan</span>
                                    <span>Qty</span>
                                    <span>Kondisi</span>
                                    <span>Pemakai</span>
                                    <span>Harga / unit</span>
                                    <span>Total</span>
                                    <span></span>
                                </div>

                                <div class="receipt-items-list">
                                    <template x-for="(row, itemIndex) in group.items" :key="itemIndex">
                                        <div class="receipt-item-card"
                                            x-show="!isMobile || matchesItemFilter(group, row)"
                                            :class="{ 'is-collapsed': !row.expanded, 'has-error': rowHasError(groupIndex, itemIndex) }">
                                            <div class="receipt-item-card-head"
                                                @click="row.expanded = !row.expanded"
                                                role="button" tabindex="0"
                                                @keydown.enter.prevent="row.expanded = !row.expanded"
                                                :aria-expanded="row.expanded">
                                                <div class="receipt-item-card-title">
                                                    <span class="receipt-item-index" x-text="itemIndex + 1"></span>
                                                    <div class="receipt-item-head-text">
                                                        <span class="receipt-item-summary" x-text="itemCardTitle(row, itemIndex)"></span>
                                                        <span class="receipt-item-submeta" x-show="!row.expanded" x-text="itemCardSubmeta(row)"></span>
                                                    </div>
                                                </div>
                                                <div class="receipt-item-card-actions" @click.stop>
                                                    <button type="button" class="receipt-icon-btn"
                                                        @click="row.expanded = !row.expanded"
                                                        :aria-label="row.expanded ? 'Ringkas barang' : 'Ubah barang'">
                                                        <span aria-hidden="true" x-text="row.expanded ? '⌄' : '›'"></span>
                                                    </button>
                                                    <button type="button" class="receipt-icon-btn is-danger"
                                                        @click="removeRow(groupIndex, itemIndex)"
                                                        aria-label="Hapus barang">
                                                        <span aria-hidden="true">×</span>
                                                    </button>
                                                </div>
                                            </div>

                                            <div class="receipt-item-body">

                                            <div class="receipt-cell-barang">
                                                <label class="form-label receipt-mobile-label">Nama Barang <span class="receipt-required">*</span></label>
                                                <input type="hidden"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][barang_id]'"
                                                    x-model="row.barang_id">
                                                <input type="text" x-model="row.barang_search" data-receipt-autocomplete
                                                    @click="openBarangDropdown(row, groupIndex, itemIndex, $event)"
                                                    @focus="if (!isMobile) openBarangDropdown(row, groupIndex, itemIndex, $event)"
                                                    @input="row.barang_id = ''; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id'); openBarangDropdown(row, groupIndex, itemIndex, $event)"
                                                    :readonly="isMobile"
                                                    placeholder="Cari / ketuk untuk pilih barang"
                                                    class="form-control"
                                                    :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id'"
                                                    autocomplete="off">
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id')"></span>
                                            </div>

                                            <div class="receipt-cell-kategori" x-show="row.barang_id || !isMobile">
                                                <span class="form-label receipt-mobile-label" style="margin:0;">Kategori:</span>
                                                <span class="badge badge-neutral" x-text="row.kategori_nama || '—'"></span>
                                            </div>

                                            <div class="receipt-cell-satuan">
                                                <label class="form-label receipt-mobile-label">Satuan <span class="receipt-required">*</span></label>
                                                <input type="hidden"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][satuan_id]'"
                                                    x-model="row.satuan_id">
                                                <input type="text" class="form-control" data-receipt-unit
                                                    :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id'"
                                                    x-model="row.satuan_search"
                                                    @click="openUnitDropdown(row, $event)"
                                                    @focus="if (!isMobile) openUnitDropdown(row, $event)"
                                                    @input="row.satuan_id = ''; row.satuan_nama = ''; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id'); openUnitDropdown(row, $event)"
                                                    :readonly="isMobile"
                                                    placeholder="Pilih satuan" autocomplete="off"
                                                    :aria-expanded="unitDropdownOpen && unitDropdownRow === row"
                                                    aria-haspopup="listbox">
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id')"></span>
                                            </div>

                                            <div class="receipt-cell-qty">
                                                <label class="form-label receipt-mobile-label">Qty Diterima <span class="receipt-required">*</span></label>
                                                <div class="receipt-qty-stepper">
                                                    <button type="button" @click="stepQty(row, -1, groupIndex, itemIndex)"
                                                        aria-label="Kurangi qty">−</button>
                                                    <input type="number"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][qty_diterima]'"
                                                        x-model.number="row.qty_diterima" class="form-control tabular"
                                                        min="0" inputmode="numeric" placeholder="0" required
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima'"
                                                        @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')">
                                                    <button type="button" @click="stepQty(row, 1, groupIndex, itemIndex)"
                                                        aria-label="Tambah qty">+</button>
                                                </div>
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')"></span>
                                            </div>

                                            <div class="receipt-cell-kondisi">
                                                <label class="form-label receipt-mobile-label">Kondisi</label>
                                                <select :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][kondisi]'"
                                                    x-model="row.kondisi" class="form-control"
                                                    @change="if (!['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi)) row.qty_rusak = 0; if (!['Kurang', 'Rusak dan Kurang'].includes(row.kondisi)) row.qty_kurang = 0; if (!['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)) row.qty_lebih = 0; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak'); clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang'); clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih');">
                                                    <option value="Baik">Baik</option>
                                                    <option value="Rusak">Rusak</option>
                                                    <option value="Kurang">Kurang</option>
                                                    <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                    <option value="Lebih">Lebih</option>
                                                    <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                </select>

                                                <input x-show="['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                    x-cloak type="number" inputmode="numeric"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][qty_rusak]'"
                                                    x-model.number="row.qty_rusak"
                                                    @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"
                                                    min="1" :max="row.qty_diterima" placeholder="Qty rusak"
                                                    class="form-control receipt-condition-qty"
                                                    :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak'">
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"></span>

                                                <input x-show="['Kurang', 'Rusak dan Kurang'].includes(row.kondisi)"
                                                    x-cloak type="number" inputmode="numeric"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][qty_kurang]'"
                                                    x-model.number="row.qty_kurang"
                                                    @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"
                                                    min="1" placeholder="Qty kurang"
                                                    class="form-control receipt-condition-qty"
                                                    :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang'">
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"></span>

                                                <input x-show="['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                    x-cloak type="number" inputmode="numeric"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][qty_lebih]'"
                                                    x-model.number="row.qty_lebih"
                                                    @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"
                                                    min="1" :max="row.qty_diterima"
                                                    :required="['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                    placeholder="Qty lebih" class="form-control receipt-condition-qty"
                                                    :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih'">
                                                <span x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"
                                                    x-cloak class="receipt-field-error"
                                                    x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"></span>
                                            </div>

                                            <div class="receipt-cell-pemakai receipt-cell-optional-field">
                                                <label class="form-label receipt-mobile-label">User / Pemakai</label>
                                                <input type="text"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][pemakai]'"
                                                    x-model="row.pemakai" placeholder="Opsional"
                                                    class="form-control" maxlength="255"
                                                    aria-label="User atau pemakai barang">
                                            </div>

                                            <div class="receipt-cell-harga receipt-cell-optional-field">
                                                <label class="form-label receipt-mobile-label">Harga / unit</label>
                                                <input type="number" inputmode="numeric"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][harga_satuan]'"
                                                    x-model.number="row.harga_satuan" min="0" step="1000"
                                                    placeholder="Opsional" class="form-control tabular">
                                            </div>

                                            <div class="receipt-cell-total-wrap">
                                                <input type="hidden"
                                                    :name="'source_groups[' + groupIndex + '][items][' + itemIndex + '][total_harga]'"
                                                    :value="Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0)">
                                                <div class="receipt-subtotal-bar">
                                                    <span class="receipt-mobile-label">Subtotal barang</span>
                                                    <strong class="tabular"
                                                        x-text="formatCurrency(Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0))"></strong>
                                                </div>
                                            </div>

                                            <div class="receipt-cell-delete-desktop">
                                                <button type="button" class="receipt-icon-btn is-danger"
                                                    @click="removeRow(groupIndex, itemIndex)"
                                                    aria-label="Hapus barang">×</button>
                                            </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <button type="button" class="btn receipt-add-button"
                                :data-field="'source_groups.' + groupIndex + '.items'" @click="addRow(groupIndex)">
                                ＋ Tambah Barang
                            </button>
                            <span x-show="fieldError('source_groups.' + groupIndex + '.items')" x-cloak
                                class="receipt-field-error"
                                x-text="fieldError('source_groups.' + groupIndex + '.items')"></span>
                        </div>
                    </section>
                </template>

                <button type="button" class="btn receipt-add-button receipt-add-supplier-btn"
                    @click="addSourceGroup()">
                    ＋ Tambah Supplier
                </button>

                <div class="receipt-sticky-bar">
                    <div class="receipt-sticky-summary">
                        <strong x-text="totalFilledItems() + ' barang · ' + totalQtyAllGroups() + ' qty'"></strong>
                        <span x-text="sourceGroups.length + ' supplier'"></span>
                    </div>
                    <div class="receipt-sticky-actions">
                        <button type="button" class="btn btn-outline"
                            @click="currentTab = 'riwayat_penerimaan'">Batal</button>
                        <button type="submit" class="btn btn-primary" :disabled="isSubmitting">
                            <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Penerimaan'"></span>
                        </button>
                    </div>
                </div>
            </form>

            {{-- Hybrid Picker: Barang --}}
            <div x-show="dropdownOpen && dropdownRow && isMobile" x-cloak class="receipt-picker-backdrop"
                @click="closeBarangDropdown()"></div>
            <div x-show="dropdownOpen && dropdownRow" x-cloak data-receipt-autocomplete
                class="receipt-picker-sheet" :style="isMobile ? {} : dropdownStyle" role="dialog"
                :aria-modal="isMobile ? 'true' : 'false'" aria-label="Pilih barang">
                <div class="receipt-picker-sheet-head">
                    <strong>Pilih Barang</strong>
                    <button type="button" class="receipt-icon-btn" @click="closeBarangDropdown()"
                        aria-label="Tutup daftar barang">×</button>
                </div>
                <div class="receipt-picker-search-wrap" x-if="dropdownRow">
                    <input type="search" x-ref="barangSheetSearch" class="form-control"
                        x-model="dropdownRow.barang_search"
                        @input="dropdownRow.barang_id = ''; clearError('source_groups.' + activeGroupIndex + '.items.' + activeRowIndex + '.barang_id')"
                        placeholder="Ketik nama atau kode barang..." autocomplete="off">
                </div>
                <div class="receipt-picker-list">
                    <template x-for="brg in filteredBarangs(dropdownRow?.barang_search, activeGroupIndex, dropdownRow)"
                        :key="brg.id">
                        <button type="button" class="receipt-picker-option" @mousedown.prevent
                            @click="selectBarang(dropdownRow, brg)">
                            <strong>
                                <span x-html="highlightBarangMatch(brg.kode, dropdownRow?.barang_search)"></span> —
                                <span x-html="highlightBarangMatch(brg.nama, dropdownRow?.barang_search)"></span>
                            </strong>
                            <small>
                                <span x-html="highlightBarangMatch(brg.kategori_nama, dropdownRow?.barang_search)"></span> ·
                                <span x-text="brg.satuan_nama"></span>
                            </small>
                        </button>
                    </template>
                    <template x-if="dropdownRow && filteredBarangs(dropdownRow.barang_search, activeGroupIndex, dropdownRow).length === 0 && !hasMatchingBarangAlreadySelected(dropdownRow.barang_search, activeGroupIndex, dropdownRow)">
                        <div class="receipt-picker-hint">Barang tidak ditemukan.</div>
                    </template>
                    <template x-if="dropdownRow && normalizeSearch(dropdownRow.barang_search) && filteredBarangs(dropdownRow.barang_search, activeGroupIndex, dropdownRow).length === 0 && hasMatchingBarangAlreadySelected(dropdownRow.barang_search, activeGroupIndex, dropdownRow)">
                        <div role="status" class="receipt-picker-status">
                            Barang ini sudah ditambahkan pada supplier yang sama.
                        </div>
                    </template>
                    @if ($canCreateBarangMaster)
                        <template x-if="dropdownRow && normalizeSearch(dropdownRow.barang_search) && filteredBarangs(dropdownRow.barang_search, activeGroupIndex, dropdownRow).length === 0 && !hasMatchingBarangAlreadySelected(dropdownRow.barang_search, activeGroupIndex, dropdownRow)">
                            <button type="button" class="receipt-picker-option is-create" @mousedown.prevent
                                @click="openQuickAdd(dropdownRow, activeGroupIndex, activeRowIndex)">
                                ＋ Tambah barang baru: <span x-text="dropdownRow?.barang_search"></span>
                            </button>
                        </template>
                    @endif
                </div>
            </div>

            {{-- Hybrid Picker: Satuan --}}
            <div x-show="unitDropdownOpen && unitDropdownRow && isMobile" x-cloak class="receipt-picker-backdrop"
                @click="closeUnitDropdown()"></div>
            <div x-show="unitDropdownOpen && unitDropdownRow" x-cloak data-receipt-unit
                class="receipt-picker-sheet" :style="isMobile ? {} : unitDropdownStyle" role="dialog"
                :aria-modal="isMobile ? 'true' : 'false'" aria-label="Pilih satuan">
                <div class="receipt-picker-sheet-head">
                    <strong>Pilih Satuan</strong>
                    <button type="button" class="receipt-icon-btn" @click="closeUnitDropdown()"
                        aria-label="Tutup daftar satuan">×</button>
                </div>
                <div class="receipt-picker-search-wrap" x-if="unitDropdownRow">
                    <input type="search" x-ref="unitSheetSearch" class="form-control"
                        x-model="unitDropdownRow.satuan_search"
                        @input="unitDropdownRow.satuan_id = ''; unitDropdownRow.satuan_nama = ''"
                        placeholder="Ketik nama satuan..." autocomplete="off">
                </div>
                <div class="receipt-picker-list">
                    <template x-for="satuan in filteredReceiptSatuans(unitDropdownRow?.satuan_search)"
                        :key="satuan.id_satuan">
                        <button type="button" role="option" class="receipt-picker-option"
                            :aria-selected="String(unitDropdownRow?.satuan_id) === String(satuan.id_satuan)"
                            @mousedown.prevent @click="chooseUnit(unitDropdownRow, satuan)">
                            <strong x-text="satuan.nama"></strong>
                            <small x-show="satuan.nama_panjang && satuan.nama_panjang !== satuan.nama"
                                x-text="satuan.nama_panjang"></small>
                        </button>
                    </template>
                    @if ($canCreateSatuanMaster)
                        <button type="button" class="receipt-picker-option is-create"
                            x-show="unitDropdownRow?.satuan_search?.trim() && !filteredReceiptSatuans(unitDropdownRow?.satuan_search).some(s => s.nama.toLowerCase() === unitDropdownRow.satuan_search.trim().toLowerCase() || (s.nama_panjang || '').toLowerCase() === unitDropdownRow.satuan_search.trim().toLowerCase())"
                            @mousedown.prevent @click="addReceiptSatuan(unitDropdownRow)" :disabled="unitCreating">
                            <span x-show="!unitCreating">＋ Tambah Satuan “<span x-text="unitDropdownRow?.satuan_search"></span>”</span>
                            <span x-show="unitCreating">Menyimpan satuan...</span>
                        </button>
                    @endif
                    <p x-show="unitDropdownError" x-cloak role="alert" class="receipt-picker-status"
                        x-text="unitDropdownError"></p>
                </div>
            </div>
        </div>

        {{-- TAB 2: RIWAYAT PENERIMAAN --}}
        <div x-show="currentTab === 'riwayat_penerimaan'" x-cloak>
            <div class="receipt-dashboard">
                <div class="receipt-dashboard-heading">
                    <h2>Riwayat Penerimaan</h2>
                    <p>Cari dan buka detail dokumen penerimaan barang.</p>
                </div>

                <x-search.filter-bar :action="route('store.penerimaan.index')" target="#receipt-history-results"
                    :search-value="$search" placeholder="Cari no. RCV, supplier, atau barang..."
                    aria-label="Cari nomor penerimaan, supplier, atau detail barang"
                    :reset-url="route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan'])" :min-length="3"
                    :hidden="['tab' => 'riwayat_penerimaan']">
                    <label for="receipt-supplier-filter" class="sr-only">Supplier</label>
                    <select id="receipt-supplier-filter" name="supplier" data-filter-label="Supplier"
                        aria-label="Supplier">
                        <option value="">Semua supplier</option>
                        @foreach ($suppliers as $supplierOption)
                            <option value="{{ $supplierOption }}" @selected($supplier === $supplierOption)>
                                {{ $supplierOption }}
                            </option>
                        @endforeach
                    </select>

                    <label for="receipt-date-from" class="sr-only">Tanggal awal</label>
                    <input id="receipt-date-from" type="date" name="date_from" value="{{ $dateFrom }}"
                        data-filter-label="Dari" aria-label="Tanggal awal">

                    <label for="receipt-date-to" class="sr-only">Tanggal akhir</label>
                    <input id="receipt-date-to" type="date" name="date_to" value="{{ $dateTo }}"
                        data-filter-label="Sampai" aria-label="Tanggal akhir">
                </x-search.filter-bar>

                @error('search')
                    <p class="receipt-field-error" role="alert">{{ $message }}</p>
                @enderror
                @error('q')
                    <p class="receipt-field-error" role="alert">{{ $message }}</p>
                @enderror

                <div id="receipt-history-results">
                    <section>
                        <div class="receipt-history-section-title">
                            <h3>Dokumen Penerimaan</h3>
                            <span>{{ number_format($penerimaans->total(), 0, ',', '.') }} dokumen</span>
                        </div>

                        @if ($penerimaans->count())
                            @php
                                $highlightTerm = trim((string) $search);
                                $highlight = function ($value) use ($highlightTerm) {
                                    $value = (string) $value;
                                    if (mb_strlen($highlightTerm) < 3) {
                                        return e($value);
                                    }
                                    $parts = preg_split(
                                        '/(' . preg_quote($highlightTerm, '/') . ')/iu',
                                        $value,
                                        -1,
                                        PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY,
                                    );
                                    if ($parts === false) {
                                        return e($value);
                                    }
                                    return implode(
                                        '',
                                        array_map(
                                            fn($part) => mb_strtolower($part) === mb_strtolower($highlightTerm)
                                                ? '<mark class="receipt-search-mark">' . e($part) . '</mark>'
                                                : e($part),
                                            $parts,
                                        ),
                                    );
                                };
                            @endphp

                            {{-- Mobile History Compact Grouped List (<1024px) --}}
                            @php
                                $groupedPenerimaans = $penerimaans->getCollection()->groupBy(
                                    fn($item) => $item->tanggal_penerimaan?->format('Y-m-d') ?? 'tanpa-tanggal',
                                );
                            @endphp
                            <div class="receipt-history-cards">
                                @foreach ($groupedPenerimaans as $dateKey => $dayReceipts)
                                    @php
                                        $dateLabel = $dateKey !== 'tanpa-tanggal'
                                            ? \Carbon\Carbon::parse($dateKey)->translatedFormat('d M Y')
                                            : 'Tanpa tanggal';
                                    @endphp
                                    <div class="receipt-hgroup">
                                        <div class="receipt-hgroup-date">
                                            <span>{{ $dateLabel }}</span>
                                            <span>{{ $dayReceipts->count() }} dok</span>
                                        </div>
                                        @foreach ($dayReceipts as $p)
                                            @php
                                                $details = $p->details;
                                                $receivedQuantity = (float) $details->sum('qty_real');
                                                $receiptValue = (float) $details->sum(
                                                    fn($detail) => (float) ($detail->total_netto ??
                                                        (float) $detail->qty_real * (float) ($detail->cost ?? 0)),
                                                );
                                                $damagedQuantity = (float) $details->sum(fn($d) => (float) ($d->qty_rusak ?? 0));
                                                $shortQuantity = (float) $details->sum(fn($d) => (float) ($d->qty_kurang ?? 0));
                                                $excessQuantity = (float) $details->sum(fn($d) => (float) ($d->qty_lebih ?? 0));
                                                $returnedQuantity = (float) $details->sum('qty_return');
                                                $hasIssue = $damagedQuantity > 0 || $shortQuantity > 0 || $excessQuantity > 0 || $returnedQuantity > 0;
                                                $visibleDetails = $details->take(2);
                                                $detailPayload = $p->load('details.barang.kategori', 'details.satuan', 'pencatat', 'unitBisnis', 'supplier');
                                            @endphp
                                            <button type="button" class="receipt-hrow" id="receipt-card-{{ $p->id }}"
                                                @click="openDetailModal({{ json_encode($detailPayload) }})">
                                                <div class="receipt-hrow-main">
                                                    <div class="receipt-hrow-top">
                                                        <span class="receipt-rcv">{!! $highlight($p->nomor_penerimaan) !!}</span>
                                                        @if ($p->tanpa_surat_jalan)
                                                            <span class="badge badge-warning">SJ Belum</span>
                                                        @endif
                                                    </div>
                                                    <div class="receipt-hrow-sub">
                                                        {!! $highlight($p->supplier?->nama ?: 'Tanpa supplier') !!}@if ($p->created_at) · {{ $p->created_at->format('H:i') }}@endif
                                                    </div>
                                                    <div class="receipt-hrow-items">
                                                        @foreach ($visibleDetails as $visibleDetail)
                                                            {!! $highlight($visibleDetail->barang?->nama ?? 'Barang Master') !!}@if (!$loop->last), @endif
                                                        @endforeach
                                                        @if ($details->count() > 2)
                                                            <span>+{{ $details->count() - 2 }} lainnya</span>
                                                        @endif
                                                    </div>
                                                    @if ($hasIssue)
                                                        <div class="receipt-hrow-tags">
                                                            @if ($damagedQuantity > 0)
                                                                <span class="badge badge-critical">Rusak {{ $damagedQuantity }}</span>
                                                            @endif
                                                            @if ($shortQuantity > 0)
                                                                <span class="badge badge-warning">Kurang {{ $shortQuantity }}</span>
                                                            @endif
                                                            @if ($excessQuantity > 0)
                                                                <span class="badge badge-success">Lebih {{ $excessQuantity }}</span>
                                                            @endif
                                                            @if ($returnedQuantity > 0)
                                                                <span class="badge badge-neutral">Retur {{ $returnedQuantity }}</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="receipt-hrow-right">
                                                    <strong class="receipt-hrow-value tabular">Rp {{ number_format($receiptValue, 0, ',', '.') }}</strong>
                                                    <span class="receipt-hrow-qty tabular">{{ number_format($receivedQuantity, 0, ',', '.') }} qty · {{ $details->count() }} brg</span>
                                                </div>
                                                <span class="receipt-hrow-chevron" aria-hidden="true">›</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>

                            {{-- Desktop History Table (>=1024px) --}}
                            <div class="receipt-history-table-wrap">
                                <table class="receipt-history-table">
                                    <thead>
                                        <tr>
                                            <th>No. Penerimaan</th>
                                            <th>Tanggal</th>
                                            <th>Supplier</th>
                                            <th>Barang</th>
                                            <th>Qty diterima</th>
                                            <th>Total harga</th>
                                            <th>Kondisi</th>
                                            <th>Surat jalan</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($penerimaans as $p)
                                            @php
                                                $details = $p->details;
                                                $receivedQuantity = $details->sum('qty_real');
                                                $receiptValue = $details->sum(
                                                    fn($detail) => (float) ($detail->total_netto ??
                                                        (float) $detail->qty_real * (float) ($detail->cost ?? 0)),
                                                );
                                                $damagedQuantity = $details->sum(fn($d) => (float) ($d->qty_rusak ?? 0));
                                                $shortQuantity = $details->sum(fn($d) => (float) ($d->qty_kurang ?? 0));
                                                $excessQuantity = $details->sum(fn($d) => (float) ($d->qty_lebih ?? 0));
                                                $returnedQuantity = $details->sum('qty_return');
                                                $visibleDetails = $details->take(2);
                                                $detailPayload = $p->load('details.barang.kategori', 'details.satuan', 'pencatat', 'unitBisnis', 'supplier');
                                            @endphp
                                            <tr id="receipt-{{ $p->id }}">
                                                <td>
                                                    <span class="receipt-rcv">{!! $highlight($p->nomor_penerimaan) !!}</span><br>
                                                    <span class="text-muted" style="font-size:.7rem;">{!! $highlight($p->pencatat?->name ?? 'Admin Store') !!}</span>
                                                </td>
                                                <td>
                                                    {{ $p->tanggal_penerimaan?->format('d M Y') }}<br>
                                                    <span class="text-muted" style="font-size:.7rem;">{{ $p->created_at?->format('H:i') }}</span>
                                                </td>
                                                <td>{!! $highlight($p->supplier?->nama ?: 'Tanpa supplier') !!}</td>
                                                <td>
                                                    @foreach ($visibleDetails as $visibleDetail)
                                                        {!! $highlight($visibleDetail->barang?->nama ?? 'Barang Master') !!}@if (!$loop->last), @endif
                                                    @endforeach
                                                    @if ($details->count() > 2)
                                                        <br><span class="text-muted" style="font-size:.7rem;">+{{ $details->count() - 2 }} lainnya</span>
                                                    @endif
                                                </td>
                                                <td class="tabular">{{ number_format($receivedQuantity, 0, ',', '.') }}</td>
                                                <td class="tabular">Rp {{ number_format($receiptValue, 0, ',', '.') }}</td>
                                                <td>
                                                    @if ($damagedQuantity > 0)
                                                        <span class="badge badge-critical">Rusak {{ $damagedQuantity }}</span>
                                                    @endif
                                                    @if ($shortQuantity > 0)
                                                        <span class="badge badge-warning">Kurang {{ $shortQuantity }}</span>
                                                    @endif
                                                    @if ($excessQuantity > 0)
                                                        <span class="badge badge-success">Lebih {{ $excessQuantity }}</span>
                                                    @endif
                                                    @if ($returnedQuantity > 0)
                                                        <span class="badge badge-neutral">Retur {{ $returnedQuantity }}</span>
                                                    @endif
                                                    @if ($damagedQuantity == 0 && $shortQuantity == 0 && $excessQuantity == 0 && $returnedQuantity == 0)
                                                        <span class="badge badge-success">Baik semua</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span class="badge {{ $p->tanpa_surat_jalan ? 'badge-warning' : 'badge-success' }}">
                                                        {{ $p->tanpa_surat_jalan ? 'Belum ada' : 'Ada' }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-outline btn-sm"
                                                        @click="openDetailModal({{ json_encode($detailPayload) }})">
                                                        Detail
                                                    </button>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="receipt-pagination">{{ $penerimaans->links() }}</div>
                        @else
                            <div class="card receipt-history-empty">
                                <p>Belum ada dokumen penerimaan yang sesuai.</p>
                                <div class="receipt-history-empty-actions">
                                    @if ($hasActiveHistoryFilter)
                                        <a href="{{ route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan']) }}"
                                            class="btn btn-outline">Reset filter</a>
                                    @endif
                                    @if ($canCreateStorePenerimaan)
                                        <button type="button" class="btn btn-primary"
                                            @click="currentTab = 'penerimaan_baru'">Catat penerimaan</button>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </section>
                </div>
            </div>
        </div>

        {{-- DETAIL MODAL (Bottom Sheet on mobile <768px, Centered Modal on >=768px) --}}
        <div class="modal-backdrop receipt-detail-backdrop" x-show="modalDetailOpen" x-cloak x-transition.opacity
            @click.self="closeDetailModal()">
            <div class="modal-card receipt-detail-modal" role="dialog" aria-modal="true"
                aria-labelledby="receipt-detail-title">
                <span class="receipt-detail-handle" aria-hidden="true"></span>
                <div class="modal-header">
                    <div>
                        <h3 id="receipt-detail-title" class="modal-title">Detail Penerimaan</h3>
                        <div class="receipt-detail-number" x-text="selectedDetailPenerimaan?.nomor_penerimaan || ''"></div>
                    </div>
                    <button type="button" class="modal-close" @click="closeDetailModal()"
                        aria-label="Tutup detail penerimaan">&times;</button>
                </div>
                <div class="modal-body" x-show="selectedDetailPenerimaan">
                    <div class="receipt-detail-facts">
                        <div><span>Tanggal</span><strong x-text="receiptDate(selectedDetailPenerimaan?.tanggal_penerimaan)"></strong></div>
                        <div><span>Unit</span><strong x-text="selectedDetailPenerimaan?.unit_bisnis?.nama || 'Gudang Store'"></strong></div>
                        <div><span>Admin</span><strong x-text="selectedDetailPenerimaan?.pencatat?.name || 'Admin Store'"></strong></div>
                        <div><span>Status</span><strong x-text="(selectedDetailPenerimaan?.status || 'posted').toUpperCase()"></strong></div>
                    </div>

                    <section class="receipt-detail-supplier">
                        <header class="receipt-detail-supplier-head">
                            <span class="receipt-detail-supplier-index">1</span>
                            <strong x-text="selectedDetailPenerimaan?.supplier?.nama || 'Tanpa supplier'"></strong>
                        </header>
                        <div class="receipt-detail-group-meta">
                            <div><span>Pemesan</span><strong x-text="selectedDetailPenerimaan?.pemesan || '—'"></strong></div>
                            <div><span>Pengambil / Kurir</span><strong x-text="selectedDetailPenerimaan?.pengambil_barang || '—'"></strong></div>
                            <div><span>Metode Pembayaran</span><strong x-text="selectedDetailPenerimaan?.metode_pembayaran || '—'"></strong></div>
                            <div><span>Surat Jalan</span><strong x-text="suratJalanLabel(selectedDetailPenerimaan)"></strong></div>
                        </div>

                        <p class="receipt-detail-group-note" x-show="selectedDetailPenerimaan?.alasan_tanpa_sj">
                            Catatan tindak lanjut surat jalan: <span x-text="selectedDetailPenerimaan?.alasan_tanpa_sj"></span>
                        </p>
                        <p class="receipt-detail-group-note" x-show="selectedDetailPenerimaan?.catatan">
                            Catatan: <span x-text="selectedDetailPenerimaan?.catatan"></span>
                        </p>

                        {{-- Mobile detail cards (<1024px) --}}
                        <div class="receipt-detail-cards">
                            <template x-for="dt in receiptDetails(selectedDetailPenerimaan)" :key="'m-' + dt.id">
                                <div class="receipt-detail-icard">
                                    <div class="receipt-detail-icard-head">
                                        <div>
                                            <strong x-text="dt.barang?.nama || 'Barang'"></strong>
                                            <small x-text="(dt.barang?.kategori?.nama || 'Tanpa kategori') + (dt.pemakai ? ' · ' + dt.pemakai : '')"></small>
                                        </div>
                                        <span class="badge"
                                            :class="dt.kondisi && dt.kondisi !== 'Baik' ? 'badge-warning' : 'badge-success'"
                                            x-text="dt.kondisi || 'Baik'"></span>
                                    </div>
                                    <div class="receipt-detail-icard-grid">
                                        <div>
                                            <span>Diterima</span>
                                            <strong class="tabular" x-text="Number(dt.qty_real || 0) + ' ' + (dt.satuan?.nama || 'unit')"></strong>
                                        </div>
                                        <div>
                                            <span>Layak Pakai</span>
                                            <strong class="tabular" x-text="Math.max(0, Number(dt.qty_real || 0) - Number(dt.qty_return || 0))"></strong>
                                        </div>
                                        <div>
                                            <span>Retur</span>
                                            <strong class="tabular" x-text="Number(dt.qty_return || 0) || '—'"></strong>
                                        </div>
                                    </div>
                                    <div class="receipt-hrow-tags"
                                        x-show="Number(dt.qty_rusak || 0) > 0 || Number(dt.qty_kurang || 0) > 0 || Number(dt.qty_lebih || 0) > 0">
                                        <span class="badge badge-critical" x-show="Number(dt.qty_rusak || 0) > 0" x-text="'Rusak ' + dt.qty_rusak"></span>
                                        <span class="badge badge-warning" x-show="Number(dt.qty_kurang || 0) > 0" x-text="'Kurang ' + dt.qty_kurang"></span>
                                        <span class="badge badge-success" x-show="Number(dt.qty_lebih || 0) > 0" x-text="'Lebih ' + dt.qty_lebih"></span>
                                    </div>
                                    <div class="receipt-detail-icard-foot">
                                        <span class="text-muted tabular" x-text="receiptMoney(dt.cost) + ' / unit'"></span>
                                        <strong class="tabular" x-text="receiptMoney(receiptLineValue(dt))"></strong>
                                    </div>
                                </div>
                            </template>
                        </div>

                        {{-- Desktop detail table (>=1024px) --}}
                        <div class="table-responsive receipt-detail-table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Kategori</th>
                                        <th>Kondisi</th>
                                        <th>Diterima</th>
                                        <th>Rusak</th>
                                        <th>Kurang</th>
                                        <th>Lebih</th>
                                        <th>Retur</th>
                                        <th>Layak Pakai</th>
                                        <th>User / Pemakai</th>
                                        <th>Harga / unit</th>
                                        <th>Total harga</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="dt in receiptDetails(selectedDetailPenerimaan)" :key="'d-' + dt.id">
                                        <tr>
                                            <td>
                                                <div style="font-weight:700;" x-text="dt.barang?.nama || 'Barang'"></div>
                                                <div style="font-size:.68rem;color:var(--text-muted);" x-text="dt.catatan || dt.barang?.kode || ''"></div>
                                            </td>
                                            <td x-text="dt.barang?.kategori?.nama || 'Tanpa kategori'"></td>
                                            <td x-text="dt.kondisi || 'Baik'"></td>
                                            <td class="tabular" x-text="Number(dt.qty_real || 0) + ' ' + (dt.satuan?.nama || 'unit')"></td>
                                            <td class="tabular" x-text="Number(dt.qty_rusak || 0) || '—'"></td>
                                            <td class="tabular" x-text="Number(dt.qty_kurang || 0) || '—'"></td>
                                            <td class="tabular" x-text="Number(dt.qty_lebih || 0) || '—'"></td>
                                            <td><span class="badge"
                                                    :class="Number(dt.qty_return || 0) > 0 ? 'badge-critical' : 'badge-neutral'"
                                                    x-text="Number(dt.qty_return || 0) || '—'"></span></td>
                                            <td class="tabular" x-text="Math.max(0, Number(dt.qty_real || 0) - Number(dt.qty_return || 0))"></td>
                                            <td x-text="dt.pemakai || '—'"></td>
                                            <td class="tabular" x-text="receiptMoney(dt.cost)"></td>
                                            <td class="tabular" x-text="receiptMoney(receiptLineValue(dt))"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <div class="receipt-detail-subtotal">
                            <span>Subtotal harga</span>
                            <strong class="tabular" x-text="receiptMoney(receiptValue(selectedDetailPenerimaan))"></strong>
                        </div>
                    </section>

                    <div class="receipt-detail-value-breakdown">
                        <div class="receipt-detail-value-row">
                            <span>Total harga diterima</span>
                            <strong class="tabular" x-text="receiptMoney(receiptValue(selectedDetailPenerimaan))"></strong>
                        </div>
                        <div class="receipt-detail-value-row is-damaged"
                            x-show="receiptQty(selectedDetailPenerimaan, 'qty_return') > 0">
                            <span x-text="'− Retur/rusak (' + receiptQty(selectedDetailPenerimaan, 'qty_return') + ' unit)'"></span>
                            <strong class="tabular" x-text="receiptMoney(receiptIssueValue(selectedDetailPenerimaan, 'qty_return'))"></strong>
                        </div>
                    </div>

                    <div class="receipt-detail-summary">
                        <span x-text="'1 supplier · ' + receiptDetails(selectedDetailPenerimaan).length + ' barang · ' + receiptQty(selectedDetailPenerimaan, 'qty_real') + ' diterima'"></span>
                        <strong>
                            <small>Total harga layak pakai</small>
                            <span class="tabular" x-text="receiptMoney(receiptUsableValue(selectedDetailPenerimaan))"></span>
                        </strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" @click="closeDetailModal()">Tutup</button>
                </div>
            </div>
        </div>

        @if ($canCreateStorePenerimaan && $canCreateBarangMaster)
            @include('components.quick-add-modal', [
                'kategoriList' => $kategoriList ?? null,
                'satuanList' => $satuans ?? null,
                'unitBisnisId' => $unitBisnisId ?? null,
                'scope' => $scope ?? 'store',
            ])
        @endif
    </div>
@endsection
