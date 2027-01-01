@extends('layouts.app')

@section('title', 'Pengeluaran Barang')
@section('mobile_title', 'Pengeluaran Barang')

@push('styles')
    @vite('resources/css/pages/store/penerimaan/index.css')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/pengeluaran/index.css')
@endpush

@php
    $divisisPayload = $divisis
        ->map(static fn($d): array => [
            'id' => (int) $d->id_divisi_peminta,
            'nama' => (string) $d->nama,
        ])
        ->values();

    $barangsPayload = $barangs
        ->map(static fn($b): array => [
            'id' => (int) $b->id,
            'kode' => (string) $b->kode,
            'nama' => (string) $b->nama,
            'satuan_id' => $b->satuan_id,
            'satuan_nama' => (string) ($b->satuan?->nama ?? 'unit'),
            'kategori_nama' => (string) ($b->kategori?->nama ?? '—'),
            'stok_tersedia' => (float) ($b->getAttribute('stok_tersedia') ?? 0),
        ])
        ->values();

    $defaultDivisiId = (string) old('divisi_peminta_id', '');
    $oldItems = old('items');
    $initialItems = [];
    if (is_array($oldItems)) {
        foreach (array_values($oldItems) as $oldRow) {
            $barangId = isset($oldRow['barang_id']) ? (int) $oldRow['barang_id'] : 0;
            $found = $barangId > 0 ? $barangsPayload->firstWhere('id', $barangId) : null;
            if (! $found) {
                continue;
            }
            $rowDivisiId = (string) ($oldRow['divisi_peminta_id'] ?? $defaultDivisiId);
            if ($rowDivisiId === '') {
                continue;
            }
            $catatan = (string) ($oldRow['catatan'] ?? '');
            $initialItems[] = [
                'uid' => uniqid('row_', true),
                'barang_id' => (int) $found['id'],
                'kode' => (string) $found['kode'],
                'nama' => (string) $found['nama'],
                'kategori_nama' => (string) $found['kategori_nama'],
                'satuan_nama' => (string) $found['satuan_nama'],
                'stok_tersedia' => (float) $found['stok_tersedia'],
                'divisi_peminta_id' => (int) $rowDivisiId,
                'qty' => $oldRow['qty'] ?? 1,
                'catatan' => $catatan,
                'show_note' => $catatan !== '',
            ];
        }
    }

    $currentStatus = (string) ($filters['status'] ?? '');
    $currentDivisiId = (string) ($filters['divisi_id'] ?? '');
    $search = trim((string) ($filters['q'] ?? ''));
    $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
    $statusLabel = static fn(string $status): string => match (strtolower($status)) {
        'draft' => 'Konsep',
        'menunggu_rekonsiliasi' => 'Menunggu Cek',
        'posted' => 'Selesai',
        'reversed' => 'Dibatalkan (riwayat)',
        'dibatalkan' => 'Dibatalkan',
        default => ucfirst($status),
    };
    $statusBadgeClass = static fn(string $status): string => match (strtolower($status)) {
        'posted' => 'badge-success',
        'draft', 'menunggu_rekonsiliasi' => 'badge-warning',
        'reversed', 'dibatalkan' => 'badge-critical',
        default => 'badge-neutral',
    };
    $highlight = static function (?string $value) use ($search): string {
        $text = (string) ($value ?? '');
        if (mb_strlen($search) < 2) {
            return e($text);
        }
        $parts = preg_split('/(' . preg_quote($search, '/') . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if ($parts === false) {
            return e($text);
        }
        return implode(
            '',
            array_map(
                static fn(string $part): string => mb_strtolower($part) === mb_strtolower($search)
                    ? '<mark style="background:rgba(20,92,84,.2);color:var(--brand-primary);padding:0 2px;border-radius:2px;">' . e($part) . '</mark>'
                    : e($part),
                $parts,
            ),
        );
    };
    $guIssueConfig = [
        'currentTab' => $activeTab,
        'divisisList' => $divisisPayload,
        'defaultDivisiId' => $defaultDivisiId,
        'barangsList' => $barangsPayload,
        'rows' => $initialItems,
        'showBaseUrl' => url('/unit-bisnis/admin-gu/transaksi/pengeluaran'),
        'canCreate' => (bool) $canCreate,
    ];
@endphp

@section('content')
    <script>
        (function() {
            const config = @json($guIssueConfig);

            function guPengeluaranApp() {
                return {
                    isMobile: window.matchMedia('(max-width: 767px)').matches,
                    mqHandler: null,
                    currentTab: config.currentTab || 'pengeluaran_baru',
                    divisisList: Array.isArray(config.divisisList) ? [...config.divisisList] : [],
                    activeDivisiId: config.defaultDivisiId ? String(config.defaultDivisiId) : '',
                    barangsList: Array.isArray(config.barangsList) ? [...config.barangsList] : [],
                    rows: Array.isArray(config.rows) ? JSON.parse(JSON.stringify(config.rows)) : [],
                    dropdownOpen: false,
                    dropdownRow: null,
                    dropdownAnchor: null,
                    dropdownStyle: {},
                    collapsedGroups: {},
                    pickerOpen: false,
                    pickerQuery: '',
                    modalDetailOpen: false,
                    selectedDetail: null,
                    showRejectForm: false,
                    clientError: '',
                    isSubmitting: false,
                    isPosting: false,
                    postingId: null,
                    uidCounter: 1,

                    init() {
                        this.mq = window.matchMedia('(max-width: 767px)');
                        this.isMobile = this.mq.matches;
                        this.mqHandler = (e) => {
                            this.isMobile = e.matches;
                            if (!this.isMobile) {
                                this.pickerOpen = false;
                                this.ensureDesktopMinRows();
                            } else {
                                this.closeBarangDropdown();
                            }
                        };
                        this.mq.addEventListener('change', this.mqHandler);

                        this.dropdownScrollHandler = () => this.refreshDropdownPosition();
                        document.addEventListener('scroll', this.dropdownScrollHandler, true);

                        if (!this.isMobile) {
                            this.ensureDesktopMinRows();
                        }
                    },

                    destroy() {
                        if (this.mq && this.mqHandler) {
                            this.mq.removeEventListener('change', this.mqHandler);
                        }
                        document.removeEventListener('scroll', this.dropdownScrollHandler, true);
                    },

                    blankDesktopRow() {
                        return {
                            uid: 'd_' + Date.now() + '_' + (this.uidCounter++),
                            barang_id: '',
                            barang_search: '',
                            kode: '',
                            nama: '',
                            kategori_nama: '—',
                            satuan_nama: '—',
                            stok_tersedia: 0,
                            divisi_peminta_id: this.activeDivisiId ? Number(this.activeDivisiId) : '',
                            qty: 1,
                            catatan: '',
                            show_note: false,
                        };
                    },

                    ensureDesktopMinRows() {
                        while (this.rows.length < 5) {
                            this.rows.push(this.blankDesktopRow());
                        }
                    },

                    addDesktopRow() {
                        this.rows.push(this.blankDesktopRow());
                    },

                    removeDesktopRow(index) {
                        if (this.rows.length > 1) {
                            this.rows.splice(index, 1);
                        } else {
                            this.rows[0] = this.blankDesktopRow();
                        }
                        this.clientError = '';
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
                        row.barang_id = Number(brg.id);
                        row.kode = brg.kode;
                        row.nama = brg.nama;
                        row.barang_search = brg.kode + ' — ' + brg.nama;
                        row.kategori_nama = brg.kategori_nama || '—';
                        row.satuan_nama = brg.satuan_nama || '—';
                        row.stok_tersedia = Number(brg.stok_tersedia || 0);
                        row.divisi_peminta_id = this.activeDivisiId ? Number(this.activeDivisiId) : '';
                        this.clientError = '';
                        this.closeBarangDropdown();
                    },

                    closeBarangDropdown() {
                        this.dropdownOpen = false;
                        this.dropdownRow = null;
                        this.dropdownAnchor = null;
                    },

                    handleWindowClick(event) {
                        if (!event.target.closest('[data-gu-issue-autocomplete]')) {
                            this.closeBarangDropdown();
                        }
                    },

                    desktopFilteredBarangs(query) {
                        const q = this.normalizeSearch(query);
                        if (!q) return this.barangsList.slice(0, 12);
                        return this.barangsList.filter(b =>
                            this.normalizeSearch(b.nama).includes(q) ||
                            this.normalizeSearch(b.kode).includes(q)
                        ).slice(0, 12);
                    },

                    divisiName(id) {
                        const found = this.divisisList.find(d => String(d.id) === String(id));
                        return found ? found.nama : 'Divisi';
                    },

                    groupedRows() {
                        const map = new Map();
                        this.rows.forEach((row, index) => {
                            if (!row.barang_id) return;
                            const divKey = row.divisi_peminta_id || this.activeDivisiId;
                            if (!divKey) return;
                            const key = String(divKey);
                            if (!map.has(key)) {
                                map.set(key, {
                                    divisi_id: key,
                                    nama: this.divisiName(key),
                                    items: [],
                                    totalQty: 0,
                                });
                            }
                            const group = map.get(key);
                            group.items.push({ row, index });
                            group.totalQty += Number(row.qty) || 0;
                        });
                        return Array.from(map.values());
                    },

                    isGroupOpen(divisiId) {
                        return !this.collapsedGroups[String(divisiId)];
                    },

                    toggleGroup(divisiId) {
                        const key = String(divisiId);
                        this.collapsedGroups = {
                            ...this.collapsedGroups,
                            [key]: !this.collapsedGroups[key],
                        };
                    },

                    focusDivisi(divisiId) {
                        this.activeDivisiId = String(divisiId);
                        this.collapsedGroups = { ...this.collapsedGroups, [String(divisiId)]: false };
                        this.openPicker();
                    },

                    openPicker(divisiId = null) {
                        this.clientError = '';
                        if (divisiId !== null) {
                            this.activeDivisiId = String(divisiId);
                        }
                        if (!this.activeDivisiId) {
                            this.clientError = 'Pilih divisi penerima terlebih dahulu sebelum memilih barang.';
                            document.getElementById('gu-divisi-id')?.focus();
                            return;
                        }
                        this.pickerQuery = '';
                        this.pickerOpen = true;
                        this.$nextTick(() => {
                            document.getElementById('gu-picker-search')?.focus();
                        });
                    },

                    closePicker() {
                        this.pickerOpen = false;
                        this.pickerQuery = '';
                    },

                    isPickedInActiveDivisi(barangId) {
                        return this.rows.some(r =>
                            String(r.divisi_peminta_id) === String(this.activeDivisiId) &&
                            Number(r.barang_id) === Number(barangId)
                        );
                    },

                    countPickedInActiveDivisi() {
                        return this.rows.filter(r =>
                            String(r.divisi_peminta_id) === String(this.activeDivisiId)
                        ).length;
                    },

                    toggleBarangInActiveDivisi(brg) {
                        if (!this.activeDivisiId) return;
                        const existingIdx = this.rows.findIndex(r =>
                            String(r.divisi_peminta_id) === String(this.activeDivisiId) &&
                            Number(r.barang_id) === Number(brg.id)
                        );

                        if (existingIdx !== -1) {
                            this.rows.splice(existingIdx, 1);
                            return;
                        }

                        if (Number(brg.stok_tersedia) <= 0) {
                            return;
                        }

                        this.rows.push({
                            uid: 'r_' + Date.now() + '_' + (this.uidCounter++),
                            barang_id: Number(brg.id),
                            barang_search: brg.kode + ' — ' + brg.nama,
                            kode: brg.kode,
                            nama: brg.nama,
                            kategori_nama: brg.kategori_nama || '—',
                            satuan_nama: brg.satuan_nama || '—',
                            stok_tersedia: Number(brg.stok_tersedia || 0),
                            divisi_peminta_id: Number(this.activeDivisiId),
                            qty: 1,
                            catatan: '',
                            show_note: false,
                        });
                        this.collapsedGroups = {
                            ...this.collapsedGroups,
                            [String(this.activeDivisiId)]: false,
                        };
                        this.clientError = '';
                    },

                    removeRow(index) {
                        this.rows.splice(index, 1);
                        this.clientError = '';
                    },

                    mobileRowFor(barangId) {
                        if (!this.activeDivisiId) return null;
                        return this.rows.find(r =>
                            String(r.divisi_peminta_id) === String(this.activeDivisiId) &&
                            Number(r.barang_id) === Number(barangId)
                        ) || null;
                    },

                    mobileAdd(brg) {
                        this.clientError = '';
                        if (!this.activeDivisiId) {
                            this.clientError = 'Pilih divisi penerima terlebih dahulu.';
                            document.getElementById('gu-divisi-id')?.focus();
                            return;
                        }
                        if (Number(brg.stok_tersedia) <= 0) return;
                        if (this.mobileRowFor(brg.id)) return;
                        this.rows.push({
                            uid: 'r_' + Date.now() + '_' + (this.uidCounter++),
                            barang_id: Number(brg.id),
                            barang_search: brg.kode + ' — ' + brg.nama,
                            kode: brg.kode,
                            nama: brg.nama,
                            kategori_nama: brg.kategori_nama || '—',
                            satuan_nama: brg.satuan_nama || '—',
                            stok_tersedia: Number(brg.stok_tersedia || 0),
                            divisi_peminta_id: Number(this.activeDivisiId),
                            qty: 1,
                            catatan: '',
                            show_note: false,
                        });
                    },

                    mobileStep(brg, delta) {
                        const row = this.mobileRowFor(brg.id);
                        if (!row) return;
                        const current = parseFloat(String(row.qty).replace(',', '.')) || 0;
                        const next = Math.round((current + delta) * 10000) / 10000;
                        if (next <= 0) {
                            const idx = this.rows.indexOf(row);
                            if (idx !== -1) this.rows.splice(idx, 1);
                            return;
                        }
                        row.qty = next;
                        this.clientError = '';
                    },

                    mobileSelectedEntries() {
                        return this.rows
                            .filter(r => r.barang_id)
                            .map((row, index) => ({ row, index }));
                    },

                    stepQty(row, delta) {
                        const current = parseFloat(String(row.qty).replace(',', '.')) || 0;
                        const next = Math.max(0.01, Math.round((current + delta) * 10000) / 10000);
                        row.qty = next;
                        this.clientError = '';
                    },

                    filledRowCount() {
                        return this.rows.filter(r => String(r.barang_id || '').trim() !== '').length;
                    },

                    totalQtyForm() {
                        return this.rows.reduce((sum, r) => {
                            if (!r.barang_id) return sum;
                            return sum + (Number(r.qty) || 0);
                        }, 0);
                    },

                    normalizeSearch(val) {
                        return String(val ?? '').trim().toLocaleLowerCase('id-ID');
                    },

                    filteredBarangs() {
                        const q = this.normalizeSearch(this.pickerQuery);
                        const list = !q
                            ? this.barangsList
                            : this.barangsList.filter(b =>
                                this.normalizeSearch(b.nama).includes(q) ||
                                this.normalizeSearch(b.kode).includes(q) ||
                                this.normalizeSearch(b.kategori_nama).includes(q)
                            );
                        return list.slice(0, 60);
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

                    openDetail(payload) {
                        this.selectedDetail = payload;
                        this.showRejectForm = false;
                        this.modalDetailOpen = true;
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

                    statusText(status) {
                        const map = {
                            draft: 'Konsep',
                            menunggu_rekonsiliasi: 'Menunggu Cek',
                            posted: 'Selesai',
                            reversed: 'Dibatalkan (riwayat)',
                            dibatalkan: 'Dibatalkan',
                        };
                        return map[String(status || '').toLowerCase()] || String(status || '—');
                    },

                    detailUrl(id) {
                        return `${config.showBaseUrl}/${id}`;
                    },

                    submitForm(event) {
                        this.clientError = '';

                        const filled = this.rows.filter(r => String(r.barang_id || '').trim() !== '');
                        if (filled.length === 0) {
                            this.clientError = 'Pilih minimal satu barang terlebih dahulu sebelum menyimpan pengeluaran.';
                            return;
                        }

                        if (!this.activeDivisiId && !filled[0].divisi_peminta_id) {
                            this.clientError = 'Pilih divisi penerima terlebih dahulu.';
                            document.getElementById('gu-divisi-id')?.focus();
                            return;
                        }

                        const invalidQty = filled.find(r => !(Number(r.qty) > 0));
                        if (invalidQty) {
                            this.clientError = `Qty keluar untuk ${invalidQty.nama || invalidQty.barang_search} harus lebih dari 0.`;
                            return;
                        }

                        const overStock = filled.find(r => Number(r.qty) > Number(r.stok_tersedia) + 0.0001);
                        if (overStock) {
                            this.clientError = `Qty keluar untuk ${overStock.nama || overStock.barang_search} melebihi stok tersedia (${this.formatQty(overStock.stok_tersedia)}).`;
                            return;
                        }

                        if (!this.activeDivisiId) {
                            this.activeDivisiId = String(filled[0].divisi_peminta_id);
                        }

                        if (this.isSubmitting) return;
                        this.rows = filled;
                        this.isSubmitting = true;
                        this.$nextTick(() => event.target.submit());
                    },

                    submitPosting(event, id) {
                        if (this.isPosting) return;
                        this.isPosting = true;
                        this.postingId = id ?? null;
                        this.$nextTick(() => event.target.submit());
                    },
                };
            }

            window.guPengeluaranApp = guPengeluaranApp;
            if (window.Alpine) {
                window.Alpine.data('guPengeluaranApp', guPengeluaranApp);
            }
            document.addEventListener('alpine:init', function() {
                Alpine.data('guPengeluaranApp', guPengeluaranApp);
            });
        })();
    </script>

    <div class="gu-issue-page" x-data="guPengeluaranApp()" @click.window="handleWindowClick($event)"
        @keydown.escape.window="closeBarangDropdown(); closePicker(); modalDetailOpen = false"
        @resize.window="refreshDropdownPosition()">

        <div class="page-header">
            <div>
                <h1 class="page-title">Pengeluaran Barang</h1>
                <p class="page-subtitle">Catat pengeluaran barang harian per divisi dan pantau riwayatnya.</p>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert"
                style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 12px 16px; margin-bottom: 14px; color: var(--status-critical); font-size: .85rem;">
                <strong>Periksa kembali data pengeluaran:</strong>
                <ul style="list-style: disc; margin: 6px 0 0 20px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="receipt-tabs">
            <div class="receipt-tab-buttons" role="tablist" aria-label="Menu pengeluaran barang Gudang Umum">
                @if ($canCreate)
                    <button type="button" role="tab" :aria-selected="currentTab === 'pengeluaran_baru'" class="btn"
                        :class="currentTab === 'pengeluaran_baru' ? 'btn-primary' : 'btn-outline'"
                        @click="currentTab = 'pengeluaran_baru'"
                        style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                        <span aria-hidden="true">＋</span> Form Pengeluaran Baru
                    </button>
                @endif
                <button type="button" role="tab" :aria-selected="currentTab === 'riwayat'" class="btn"
                    :class="currentTab === 'riwayat' ? 'btn-primary' : 'btn-outline'" @click="currentTab = 'riwayat'"
                    style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                    <span aria-hidden="true">◷</span> Riwayat Pengeluaran
                </button>
            </div>

            <div class="receipt-date-strip" x-show="currentTab === 'pengeluaran_baru'" x-cloak>
                <div class="receipt-date-field">
                    <label for="gu-tanggal-pengeluaran" class="receipt-date-label">Tanggal Keluar</label>
                    <input id="gu-tanggal-pengeluaran" type="date" name="tanggal_pengeluaran"
                        value="{{ old('tanggal_pengeluaran', $tanggal) }}" form="gu-pengeluaran-form"
                        class="receipt-date-input" required>
                </div>
            </div>
        </div>

        {{-- TAB 1: FORM PENGELUARAN BARU (Per Divisi, Draft -> Posting) --}}
        @if ($canCreate)
            <div x-show="currentTab === 'pengeluaran_baru'" x-cloak class="receipt-form-panel">
                <div x-show="clientError !== ''" x-cloak role="alert"
                    style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: var(--status-critical); font-size: .85rem;"
                    x-text="clientError"></div>

                <form id="gu-pengeluaran-form" method="POST"
                    action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.store') }}" novalidate
                    @submit.prevent="submitForm($event)">
                    @csrf

                    {{-- DESKTOP VIEW: Original table form --}}
                    <template x-if="!isMobile">
                        <div>
                            <section class="receipt-source-card">
                                <header class="receipt-source-head">
                                    <span class="receipt-source-number">1</span>
                                    <strong style="font-size:.9rem;color:var(--text-primary);">Informasi Dokumen
                                        Pengeluaran</strong>
                                    <span style="margin-left:auto;color:var(--text-muted);font-size:.76rem;white-space:nowrap;"
                                        x-text="filledRowCount() + ' brg · ' + formatQty(totalQtyForm()) + ' qty'"></span>
                                </header>

                                <div class="receipt-source-content">
                                    <div class="receipt-meta-grid"
                                        style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));">
                                        <div class="form-group">
                                            <label class="form-label" for="gu-nomor-pengeluaran">No. Pengeluaran
                                                (Otomatis)</label>
                                            <input id="gu-nomor-pengeluaran" type="text" class="form-control tabular"
                                                value="{{ $nomorPengeluaranPreview }}" readonly
                                                style="background:var(--surface-base);color:var(--brand-primary);font-weight:700;"
                                                aria-label="Nomor pengeluaran otomatis">
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="gu-divisi-id">Divisi Penerima <span
                                                    style="color:var(--status-critical);">*</span></label>
                                            <select id="gu-divisi-id" name="divisi_peminta_id" class="form-control"
                                                x-model="activeDivisiId" required>
                                                <option value="">Pilih divisi penerima...</option>
                                                @foreach ($divisis as $divisi)
                                                    <option value="{{ $divisi->id_divisi_peminta }}"
                                                        @selected((string) old('divisi_peminta_id') === (string) $divisi->id_divisi_peminta)>
                                                        {{ $divisi->nama }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>

                                    <div class="receipt-items-wrap" style="margin-top:12px;">
                                        <table class="data-table receipt-items-table">
                                            <colgroup>
                                                <col style="width:32%;">
                                                <col style="width:14%;">
                                                <col style="width:9%;">
                                                <col style="width:10%;">
                                                <col style="width:11%;">
                                                <col style="width:20%;">
                                                <col style="width:4%;">
                                            </colgroup>
                                            <thead>
                                                <tr>
                                                    <th>Barang</th>
                                                    <th>Jenis Barang</th>
                                                    <th>Satuan</th>
                                                    <th>Stok Tersedia</th>
                                                    <th>Qty Keluar</th>
                                                    <th>Keterangan</th>
                                                    <th></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <template x-for="(row, index) in rows" :key="row.uid || index">
                                                    <tr>
                                                        <td data-label="Barang" class="m-td-barang">
                                                            <input type="hidden"
                                                                :name="'items[' + index + '][barang_id]'"
                                                                :value="row.barang_id">
                                                            <input type="text" x-model="row.barang_search"
                                                                data-gu-issue-autocomplete
                                                                @focus="openBarangDropdown(row, $event)"
                                                                @input="row.barang_id = ''; row.kategori_nama = '—'; row.satuan_nama = '—'; row.stok_tersedia = 0; openBarangDropdown(row, $event)"
                                                                placeholder="Cari nama/kode barang..."
                                                                class="form-control" autocomplete="off">
                                                        </td>
                                                        <td data-label="Jenis Barang">
                                                            <span class="badge badge-neutral"
                                                                x-text="row.kategori_nama || '—'"></span>
                                                        </td>
                                                        <td data-label="Satuan" class="m-td-satuan">
                                                            <span class="badge badge-neutral"
                                                                x-text="row.satuan_nama || '—'"></span>
                                                        </td>
                                                        <td data-label="Stok Tersedia" class="tabular">
                                                            <span class="badge"
                                                                :class="!row.barang_id ? 'badge-neutral' : (Number(row.stok_tersedia) > 0 ? 'badge-success' : 'badge-critical')"
                                                                x-text="row.barang_id ? formatQty(row.stok_tersedia) : '—'"></span>
                                                        </td>
                                                        <td data-label="Qty Keluar" class="m-td-qty">
                                                            <input type="number" min="0.0001" step="0.0001"
                                                                :name="'items[' + index + '][qty]'"
                                                                x-model="row.qty" class="form-control tabular"
                                                                :style="row.barang_id && Number(row.qty) > Number(row.stok_tersedia) ? 'border-color:var(--status-critical);color:var(--status-critical);' : ''">
                                                        </td>
                                                        <td data-label="Keterangan">
                                                            <input type="text" maxlength="500"
                                                                :name="'items[' + index + '][catatan]'"
                                                                x-model="row.catatan" class="form-control"
                                                                placeholder="Keterangan barang (opsional)">
                                                        </td>
                                                        <td style="text-align:center;">
                                                            <button type="button" class="btn btn-outline"
                                                                @click="removeDesktopRow(index)"
                                                                style="padding:3px 7px;color:var(--text-muted);"
                                                                aria-label="Hapus baris">×</button>
                                                        </td>
                                                    </tr>
                                                </template>
                                            </tbody>
                                        </table>
                                    </div>

                                    <button type="button" class="btn receipt-add-button" @click="addDesktopRow()">+
                                        Tambah Barang</button>

                                    <div
                                        style="margin-top:14px;padding-top:12px;border-top:1px solid var(--surface-border);">
                                        <label class="form-label" for="gu-issue-catatan"
                                            style="font-size:.75rem;">Catatan Umum</label>
                                        <textarea id="gu-issue-catatan" name="catatan" rows="2" maxlength="1000"
                                            class="form-control" placeholder="Catatan tambahan pengeluaran (opsional)...">{{ old('catatan') }}</textarea>
                                    </div>
                                </div>
                            </section>

                            <div
                                style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:24px;">
                                <p style="margin:0;color:var(--text-muted);font-size:.8rem;">
                                    Stok GU akan <strong>langsung berkurang</strong> dan HPP harian dihitung otomatis
                                    saat dokumen disimpan.
                                </p>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                    <button type="button" class="btn btn-outline"
                                        @click="currentTab = 'riwayat'">Batal</button>
                                    <button type="submit" class="btn btn-primary"
                                        style="padding:9px 22px;font-weight:800;min-height:44px;"
                                        :disabled="isSubmitting">
                                        <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengeluaran'"></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    {{-- MOBILE VIEW: Simple direct barang list per divisi --}}
                    <template x-if="isMobile">
                        <div>
                            <div class="gu-m-panel">
                                <div class="gu-m-top">
                                    <div class="gu-m-meta">
                                        <span>No. Otomatis</span>
                                        <span class="gu-m-nomor tabular">{{ $nomorPengeluaranPreview }}</span>
                                    </div>

                                    <select id="gu-divisi-id" name="divisi_peminta_id" class="form-control"
                                        x-model="activeDivisiId" required aria-label="Pilih divisi penerima">
                                        <option value="">Pilih divisi penerima...</option>
                                        @foreach ($divisis as $divisi)
                                            <option value="{{ $divisi->id_divisi_peminta }}"
                                                @selected((string) old('divisi_peminta_id') === (string) $divisi->id_divisi_peminta)>
                                                {{ $divisi->nama }}
                                            </option>
                                        @endforeach
                                    </select>

                                    <div class="gu-m-chips" x-show="groupedRows().length > 0" x-cloak>
                                        <template x-for="group in groupedRows()" :key="group.divisi_id">
                                            <button type="button" class="gu-m-chip"
                                                :class="{ 'is-active': String(activeDivisiId) === String(group.divisi_id) }"
                                                @click="activeDivisiId = String(group.divisi_id)">
                                                <span x-text="group.nama"></span>
                                                <span class="gu-m-chip-count tabular"
                                                    x-text="'(' + group.items.length + ')'"></span>
                                            </button>
                                        </template>
                                    </div>

                                    <input type="search" x-model="pickerQuery" class="form-control"
                                        placeholder="Cari nama, kode, atau jenis barang..." autocomplete="off"
                                        aria-label="Cari barang">
                                </div>

                                {{-- Hidden inputs for ALL selected items across all divisions --}}
                                <template x-for="entry in mobileSelectedEntries()" :key="'h_' + entry.row.uid">
                                    <div style="display:none;">
                                        <input type="hidden" :name="'items[' + entry.index + '][barang_id]'"
                                            :value="entry.row.barang_id">
                                        <input type="hidden" :name="'items[' + entry.index + '][divisi_peminta_id]'"
                                            :value="entry.row.divisi_peminta_id || activeDivisiId">
                                        <input type="hidden" :name="'items[' + entry.index + '][qty]'"
                                            :value="entry.row.qty">
                                        <input type="hidden" :name="'items[' + entry.index + '][catatan]'"
                                            :value="entry.row.catatan">
                                    </div>
                                </template>

                                <div class="gu-m-list">
                                    <template x-for="brg in filteredBarangs()" :key="brg.id">
                                        <div class="gu-m-row"
                                            :class="{
                                                'is-picked': Boolean(mobileRowFor(brg.id)),
                                                'is-empty-stock': Number(brg.stok_tersedia) <= 0 && !mobileRowFor(brg.id),
                                            }">
                                            <div class="gu-m-row-top">
                                                <div class="gu-m-row-info">
                                                    <span class="gu-m-row-name"
                                                        x-html="highlightMatch(brg.nama, pickerQuery)"></span>
                                                    <span class="gu-m-row-sub">
                                                        <span x-text="brg.kategori_nama"></span>
                                                        <span aria-hidden="true"> · </span>
                                                        <span class="tabular"
                                                            x-text="'Stok ' + formatQty(brg.stok_tersedia) + ' ' + brg.satuan_nama"></span>
                                                    </span>
                                                </div>

                                                <template x-if="!mobileRowFor(brg.id)">
                                                    <button type="button" class="gu-m-add"
                                                        :disabled="Number(brg.stok_tersedia) <= 0"
                                                        @click="mobileAdd(brg)">
                                                        <span
                                                            x-text="Number(brg.stok_tersedia) > 0 ? '+ Pilih' : 'Habis'"></span>
                                                    </button>
                                                </template>

                                                <template x-if="mobileRowFor(brg.id)">
                                                    <div class="gu-m-stepper"
                                                        :class="{ 'is-invalid': Number(mobileRowFor(brg.id).qty) > Number(brg.stok_tersedia) + 0.0001 }">
                                                        <button type="button" class="gu-m-step"
                                                            @click="mobileStep(brg, -1)"
                                                            aria-label="Kurangi qty">−</button>
                                                        <input type="number" inputmode="decimal" min="0.0001"
                                                            step="0.0001" class="gu-m-qty tabular"
                                                            :value="mobileRowFor(brg.id).qty"
                                                            @input="mobileRowFor(brg.id).qty = $event.target.value"
                                                            aria-label="Qty keluar">
                                                        <button type="button" class="gu-m-step"
                                                            @click="mobileStep(brg, 1)"
                                                            aria-label="Tambah qty">+</button>
                                                    </div>
                                                </template>
                                            </div>

                                            <template x-if="mobileRowFor(brg.id)">
                                                <div>
                                                    <div class="gu-m-note">
                                                        <input type="text" maxlength="500" class="form-control"
                                                            :value="mobileRowFor(brg.id).catatan"
                                                            @input="mobileRowFor(brg.id).catatan = $event.target.value"
                                                            placeholder="Keterangan (opsional)">
                                                    </div>
                                                    <p class="gu-m-error"
                                                        x-show="Number(mobileRowFor(brg.id).qty) > Number(brg.stok_tersedia) + 0.0001"
                                                        x-cloak
                                                        x-text="'Melebihi stok (' + formatQty(brg.stok_tersedia) + ' ' + brg.satuan_nama + ')'"></p>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <div class="gu-m-empty" x-show="filteredBarangs().length === 0">
                                        Barang tidak ditemukan di stok aktif {{ $unit->nama }}.
                                    </div>
                                </div>
                            </div>

                            <div class="gu-m-submit-bar">
                                <div class="gu-m-submit-info">
                                    <strong class="tabular"
                                        x-text="filledRowCount() + ' brg · ' + formatQty(totalQtyForm()) + ' qty'"></strong>
                                    <span
                                        x-text="groupedRows().length > 0 ? groupedRows().length + ' divisi' : 'Pilih divisi & barang'"></span>
                                </div>
                                <button type="submit" class="btn btn-primary"
                                    :disabled="isSubmitting || filledRowCount() === 0">
                                    <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengeluaran'"></span>
                                </button>
                            </div>
                        </div>
                    </template>
                </form>

                {{-- Desktop inline autocomplete dropdown --}}
                <div x-show="!isMobile && dropdownOpen && dropdownRow" x-cloak data-gu-issue-autocomplete
                    :style="dropdownStyle"
                    style="overflow-y:auto;background:var(--surface-card);border:1px solid var(--surface-border);border-radius:7px;box-shadow:0 12px 28px rgba(0,0,0,.22);">
                    <template x-for="brg in desktopFilteredBarangs(dropdownRow?.barang_search)" :key="brg.id">
                        <button type="button" class="receipt-picker-option"
                            style="display:block;width:100%;padding:9px 10px;text-align:left;border:0;border-bottom:1px solid var(--surface-border);background:var(--surface-card);cursor:pointer;min-height:44px;"
                            @mousedown.prevent @click="selectBarang(dropdownRow, brg)">
                            <strong style="font-size:.82rem;">
                                <span x-html="highlightMatch(brg.kode, dropdownRow?.barang_search)"></span> —
                                <span x-html="highlightMatch(brg.nama, dropdownRow?.barang_search)"></span>
                            </strong>
                            <small style="display:block;color:var(--text-muted);font-size:.72rem;"
                                x-text="'Stok: ' + formatQty(brg.stok_tersedia) + ' ' + (brg.satuan_nama || '')"></small>
                        </button>
                    </template>
                    <div x-show="desktopFilteredBarangs(dropdownRow?.barang_search).length === 0"
                        style="padding:10px;color:var(--text-muted);font-size:.8rem;">
                        Barang tidak ditemukan di stok aktif {{ $unit->nama }}.
                    </div>
                </div>


            </div>
        @endif

        {{-- TAB 2: RIWAYAT PENGELUARAN --}}
        <div x-show="currentTab === 'riwayat'" x-cloak>
            <div class="receipt-dashboard">
                <x-search.filter-bar :action="route('unit-bisnis.admin-gu.transaksi.pengeluaran.index')" target="#gu-issue-history-results" :search-value="$search"
                    search-name="q" placeholder="Cari nomor pengeluaran, barang, atau divisi..."
                    aria-label="Cari riwayat pengeluaran"
                    :reset-url="route('unit-bisnis.admin-gu.transaksi.pengeluaran.index', ['tab' => 'riwayat'])"
                    :hidden="['tab' => 'riwayat']">
                    <label for="gu-issue-status-filter" class="sr-only">Status</label>
                    <select id="gu-issue-status-filter" name="status" data-filter-label="Status" aria-label="Status">
                        <option value="">Semua status</option>
                        @foreach (['draft' => 'Konsep', 'menunggu_rekonsiliasi' => 'Menunggu Cek', 'posted' => 'Selesai', 'reversed' => 'Dibatalkan (riwayat)', 'dibatalkan' => 'Dibatalkan'] as $value => $label)
                            <option value="{{ $value }}" @selected($currentStatus === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <label for="gu-issue-divisi-filter" class="sr-only">Divisi</label>
                    <select id="gu-issue-divisi-filter" name="divisi_id" data-filter-label="Divisi" aria-label="Divisi">
                        <option value="">Semua divisi</option>
                        @foreach ($divisis as $divisi)
                            <option value="{{ $divisi->id_divisi_peminta }}"
                                @selected($currentDivisiId === (string) $divisi->id_divisi_peminta)>{{ $divisi->nama }}</option>
                        @endforeach
                    </select>

                    <label for="gu-issue-from" class="sr-only">Dari tanggal</label>
                    <input id="gu-issue-from" type="date" name="dari" value="{{ $filters['dari'] ?? '' }}"
                        data-filter-label="Dari" aria-label="Dari tanggal">

                    <label for="gu-issue-until" class="sr-only">Sampai tanggal</label>
                    <input id="gu-issue-until" type="date" name="sampai" value="{{ $filters['sampai'] ?? '' }}"
                        data-filter-label="Sampai" aria-label="Sampai tanggal">
                </x-search.filter-bar>

                <div id="gu-issue-history-results">
                    <section>
                        <div class="receipt-history-section-title">
                            <h3>Dokumen Pengeluaran</h3>
                            <span>{{ number_format($pengeluarans->total(), 0, ',', '.') }} dokumen</span>
                        </div>

                        @if ($pengeluarans->count())
                            @php
                                $grouped = $pengeluarans
                                    ->getCollection()
                                    ->groupBy(
                                        static fn($item): string => $item->tanggal_pengeluaran?->format('Y-m-d') ??
                                            'tanpa-tanggal',
                                    );
                            @endphp

                            {{-- Mobile-only compact date-grouped list --}}
                            <div class="m-history-list">
                                @foreach ($grouped as $dateKey => $dayDocs)
                                    @php
                                        $dateLabel =
                                            $dateKey !== 'tanpa-tanggal'
                                                ? \Carbon\Carbon::parse($dateKey)->translatedFormat('d M Y')
                                                : 'Tanpa tanggal';
                                    @endphp
                                    <div class="m-hgroup">
                                        <div class="m-hgroup-date">
                                            <span>{{ $dateLabel }}</span>
                                            <span>{{ $dayDocs->count() }} dok</span>
                                        </div>
                                        @foreach ($dayDocs as $p)
                                            @php
                                                $divisiLabel = $p->details
                                                    ->map(static fn($d): ?string => $d->divisiPeminta?->nama)
                                                    ->filter()
                                                    ->unique()
                                                    ->implode(', ') ?: '—';
                                                $mQty = (float) $p->details->sum('qty');
                                                $mVal = (float) $p->details->sum(static fn($d): float => (float) ($d->nilai_pengeluaran ?? 0));
                                                $mPayload = [
                                                    'id' => $p->id,
                                                    'nomor_pengeluaran' => $p->nomor_pengeluaran,
                                                    'tanggal' => $p->tanggal_pengeluaran?->translatedFormat('d M Y') ?? '—',
                                                    'unit' => $p->unitBisnis?->nama ?? $unit->nama,
                                                    'divisi' => $divisiLabel,
                                                    'pencatat' => $p->pencatat?->name ?? '—',
                                                    'posted_by' => $p->postedBy?->name,
                                                    'status' => $p->status,
                                                    'catatan' => $p->catatan,
                                                    'cancellation_reason' => $p->reversal_reason,
                                                    'total_nilai' => $mVal,
                                                    'total_qty' => $mQty,
                                                    'post_url' => in_array($p->status, ['draft', 'menunggu_rekonsiliasi'], true) && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $p)
                                                        : null,
                                                    'reject_url' => in_array($p->status, ['draft', 'menunggu_rekonsiliasi'], true) && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengeluaran.reject', $p)
                                                        : null,
                                                    'details' => $p->details
                                                        ->map(static fn($d): array => [
                                                            'id' => $d->id,
                                                            'kode' => $d->barang?->kode ?? '—',
                                                            'nama' => $d->barang?->nama ?? '—',
                                                            'divisi' => $d->divisiPeminta?->nama ?? '—',
                                                            'jenis_barang' => $d->barang?->kategori?->nama ?? '—',
                                                            'keterangan' => $d->keterangan_detail ?: '—',
                                                            'satuan' => $d->satuan?->nama ?? ($d->barang?->satuan?->nama ?? '—'),
                                                            'qty' => (float) $d->qty,
                                                            'hpp' => (float) ($d->hpp_unit_saat_transaksi ?? 0),
                                                            'nilai' => (float) ($d->nilai_pengeluaran ?? 0),
                                                        ])
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <button type="button" class="m-hrow"
                                                @click="openDetail(@js($mPayload))">
                                                <div class="m-hrow-main">
                                                    <div class="m-hrow-top">
                                                        <span class="receipt-rcv">{!! $highlight($p->nomor_pengeluaran) !!}</span>
                                                        <span
                                                            class="badge {{ $statusBadgeClass($p->status) }}">{{ $statusLabel($p->status) }}</span>
                                                    </div>
                                                    <div class="m-hrow-sub">{!! $highlight($divisiLabel) !!}</div>
                                                </div>
                                                <div class="m-hrow-right">
                                                    <strong class="tabular">
                                                        {{ in_array($p->status, ['posted', 'reversed'], true) ? 'Rp ' . $fmtMoney($mVal) : 'Draft' }}
                                                    </strong>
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
                                            <th>No. Pengeluaran</th>
                                            <th>Tanggal</th>
                                            <th>Divisi Penerima</th>
                                            <th>Total Qty</th>
                                            <th>Total Nilai</th>
                                            <th>Status</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($pengeluarans as $p)
                                            @php
                                                $divisiLabel = $p->details
                                                    ->map(static fn($d): ?string => $d->divisiPeminta?->nama)
                                                    ->filter()
                                                    ->unique()
                                                    ->implode(', ') ?: '—';
                                                $rowQty = (float) $p->details->sum('qty');
                                                $rowVal = (float) $p->details->sum(static fn($d): float => (float) ($d->nilai_pengeluaran ?? 0));
                                                $rowPayload = [
                                                    'id' => $p->id,
                                                    'nomor_pengeluaran' => $p->nomor_pengeluaran,
                                                    'tanggal' => $p->tanggal_pengeluaran?->translatedFormat('d M Y') ?? '—',
                                                    'unit' => $p->unitBisnis?->nama ?? $unit->nama,
                                                    'divisi' => $divisiLabel,
                                                    'pencatat' => $p->pencatat?->name ?? '—',
                                                    'posted_by' => $p->postedBy?->name,
                                                    'status' => $p->status,
                                                    'catatan' => $p->catatan,
                                                    'cancellation_reason' => $p->reversal_reason,
                                                    'total_nilai' => $rowVal,
                                                    'total_qty' => $rowQty,
                                                    'post_url' => in_array($p->status, ['draft', 'menunggu_rekonsiliasi'], true) && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $p)
                                                        : null,
                                                    'reject_url' => in_array($p->status, ['draft', 'menunggu_rekonsiliasi'], true) && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengeluaran.reject', $p)
                                                        : null,
                                                    'details' => $p->details
                                                        ->map(static fn($d): array => [
                                                            'id' => $d->id,
                                                            'kode' => $d->barang?->kode ?? '—',
                                                            'nama' => $d->barang?->nama ?? '—',
                                                            'divisi' => $d->divisiPeminta?->nama ?? '—',
                                                            'jenis_barang' => $d->barang?->kategori?->nama ?? '—',
                                                            'keterangan' => $d->keterangan_detail ?: '—',
                                                            'satuan' => $d->satuan?->nama ?? ($d->barang?->satuan?->nama ?? '—'),
                                                            'qty' => (float) $d->qty,
                                                            'hpp' => (float) ($d->hpp_unit_saat_transaksi ?? 0),
                                                            'nilai' => (float) ($d->nilai_pengeluaran ?? 0),
                                                        ])
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <tr>
                                                <td class="tabular"
                                                    style="text-align:center;color:var(--text-muted);font-weight:700;">
                                                    {{ ($pengeluarans->firstItem() ?? 1) + $loop->index }}
                                                </td>
                                                <td>
                                                    <span class="receipt-rcv">{!! $highlight($p->nomor_pengeluaran) !!}</span>
                                                </td>
                                                <td>{{ $p->tanggal_pengeluaran?->translatedFormat('d M Y') ?? '—' }}</td>
                                                <td>{!! $highlight($divisiLabel) !!}</td>
                                                <td class="tabular">{{ $fmtQty($rowQty) }}</td>
                                                <td class="tabular" style="font-weight:700;">
                                                    @if (in_array($p->status, ['posted', 'reversed'], true))
                                                        Rp {{ $fmtMoney($rowVal) }}
                                                    @else
                                                        <span style="color:var(--text-muted);font-weight:500;">—</span>
                                                    @endif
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
                                                        @if (in_array($p->status, ['draft', 'menunggu_rekonsiliasi'], true) && $canCreate)
                                                            <form method="POST"
                                                                action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $p) }}"
                                                                @submit.prevent="submitPosting($event, {{ $p->id }})">
                                                                @csrf
                                                                <button type="submit" class="btn btn-primary"
                                                                    style="padding:5px 8px;font-size:.72rem;"
                                                                    :disabled="isPosting">
                                                                    <span
                                                                        x-text="isPosting && postingId === {{ $p->id }} ? 'Memposting...' : 'Posting'"></span>
                                                                </button>
                                                            </form>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div style="margin-top:12px;">{{ $pengeluarans->links() }}</div>
                        @else
                            <div class="card receipt-history-empty">
                                Belum ada dokumen pengeluaran yang sesuai.
                                @if ($canCreate)
                                    <button type="button" class="btn btn-primary"
                                        style="margin-left:8px;padding:5px 10px;font-size:.75rem;"
                                        @click="currentTab = 'pengeluaran_baru'">Catat pengeluaran</button>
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
                        <h3 class="modal-title">Detail Pengeluaran</h3>
                        <div class="receipt-detail-number" x-text="selectedDetail?.nomor_pengeluaran || ''"></div>
                    </div>
                    <button type="button" class="modal-close" aria-label="Tutup detail"
                        @click="modalDetailOpen = false">&times;</button>
                </div>
                <div class="modal-body" x-show="selectedDetail">
                    <div class="receipt-detail-facts">
                        <div><span>Tanggal</span><strong x-text="selectedDetail?.tanggal || '—'"></strong></div>
                        <div><span>Divisi Penerima</span><strong x-text="selectedDetail?.divisi || '—'"></strong></div>
                        <div><span>Pencatat</span><strong x-text="selectedDetail?.pencatat || '—'"></strong></div>
                        <div><span>Status</span><strong x-text="statusText(selectedDetail?.status)"></strong></div>
                    </div>

                    <section class="receipt-detail-supplier">
                        <header class="receipt-detail-supplier-head">
                            <span class="receipt-detail-supplier-index">1</span>
                            <strong x-text="selectedDetail?.divisi || '—'"></strong>
                        </header>
                        <p class="receipt-detail-group-note" x-show="selectedDetail?.catatan">
                            Catatan: <span x-text="selectedDetail?.catatan"></span>
                        </p>
                        <p class="receipt-detail-group-note" x-show="selectedDetail?.cancellation_reason">
                            Alasan pembatalan: <span x-text="selectedDetail?.cancellation_reason"></span>
                        </p>

                        <div class="table-responsive receipt-detail-table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Jenis Barang</th>
                                        <th>Satuan</th>
                                        <th>Qty</th>
                                        <th>HPP Harian</th>
                                        <th>Total Nilai</th>
                                        <th>Keterangan</th>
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
                                            <td data-label="Jenis Barang" x-text="dt.jenis_barang || '—'"></td>
                                            <td data-label="Satuan" x-text="dt.satuan"></td>
                                            <td data-label="Qty" class="tabular" x-text="formatQty(dt.qty)"></td>
                                            <td data-label="HPP Harian" class="tabular"
                                                x-text="['posted', 'reversed'].includes(selectedDetail?.status) ? formatMoney(dt.hpp) : '—'"></td>
                                            <td data-label="Total Nilai" class="tabular"
                                                x-text="['posted', 'reversed'].includes(selectedDetail?.status) ? formatMoney(dt.nilai) : '—'"></td>
                                            <td data-label="Keterangan" x-text="dt.keterangan || '—'"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                            <div class="receipt-detail-subtotal"
                                x-show="['posted', 'reversed'].includes(selectedDetail?.status)">
                                <span>Subtotal Nilai Keluar</span>
                                <strong x-text="formatMoney(selectedDetail?.total_nilai || 0)"></strong>
                            </div>
                        </div>

                        <div x-show="showRejectForm && selectedDetail?.reject_url" x-cloak
                            style="margin-top:12px;padding-top:12px;border-top:1px solid var(--surface-border);">
                            <form method="POST" :action="selectedDetail?.reject_url || '#'"
                                style="display:grid;gap:8px;">
                                @csrf
                                <label class="form-label" for="gu-reject-alasan" style="font-size:.75rem;">Alasan
                                    Pembatalan Draft <span style="color:var(--status-critical);">*</span></label>
                                <input id="gu-reject-alasan" type="text" name="alasan" minlength="3"
                                    maxlength="500" class="form-control" required
                                    placeholder="Tuliskan alasan pembatalan...">
                                <div style="display:flex;gap:8px;justify-content:flex-end;">
                                    <button type="button" class="btn btn-outline"
                                        @click="showRejectForm = false">Batal</button>
                                    <button type="submit" class="btn btn-outline"
                                        style="color:var(--status-critical);border-color:var(--status-critical);">Konfirmasi
                                        Batalkan Draft</button>
                                </div>
                            </form>
                        </div>
                    </section>
                </div>
                <div class="modal-footer" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
                    <a x-show="selectedDetail?.id" :href="detailUrl(selectedDetail?.id)" class="btn btn-outline">Cetak
                        Bukti</a>
                    <template x-if="selectedDetail?.reject_url && !showRejectForm">
                        <button type="button" class="btn btn-outline"
                            style="color:var(--status-critical);border-color:var(--status-critical);"
                            @click="showRejectForm = true">Batalkan Draft</button>
                    </template>
                    <template x-if="selectedDetail?.post_url">
                        <form method="POST" :action="selectedDetail.post_url"
                            @submit.prevent="submitPosting($event, selectedDetail?.id)">
                            @csrf
                            <button type="submit" class="btn btn-primary" :disabled="isPosting">
                                <span
                                    x-text="isPosting && postingId === selectedDetail?.id ? 'Memposting...' : 'Posting ke Stok'"></span>
                            </button>
                        </form>
                    </template>
                    <button type="button" class="btn btn-outline" @click="modalDetailOpen = false">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection
