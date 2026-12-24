@extends('layouts.app')

@section('title', 'Penerimaan Barang — SIGMA Store')
@section('mobile_title', 'Penerimaan Barang')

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
        ];
        $initialItems = is_array($oldItems) ? array_values($oldItems) : [];
        while (count($initialItems) < 5) {
            $initialItems[] = $blankItem;
        }
        $oldSourceGroups = old('source_groups');
        if (is_array($oldSourceGroups) && count($oldSourceGroups) > 0) {
            $initialSourceGroups = array_values($oldSourceGroups);
            foreach ($initialSourceGroups as $groupIndex => &$sourceGroup) {
                if (!isset($sourceGroup['items']) || !is_array($sourceGroup['items'])) {
                    $sourceGroup['items'] = $groupIndex === 0 && is_array($oldItems) ? $oldItems : $initialItems;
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

        $penerimaanConfig = [
            'currentTab' => !$canCreateStorePenerimaan
                ? 'riwayat_penerimaan'
                : ($errors->has('search') || $errors->has('q')
                    ? 'riwayat_penerimaan'
                    : ($errors->any() || old('items')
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
                    isMobile: window.matchMedia('(max-width: 767px)').matches,
                    mobileStep: 1,
                    activeSupplierIndex: 0,
                    barangsList: Array.isArray(config.barangsList) ? [...config.barangsList] : [],
                    satuansList: Array.isArray(config.satuansList) ? [...config.satuansList] : [],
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
                    sourceGroups: Array.isArray(config.sourceGroups) ? JSON.parse(JSON.stringify(config.sourceGroups)) :
                        [],
                    nomorRcvDatePrefix: config.nomorRcvDatePrefix,
                    receiptSupplierPrefixes: config.receiptSupplierPrefixes || {},
                    receiptNextSequence: config.receiptNextSequence || 1,
                    receiptUsedTokens: config.receiptUsedTokens || [],
                    receiptTokenBySupplier: {},
                    receiptTokenOwners: {},
                    receiptTokensInUse: new Set(),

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
                        const desiredPrefix = existingPrefix || sameSupplierGroup?.nomor_rcv_prefix || group
                            .nomor_rcv_prefix;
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
                        if (Array.isArray(receipt?.details) && receipt.details.length > 0) return receipt.details;
                        return [];
                    },

                    receiptQty(receipt, field) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + Number(item[field] ?? (
                                field === 'qty_real' ? item.qty_diterima : 0) ?? 0),
                            0);
                    },

                    receiptLineValue(item) {
                        return Number(item.total_netto ?? item.total_harga ?? (Number(item.qty_real ?? item
                            .qty_diterima ?? 0) * Number(item.cost ?? item.harga_satuan ?? 0)));
                    },

                    receiptValue(receipt) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + this.receiptLineValue(item),
                            0);
                    },

                    receiptIssueValue(receipt, field) {
                        return this.receiptDetails(receipt).reduce((total, item) => total + Number(item[field] || 0) *
                            Number(item.cost ?? item.harga_satuan ?? 0), 0);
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
                            showDropdown: false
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
                            items: Array.from({
                                length: 5
                            }, () => this.defaultItem()),
                            expanded: true,
                            metaExpanded: true,
                            itemFilter: ''
                        };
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
                            parts.push(row.qty_diterima + ' ' + (row.satuan_nama && row.satuan_nama !== '-' ? row
                                .satuan_nama : 'unit'));
                        }
                        if (row.kondisi && row.kondisi !== 'Baik') parts.push(row.kondisi);
                        const subtotal = Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0);
                        if (subtotal > 0) parts.push(this.receiptMoney(subtotal));
                        return parts.join(' · ') || 'Belum diisi — ketuk untuk edit';
                    },

                    metaSummaryText(group) {
                        return [
                            group.metode_pembayaran || 'Pembayaran belum dipilih',
                            group.pemesan ? 'Pemesan: ' + group.pemesan : '',
                            group.tanpa_surat_jalan === 'belum_ada' ? 'SJ belum ada' : 'SJ ada'
                        ].filter(Boolean).join(' · ');
                    },

                    addSourceGroup() {
                        if (this.isMobile) {
                            this.sourceGroups.forEach(g => {
                                g.expanded = false;
                            });
                            this.mobileStep = 1;
                        }
                        this.sourceGroups.push(this.defaultSourceGroup());
                        this.activeSupplierIndex = this.sourceGroups.length - 1;
                        this.ensureReceiptToken(this.sourceGroups.length - 1);
                    },

                    selectSupplierStep2(index) {
                        this.activeSupplierIndex = index;
                        if (this.sourceGroups[index]) {
                            this.sourceGroups[index].expanded = true;
                        }
                        this.mobileStep = 2;
                    },

                    editSupplierMeta(index) {
                        this.activeSupplierIndex = index;
                        this.sourceGroups.forEach((g, i) => {
                            g.expanded = i === index;
                            if (i === index) g.metaExpanded = true;
                        });
                        this.mobileStep = 1;
                    },

                    supplierFilledCount(group) {
                        return (group.items || []).filter(r => !this.isBlankItem(r)).length;
                    },

                    supplierShortName(group, index) {
                        const name = String(group?.sumber_supplier || '').trim();
                        if (!name) return 'Supplier #' + (index + 1);
                        return name.length > 14 ? name.slice(0, 13) + '…' : name;
                    },

                    groupQty(group) {
                        return (group.items || []).reduce((total, row) => total + Number(row.qty_diterima || 0), 0);
                    },

                    stepQty(row, delta, groupIndex, itemIndex) {
                        row.qty_diterima = Math.max(0, Number(row.qty_diterima || 0) + delta);
                        this.clearError(`source_groups.${groupIndex}.items.${itemIndex}.qty_diterima`);
                    },

                    totalFilledItems() {
                        return this.sourceGroups.reduce((total, g) => total + (g.items || []).filter(r => !this
                            .isBlankItem(r)).length, 0);
                    },

                    totalQtyAllGroups() {
                        return this.sourceGroups.reduce((total, g) => total + this.groupQty(g), 0);
                    },

                    groupTotal(group) {
                        return (group.items || []).reduce((total, row) => total + (Number(row.qty_diterima || 0) *
                            Number(row.harga_satuan || 0)), 0);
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

                    removeSourceGroup(index) {
                        if (this.sourceGroups.length > 1) {
                            this.sourceGroups.splice(index, 1);
                            if (this.activeSupplierIndex >= this.sourceGroups.length) {
                                this.activeSupplierIndex = Math.max(0, this.sourceGroups.length - 1);
                            }
                        }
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
                            const groupFields = [
                                ['sumber_supplier',
                                    'Nama supplier wajib diisi pada setiap kelompok sumber.'
                                ],
                                ['pemesan', 'Nama pemesan / order wajib diisi pada kelompok sumber.'],
                                ['pengambil_barang',
                                    'Nama pengambil barang / ekspedisi wajib diisi pada kelompok sumber.'
                                ],
                                ['metode_pembayaran',
                                    'Metode pembayaran wajib dipilih pada kelompok sumber.'
                                ],
                            ];

                            groupFields.forEach(([name, message]) => {
                                const value = group?.[name];
                                if (!String(value ?? '').trim()) {
                                    errors[`${prefix}.${name}`] = message;
                                }
                            });
                            if (group.tanpa_surat_jalan === 'belum_ada' && String(group.alasan_tanpa_sj || '')
                                .trim().length < 3) {
                                errors[`${prefix}.alasan_tanpa_sj`] =
                                    'Catatan surat jalan menyusul wajib diisi minimal 3 karakter.';
                            }
                        });

                        this.sourceGroups.forEach((group, groupIndex) => {
                            const filledRows = (group.items || []).filter(row => !this.isBlankItem(row));
                            if (filledRows.length === 0) {
                                errors[`source_groups.${groupIndex}.items`] =
                                    'Tambahkan minimal satu barang untuk supplier ini.';
                            }

                            const selectedBarangIds = new Set();
                            (group.items || []).forEach((row, itemIndex) => {
                                if (this.isBlankItem(row)) return;

                                const prefix = `source_groups.${groupIndex}.items.${itemIndex}`;
                                if (!row.barang_id) {
                                    errors[`${prefix}.barang_id`] =
                                        'Pilih barang dari daftar hasil pencarian.';
                                } else if (selectedBarangIds.has(String(row.barang_id))) {
                                    errors[`${prefix}.barang_id`] = this.duplicateBarangMessage;
                                } else {
                                    selectedBarangIds.add(String(row.barang_id));
                                }
                                if (!Number.isInteger(Number(row.qty_diterima)) || Number(row
                                        .qty_diterima) < 1) {
                                    errors[`${prefix}.qty_diterima`] =
                                        'Qty diterima wajib diisi minimal 1.';
                                }
                                if (!row.satuan_id) {
                                    errors[`${prefix}.satuan_id`] = 'Satuan barang wajib dipilih.';
                                }
                                if (['Rusak', 'Rusak dan Kurang'].includes(row.kondisi) && (!Number
                                        .isInteger(Number(row.qty_rusak)) || Number(row.qty_rusak) <
                                        1 || Number(row.qty_rusak) > Number(row.qty_diterima))) {
                                    errors[`${prefix}.qty_rusak`] =
                                        'Qty rusak harus minimal 1 dan tidak melebihi qty diterima.';
                                }
                                if (['Kurang', 'Rusak dan Kurang'].includes(row.kondisi) && (!Number
                                        .isInteger(Number(row.qty_kurang)) || Number(row.qty_kurang) < 1
                                    )) {
                                    errors[`${prefix}.qty_kurang`] =
                                        'Isi jumlah barang yang kurang minimal 1.';
                                }
                                if (['Lebih', 'Rusak dan Lebih'].includes(row.kondisi) && (!Number
                                        .isInteger(Number(row.qty_lebih)) || Number(row.qty_lebih) <
                                        1 || Number(row.qty_lebih) > Number(row.qty_diterima))) {
                                    errors[`${prefix}.qty_lebih`] =
                                        'Qty lebih harus minimal 1 dan tidak melebihi qty diterima.';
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
                                const errGroupIdx = Number(groupMatch[1]);
                                const errGroup = this.sourceGroups[errGroupIdx];
                                errGroup.expanded = true;
                                this.activeSupplierIndex = errGroupIdx;
                                const itemMatch = firstError.match(/^source_groups\.\d+\.items\.(\d+)\./);
                                if (itemMatch && errGroup.items?.[Number(itemMatch[1])]) {
                                    errGroup.items[Number(itemMatch[1])].expanded = true;
                                    if (this.isMobile) this.mobileStep = 2;
                                } else {
                                    errGroup.metaExpanded = true;
                                    if (this.isMobile) this.mobileStep = 1;
                                }
                            } else if (firstError === 'tanggal_diterima' && this.isMobile) {
                                this.mobileStep = 1;
                            }
                            this.$nextTick(() => {
                                const field = document.querySelector(`[data-field="${firstError}"]`);
                                field?.scrollIntoView({
                                    behavior: 'smooth',
                                    block: 'center',
                                    inline: 'center'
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

                    init() {
                        this.viewportQuery = window.matchMedia('(max-width: 767px)');
                        this.viewportHandler = (e) => {
                            this.isMobile = e.matches;
                        };
                        this.viewportQuery.addEventListener('change', this.viewportHandler);

                        this.dropdownScrollHandler = () => {
                            this.refreshDropdownPosition();
                            this.refreshUnitDropdownPosition();
                        };
                        document.addEventListener('scroll', this.dropdownScrollHandler, true);

                        this.sourceGroups.forEach(group => {
                            if (typeof group.expanded === 'undefined') group.expanded = true;
                            if (typeof group.metaExpanded === 'undefined') group.metaExpanded = true;
                            if (typeof group.itemFilter === 'undefined') group.itemFilter = '';
                            group.tanpa_surat_jalan = ['belum_ada', true, 1, '1', 'true', 'on', 'yes'].includes(
                                    group.tanpa_surat_jalan) ?
                                'belum_ada' :
                                'ada';
                            if (typeof group.alasan_tanpa_sj === 'undefined') group.alasan_tanpa_sj = '';
                            if (!Array.isArray(group.items)) group.items = [];
                            group.items.forEach((row, idx) => {
                                if (row.barang_id) {
                                    const found = this.barangsList.find(b => String(b.id) === String(row
                                        .barang_id));
                                    if (found) {
                                        row.barang_search = found.kode + ' — ' + found.nama;
                                        row.kategori_nama = found.kategori_nama;
                                        row.satuan_id = found.satuan_id;
                                        row.satuan_nama = found.satuan_nama;
                                    }
                                }
                                const satuan = this.satuansList.find(item => String(item.id_satuan) ===
                                    String(
                                        row.satuan_id));
                                row.satuan_search = row.satuan_id ? (satuan?.nama || row.satuan_nama ||
                                    '') : '';
                                row.showDropdown = false;
                                row.expanded = typeof row.expanded === 'boolean' ? row.expanded : (
                                    idx === 0 || Boolean(row.barang_id));
                            });
                        });
                        this.initializeReceiptNumbers();
                    },

                    destroy() {
                        this.viewportQuery?.removeEventListener('change', this.viewportHandler);
                        document.removeEventListener('scroll', this.dropdownScrollHandler, true);
                    },

                    addRow(groupIndex) {
                        const group = this.sourceGroups[groupIndex];
                        if (this.isMobile) {
                            (group.items || []).forEach((r, idx) => {
                                if (r.barang_id && !this.rowHasError(groupIndex, idx)) r.expanded = false;
                            });
                        }
                        const newRow = this.defaultItem();
                        newRow.expanded = true;
                        group.items.push(newRow);
                        group.itemFilter = '';
                        delete this.clientErrors[`source_groups.${groupIndex}.items`];
                    },

                    removeRow(groupIndex, itemIndex) {
                        const rows = this.sourceGroups[groupIndex].items;
                        rows.splice(itemIndex, 1);
                        this.clearDuplicateBarangErrors(groupIndex);
                    },

                    selectBarang(row, brg) {
                        const groupIndex = this.sourceGroups.findIndex(group => group.items.includes(row));
                        const itemIndex = this.sourceGroups[groupIndex].items.indexOf(row);
                        if (this.isBarangSelectedInGroup(groupIndex, row, brg.id)) {
                            this.clientErrors[`source_groups.${groupIndex}.items.${itemIndex}.barang_id`] = this
                                .duplicateBarangMessage;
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
                        this.dropdownRow = row;
                        this.activeGroupIndex = groupIndex;
                        this.activeRowIndex = itemIndex;
                        this.dropdownAnchor = event.currentTarget;
                        this.dropdownOpen = true;
                        this.$nextTick(() => this.refreshDropdownPosition());
                    },

                    refreshDropdownPosition() {
                        if (!this.dropdownOpen || !this.dropdownAnchor?.isConnected) return;

                        const rect = this.dropdownAnchor.getBoundingClientRect();
                        const viewportPadding = 8;
                        const width = Math.min(rect.width, window.innerWidth - (viewportPadding * 2));
                        const left = Math.max(viewportPadding, Math.min(rect.left, window.innerWidth - width -
                            viewportPadding));
                        const below = window.innerHeight - rect.bottom - viewportPadding;
                        const above = rect.top - viewportPadding;
                        const openAbove = below < 180 && above > below;
                        const maxHeight = Math.max(100, Math.min(260, openAbove ? above : below));

                        this.dropdownStyle = {
                            position: 'fixed',
                            left: `${left}px`,
                            width: `${width}px`,
                            top: openAbove ? 'auto' : `${rect.bottom}px`,
                            bottom: openAbove ? `${window.innerHeight - rect.top}px` : 'auto',
                            maxHeight: `${maxHeight}px`,
                            zIndex: 100000
                        };
                    },

                    closeBarangDropdown() {
                        this.dropdownOpen = false;
                        this.dropdownRow = null;
                        this.dropdownAnchor = null;
                    },

                    openUnitDropdown(row, event) {
                        this.closeBarangDropdown();
                        this.unitDropdownRow = row;
                        this.unitDropdownAnchor = event.currentTarget;
                        this.unitDropdownError = '';
                        this.unitDropdownOpen = true;
                        this.$nextTick(() => this.refreshUnitDropdownPosition());
                    },

                    refreshUnitDropdownPosition() {
                        if (!this.unitDropdownOpen || !this.unitDropdownAnchor?.isConnected) return;

                        const rect = this.unitDropdownAnchor.getBoundingClientRect();
                        const padding = 8;
                        const width = Math.min(Math.max(rect.width, 140), window.innerWidth - padding * 2);
                        const left = Math.max(padding, Math.min(rect.left, window.innerWidth - width - padding));
                        const availableBelow = Math.max(80, window.innerHeight - rect.bottom - padding);

                        this.unitDropdownStyle = {
                            position: 'fixed',
                            left: `${left}px`,
                            top: `${rect.bottom + 2}px`,
                            width: `${width}px`,
                            maxHeight: `${Math.min(280, availableBelow)}px`,
                            zIndex: 100001
                        };
                    },

                    chooseUnit(row, satuan) {
                        row.satuan_id = satuan.id_satuan;
                        row.satuan_nama = satuan.nama;
                        row.satuan_search = satuan.nama;
                        const groupIndex = this.sourceGroups.findIndex(group => group.items.includes(row));
                        const itemIndex = this.sourceGroups[groupIndex].items.indexOf(row);
                        delete this.clientErrors[`source_groups.${groupIndex}.items.${itemIndex}.satuan_id`];
                        this.unitDropdownError = '';
                        this.unitDropdownOpen = false;
                        this.unitDropdownRow = null;
                        this.unitDropdownAnchor = null;
                    },

                    closeUnitDropdown() {
                        this.unitDropdownOpen = false;
                        this.unitDropdownRow = null;
                        this.unitDropdownAnchor = null;
                        this.unitDropdownError = '';
                    },

                    filteredReceiptSatuans(query) {
                        const normalizedQuery = this.normalizeSearch(query);
                        if (!normalizedQuery) return this.satuansList.slice(0, 10);

                        return this.satuansList.filter(satuan =>
                            this.normalizeSearch(satuan.nama).includes(normalizedQuery) ||
                            this.normalizeSearch(satuan.nama_panjang || '').includes(normalizedQuery)
                        ).slice(0, 10);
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
                            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute(
                                'content') || config.csrfToken;
                            const response = await fetch(config.quickAddSatuanUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                    'Accept': 'application/json',
                                },
                                body: JSON.stringify({
                                    nama,
                                    nama_panjang: nama,
                                }),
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
                            if (!this.satuansList.some(item => String(item.id_satuan) === String(satuan
                                    .id_satuan))) {
                                this.satuansList.push(satuan);
                            }
                            this.chooseUnit(row, satuan);
                        } catch {
                            this.unitDropdownError =
                                'Terjadi kesalahan saat menambahkan satuan. Silakan coba lagi.';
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

                    duplicateBarangMessage: 'Barang yang sama hanya boleh dimasukkan satu kali dalam supplier ini.',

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

                        return nama.includes(q) ||
                            kode.includes(q) ||
                            (normalizedQuery !== '' && (normalizedKode.includes(normalizedQuery) || normalizedLabel
                                .includes(normalizedQuery))) ||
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
                            .slice(0, 10);
                    },

                    highlightBarangMatch(value, query) {
                        const text = String(value ?? '');
                        const terms = String(query ?? '').trim().split(/\s+/).filter(Boolean);
                        const escapeHtml = value => String(value).replace(/[&<>"']/g, character => ({
                            '&': '&amp;',
                            '<': '&lt;',
                            '>': '&gt;',
                            '"': '&quot;',
                            "'": '&#039;'
                        })[character]);

                        if (terms.length === 0) return escapeHtml(text);

                        const escapeRegExp = value => value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
                        const matcher = new RegExp(terms.sort((left, right) => right.length - left.length).map(
                            escapeRegExp).join('|'), 'gi');
                        let html = '';
                        let lastIndex = 0;
                        let match;

                        while ((match = matcher.exec(text)) !== null) {
                            html += escapeHtml(text.slice(lastIndex, match.index));
                            html +=
                                `<mark style="padding:0 1px;border-radius:2px;background:rgba(245,190,66,.38);color:inherit;">${escapeHtml(match[0])}</mark>`;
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
                            window.dispatchEvent(new CustomEvent('open-quick-add', {
                                detail: payload
                            }));
                        }
                    },

                    handleItemSelected(detail) {
                        const newBrg = {
                            id: detail.id,
                            kode: detail.kode,
                            nama: detail.nama,
                            kategori_nama: detail.kategori_nama || 'Umum',
                            satuan_id: detail.satuan_id,
                            satuan_nama: detail.satuan_nama || 'unit'
                        };
                        this.barangsList.push(newBrg);
                        if (this.activeGroupIndex !== null && this.activeRowIndex !== null && this.sourceGroups[this
                                .activeGroupIndex]?.items?.[this.activeRowIndex]) {
                            const targetGroup = this.sourceGroups[this.activeGroupIndex];
                            const targetRow = targetGroup.items[this.activeRowIndex];
                            this.selectBarang(targetRow, newBrg);
                            targetGroup.expanded = true;
                            targetRow.expanded = true;
                            if (this.isMobile) {
                                this.activeSupplierIndex = this.activeGroupIndex;
                                this.mobileStep = 2;
                            }
                        }
                    },

                    handleWindowClick(event) {
                        if (!event.target.closest('[data-receipt-autocomplete]')) this.closeBarangDropdown();
                        if (!event.target.closest('[data-receipt-unit]')) this.closeUnitDropdown();
                    }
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
        @click.window="handleWindowClick($event)" @keydown.escape.window="closeBarangDropdown(); closeUnitDropdown()"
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
                        @click="currentTab = 'penerimaan_baru'"
                        style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                        <span aria-hidden="true">＋</span> Form Penerimaan Baru
                    </button>
                @endif
                <button type="button" role="tab" :aria-selected="currentTab === 'riwayat_penerimaan'" class="btn"
                    :class="currentTab === 'riwayat_penerimaan' ? 'btn-primary' : 'btn-outline'"
                    @click="currentTab = 'riwayat_penerimaan'"
                    style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                    <span aria-hidden="true">◷</span> Riwayat Penerimaan
                </button>
            </div>
            <div class="receipt-date-strip" x-show="currentTab === 'penerimaan_baru'" x-cloak>
                <div class="receipt-date-field">
                    <label for="receipt-tanggal-diterima" class="receipt-date-label">Tanggal Penerimaan</label>
                    <input id="receipt-tanggal-diterima" type="date" name="tanggal_diterima"
                        value="{{ old('tanggal_diterima', now()->toDateString()) }}" max="{{ now()->toDateString() }}"
                        form="store-penerimaan-form" class="receipt-date-input" data-field="tanggal_diterima" required
                        @input="clearError('tanggal_diterima')">
                </div>
                <span x-show="fieldError('tanggal_diterima')" x-cloak class="field-error receipt-date-error"
                    x-text="fieldError('tanggal_diterima')"></span>
            </div>
        </div>

        <div x-show="currentTab === 'penerimaan_baru'" x-cloak class="receipt-form-panel"
            :class="{ 'm-step-1': isMobile && mobileStep === 1, 'm-step-2': isMobile && mobileStep === 2 }">

            {{-- Mobile-only 2-step indicator (Opsi A) --}}
            <nav class="m-stepper" aria-label="Langkah penerimaan barang">
                <button type="button" class="m-step-btn" :class="{ 'is-active': mobileStep === 1 }"
                    @click="mobileStep = 1">
                    <span class="m-step-dot">1</span>
                    <span x-text="'Supplier (' + sourceGroups.length + ')'"></span>
                </button>
                <span class="m-step-line" aria-hidden="true"></span>
                <button type="button" class="m-step-btn" :class="{ 'is-active': mobileStep === 2 }"
                    @click="selectSupplierStep2(activeSupplierIndex)">
                    <span class="m-step-dot">2</span>
                    <span x-text="'Barang (' + totalFilledItems() + ')'"></span>
                </button>
            </nav>

            {{-- Mobile-only Step 2 horizontal supplier chip switcher --}}
            <div class="m-supplier-chips" x-show="isMobile && mobileStep === 2" x-cloak role="tablist"
                aria-label="Pilih supplier">
                <template x-for="(group, idx) in sourceGroups" :key="'chip-' + idx">
                    <button type="button" role="tab" class="m-sup-chip"
                        :class="{ 'is-active': activeSupplierIndex === idx }" :aria-selected="activeSupplierIndex === idx"
                        @click="selectSupplierStep2(idx)">
                        <span x-text="(idx + 1) + '. ' + supplierShortName(group, idx)"></span>
                        <span class="m-sup-chip-count" x-text="supplierFilledCount(group)"></span>
                    </button>
                </template>
                <button type="button" class="m-sup-chip m-sup-chip-add" @click="addSourceGroup()"
                    aria-label="Tambah supplier">
                    ＋
                </button>
            </div>

            <form id="store-penerimaan-form" action="{{ route('store.penerimaan.store') }}" method="POST"
                enctype="multipart/form-data" novalidate @submit.prevent="validateReceipt($event)">
                @csrf
                @if ($errors->any())
                    <div role="alert"
                        style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; color: var(--status-critical);">
                        <strong>Periksa kembali data penerimaan:</strong>
                        <ul style="list-style: disc; margin: 6px 0 0 20px; padding: 0;">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div x-show="Object.keys(clientErrors).length > 0" x-cloak role="alert"
                    style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 12px 16px; margin-bottom: 16px; color: var(--status-critical);">
                    <strong>Masih ada data wajib yang belum benar.</strong>
                    <span>Periksa pesan merah pada field yang ditandai.</span>
                </div>

                @push('styles')
                    @vite('resources/css/pages/store/penerimaan/index.css')
                @endpush

                <template x-for="(group, groupIndex) in sourceGroups" :key="groupIndex">
                    <section class="receipt-source-card"
                        x-show="!isMobile || mobileStep === 1 || activeSupplierIndex === groupIndex">
                        <header class="receipt-source-head">
                            <span class="receipt-source-number" x-text="groupIndex + 1"></span>
                            <input type="text" class="receipt-source-title"
                                :name="'source_groups[' + groupIndex + '][sumber_supplier]'"
                                x-model="group.sumber_supplier" placeholder="Nama supplier *" aria-label="Nama supplier"
                                required :data-field="'source_groups.' + groupIndex + '.sumber_supplier'"
                                @input="clearError('source_groups.' + groupIndex + '.sumber_supplier')"
                                @blur="assignReceiptToken(groupIndex)">
                            <span style="margin-left:auto;color:var(--text-muted);font-size:.74rem;white-space:nowrap;"
                                x-text="supplierFilledCount(group) + ' brg · ' + groupQty(group) + ' qty'"></span>
                            <button type="button" class="btn btn-outline m-step2-edit-sup"
                                @click="editSupplierMeta(groupIndex)">Ubah Info</button>
                            <button type="button" class="btn btn-outline m-sup-expand-btn"
                                @click="group.expanded = !group.expanded" :aria-expanded="group.expanded"
                                style="padding:4px 8px;line-height:1;"
                                :aria-label="group.expanded ? 'Ciutkan supplier' : 'Buka supplier'">
                                <span x-text="group.expanded ? '⌄' : '›'"></span>
                            </button>
                            <button type="button" class="btn btn-outline m-sup-del-btn" x-show="sourceGroups.length > 1"
                                @click="removeSourceGroup(groupIndex)"
                                style="padding:4px 8px;color:var(--status-critical);" title="Hapus supplier">×</button>
                        </header>

                        <div class="receipt-source-content" x-show="group.expanded" x-transition>
                            <input type="hidden" :name="'source_groups[' + groupIndex + '][nomor_rcv_prefix]'"
                                x-model="group.nomor_rcv_prefix">
                            <input type="hidden" :name="'source_groups[' + groupIndex + '][nomor_penerimaan_preview]'"
                                :value="receiptNumberPreview(groupIndex)">
                            <span x-show="fieldError('source_groups.' + groupIndex + '.sumber_supplier')" x-cloak
                                style="display:block;margin-bottom:8px;color:var(--status-critical);font-size:.75rem;"
                                x-text="fieldError('source_groups.' + groupIndex + '.sumber_supplier')"></span>
                            <div class="m-meta-summary" x-show="String(group.sumber_supplier || '').trim()">
                                <span class="m-meta-summary-text" x-text="metaSummaryText(group)"></span>
                                <button type="button" class="btn btn-outline m-meta-toggle"
                                    @click="group.metaExpanded = !group.metaExpanded"
                                    x-text="group.metaExpanded ? 'Ringkas' : 'Ubah Info'"></button>
                            </div>
                            <div class="m-meta-wrap" x-show="!isMobile || group.metaExpanded">
                                <div class="receipt-meta-grid">
                                    <div class="form-group">
                                        <label class="form-label">No Penerimaan</label>
                                        <input type="text" class="form-control"
                                            :value="receiptNumberPreview(groupIndex)" readonly
                                            aria-label="No Penerimaan otomatis">
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Pembayaran <span
                                                style="color:var(--status-critical);">*</span></label>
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
                                        <span x-show="fieldError('source_groups.' + groupIndex + '.metode_pembayaran')"
                                            x-cloak class="field-error"
                                            x-text="fieldError('source_groups.' + groupIndex + '.metode_pembayaran')"></span>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Pemesan <span
                                                style="color:var(--status-critical);">*</span></label>
                                        <input type="text" :name="'source_groups[' + groupIndex + '][pemesan]'"
                                            x-model="group.pemesan" class="form-control"
                                            :data-field="'source_groups.' + groupIndex + '.pemesan'" required
                                            @input="clearError('source_groups.' + groupIndex + '.pemesan')">
                                        <span x-show="fieldError('source_groups.' + groupIndex + '.pemesan')" x-cloak
                                            class="field-error"
                                            x-text="fieldError('source_groups.' + groupIndex + '.pemesan')"></span>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Pengambil / Kurir <span
                                                style="color:var(--status-critical);">*</span></label>
                                        <input type="text"
                                            :name="'source_groups[' + groupIndex + '][pengambil_barang]'"
                                            x-model="group.pengambil_barang" class="form-control"
                                            :data-field="'source_groups.' + groupIndex + '.pengambil_barang'" required
                                            @input="clearError('source_groups.' + groupIndex + '.pengambil_barang')">
                                        <span x-show="fieldError('source_groups.' + groupIndex + '.pengambil_barang')"
                                            x-cloak class="field-error"
                                            x-text="fieldError('source_groups.' + groupIndex + '.pengambil_barang')"></span>
                                    </div>
                                    <div class="form-group">
                                        <label class="form-label">Surat Jalan <span
                                                style="color:var(--status-critical);">*</span></label>
                                        <select :name="'source_groups[' + groupIndex + '][tanpa_surat_jalan]'"
                                            x-model="group.tanpa_surat_jalan" class="form-control">
                                            <option value="ada">Ada</option>
                                            <option value="belum_ada">Belum ada</option>
                                        </select>
                                    </div>
                                </div>
                                <div x-show="group.tanpa_surat_jalan === 'belum_ada'" x-cloak style="margin-top:8px;">
                                    <label class="form-label" style="font-size:.72rem;">Catatan tindak lanjut surat jalan
                                        <span style="color:var(--status-critical);">*</span></label>
                                    <input type="text" :name="'source_groups[' + groupIndex + '][alasan_tanpa_sj]'"
                                        x-model="group.alasan_tanpa_sj" class="form-control"
                                        :data-field="'source_groups.' + groupIndex + '.alasan_tanpa_sj'"
                                        placeholder="Contoh: surat jalan menyusul dari supplier">
                                    <span x-show="fieldError('source_groups.' + groupIndex + '.alasan_tanpa_sj')" x-cloak
                                        class="field-error"
                                        x-text="fieldError('source_groups.' + groupIndex + '.alasan_tanpa_sj')"></span>
                                </div>
                                <div style="margin-top:8px;">
                                    <label class="form-label" style="font-size:.72rem;">Catatan Supplier</label>
                                    <input type="text" :name="'source_groups[' + groupIndex + '][catatan_rekap]'"
                                        x-model="group.catatan_rekap" class="form-control" placeholder="Opsional">
                                </div>
                            </div>

                            <div class="m-items-toolbar">
                                <span x-text="'Daftar Barang (' + (group.items || []).length + ')'"></span>
                                <input type="search" class="form-control m-items-filter"
                                    x-show="(group.items || []).length >= 6" x-model="group.itemFilter"
                                    placeholder="Cari di daftar..." aria-label="Cari barang di daftar supplier">
                            </div>

                            <div class="receipt-items-wrap">
                                <table class="data-table receipt-items-table">
                                    <colgroup>
                                        <col style="width:18%;">
                                        <col style="width:10%;">
                                        <col style="width:8%;">
                                        <col style="width:7%;">
                                        <col style="width:13%;">
                                        <col style="width:12%;">
                                        <col style="width:12%;">
                                        <col style="width:12%;">
                                        <col style="width:4%;">
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th>Kategori</th>
                                            <th>Satuan</th>
                                            <th>Qty</th>
                                            <th>Kondisi</th>
                                            <th>User / Pemakai</th>
                                            <th>Harga per unit</th>
                                            <th>Total harga</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="(row, itemIndex) in group.items" :key="itemIndex">
                                            <tr x-show="!isMobile || matchesItemFilter(group, row)"
                                                :class="{
                                                    'm-row-collapsed': !row.expanded,
                                                    'm-row-error': rowHasError(
                                                        groupIndex, itemIndex)
                                                }">
                                                <td class="m-row-head" @click="row.expanded = !row.expanded">
                                                    <span class="m-row-index" x-text="itemIndex + 1"></span>
                                                    <span class="m-row-head-text">
                                                        <strong
                                                            x-text="String(row.barang_search || '').trim() || ('Barang #' + (itemIndex + 1))"></strong>
                                                        <small x-text="itemCardSubmeta(row)"></small>
                                                    </span>
                                                    <span class="m-row-chevron" x-text="row.expanded ? '⌄' : '›'"></span>
                                                    <button type="button" class="m-row-del"
                                                        @click.stop="removeRow(groupIndex, itemIndex)"
                                                        aria-label="Hapus barang">×</button>
                                                </td>
                                                <td style="position:relative;" class="m-td-barang"
                                                    data-label="Nama Barang">
                                                    <input type="hidden"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][barang_id]'"
                                                        x-model="row.barang_id">
                                                    <input type="text" x-model="row.barang_search"
                                                        data-receipt-autocomplete
                                                        @focus="openBarangDropdown(row, groupIndex, itemIndex, $event)"
                                                        @input="row.barang_id = ''; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id'); openBarangDropdown(row, groupIndex, itemIndex, $event)"
                                                        placeholder="Cari nama/kode barang" class="form-control"
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                            '.barang_id'"
                                                        autocomplete="off">
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.barang_id')"></span>
                                                </td>
                                                <td class="m-td-kategori" data-label="Kategori"
                                                    x-show="!isMobile || row.barang_id"><span class="badge badge-neutral"
                                                        style="display:block;overflow:hidden;text-overflow:ellipsis;"
                                                        x-text="row.kategori_nama || '—'"></span></td>
                                                <td class="m-td-satuan" data-label="Satuan">
                                                    <input type="hidden"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][satuan_id]'"
                                                        x-model="row.satuan_id">
                                                    <input type="text" class="form-control" data-receipt-unit
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                            '.satuan_id'"
                                                        x-model="row.satuan_search" @focus="openUnitDropdown(row, $event)"
                                                        @input="row.satuan_id = ''; row.satuan_nama = ''; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id'); openUnitDropdown(row, $event)"
                                                        placeholder="Ketik atau pilih satuan..." autocomplete="off"
                                                        :aria-expanded="unitDropdownOpen && unitDropdownRow === row"
                                                        aria-haspopup="listbox">
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.satuan_id')"></span>
                                                </td>
                                                <td class="m-td-qty" data-label="Qty Diterima">
                                                    <div class="m-qty-wrap">
                                                        <button type="button" class="m-qty-btn"
                                                            @click="stepQty(row, -1, groupIndex, itemIndex)"
                                                            aria-label="Kurangi qty">−</button>
                                                        <input type="number"
                                                            :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                                '][qty_diterima]'"
                                                            x-model.number="row.qty_diterima" class="form-control tabular"
                                                            min="1" inputmode="numeric" placeholder="0" required
                                                            :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                                '.qty_diterima'"
                                                            @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')">
                                                        <button type="button" class="m-qty-btn"
                                                            @click="stepQty(row, 1, groupIndex, itemIndex)"
                                                            aria-label="Tambah qty">+</button>
                                                    </div>
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_diterima')"></span>
                                                </td>
                                                <td class="m-td-kondisi" data-label="Kondisi">
                                                    <select
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][kondisi]'"
                                                        x-model="row.kondisi" class="form-control"
                                                        @change="if (!['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi)) row.qty_rusak = 0; if (!['Kurang', 'Rusak dan Kurang'].includes(row.kondisi)) row.qty_kurang = 0; if (!['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)) row.qty_lebih = 0; clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak'); clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang'); clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih');">
                                                        <option value="Baik">Baik</option>
                                                        <option value="Rusak">Rusak</option>
                                                        <option value="Kurang">Kurang</option>
                                                        <option value="Rusak dan Kurang">Rusak &amp; Kurang</option>
                                                        <option value="Lebih">Lebih</option>
                                                        <option value="Rusak dan Lebih">Rusak &amp; Lebih</option>
                                                    </select>
                                                    <input
                                                        x-show="['Rusak', 'Rusak dan Kurang', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                        x-cloak type="number"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][qty_rusak]'"
                                                        x-model.number="row.qty_rusak"
                                                        @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"
                                                        min="1" :max="row.qty_diterima" placeholder="Qty rusak"
                                                        class="form-control receipt-condition-qty"
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                            '.qty_rusak'">
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_rusak')"></span>
                                                    <input x-show="['Kurang', 'Rusak dan Kurang'].includes(row.kondisi)"
                                                        x-cloak type="number"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][qty_kurang]'"
                                                        x-model.number="row.qty_kurang"
                                                        @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"
                                                        min="1" placeholder="Qty kurang"
                                                        class="form-control receipt-condition-qty"
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                            '.qty_kurang'">
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_kurang')"></span>
                                                    <input x-show="['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                        x-cloak type="number"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][qty_lebih]'"
                                                        x-model.number="row.qty_lebih"
                                                        @input="clearError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"
                                                        min="1" :max="row.qty_diterima"
                                                        :required="['Lebih', 'Rusak dan Lebih'].includes(row.kondisi)"
                                                        placeholder="Qty lebih" class="form-control receipt-condition-qty"
                                                        :data-field="'source_groups.' + groupIndex + '.items.' + itemIndex +
                                                            '.qty_lebih'">
                                                    <span
                                                        x-show="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"
                                                        x-cloak
                                                        style="display:block;color:var(--status-critical);font-size:.7rem;"
                                                        x-text="fieldError('source_groups.' + groupIndex + '.items.' + itemIndex + '.qty_lebih')"></span>
                                                </td>
                                                <td class="m-td-pemakai" data-label="User / Pemakai"><input
                                                        type="text"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][pemakai]'"
                                                        x-model="row.pemakai" placeholder="Stok / TMS / SHT"
                                                        class="form-control" maxlength="255"
                                                        aria-label="User atau pemakai barang"></td>
                                                <td class="m-td-harga" data-label="Harga / unit"><input type="number"
                                                        inputmode="numeric"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][harga_satuan]'"
                                                        x-model.number="row.harga_satuan" min="0" step="1000"
                                                        placeholder="Opsional" class="form-control tabular"></td>
                                                <td class="m-td-total" data-label="Subtotal"><input type="hidden"
                                                        :name="'source_groups[' + groupIndex + '][items][' + itemIndex +
                                                            '][total_harga]'"
                                                        :value="Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0)"><span
                                                        class="tabular" style="font-size:.74rem;"
                                                        x-text="formatCurrency(Number(row.qty_diterima || 0) * Number(row.harga_satuan || 0))"></span>
                                                </td>
                                                <td style="text-align:center;"><button type="button"
                                                        class="btn btn-outline" @click="removeRow(groupIndex, itemIndex)"
                                                        style="padding:3px 7px;color:var(--text-muted);"
                                                        aria-label="Hapus barang">×</button></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>
                            <button type="button" class="btn receipt-add-button"
                                :data-field="'source_groups.' + groupIndex + '.items'" @click="addRow(groupIndex)">+
                                Tambah Barang</button>
                            <span x-show="fieldError('source_groups.' + groupIndex + '.items')" x-cloak
                                style="display:block;margin-top:4px;color:var(--status-critical);font-size:.75rem;"
                                x-text="fieldError('source_groups.' + groupIndex + '.items')"></span>
                        </div>
                    </section>
                </template>

                <button type="button" class="btn receipt-add-button m-add-supplier-btn"
                    style="margin:0 0 12px;padding:9px;font-weight:700;" @click="addSourceGroup()">+ Tambah
                    Supplier</button>

                <div class="m-sticky-actions"
                    style="display:flex;justify-content:flex-end;gap:10px;flex-wrap:wrap;margin-bottom:24px;">
                    <div class="m-sticky-summary">
                        <strong x-text="totalFilledItems() + ' brg · ' + totalQtyAllGroups() + ' qty'"></strong>
                        <span x-text="sourceGroups.length + ' supplier'"></span>
                    </div>
                    <button type="button" class="btn btn-outline m-step2-back-btn" @click="mobileStep = 1">←
                        Supplier</button>
                    <button type="button" class="btn btn-primary m-step1-next-btn"
                        @click="selectSupplierStep2(activeSupplierIndex)">Lanjut Barang →</button>
                    <button type="button" class="btn btn-outline m-cancel-btn"
                        @click="currentTab='riwayat_penerimaan'">Batal</button>
                    <button type="submit" class="btn btn-primary m-submit-btn"
                        style="padding:10px 24px;font-weight:800;" :disabled="isSubmitting">
                        <span x-text="isSubmitting ? 'Menyimpan...' : '✓ Simpan Penerimaan'"></span>
                    </button>
                </div>
            </form>

            <div class="m-sheet-backdrop" x-show="(dropdownOpen || unitDropdownOpen) && isMobile" x-cloak
                @click="closeBarangDropdown(); closeUnitDropdown()"></div>

            <div x-show="dropdownOpen && dropdownRow" x-cloak data-receipt-autocomplete class="m-picker-sheet"
                :style="isMobile ? {} : dropdownStyle"
                style="overflow-y:auto;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:7px;box-shadow:0 12px 28px rgba(0,0,0,.22);">
                <div class="m-sheet-head">
                    <strong>Pilih Barang</strong>
                    <button type="button" class="m-sheet-close" @click="closeBarangDropdown()"
                        aria-label="Tutup daftar barang">×</button>
                </div>
                <template x-if="dropdownRow"><div class="m-sheet-search"><input type="search" class="form-control" x-model="dropdownRow.barang_search" @input="dropdownRow.barang_id = ''; clearError('source_groups.' + activeGroupIndex + '.items.' + activeRowIndex + '.barang_id')" placeholder="Ketik nama atau kode barang..." autocomplete="off"></div></template>
                <template x-for="brg in filteredBarangs(dropdownRow?.barang_search, activeGroupIndex, dropdownRow)"
                    :key="brg.id">
                    <button type="button"
                        class="receipt-picker-option"
                        style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;border-bottom:1px solid var(--surface-border);background:var(--surface-card);cursor:pointer;"
                        @mousedown.prevent @click="selectBarang(dropdownRow, brg)">
                        <strong style="font-size:.82rem;"><span
                                x-html="highlightBarangMatch(brg.kode, dropdownRow?.barang_search)"></span> — <span
                                x-html="highlightBarangMatch(brg.nama, dropdownRow?.barang_search)"></span></strong>
                        <small style="display:block;color:var(--text-muted);font-size:.72rem;"><span
                                x-html="highlightBarangMatch(brg.kategori_nama, dropdownRow?.barang_search)"></span> ·
                            <span x-text="brg.satuan_nama"></span></small>
                    </button>
                </template>
                <template
                    x-if="dropdownRow && normalizeSearch(dropdownRow.barang_search) && filteredBarangs(dropdownRow.barang_search, activeGroupIndex, dropdownRow).length === 0 && hasMatchingBarangAlreadySelected(dropdownRow.barang_search, activeGroupIndex, dropdownRow)">
                    <div role="status"
                        style="padding:9px 10px;background:var(--surface-base);color:var(--status-critical);font-size:.78rem;">
                        Barang ini sudah ditambahkan pada supplier yang sama.
                    </div>
                </template>
                @if ($canCreateBarangMaster)
                    <template
                        x-if="dropdownRow && normalizeSearch(dropdownRow.barang_search) && filteredBarangs(dropdownRow.barang_search, activeGroupIndex, dropdownRow).length === 0 && !hasMatchingBarangAlreadySelected(dropdownRow.barang_search, activeGroupIndex, dropdownRow)">
                        <button type="button"
                            style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;background:var(--surface-base);color:var(--brand-primary);cursor:pointer;"
                            @mousedown.prevent @click="openQuickAdd(dropdownRow, activeGroupIndex, activeRowIndex)">+
                            Tambah
                            barang baru: <span x-text="dropdownRow?.barang_search"></span></button>
                    </template>
                @endif
            </div>

            <div x-show="unitDropdownOpen && unitDropdownRow" x-cloak data-receipt-unit class="m-picker-sheet"
                :style="isMobile ? {} : unitDropdownStyle"
                style="overflow-y:auto;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:7px;box-shadow:0 12px 28px rgba(0,0,0,.22);">
                <div class="m-sheet-head">
                    <strong>Pilih Satuan</strong>
                    <button type="button" class="m-sheet-close" @click="closeUnitDropdown()"
                        aria-label="Tutup daftar satuan">×</button>
                </div>
                <template x-if="unitDropdownRow"><div class="m-sheet-search"><input type="search" class="form-control" x-model="unitDropdownRow.satuan_search" @input="unitDropdownRow.satuan_id = ''; unitDropdownRow.satuan_nama = ''" placeholder="Ketik nama satuan..." autocomplete="off"></div></template>
                <template x-for="satuan in filteredReceiptSatuans(unitDropdownRow?.satuan_search)"
                    :key="satuan.id_satuan">
                    <button type="button" role="option"
                        :aria-selected="String(unitDropdownRow?.satuan_id) === String(satuan.id_satuan)" @mousedown.prevent
                        @click="chooseUnit(unitDropdownRow, satuan)"
                        style="display:block;width:100%;padding:8px 10px;text-align:left;border:0;border-bottom:1px solid var(--surface-border);background:var(--surface-card);cursor:pointer;">
                        <span x-text="satuan.nama"></span><small
                            x-show="satuan.nama_panjang && satuan.nama_panjang !== satuan.nama"
                            style="margin-left:4px;color:var(--text-muted);"
                            x-text="'(' + satuan.nama_panjang + ')'"></small>
                    </button>
                </template>
                @if (auth()->user()?->can('satuan.create') ?? false)
                    <button type="button"
                        x-show="unitDropdownRow?.satuan_search?.trim() && !filteredReceiptSatuans(unitDropdownRow?.satuan_search).some(satuan => satuan.nama.toLowerCase() === unitDropdownRow.satuan_search.trim().toLowerCase() || (satuan.nama_panjang || '').toLowerCase() === unitDropdownRow.satuan_search.trim().toLowerCase())"
                        @mousedown.prevent @click="addReceiptSatuan(unitDropdownRow)" :disabled="unitCreating"
                        style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;background:var(--surface-base);color:var(--brand-primary);cursor:pointer;font-weight:700;">
                        <span x-show="!unitCreating">+ Tambah Satuan “<span
                                x-text="unitDropdownRow?.satuan_search"></span>”</span>
                        <span x-show="unitCreating">Menyimpan satuan...</span>
                    </button>
                @endif
                <p x-show="unitDropdownError" x-cloak role="alert"
                    style="margin:0;padding:8px 10px;color:var(--status-critical);font-size:.72rem;"
                    x-text="unitDropdownError"></p>
            </div>
        </div>



        <div x-show="currentTab === 'riwayat_penerimaan'" x-cloak>
            <div class="receipt-dashboard">
                <div class="receipt-dashboard-heading">
                    <div>
                        <h2>Riwayat Penerimaan</h2>
                        <p>Cari dan buka detail dokumen penerimaan barang.</p>
                    </div>
                </div>

                <x-search.filter-bar :action="route('store.penerimaan.index')" target="#receipt-history-results" :search-value="$search"
                    placeholder="Ketik minimal 3 karakter; cari nomor penerimaan, supplier, atau barang..."
                    aria-label="Cari nomor penerimaan, supplier, atau detail barang" :reset-url="route('store.penerimaan.index', ['tab' => 'riwayat_penerimaan'])" :min-length="3"
                    :hidden="['tab' => 'riwayat_penerimaan']">
                    <label for="receipt-supplier-filter" class="sr-only">Supplier</label>
                    <select id="receipt-supplier-filter" name="supplier" data-filter-label="Supplier"
                        aria-label="Supplier">
                        <option value="">Semua supplier</option>
                        @foreach ($suppliers as $supplierOption)
                            <option value="{{ $supplierOption }}" @selected($supplier === $supplierOption)>{{ $supplierOption }}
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
                    <p class="form-error" role="alert">{{ $message }}</p>
                @enderror
                @error('q')
                    <p class="form-error" role="alert">{{ $message }}</p>
                @enderror

                <div id="receipt-history-results">
                    <section>
                        <div class="receipt-history-section-title">
                            <h3>Dokumen Penerimaan</h3>
                            <span>{{ number_format($penerimaans->total(), 0, ',', '.') }} dokumen</span>
                        </div>
                        @if ($penerimaans->count())
                            {{-- Mobile-only compact date-grouped list (hidden on desktop >= 768px) --}}
                            @php
                                $mobileHighlightTerm = trim((string) $search);
                                $mobileHighlight = function ($value) use ($mobileHighlightTerm) {
                                    $value = (string) $value;
                                    if (mb_strlen($mobileHighlightTerm) < 3) {
                                        return e($value);
                                    }
                                    $parts = preg_split(
                                        '/(' . preg_quote($mobileHighlightTerm, '/') . ')/iu',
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
                                            fn($part) => mb_strtolower($part) === mb_strtolower($mobileHighlightTerm)
                                                ? '<mark style="background:rgba(20,92,84,.2);color:var(--brand-primary);padding:0 2px;border-radius:2px;">' .
                                                    e($part) .
                                                    '</mark>'
                                                : e($part),
                                            $parts,
                                        ),
                                    );
                                };
                                $groupedPenerimaans = $penerimaans
                                    ->getCollection()
                                    ->groupBy(
                                        fn($item) => $item->tanggal_penerimaan?->format('Y-m-d') ?? 'tanpa-tanggal',
                                    );
                            @endphp
                            <div class="m-history-list">
                                @foreach ($groupedPenerimaans as $dateKey => $dayReceipts)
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
                                                $mDetails = $p->details;
                                                $mQty = (float) $mDetails->sum('qty_real');
                                                $mVal = (float) $mDetails->sum(
                                                    fn($detail) => (float) ($detail->total_netto ??
                                                        (float) $detail->qty_real * (float) ($detail->cost ?? 0)),
                                                );
                                                $mDmg = (float) $mDetails->sum(fn($d) => (float) ($d->qty_rusak ?? 0));
                                                $mShort = (float) $mDetails->sum(
                                                    fn($d) => (float) ($d->qty_kurang ?? 0),
                                                );
                                                $mExcess = (float) $mDetails->sum(
                                                    fn($d) => (float) ($d->qty_lebih ?? 0),
                                                );
                                                $mRet = (float) $mDetails->sum('qty_return');
                                                $mHasIssue = $mDmg > 0 || $mShort > 0 || $mExcess > 0 || $mRet > 0;
                                                $mVisible = $mDetails->take(2);
                                                $mPayload = $p->load(
                                                    'details.barang.kategori',
                                                    'details.satuan',
                                                    'pencatat',
                                                    'unitBisnis',
                                                    'supplier',
                                                );
                                            @endphp
                                            <button type="button" class="m-hrow"
                                                @click="selectedDetailPenerimaan = {{ json_encode($mPayload) }}; modalDetailOpen = true">
                                                <div class="m-hrow-main">
                                                    <div class="m-hrow-top">
                                                        <span class="receipt-rcv">{!! $mobileHighlight($p->nomor_penerimaan) !!}</span>
                                                        @if ($p->tanpa_surat_jalan)
                                                            <span class="badge badge-warning">SJ Belum</span>
                                                        @endif
                                                    </div>
                                                    <div class="m-hrow-sub">
                                                        {!! $mobileHighlight($p->supplier?->nama ?: 'Tanpa supplier') !!}@if ($p->created_at)
                                                            · {{ $p->created_at->format('H:i') }}
                                                        @endif
                                                    </div>
                                                    <div class="m-hrow-items">
                                                        @foreach ($mVisible as $visibleDetail)
                                                            {!! $mobileHighlight($visibleDetail->barang?->nama ?? 'Barang Master') !!}@if (!$loop->last)
                                                                ,
                                                            @endif
                                                        @endforeach
                                                        @if ($mDetails->count() > 2)
                                                            +{{ $mDetails->count() - 2 }} lainnya
                                                        @endif
                                                    </div>
                                                    @if ($mHasIssue)
                                                        <div class="m-hrow-tags">
                                                            @if ($mDmg > 0)
                                                                <span class="badge badge-critical">Rusak
                                                                    {{ $mDmg }}</span>
                                                            @endif
                                                            @if ($mShort > 0)
                                                                <span class="badge badge-warning">Kurang
                                                                    {{ $mShort }}</span>
                                                            @endif
                                                            @if ($mExcess > 0)
                                                                <span class="badge badge-success">Lebih
                                                                    {{ $mExcess }}</span>
                                                            @endif
                                                            @if ($mRet > 0)
                                                                <span class="badge badge-neutral">Retur
                                                                    {{ $mRet }}</span>
                                                            @endif
                                                        </div>
                                                    @endif
                                                </div>
                                                <div class="m-hrow-right">
                                                    <strong class="tabular">Rp
                                                        {{ number_format($mVal, 0, ',', '.') }}</strong>
                                                    <span class="tabular">{{ number_format($mQty, 0, ',', '.') }} qty ·
                                                        {{ $mDetails->count() }} brg</span>
                                                </div>
                                                <span class="m-hrow-chevron" aria-hidden="true">›</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>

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
                                                $damagedQuantity = $details->sum(
                                                    fn($detail) => (float) ($detail->qty_rusak ?? 0),
                                                );
                                                $shortQuantity = $details->sum(
                                                    fn($detail) => (float) ($detail->qty_kurang ?? 0),
                                                );
                                                $excessQuantity = $details->sum(
                                                    fn($detail) => (float) ($detail->qty_lebih ?? 0),
                                                );
                                                $returnedQuantity = $details->sum('qty_return');
                                                $highlight = function ($value) use ($search) {
                                                    $value = (string) $value;
                                                    $term = trim((string) $search);
                                                    if (mb_strlen($term) < 3) {
                                                        return e($value);
                                                    }

                                                    $parts = preg_split(
                                                        '/(' . preg_quote($term, '/') . ')/iu',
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
                                                            fn($part) => mb_strtolower($part) === mb_strtolower($term)
                                                                ? '<mark style="background:rgba(20,92,84,.2);color:var(--brand-primary);padding:0 2px;border-radius:2px;">' .
                                                                    e($part) .
                                                                    '</mark>'
                                                                : e($part),
                                                            $parts,
                                                        ),
                                                    );
                                                };
                                                $visibleDetails = $details;
                                                if (mb_strlen(trim((string) $search)) >= 3) {
                                                    $literalMatches = $details->filter(
                                                        fn($detail) => str_contains(
                                                            mb_strtolower((string) ($detail->barang?->nama ?? '')),
                                                            mb_strtolower(trim($search)),
                                                        ),
                                                    );
                                                    if ($literalMatches->isNotEmpty()) {
                                                        $visibleDetails = $literalMatches->concat(
                                                            $details->diff($literalMatches),
                                                        );
                                                    }
                                                }
                                                $visibleDetails = $visibleDetails->take(2);
                                            @endphp
                                            <tr id="receipt-{{ $p->id }}">
                                                <td>
                                                    <span class="receipt-rcv">{!! $highlight($p->nomor_penerimaan) !!}</span><br>
                                                    <span
                                                        style="color:var(--text-muted);font-size:.65rem;">{!! $highlight($p->pencatat?->name ?? 'Admin Store') !!}</span>
                                                </td>
                                                <td>
                                                    {{ $p->tanggal_penerimaan?->format('d M Y') }}<br>
                                                    <span
                                                        style="color:var(--text-muted);font-size:.66rem;">{{ $p->created_at?->format('H:i') }}</span>
                                                </td>
                                                <td>{!! $highlight($p->supplier?->nama ?: 'Tanpa supplier') !!}</td>
                                                <td>
                                                    @foreach ($visibleDetails as $visibleDetail)
                                                        {!! $highlight($visibleDetail->barang?->nama ?? 'Barang Master') !!}@if (!$loop->last)
                                                            ,
                                                        @endif
                                                    @endforeach
                                                    @if ($details->count() > 2)
                                                        <br><span
                                                            style="color:var(--text-muted);font-size:.66rem;">+{{ $details->count() - 2 }}
                                                            lainnya</span>
                                                    @endif
                                                </td>
                                                <td class="tabular">{{ number_format($receivedQuantity, 0, ',', '.') }}
                                                </td>
                                                <td class="tabular">Rp {{ number_format($receiptValue, 0, ',', '.') }}
                                                </td>
                                                <td>
                                                    @if ($damagedQuantity > 0)
                                                        <span class="badge badge-critical">Rusak
                                                            {{ $damagedQuantity }}</span>
                                                    @endif
                                                    @if ($shortQuantity > 0)
                                                        <span class="badge badge-warning">Kurang
                                                            {{ $shortQuantity }}</span>
                                                    @endif
                                                    @if ($excessQuantity > 0)
                                                        <span class="badge badge-success">Lebih
                                                            {{ $excessQuantity }}</span>
                                                    @endif
                                                    @if ($returnedQuantity > 0)
                                                        <span class="badge badge-neutral">Retur
                                                            {{ $returnedQuantity }}</span>
                                                    @endif
                                                    @if ($damagedQuantity === 0 && $shortQuantity === 0 && $excessQuantity === 0 && $returnedQuantity === 0)
                                                        <span class="badge badge-success">Baik semua</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge {{ $p->tanpa_surat_jalan ? 'badge-warning' : 'badge-success' }}">{{ $p->tanpa_surat_jalan ? 'Belum ada' : 'Ada' }}</span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-outline"
                                                        style="padding:5px 8px;font-size:.68rem;"
                                                        @click="selectedDetailPenerimaan = {{ json_encode($p->load('details.barang.kategori', 'details.satuan', 'pencatat', 'unitBisnis', 'supplier')) }}; modalDetailOpen = true">Detail</button>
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
                                <button type="button" class="btn btn-primary"
                                    style="margin-left:8px;padding:5px 9px;font-size:.7rem;"
                                    @click="currentTab='penerimaan_baru'">Catat penerimaan</button>
                            </div>
                        @endif
                    </section>
                </div>
            </div>
        </div>


        <div class="modal-backdrop" x-show="modalDetailOpen" x-cloak x-transition.opacity>
            <div class="modal-card receipt-detail-modal">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title">Detail Penerimaan</h3>
                        <div class="receipt-detail-number" x-text="selectedDetailPenerimaan?.nomor_penerimaan || ''">
                        </div>
                    </div>
                    <button type="button" class="modal-close" @click="modalDetailOpen = false">&times;</button>
                </div>
                <div class="modal-body" x-show="selectedDetailPenerimaan">
                    <div class="receipt-detail-facts">
                        <div><span>Tanggal</span><strong
                                x-text="receiptDate(selectedDetailPenerimaan?.tanggal_penerimaan)"></strong></div>
                        <div><span>Unit</span><strong
                                x-text="selectedDetailPenerimaan?.unit_bisnis?.nama || 'Gudang Store'"></strong></div>
                        <div><span>Admin</span><strong
                                x-text="selectedDetailPenerimaan?.pencatat?.name || 'Admin Store'"></strong></div>
                        <div><span>Status</span><strong
                                x-text="(selectedDetailPenerimaan?.status || 'posted').toUpperCase()"></strong>
                        </div>
                    </div>

                    <section class="receipt-detail-supplier">
                        <header class="receipt-detail-supplier-head">
                            <span class="receipt-detail-supplier-index">1</span>
                            <strong x-text="selectedDetailPenerimaan?.supplier?.nama || 'Tanpa supplier'"></strong>
                        </header>
                        <div class="receipt-detail-group-meta">
                            <div>
                                <span>Pemesan</span>
                                <strong x-text="selectedDetailPenerimaan?.pemesan || '—'"></strong>
                            </div>
                            <div>
                                <span>Pengambil / Kurir</span>
                                <strong x-text="selectedDetailPenerimaan?.pengambil_barang || '—'"></strong>
                            </div>
                            <div>
                                <span>Metode Pembayaran</span>
                                <strong x-text="selectedDetailPenerimaan?.metode_pembayaran || '—'"></strong>
                            </div>
                            <div>
                                <span>Surat Jalan</span>
                                <strong x-text="suratJalanLabel(selectedDetailPenerimaan)"></strong>
                            </div>
                        </div>
                        <p class="receipt-detail-group-note" x-show="selectedDetailPenerimaan?.alasan_tanpa_sj">
                            Catatan tindak lanjut surat jalan:
                            <span x-text="selectedDetailPenerimaan?.alasan_tanpa_sj"></span>
                        </p>
                        <p class="receipt-detail-group-note" x-show="selectedDetailPenerimaan?.catatan">
                            Catatan: <span x-text="selectedDetailPenerimaan?.catatan"></span>
                        </p>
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
                                        <th>Harga per unit</th>
                                        <th>Total harga</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <template x-for="dt in receiptDetails(selectedDetailPenerimaan)"
                                        :key="dt.id">
                                        <tr>
                                            <td data-label="Barang">
                                                <div style="font-weight:700;" x-text="dt.barang?.nama || 'Barang'"></div>
                                                <div style="font-size:.68rem;color:var(--text-muted);"
                                                    x-text="dt.catatan || dt.barang?.kode || ''"></div>
                                            </td>
                                            <td data-label="Kategori"
                                                x-text="dt.barang?.kategori?.nama || 'Tanpa kategori'"></td>
                                            <td data-label="Kondisi" x-text="dt.kondisi || 'Baik'"></td>
                                            <td data-label="Diterima" class="tabular"
                                                x-text="Number(dt.qty_real || 0) + ' ' + (dt.satuan?.nama || 'unit')">
                                            </td>
                                            <td data-label="Rusak" class="tabular"
                                                x-text="Number(dt.qty_rusak || 0) || '—'"></td>
                                            <td data-label="Kurang" class="tabular"
                                                x-text="Number(dt.qty_kurang || 0) || '—'"></td>
                                            <td data-label="Lebih" class="tabular"
                                                x-text="Number(dt.qty_lebih || 0) || '—'"></td>
                                            <td data-label="Retur"><span class="badge"
                                                    :class="Number(dt.qty_return || 0) > 0 ? 'badge-critical' : 'badge-neutral'"
                                                    x-text="Number(dt.qty_return || 0) || '—'"></span></td>
                                            <td data-label="Layak Pakai" class="tabular"
                                                x-text="Math.max(0, Number(dt.qty_real || 0) - Number(dt.qty_return || 0))">
                                            </td>
                                            <td data-label="User / Pemakai" x-text="dt.pemakai || '—'"></td>
                                            <td data-label="Harga per unit" x-text="receiptMoney(dt.cost)"></td>
                                            <td data-label="Total harga" x-text="receiptMoney(receiptLineValue(dt))"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <div class="receipt-detail-subtotal">
                                <span>Subtotal harga</span>
                                <strong x-text="receiptMoney(receiptValue(selectedDetailPenerimaan))"></strong>
                            </div>
                        </div>
                    </section>

                    <div class="receipt-detail-value-breakdown">
                        <div class="receipt-detail-value-row">
                            <span>Total harga diterima (fisik × harga per unit)</span>
                            <strong x-text="receiptMoney(receiptValue(selectedDetailPenerimaan))"></strong>
                        </div>
                        <div class="receipt-detail-value-row is-damaged"
                            x-show="receiptQty(selectedDetailPenerimaan, 'qty_return') > 0">
                            <span
                                x-text="'− Barang retur/rusak (' + receiptQty(selectedDetailPenerimaan, 'qty_return') + ' unit)'"></span>
                            <strong
                                x-text="receiptMoney(receiptIssueValue(selectedDetailPenerimaan, 'qty_return'))"></strong>
                        </div>
                    </div>

                    <div class="receipt-detail-summary">
                        <span
                            x-text="'1 supplier · ' + receiptDetails(selectedDetailPenerimaan).length + ' barang · ' + receiptQty(selectedDetailPenerimaan, 'qty_real') + ' diterima (' + Math.max(0, receiptQty(selectedDetailPenerimaan, 'qty_real') - receiptQty(selectedDetailPenerimaan, 'qty_return')) + ' layak pakai, ' + receiptQty(selectedDetailPenerimaan, 'qty_return') + ' retur)'"></span>
                        <strong><small>Total harga layak pakai</small><span
                                x-text="receiptMoney(receiptUsableValue(selectedDetailPenerimaan))"></span></strong>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" @click="modalDetailOpen = false">Tutup</button>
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
