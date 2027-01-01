@extends('layouts.app')

@section('title', 'Pengembalian Barang')
@section('mobile_title', 'Pengembalian Barang')

@push('styles')
    @vite('resources/css/pages/store/penerimaan/index.css')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/pengembalian/index.css')
@endpush

@php
    $initialDivisiId = (string) old('divisi_peminta_id', request('divisi_peminta_id', ''));
    $oldItems = old('items');
    $currentStatus = (string) ($filters['status'] ?? '');
    $currentDivisiId = (string) ($filters['divisi_id'] ?? '');
    $search = trim((string) ($filters['q'] ?? ''));

    $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',');
    $statusLabel = static fn(string $status): string => match (strtolower($status)) {
        'posted' => 'Selesai',
        'draft' => 'Konsep (Lama)',
        'diperiksa' => 'Sudah Dicek (Lama)',
        'reversed' => 'Dibatalkan (riwayat)',
        'dibatalkan' => 'Dibatalkan',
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

    $divisiItemCounts = collect($divisisPayload)
        ->mapWithKeys(static fn (array $d): array => [(int) $d['id'] => count($d['items'] ?? [])])
        ->all();

    $retConfig = [
        'currentTab' => $activeTab,
        'divisis' => $divisisPayload,
        'initialDivisiId' => $initialDivisiId,
        'oldItems' => is_array($oldItems) ? array_values($oldItems) : [],
        'canCreate' => (bool) $canCreate,
    ];
@endphp

@section('content')
    <script>
        (function() {
            const config = @json($retConfig);

            function guPengembalianApp() {
                return {
                    isMobile: window.matchMedia('(max-width: 767px)').matches,
                    mq: null,
                    mqHandler: null,
                    currentTab: config.currentTab || 'pengembalian_baru',
                    divisis: Array.isArray(config.divisis) ? config.divisis : [],
                    selectedDivisiId: config.initialDivisiId ? String(config.initialDivisiId) : '',
                    divisiDropdownOpen: false,
                    rows: [],
                    mobileQuery: '',
                    modalDetailOpen: false,
                    selectedDetail: null,
                    isSubmitting: false,
                    busyId: null,
                    clientError: '',

                    init() {
                        this.mq = window.matchMedia('(max-width: 767px)');
                        this.isMobile = this.mq.matches;
                        this.mqHandler = (e) => {
                            this.isMobile = e.matches;
                        };
                        this.mq.addEventListener('change', this.mqHandler);

                        if (Array.isArray(config.oldItems) && config.oldItems.length > 0 && this.selectedDivisiId) {
                            this.rows = config.oldItems.map((item) => ({
                                barang_id: String(item.barang_id ?? ''),
                                qty_dikembalikan: item.qty_dikembalikan ?? 1,
                                qty_layak_pakai: item.qty_layak_pakai ?? 0,
                                qty_rusak: item.qty_rusak ?? 0,
                                kondisi: String(item.kondisi ?? 'layak'),
                                catatan: String(item.catatan ?? ''),
                            }));
                        } else if (this.selectedDivisiId && !this.isMobile) {
                            this.addDesktopRow();
                        }
                    },

                    destroy() {
                        if (this.mq && this.mqHandler) {
                            this.mq.removeEventListener('change', this.mqHandler);
                        }
                    },

                    currentDivisi() {
                        return this.divisis.find((d) => String(d.id) === String(this.selectedDivisiId)) || null;
                    },

                    availableItems() {
                        const divisi = this.currentDivisi();
                        return divisi ? divisi.items : [];
                    },

                    filteredMobileItems() {
                        const q = String(this.mobileQuery || '').trim().toLocaleLowerCase('id-ID');
                        const items = this.availableItems();
                        if (!q) return items;
                        return items.filter((it) =>
                            String(it.nama || '').toLocaleLowerCase('id-ID').includes(q) ||
                            String(it.kode || '').toLocaleLowerCase('id-ID').includes(q) ||
                            String(it.kategori_nama || '').toLocaleLowerCase('id-ID').includes(q)
                        );
                    },

                    itemMeta(barangId) {
                        return this.availableItems().find((it) => String(it.barang_id) === String(barangId)) || null;
                    },

                    onDivisiChange() {
                        this.clientError = '';
                        this.mobileQuery = '';
                        this.rows = [];
                        if (this.selectedDivisiId && !this.isMobile && this.availableItems().length > 0) {
                            this.addDesktopRow();
                        }
                    },

                    selectDivisi(divisiId) {
                        this.selectedDivisiId = divisiId ? String(divisiId) : '';
                        this.divisiDropdownOpen = false;
                        this.onDivisiChange();
                    },

                    selectedDivisiLabel() {
                        const d = this.currentDivisi();
                        if (!d) return 'Pilih divisi pengembali...';
                        return `${d.nama} (${Array.isArray(d.items) ? d.items.length : 0})`;
                    },

                    addDesktopRow() {
                        this.rows.push({
                            barang_id: '',
                            qty_dikembalikan: 0,
                            qty_layak_pakai: 0,
                            qty_rusak: 0,
                            kondisi: 'layak',
                            catatan: '',
                        });
                    },

                    removeRow(index) {
                        this.rows.splice(index, 1);
                        if (!this.isMobile && this.rows.length === 0 && this.availableItems().length > 0) {
                            this.addDesktopRow();
                        }
                    },

                    applyKondisi(row) {
                        const qty = parseFloat(String(row.qty_dikembalikan).replace(',', '.')) || 0;
                        if (row.kondisi === 'layak') {
                            row.qty_layak_pakai = qty;
                            row.qty_rusak = 0;
                        } else {
                            row.qty_layak_pakai = 0;
                            row.qty_rusak = qty;
                        }
                    },

                    onQtyChange(row) {
                        this.applyKondisi(row);
                    },

                    mobileRowFor(barangId) {
                        return this.rows.find((r) => String(r.barang_id) === String(barangId)) || null;
                    },

                    mobileAdd(item) {
                        if (this.mobileRowFor(item.barang_id)) return;
                        this.rows.push({
                            barang_id: String(item.barang_id),
                            qty_dikembalikan: 0,
                            qty_layak_pakai: 0,
                            qty_rusak: 0,
                            kondisi: 'layak',
                            catatan: '',
                        });
                        this.clientError = '';
                    },

                    mobileStep(item, delta) {
                        const row = this.mobileRowFor(item.barang_id);
                        if (!row) return;
                        const current = parseFloat(String(row.qty_dikembalikan).replace(',', '.')) || 0;
                        const next = Math.round((current + delta) * 10000) / 10000;
                        if (next <= 0) {
                            const idx = this.rows.indexOf(row);
                            if (idx !== -1) this.rows.splice(idx, 1);
                            return;
                        }
                        row.qty_dikembalikan = Math.min(next, Number(item.qty_sisa));
                        this.applyKondisi(row);
                        this.clientError = '';
                    },

                    setMobileKondisi(item, kondisi) {
                        const row = this.mobileRowFor(item.barang_id);
                        if (!row) return;
                        row.kondisi = kondisi;
                        this.applyKondisi(row);
                    },

                    filledRows() {
                        return this.rows.filter((r) => String(r.barang_id || '').trim() !== '');
                    },

                    totalQtyReturned() {
                        return this.filledRows().reduce((sum, r) => sum + (Number(r.qty_dikembalikan) || 0), 0);
                    },

                    rowError(row) {
                        if (!row || !row.barang_id) return '';
                        const qty = Number(row.qty_dikembalikan) || 0;
                        const meta = this.itemMeta(row.barang_id);

                        if (qty <= 0) return 'Qty kembali harus lebih dari 0.';
                        if (meta && qty > Number(meta.qty_sisa) + 0.0001) {
                            return `Melebihi sisa (${this.formatQty(meta.qty_sisa)} ${meta.satuan_nama}).`;
                        }
                        return '';
                    },

                    openDetail(payload) {
                        this.selectedDetail = payload;
                        this.modalDetailOpen = true;
                    },

                    formatQty(val) {
                        return new Intl.NumberFormat('id-ID', {
                            maximumFractionDigits: 3,
                        }).format(Number(val || 0));
                    },

                    statusText(status) {
                        const map = {
                            posted: 'Selesai',
                            draft: 'Konsep (Lama)',
                            diperiksa: 'Sudah Dicek (Lama)',
                            reversed: 'Dibatalkan (riwayat)',
                            dibatalkan: 'Dibatalkan',
                        };
                        return map[String(status || '').toLowerCase()] || String(status || '—');
                    },

                    submitForm(event) {
                        this.clientError = '';
                        if (!this.selectedDivisiId) {
                            this.clientError = 'Pilih divisi pengembali terlebih dahulu.';
                            return;
                        }

                        const filled = this.filledRows();
                        if (filled.length === 0) {
                            this.clientError = 'Pilih minimal satu barang yang dikembalikan.';
                            return;
                        }

                        const firstErr = filled.map((r) => this.rowError(r)).find((msg) => msg !== '');
                        if (firstErr) {
                            this.clientError = firstErr;
                            return;
                        }

                        if (this.isSubmitting) return;
                        this.isSubmitting = true;
                        this.$nextTick(() => event.target.submit());
                    },

                    submitLegacyAction(event, key) {
                        if (this.busyId !== null) return;
                        this.busyId = key;
                        this.$nextTick(() => event.target.submit());
                    },
                };
            }

            window.guPengembalianApp = guPengembalianApp;
            if (window.Alpine) {
                window.Alpine.data('guPengembalianApp', guPengembalianApp);
            }
            document.addEventListener('alpine:init', function() {
                Alpine.data('guPengembalianApp', guPengembalianApp);
            });
        })();
    </script>

    <div class="gu-ret-page" x-data="guPengembalianApp()" @keydown.escape.window="modalDetailOpen = false; divisiDropdownOpen = false">
        <div class="page-header">
            <div>
                <h1 class="page-title">Pengembalian Barang</h1>
                <p class="page-subtitle">Catat pengembalian barang sisa per divisi ke {{ $unit->nama }} dan pantau
                    riwayatnya.</p>
            </div>
        </div>

        @if ($errors->any())
            <div role="alert"
                style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 12px 16px; margin-bottom: 14px; color: var(--status-critical); font-size: .85rem;">
                <strong>Periksa kembali data pengembalian:</strong>
                <ul style="list-style: disc; margin: 6px 0 0 20px; padding: 0;">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="receipt-tabs">
            <div class="receipt-tab-buttons" role="tablist" aria-label="Menu pengembalian barang Gudang Umum">
                @if ($canCreate)
                    <button type="button" role="tab" :aria-selected="currentTab === 'pengembalian_baru'" class="btn"
                        :class="currentTab === 'pengembalian_baru' ? 'btn-primary' : 'btn-outline'"
                        @click="currentTab = 'pengembalian_baru'"
                        style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                        <span aria-hidden="true">＋</span> Form Pengembalian Baru
                    </button>
                @endif
                <button type="button" role="tab" :aria-selected="currentTab === 'riwayat'" class="btn"
                    :class="currentTab === 'riwayat' ? 'btn-primary' : 'btn-outline'" @click="currentTab = 'riwayat'"
                    style="border-bottom-left-radius:0;border-bottom-right-radius:0;">
                    <span aria-hidden="true">◷</span> Riwayat Pengembalian
                </button>
            </div>

            <div class="receipt-date-strip" x-show="currentTab === 'pengembalian_baru'" x-cloak>
                <div class="receipt-date-field">
                    <label for="gu-tanggal-pengembalian" class="receipt-date-label">Tanggal Kembali</label>
                    <input id="gu-tanggal-pengembalian" type="date" name="tanggal_pengembalian"
                        value="{{ old('tanggal_pengembalian', $tanggal) }}" form="gu-pengembalian-form"
                        class="receipt-date-input" required>
                </div>
            </div>
        </div>

        {{-- TAB 1: FORM PENGEMBALIAN BARU (PER DIVISI PEMINTA) --}}
        @if ($canCreate)
            <div x-show="currentTab === 'pengembalian_baru'" x-cloak class="receipt-form-panel">
                <div x-show="clientError !== ''" x-cloak role="alert"
                    style="background: rgba(193, 68, 60, .1); border: 1px solid var(--status-critical); border-radius: 8px; padding: 10px 14px; margin-bottom: 12px; color: var(--status-critical); font-size: .85rem;"
                    x-text="clientError"></div>

                <form id="gu-pengembalian-form" method="POST"
                    action="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.store') }}" novalidate
                    @submit.prevent="submitForm($event)">
                    @csrf

                    {{-- DESKTOP VIEW --}}
                    <template x-if="!isMobile">
                        <div>
                            <section class="receipt-source-card">
                                <header class="receipt-source-head">
                                    <span class="receipt-source-number">1</span>
                                    <strong style="font-size:.9rem;color:var(--text-primary);">Informasi Dokumen
                                        Pengembalian</strong>
                                    <span
                                        style="margin-left:auto;color:var(--text-muted);font-size:.76rem;white-space:nowrap;"
                                        x-text="filledRows().length + ' brg · ' + formatQty(totalQtyReturned()) + ' qty'"></span>
                                </header>

                                <div class="receipt-source-content">
                                    <div class="receipt-meta-grid"
                                        style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));">
                                        <div class="form-group">
                                            <label class="form-label" for="ret-nomor">No. Pengembalian
                                                (Otomatis)</label>
                                            <input id="ret-nomor" type="text" class="form-control tabular"
                                                value="{{ $nomorPreview }}" readonly
                                                style="background:var(--surface-base);color:var(--brand-primary);font-weight:700;">
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="ret-divisi-trigger">Divisi Pengembali <span
                                                    style="color:var(--status-critical);">*</span></label>
                                            <input type="hidden" name="divisi_peminta_id" :value="selectedDivisiId"
                                                required>
                                            <div class="gu-ret-dd" @click.outside="divisiDropdownOpen = false">
                                                <button id="ret-divisi-trigger" type="button"
                                                    class="form-control gu-ret-dd-trigger"
                                                    :class="{ 'is-placeholder': !selectedDivisiId }"
                                                    :aria-expanded="divisiDropdownOpen"
                                                    aria-haspopup="listbox"
                                                    @click="divisiDropdownOpen = !divisiDropdownOpen">
                                                    <span x-text="selectedDivisiLabel()"
                                                        style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"></span>
                                                    <span class="gu-ret-dd-caret"
                                                        :class="{ 'is-open': divisiDropdownOpen }"
                                                        aria-hidden="true">▾</span>
                                                </button>
                                                <div class="gu-ret-dd-menu" x-show="divisiDropdownOpen" x-cloak
                                                    x-transition.opacity.duration.120ms role="listbox"
                                                    aria-label="Pilih divisi pengembali">
                                                    <template x-for="d in divisis" :key="d.id">
                                                        <button type="button" class="gu-ret-dd-option"
                                                            role="option"
                                                            :aria-selected="String(selectedDivisiId) === String(d.id)"
                                                            :class="{ 'is-selected': String(selectedDivisiId) === String(d.id) }"
                                                            @click="selectDivisi(d.id)">
                                                            <span x-text="d.nama"></span>
                                                            <span class="gu-ret-dd-count tabular"
                                                                :class="{ 'is-zero': !d.items || d.items.length === 0 }"
                                                                x-text="'(' + (d.items ? d.items.length : 0) + ')'"></span>
                                                        </button>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="returned-by">Nama Pengembali</label>
                                            <input id="returned-by" type="text" name="dikembalikan_oleh_nama"
                                                class="form-control" value="{{ old('dikembalikan_oleh_nama') }}"
                                                maxlength="150" placeholder="Nama petugas (opsional)">
                                        </div>
                                    </div>

                                    <div x-show="!currentDivisi()" class="gu-ret-m-empty" style="margin-top:12px;">
                                        Pilih <strong>Divisi Pengembali</strong> untuk melihat daftar barang yang
                                        masih bisa dikembalikan.
                                    </div>

                                    <div x-show="currentDivisi() && availableItems().length === 0" x-cloak
                                        class="gu-ret-m-empty" style="margin-top:12px;">
                                        Divisi ini belum memiliki sisa barang yang dapat dikembalikan.
                                    </div>

                                    <div x-show="currentDivisi() && availableItems().length > 0" x-cloak>
                                        <div class="gu-ret-table-wrap">
                                            <table class="gu-ret-table">
                                                <colgroup>
                                                    <col style="width:30%;">
                                                    <col style="width:15%;">
                                                    <col style="width:11%;">
                                                    <col style="width:11%;">
                                                    <col style="width:13%;">
                                                    <col style="width:16%;">
                                                    <col style="width:4%;">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>Barang</th>
                                                        <th class="is-center">Kategori Barang</th>
                                                        <th class="is-num">Qty Keluar</th>
                                                        <th class="is-num">Qty Kembali</th>
                                                        <th>Status</th>
                                                        <th>Keterangan</th>
                                                        <th class="is-center"></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <template x-for="(row, index) in rows" :key="index">
                                                        <tr>
                                                            <td>
                                                                <select class="form-control"
                                                                    :name="`items[${index}][barang_id]`"
                                                                    x-model="row.barang_id" required>
                                                                    <option value="">Pilih barang...</option>
                                                                    <template x-for="it in availableItems()"
                                                                        :key="it.barang_id">
                                                                        <option :value="String(it.barang_id)"
                                                                            x-text="it.kode + ' — ' + it.nama"></option>
                                                                    </template>
                                                                </select>
                                                            </td>
                                                            <td class="is-center">
                                                                <div class="gu-ret-static-field"
                                                                    :class="{ 'is-muted': !itemMeta(row.barang_id) }"
                                                                    :title="itemMeta(row.barang_id)?.kategori_nama || ''"
                                                                    x-text="itemMeta(row.barang_id)?.kategori_nama || '—'"></div>
                                                            </td>
                                                            <td class="is-num">
                                                                <div class="gu-ret-static-field is-num tabular"
                                                                    :class="{ 'is-muted': !itemMeta(row.barang_id) }"
                                                                    x-text="itemMeta(row.barang_id) ? formatQty(itemMeta(row.barang_id).qty_keluar) : '—'"></div>
                                                            </td>
                                                            <td class="is-num">
                                                                <input class="form-control tabular" type="number"
                                                                    min="0" step="0.0001"
                                                                    :name="`items[${index}][qty_dikembalikan]`"
                                                                    x-model="row.qty_dikembalikan"
                                                                    @input="onQtyChange(row)" required>
                                                                <input type="hidden"
                                                                    :name="`items[${index}][qty_layak_pakai]`"
                                                                    :value="row.kondisi === 'layak' ? (Number(row.qty_dikembalikan) || 0) : 0">
                                                                <input type="hidden"
                                                                    :name="`items[${index}][qty_rusak]`"
                                                                    :value="row.kondisi === 'layak' ? 0 : (Number(row.qty_dikembalikan) || 0)">
                                                            </td>
                                                            <td>
                                                                <select class="form-control"
                                                                    :name="`items[${index}][kondisi]`"
                                                                    x-model="row.kondisi"
                                                                    @change="applyKondisi(row)" required>
                                                                    <option value="layak">Layak</option>
                                                                    <option value="rusak">Rusak</option>
                                                                </select>
                                                            </td>
                                                            <td>
                                                                <input class="form-control" type="text"
                                                                    :name="`items[${index}][catatan]`"
                                                                    x-model="row.catatan" maxlength="500"
                                                                    placeholder="Opsional">
                                                            </td>
                                                            <td class="is-center">
                                                                <button type="button" class="gu-ret-remove-btn"
                                                                    @click="removeRow(index)"
                                                                    x-show="rows.length > 1"
                                                                    aria-label="Hapus baris">×</button>
                                                            </td>
                                                        </tr>
                                                    </template>
                                                </tbody>
                                            </table>
                                        </div>

                                        <button type="button" class="btn receipt-add-button"
                                            @click="addDesktopRow()">+ Tambah Barang</button>
                                    </div>

                                    <div
                                        style="margin-top:14px;padding-top:12px;border-top:1px solid var(--surface-border);">
                                        <label class="form-label" for="return-note"
                                            style="font-size:.75rem;">Catatan Umum</label>
                                        <textarea id="return-note" name="catatan" rows="2" maxlength="1000"
                                            class="form-control" placeholder="Catatan tambahan pengembalian (opsional)...">{{ old('catatan') }}</textarea>
                                    </div>
                                </div>
                            </section>

                            <div
                                style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:24px;">
                                <p style="margin:0;color:var(--text-muted);font-size:.8rem;">
                                    Pengembalian <strong>langsung selesai dan tercatat</strong>. Hanya barang
                                    berstatus <strong>Layak</strong> yang menambah stok GU.
                                </p>
                                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                                    <button type="button" class="btn btn-outline"
                                        @click="currentTab = 'riwayat'">Batal</button>
                                    <button type="submit" class="btn btn-primary"
                                        style="padding:9px 22px;font-weight:800;min-height:44px;"
                                        :disabled="isSubmitting || availableItems().length === 0">
                                        <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengembalian'"></span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </template>

                    {{-- MOBILE VIEW: Direct item list per divisi --}}
                    <template x-if="isMobile">
                        <div>
                            <div class="gu-ret-m-panel">
                                <div class="gu-ret-m-head">
                                    <div class="gu-ret-m-meta">
                                        <span>No. Otomatis</span>
                                        <span class="gu-ret-nomor tabular">{{ $nomorPreview }}</span>
                                    </div>
                                    <select name="divisi_peminta_id" class="form-control"
                                        x-model="selectedDivisiId" @change="onDivisiChange()" required
                                        aria-label="Divisi pengembali">
                                        <option value="">Pilih divisi pengembali...</option>
                                        @foreach ($divisis as $divisi)
                                            <option value="{{ $divisi->id_divisi_peminta }}">
                                                {{ $divisi->nama }} ({{ $divisiItemCounts[(int) $divisi->id_divisi_peminta] ?? 0 }})
                                            </option>
                                        @endforeach
                                    </select>
                                    <input type="search" x-model="mobileQuery" class="form-control"
                                        x-show="currentDivisi() && availableItems().length > 0" x-cloak
                                        placeholder="Cari nama, kode, atau jenis barang..." autocomplete="off"
                                        aria-label="Cari barang">
                                </div>

                                <template x-for="(row, index) in filledRows()" :key="'rh_' + row.barang_id">
                                    <div style="display:none;">
                                        <input type="hidden" :name="`items[${index}][barang_id]`"
                                            :value="row.barang_id">
                                        <input type="hidden" :name="`items[${index}][qty_dikembalikan]`"
                                            :value="row.qty_dikembalikan">
                                        <input type="hidden" :name="`items[${index}][qty_layak_pakai]`"
                                            :value="row.qty_layak_pakai">
                                        <input type="hidden" :name="`items[${index}][qty_rusak]`"
                                            :value="row.qty_rusak">
                                        <input type="hidden" :name="`items[${index}][kondisi]`"
                                            :value="row.kondisi">
                                        <input type="hidden" :name="`items[${index}][catatan]`"
                                            :value="row.catatan">
                                    </div>
                                </template>

                                <div x-show="!currentDivisi()" class="gu-ret-m-empty">
                                    Pilih divisi pengembali di atas untuk melihat daftar barang yang bisa dikembalikan.
                                </div>

                                <div x-show="currentDivisi() && availableItems().length === 0" x-cloak
                                    class="gu-ret-m-empty">
                                    Divisi ini belum memiliki sisa barang yang dapat dikembalikan.
                                </div>

                                <div x-show="currentDivisi() && availableItems().length > 0" x-cloak>
                                    <template x-for="item in filteredMobileItems()" :key="item.barang_id">
                                        <div class="gu-ret-m-item"
                                            :class="{ 'is-picked': Boolean(mobileRowFor(item.barang_id)) }">
                                            <div class="gu-ret-m-row">
                                                <div class="gu-ret-m-info">
                                                    <span class="gu-ret-m-name" x-text="item.nama"></span>
                                                    <span class="gu-ret-m-sub">
                                                        <span x-text="item.kategori_nama"></span>
                                                        <span aria-hidden="true"> · </span>
                                                        <span class="tabular"
                                                            x-text="'Keluar ' + formatQty(item.qty_keluar)"></span>
                                                        <span aria-hidden="true"> · </span>
                                                        <span class="tabular"
                                                            x-text="'Sisa ' + formatQty(item.qty_sisa) + ' ' + item.satuan_nama"></span>
                                                    </span>
                                                </div>

                                                <template x-if="!mobileRowFor(item.barang_id)">
                                                    <button type="button" class="gu-ret-m-add"
                                                        @click="mobileAdd(item)">+ Retur</button>
                                                </template>

                                                <template x-if="mobileRowFor(item.barang_id)">
                                                    <div class="gu-ret-m-stepper"
                                                        :class="{ 'is-invalid': rowError(mobileRowFor(item.barang_id)) !== '' }">
                                                        <button type="button" class="gu-ret-m-step"
                                                            @click="mobileStep(item, -1)"
                                                            aria-label="Kurangi qty">−</button>
                                                        <input type="number" inputmode="decimal" min="0.0001"
                                                            step="0.0001" class="gu-ret-m-qty tabular"
                                                            :value="mobileRowFor(item.barang_id).qty_dikembalikan"
                                                            @input="mobileRowFor(item.barang_id).qty_dikembalikan = $event.target.value; applyKondisi(mobileRowFor(item.barang_id))"
                                                            aria-label="Qty kembali">
                                                        <button type="button" class="gu-ret-m-step"
                                                            @click="mobileStep(item, 1)"
                                                            aria-label="Tambah qty">+</button>
                                                    </div>
                                                </template>
                                            </div>

                                            <template x-if="mobileRowFor(item.barang_id)">
                                                <div>
                                                    <div class="gu-ret-m-cond">
                                                        <button type="button" class="gu-ret-m-pill"
                                                            :class="{ 'is-active': mobileRowFor(item.barang_id).kondisi === 'layak' }"
                                                            @click="setMobileKondisi(item, 'layak')">Layak</button>
                                                        <button type="button" class="gu-ret-m-pill is-danger"
                                                            :class="{ 'is-active': mobileRowFor(item.barang_id).kondisi === 'rusak' }"
                                                            @click="setMobileKondisi(item, 'rusak')">Rusak</button>
                                                    </div>
                                                    <div class="gu-ret-m-note">
                                                        <input type="text" maxlength="500" class="form-control"
                                                            :value="mobileRowFor(item.barang_id).catatan"
                                                            @input="mobileRowFor(item.barang_id).catatan = $event.target.value"
                                                            placeholder="Keterangan (opsional)">
                                                    </div>
                                                    <p class="gu-ret-err"
                                                        x-show="rowError(mobileRowFor(item.barang_id)) !== ''"
                                                        x-text="rowError(mobileRowFor(item.barang_id))"></p>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <div class="gu-ret-m-empty" x-show="filteredMobileItems().length === 0">
                                        Barang tidak ditemukan pada divisi ini.
                                    </div>
                                </div>
                            </div>

                            <div class="gu-ret-m-submit">
                                <div class="gu-ret-m-submit-info">
                                    <strong class="tabular"
                                        x-text="filledRows().length + ' brg · ' + formatQty(totalQtyReturned()) + ' qty'"></strong>
                                    <span>Langsung tambah stok layak</span>
                                </div>
                                <button type="submit" class="btn btn-primary"
                                    :disabled="isSubmitting || filledRows().length === 0">
                                    <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengembalian'"></span>
                                </button>
                            </div>
                        </div>
                    </template>
                </form>
            </div>
        @endif

        {{-- TAB 2: RIWAYAT PENGEMBALIAN --}}
        <div x-show="currentTab === 'riwayat'" x-cloak>
            <div class="receipt-dashboard">
                <x-search.filter-bar :action="route('unit-bisnis.admin-gu.transaksi.pengembalian.index')"
                    target="#gu-return-history-results" :search-value="$search" search-name="q"
                    placeholder="Cari nomor retur, barang, atau divisi..."
                    aria-label="Cari riwayat pengembalian"
                    :reset-url="route('unit-bisnis.admin-gu.transaksi.pengembalian.index', ['tab' => 'riwayat'])"
                    :hidden="['tab' => 'riwayat']">
                    <label for="gu-return-divisi-filter" class="sr-only">Divisi</label>
                    <select id="gu-return-divisi-filter" name="divisi_id" data-filter-label="Divisi"
                        aria-label="Divisi">
                        <option value="">Semua divisi</option>
                        @foreach ($divisis as $divisi)
                            <option value="{{ $divisi->id_divisi_peminta }}"
                                @selected($currentDivisiId === (string) $divisi->id_divisi_peminta)>{{ $divisi->nama }}</option>
                        @endforeach
                    </select>

                    <label for="gu-return-status-filter" class="sr-only">Status</label>
                    <select id="gu-return-status-filter" name="status" data-filter-label="Status"
                        aria-label="Status">
                        <option value="">Semua status</option>
                        @foreach (['posted' => 'Selesai', 'draft' => 'Konsep (Lama)', 'diperiksa' => 'Sudah Dicek (Lama)'] as $value => $label)
                            <option value="{{ $value }}" @selected($currentStatus === $value)>{{ $label }}</option>
                        @endforeach
                    </select>

                    <label for="gu-return-from" class="sr-only">Dari tanggal</label>
                    <input id="gu-return-from" type="date" name="dari" value="{{ $filters['dari'] ?? '' }}"
                        data-filter-label="Dari" aria-label="Dari tanggal">

                    <label for="gu-return-until" class="sr-only">Sampai tanggal</label>
                    <input id="gu-return-until" type="date" name="sampai" value="{{ $filters['sampai'] ?? '' }}"
                        data-filter-label="Sampai" aria-label="Sampai tanggal">
                </x-search.filter-bar>

                <div id="gu-return-history-results">
                    <section>
                        <div class="receipt-history-section-title">
                            <h3>Dokumen Pengembalian</h3>
                            <span>{{ number_format($pengembalians->total(), 0, ',', '.') }} dokumen</span>
                        </div>

                        @if ($pengembalians->count())
                            @php
                                $grouped = $pengembalians
                                    ->getCollection()
                                    ->groupBy(
                                        static fn($item): string => $item->tanggal_pengembalian?->format('Y-m-d') ??
                                            'tanpa-tanggal',
                                    );
                            @endphp

                            {{-- Mobile date-grouped list --}}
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
                                        @foreach ($dayDocs as $ret)
                                            @php
                                                $divisiLabel = $ret->divisiPeminta?->nama ?: ($ret->dikembalikan_oleh_nama ?: '—');
                                                $mQty = (float) $ret->details->sum('qty_dikembalikan');
                                                $mUsable = (float) $ret->details->sum('qty_layak_pakai');
                                                $mPayload = [
                                                    'id' => $ret->id,
                                                    'nomor_pengembalian' => $ret->nomor_pengembalian,
                                                    'tanggal' => $ret->tanggal_pengembalian?->translatedFormat('d M Y') ?? '—',
                                                    'divisi' => $divisiLabel,
                                                    'asal' => $ret->pengeluaranAsal?->nomor_pengeluaran ?? '—',
                                                    'pencatat' => $ret->pencatat?->name ?? '—',
                                                    'status' => $ret->status,
                                                    'catatan' => $ret->catatan,
                                                    'total_qty' => $mQty,
                                                    'total_layak' => $mUsable,
                                                    'inspect_url' => $ret->status === 'draft' && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengembalian.inspect', $ret)
                                                        : null,
                                                    'post_url' => $ret->status === 'diperiksa' && auth()->user()?->can('post', $ret)
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengembalian.post', $ret)
                                                        : null,
                                                    'details' => $ret->details
                                                        ->map(static fn($d): array => [
                                                            'id' => $d->id,
                                                            'kode' => $d->barang?->kode ?? '—',
                                                            'nama' => $d->barang?->nama ?? '—',
                                                            'jenis_barang' => $d->barang?->kategori?->nama ?? '—',
                                                            'satuan' => $d->barang?->satuan?->nama ?? '—',
                                                            'kondisi' => ucfirst($d->kondisi),
                                                            'qty' => (float) $d->qty_dikembalikan,
                                                            'layak' => (float) $d->qty_layak_pakai,
                                                            'rusak' => (float) $d->qty_rusak,
                                                            'catatan' => $d->catatan ?: '—',
                                                        ])
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <button type="button" class="m-hrow"
                                                @click="openDetail(@js($mPayload))">
                                                <div class="m-hrow-main">
                                                    <div class="m-hrow-top">
                                                        <span class="receipt-rcv">{!! $highlight($ret->nomor_pengembalian) !!}</span>
                                                        <span
                                                            class="badge {{ $statusBadgeClass($ret->status) }}">{{ $statusLabel($ret->status) }}</span>
                                                    </div>
                                                    <div class="m-hrow-sub">{!! $highlight($divisiLabel) !!}</div>
                                                </div>
                                                <div class="m-hrow-right">
                                                    <strong class="tabular">{{ $fmtQty($mQty) }} qty</strong>
                                                    <span class="tabular">layak {{ $fmtQty($mUsable) }}</span>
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
                                            <th>No. Pengembalian</th>
                                            <th>Tanggal</th>
                                            <th>Divisi Pengembali</th>
                                            <th>Qty Kembali</th>
                                            <th>Qty Layak</th>
                                            <th>Status</th>
                                            <th>Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($pengembalians as $ret)
                                            @php
                                                $divisiLabel = $ret->divisiPeminta?->nama ?: ($ret->dikembalikan_oleh_nama ?: '—');
                                                $rowQty = (float) $ret->details->sum('qty_dikembalikan');
                                                $rowUsable = (float) $ret->details->sum('qty_layak_pakai');
                                                $rowPayload = [
                                                    'id' => $ret->id,
                                                    'nomor_pengembalian' => $ret->nomor_pengembalian,
                                                    'tanggal' => $ret->tanggal_pengembalian?->translatedFormat('d M Y') ?? '—',
                                                    'divisi' => $divisiLabel,
                                                    'asal' => $ret->pengeluaranAsal?->nomor_pengeluaran ?? '—',
                                                    'pencatat' => $ret->pencatat?->name ?? '—',
                                                    'status' => $ret->status,
                                                    'catatan' => $ret->catatan,
                                                    'total_qty' => $rowQty,
                                                    'total_layak' => $rowUsable,
                                                    'inspect_url' => $ret->status === 'draft' && $canCreate
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengembalian.inspect', $ret)
                                                        : null,
                                                    'post_url' => $ret->status === 'diperiksa' && auth()->user()?->can('post', $ret)
                                                        ? route('unit-bisnis.admin-gu.transaksi.pengembalian.post', $ret)
                                                        : null,
                                                    'details' => $ret->details
                                                        ->map(static fn($d): array => [
                                                            'id' => $d->id,
                                                            'kode' => $d->barang?->kode ?? '—',
                                                            'nama' => $d->barang?->nama ?? '—',
                                                            'jenis_barang' => $d->barang?->kategori?->nama ?? '—',
                                                            'satuan' => $d->barang?->satuan?->nama ?? '—',
                                                            'kondisi' => ucfirst($d->kondisi),
                                                            'qty' => (float) $d->qty_dikembalikan,
                                                            'layak' => (float) $d->qty_layak_pakai,
                                                            'rusak' => (float) $d->qty_rusak,
                                                            'catatan' => $d->catatan ?: '—',
                                                        ])
                                                        ->values()
                                                        ->all(),
                                                ];
                                            @endphp
                                            <tr>
                                                <td class="tabular"
                                                    style="text-align:center;color:var(--text-muted);font-weight:700;">
                                                    {{ ($pengembalians->firstItem() ?? 1) + $loop->index }}
                                                </td>
                                                <td>
                                                    <span class="receipt-rcv">{!! $highlight($ret->nomor_pengembalian) !!}</span>
                                                </td>
                                                <td>{{ $ret->tanggal_pengembalian?->translatedFormat('d M Y') ?? '—' }}
                                                </td>
                                                <td>{!! $highlight($divisiLabel) !!}</td>
                                                <td class="tabular">{{ $fmtQty($rowQty) }}</td>
                                                <td class="tabular" style="font-weight:700;">
                                                    {{ $fmtQty($rowUsable) }}</td>
                                                <td>
                                                    <span
                                                        class="badge {{ $statusBadgeClass($ret->status) }}">{{ $statusLabel($ret->status) }}</span>
                                                </td>
                                                <td>
                                                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                                                        <button type="button" class="btn btn-outline"
                                                            style="padding:5px 8px;font-size:.72rem;"
                                                            @click="openDetail(@js($rowPayload))">Detail</button>
                                                        @can('post', $ret)
                                                            @if ($ret->status === 'diperiksa')
                                                                <form method="POST"
                                                                    action="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.post', $ret) }}"
                                                                    @submit.prevent="submitLegacyAction($event, 'p_{{ $ret->id }}')">
                                                                    @csrf
                                                                    <button type="submit" class="btn btn-primary"
                                                                        style="padding:5px 8px;font-size:.72rem;"
                                                                        :disabled="busyId !== null">
                                                                        <span
                                                                            x-text="busyId === 'p_{{ $ret->id }}' ? 'Memposting...' : 'Posting'"></span>
                                                                    </button>
                                                                </form>
                                                            @endif
                                                        @endcan
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div style="margin-top:12px;">{{ $pengembalians->links() }}</div>
                        @else
                            <div class="card receipt-history-empty">
                                Belum ada dokumen pengembalian yang sesuai.
                                @if ($canCreate)
                                    <button type="button" class="btn btn-primary"
                                        style="margin-left:8px;padding:5px 10px;font-size:.75rem;"
                                        @click="currentTab = 'pengembalian_baru'">Catat pengembalian</button>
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
                        <h3 class="modal-title">Detail Pengembalian</h3>
                        <div class="receipt-detail-number" x-text="selectedDetail?.nomor_pengembalian || ''"></div>
                    </div>
                    <button type="button" class="modal-close" aria-label="Tutup detail"
                        @click="modalDetailOpen = false">&times;</button>
                </div>
                <div class="modal-body" x-show="selectedDetail">
                    <div class="receipt-detail-facts">
                        <div><span>Tanggal</span><strong x-text="selectedDetail?.tanggal || '—'"></strong></div>
                        <div><span>Divisi Pengembali</span><strong x-text="selectedDetail?.divisi || '—'"></strong>
                        </div>
                        <div><span>Ref. Pengeluaran</span><strong x-text="selectedDetail?.asal || '—'"></strong></div>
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

                        <div class="table-responsive receipt-detail-table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Kategori Barang</th>
                                        <th>Status</th>
                                        <th>Qty</th>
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
                                            <td data-label="Kategori Barang" x-text="dt.jenis_barang"></td>
                                            <td data-label="Status">
                                                <span class="badge"
                                                    :class="String(dt.kondisi || '').toLowerCase() === 'layak' ? 'badge-success' : 'badge-critical'"
                                                    x-text="dt.kondisi"></span>
                                                <div style="font-size:.68rem;color:var(--text-muted);margin-top:2px;"
                                                    x-text="String(dt.kondisi || '').toLowerCase() === 'layak' ? 'Masuk stok' : 'Riwayat saja'"></div>
                                            </td>
                                            <td data-label="Qty" class="tabular"
                                                x-text="formatQty(dt.qty) + ' ' + dt.satuan"></td>
                                            <td data-label="Keterangan" x-text="dt.catatan"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
                <div class="modal-footer" style="display:flex;gap:8px;flex-wrap:wrap;justify-content:flex-end;">
                    <template x-if="selectedDetail?.inspect_url">
                        <form method="POST" :action="selectedDetail.inspect_url"
                            @submit.prevent="submitLegacyAction($event, 'mi_' + selectedDetail.id)">
                            @csrf
                            @method('PATCH')
                            <button type="submit" class="btn btn-outline" :disabled="busyId !== null">
                                <span
                                    x-text="busyId === 'mi_' + selectedDetail.id ? 'Memproses...' : 'Tandai Diperiksa'"></span>
                            </button>
                        </form>
                    </template>
                    <template x-if="selectedDetail?.post_url">
                        <form method="POST" :action="selectedDetail.post_url"
                            @submit.prevent="submitLegacyAction($event, 'mp_' + selectedDetail.id)">
                            @csrf
                            <button type="submit" class="btn btn-primary" :disabled="busyId !== null">
                                <span
                                    x-text="busyId === 'mp_' + selectedDetail.id ? 'Memposting...' : 'Posting ke Stok'"></span>
                            </button>
                        </form>
                    </template>
                    <button type="button" class="btn btn-outline" @click="modalDetailOpen = false">Tutup</button>
                </div>
            </div>
        </div>
    </div>
@endsection
