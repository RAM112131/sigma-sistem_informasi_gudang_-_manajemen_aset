@extends('layouts.app')

@section('title', 'Pengajuan Kebutuhan Barang — ' . $unit->nama)
@section('mobile_title', 'Pengajuan')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/rekomendasi.css')
@endpush

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',') ?: '0';
        $hasPreselect = $preselectBarangId !== null;
        $canCreatePengajuan = auth()->user()?->can('admin_gu.lembar_kerja.create') ?? false;
        $requestedTab = request()->query('tab');
        $hasHistoryQuery =
            ($filters['q'] ?? '') !== '' ||
            ($filters['status'] ?? '') !== '' ||
            ($filters['tujuan'] ?? '') !== '' ||
            request()->has('page');
        $activeTab = ! $canCreatePengajuan
            ? 'riwayat'
            : ($requestedTab === 'riwayat' || ($requestedTab === null && $hasHistoryQuery && ! $hasPreselect)
                ? 'riwayat'
                : 'ajukan');
        $defaultSelectedCount = 0;
        foreach ($candidates as $c) {
            $isChecked = $hasPreselect
                ? (int) $c['barang_id'] === (int) $preselectBarangId
                : (float) $c['qty_rekomendasi'] > 0;
            if ($isChecked) {
                $defaultSelectedCount++;
            }
        }
    @endphp

    <div class="rek-page" x-data="{
        activeTab: '{{ $activeTab }}',
        openRowId: null,
        confirmModal: {
            open: false,
            title: '',
            description: '',
            target: '',
            confirmLabel: 'Ya, Lanjutkan',
            tone: 'primary',
            formEl: null,
        },
        switchTab(tab) {
            this.activeTab = tab;
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tab);
            window.history.replaceState({}, '', url);
        },
        toggleRow(id) {
            this.openRowId = this.openRowId === id ? null : id;
        },
        openConfirm(formEl, title, description, target, confirmLabel, tone) {
            this.confirmModal = {
                open: true,
                title,
                description,
                target,
                confirmLabel: confirmLabel || 'Ya, Lanjutkan',
                tone: tone || 'primary',
                formEl,
            };
        },
        closeConfirm() {
            this.confirmModal.open = false;
            this.confirmModal.formEl = null;
        },
        submitConfirm() {
            const form = this.confirmModal.formEl;
            this.confirmModal.open = false;
            this.confirmModal.formEl = null;
            if (form) {
                form.submit();
            }
        }
    }">
        <div class="page-header">
            <div>
                <h1 class="page-title">Pengajuan Kebutuhan Barang</h1>
                <p class="page-subtitle">Kelola pengajuan kebutuhan barang dan arsip dokumen.</p>
            </div>
        </div>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Gagal Memproses Pengajuan">
                <ul class="list-disc pl-4">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($canCreatePengajuan)
            <nav class="rek-tabs" role="tablist" aria-label="Menu Pengajuan Barang">
                <button type="button" role="tab" class="btn"
                    :class="activeTab === 'ajukan' ? 'btn-primary' : 'btn-outline'"
                    :aria-selected="(activeTab === 'ajukan').toString()"
                    @click="switchTab('ajukan')">
                    Pengajuan Barang ({{ count($candidates) }})
                </button>
                <button type="button" role="tab" class="btn"
                    :class="activeTab === 'riwayat' ? 'btn-primary' : 'btn-outline'"
                    :aria-selected="(activeTab === 'riwayat').toString()"
                    @click="switchTab('riwayat')">
                    Riwayat Pengajuan ({{ number_format($rekomendasis->total()) }})
                </button>
            </nav>
        @endif

        @can('admin_gu.lembar_kerja.create')
            <section class="rek-panel" aria-label="Ajukan barang menipis atau habis"
                x-show="activeTab === 'ajukan'" x-cloak>

                @if (count($candidates) > 0)
                    <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.store') }}"
                        x-data="{
                            submitting: false,
                            selected: {
                                @foreach ($candidates as $c)
                                    '{{ $c['barang_id'] }}': {{ ($hasPreselect ? (int) $c['barang_id'] === (int) $preselectBarangId : (float) $c['qty_rekomendasi'] > 0) ? 'true' : 'false' }},
                                @endforeach
                            },
                            get selectedCount() {
                                return Object.values(this.selected).filter(Boolean).length;
                            },
                            toggleAll(state) {
                                Object.keys(this.selected).forEach((id) => {
                                    this.selected[id] = state;
                                });
                            }
                        }"
                        @submit="if (submitting) { $event.preventDefault(); return; } submitting = true">
                        @csrf

                        <div class="rek-select-tools">
                            <div class="rek-tujuan-group">
                                <label class="rek-metric-label" for="rek-tujuan">Tujuan:</label>
                                <input id="rek-tujuan" class="sigma-input rek-tujuan-input" type="text" name="tujuan"
                                    maxlength="120" list="rek-tujuan-list"
                                    value="{{ old('tujuan', '') }}"
                                    placeholder="isi tujuan pengajuan barang">
                                <datalist id="rek-tujuan-list">
                                    <option value="Supplier Luar"></option>
                                    <option value="Store"></option>
                                </datalist>
                            </div>

                            <div class="rek-select-actions">
                                <span class="rek-sub">
                                    <strong x-text="selectedCount">{{ $defaultSelectedCount }}</strong> barang dipilih
                                </span>
                                <div class="rek-btn-group">
                                    <button type="button" class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                        @click="toggleAll(true)">Pilih Semua</button>
                                    <button type="button" class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                        @click="toggleAll(false)">Kosongkan</button>
                                </div>
                            </div>
                        </div>

                        <div class="rek-table-wrap">
                            <table class="rek-table rek-table--cards rek-table--candidates">
                                <thead>
                                    <tr>
                                        <th style="width: 44px; text-align: center;">Pilih</th>
                                        <th>Barang</th>
                                        <th style="text-align: center;">Status Stok</th>
                                        <th class="rek-num">Stok</th>
                                        <th class="rek-num">Qty Pengajuan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($candidates as $c)
                                        @php
                                            $bId = (int) $c['barang_id'];
                                            $defaultQty = (float) $c['qty_rekomendasi'] > 0 ? (float) $c['qty_rekomendasi'] : 1.0;
                                        @endphp
                                        <tr :class="!selected['{{ $bId }}'] ? 'rek-row-unselected' : ''">
                                            <td class="rek-cell-check" style="text-align: center; vertical-align: middle;">
                                                <input type="hidden" name="items[{{ $bId }}][selected]" value="0">
                                                <input id="rek-pick-{{ $bId }}" class="rek-checkbox" type="checkbox"
                                                    name="items[{{ $bId }}][selected]" value="1"
                                                    x-model="selected['{{ $bId }}']"
                                                    aria-label="Pilih {{ $c['nama'] }}">
                                            </td>
                                            <td class="rek-cell-item">
                                                <label for="rek-pick-{{ $bId }}" class="rek-item-text rek-item-tap">
                                                    <strong class="rek-item-code-plain">{{ $c['kode'] }}</strong>
                                                    <span class="rek-item-sep">—</span>
                                                    <span class="rek-item-name">{{ $c['nama'] }}</span>
                                                </label>
                                                @if ($c['qty_in_flight'] > 0)
                                                    <div class="rek-sub">
                                                        Ada {{ $fmtQty($c['qty_in_flight']) }} {{ $c['satuan'] }} sedang
                                                        dalam perjalanan
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="rek-cell-status" data-label="Status Stok" style="text-align: center;">
                                                <span
                                                    class="rek-cond-badge {{ $c['kondisi'] === 'habis' ? 'is-habis' : 'is-menipis' }}">
                                                    {{ $c['kondisi'] === 'habis' ? 'Habis' : 'Menipis' }}
                                                </span>
                                            </td>
                                            <td class="rek-num rek-cell-stok" data-label="Stok">
                                                <div class="rek-stok-main">
                                                    <strong>{{ $fmtQty($c['qty_stok_saat_laporan']) }}</strong>
                                                    <span class="rek-unit-text">{{ $c['satuan'] }}</span>
                                                </div>
                                                <div class="rek-sub">
                                                    <span class="rek-mobile-kode">{{ $c['kode'] }} · </span>Min: {{ $c['minimum_stok'] !== null ? $fmtQty($c['minimum_stok']) : '—' }}
                                                </div>
                                            </td>
                                            <td class="rek-num rek-cell-qty" data-label="Qty Pengajuan">
                                                <input class="sigma-input rek-qty-input" type="text" inputmode="decimal"
                                                    name="items[{{ $bId }}][qty_rekomendasi]"
                                                    value="{{ old("items.{$bId}.qty_rekomendasi", $fmtQty($defaultQty)) }}"
                                                    :disabled="!selected['{{ $bId }}']"
                                                    placeholder="0,00"
                                                    aria-label="Qty pengajuan {{ $c['nama'] }}">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="rek-footer-bar">
                            <input class="sigma-input rek-footer-note" type="text" name="catatan" maxlength="1000"
                                value="{{ old('catatan') }}" placeholder="Catatan umum pengajuan (opsional)..."
                                aria-label="Catatan umum pengajuan">
                            <div class="rek-footer-buttons">
                                <button class="sigma-btn sigma-btn-secondary" type="submit" name="submit_action"
                                    value="draft" :disabled="selectedCount === 0 || submitting">
                                    <span x-text="submitting ? 'Menyimpan…' : 'Simpan Draft'">Simpan Draft</span>
                                </button>
                                <button class="sigma-btn sigma-btn-primary" type="submit" name="submit_action"
                                    value="final" :disabled="selectedCount === 0 || submitting">
                                    <span x-text="submitting ? 'Menyimpan…' : 'Simpan &amp; Selesai'">Simpan &amp; Selesai</span>
                                </button>
                            </div>
                        </div>
                    </form>
                @else
                    <div class="rek-panel-body">
                        @if (($minStats['critical_sku'] ?? 0) > 0)
                            <x-ui.empty-state title="Semua barang kritis sudah dicatat"
                                description="Barang yang stoknya menipis atau habis saat ini sudah masuk ke dokumen Draft atau Selesai. Cek atau hapus melalui tab Riwayat Pengajuan." />
                        @else
                            <x-ui.empty-state title="Semua stok masih aman"
                                description="Saat ini tidak ada barang yang habis atau menyentuh batas minimum pada unit ini." />
                        @endif
                    </div>
                @endif
            </section>
        @endcan

        @if ($minStats['unconfigured_sku'] > 0)
            <div x-show="activeTab === 'ajukan'" x-cloak>
                <x-ui.alert type="warning" title="Sebagian Barang Belum Punya Minimum Stok">
                    Terdapat <strong>{{ number_format($minStats['unconfigured_sku']) }}</strong> barang aktif tanpa batas
                    minimum stok. Atur di menu <strong>Stok Barang</strong> agar barang menipis bisa langsung muncul di atas.
                </x-ui.alert>
            </div>
        @endif

        <div x-show="activeTab === 'riwayat'" x-cloak>
            <x-search.filter-bar
                :action="route('unit-bisnis.admin-gu.rekomendasi.index')"
                target="#rek-history-results"
                search-name="q"
                :search-value="$filters['q'] ?? ''"
                placeholder="Cari nomor atau tujuan..."
                aria-label="Cari riwayat pengajuan"
                :reset-url="route('unit-bisnis.admin-gu.rekomendasi.index', ['tab' => 'riwayat'])"
                :hidden="['tab' => 'riwayat']">
                <label for="rek-filter-status" class="sr-only">Filter status</label>
                <select id="rek-filter-status" name="status"
                    data-filter-label="Status" aria-label="Filter status">
                    <option value="">Semua Status</option>
                    <option value="draft" @selected(($filters['status'] ?? '') === 'draft')>Draft</option>
                    <option value="final" @selected(($filters['status'] ?? '') === 'final')>Selesai</option>
                    <option value="batal" @selected(($filters['status'] ?? '') === 'batal')>Batal</option>
                </select>
            </x-search.filter-bar>
        </div>

        <section class="rek-panel" aria-labelledby="rek-history-heading" x-show="activeTab === 'riwayat'" x-cloak>
            
            <div id="rek-history-results">
                <div class="rek-table-wrap">
                    <table class="rek-table rek-table--cards rek-table--history">
                        <thead>
                            <tr>
                                <th>Nomor &amp; Tanggal</th>
                                <th>Tujuan</th>
                                <th class="rek-num">Jumlah Barang</th>
                                <th>Status</th>
                                <th>Dibuat Oleh</th>
                                <th class="rek-num">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rekomendasis as $rek)
                                @php
                                    $rowEst = 0.0;
                                    foreach ($rek->details as $d) {
                                        $rowEst += (float) $d->qty_rekomendasi * (float) ($d->estimasi_hpp ?? 0);
                                    }
                                    $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
                                @endphp
                                <tr :class="openRowId === {{ $rek->id }} ? 'is-expanded-parent' : ''">
                                    <td class="rek-cell-doc">
                                        <strong>{{ $rek->nomor_rekomendasi }}</strong>
                                        <div class="rek-sub">{{ $rek->tanggal_laporan?->format('d/m/Y') }}</div>
                                    </td>
                                    <td data-label="Tujuan">
                                        <span
                                            class="rek-tujuan-badge {{ $rek->tujuan === 'store' ? 'is-store' : 'is-luar' }}">
                                            {{ $rek->tujuanLabel() }}
                                        </span>
                                    </td>
                                    <td class="rek-num" data-label="Jumlah Barang">{{ number_format($rek->details_count) }}</td>
                                    <td data-label="Status">
                                        <x-ui.status-badge :status="$rek->status === 'final' ? 'selesai' : $rek->status" />
                                    </td>
                                    <td data-label="Dibuat Oleh">{{ $rek->creator?->name ?? '—' }}</td>
                                    <td class="rek-num rek-cell-actions">
                                        <div class="rek-actions-inline">
                                            <button type="button" class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                                @click="toggleRow({{ $rek->id }})"
                                                :aria-expanded="(openRowId === {{ $rek->id }}).toString()">
                                                <span x-text="openRowId === {{ $rek->id }} ? 'Tutup ▲' : 'Detail ▼'">Detail ▼</span>
                                            </button>
                                            @if ($rek->status === 'final')
                                                @can('admin_gu.laporan.export')
                                                    <a class="sigma-btn sigma-btn-primary sigma-btn-sm"
                                                        href="{{ route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rek) }}">Export Excel</a>
                                                @endcan
                                            @endif
                                            @if (in_array($rek->status, ['draft', 'batal'], true))
                                                @can('admin_gu.lembar_kerja.create')
                                                    <form method="POST"
                                                        action="{{ route('unit-bisnis.admin-gu.rekomendasi.destroy', $rek) }}"
                                                        @submit.prevent="openConfirm($event.currentTarget, 'Konfirmasi Hapus', 'Tindakan ini tidak dapat dibatalkan. Hapus pengajuan', @js($rek->nomor_rekomendasi), 'Ya, Hapus', 'danger')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="sigma-btn sigma-btn-danger sigma-btn-sm"
                                                            type="submit">Hapus</button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                                <tr class="rek-expand-row" x-show="openRowId === {{ $rek->id }}" x-cloak>
                                    <td colspan="6">
                                        <div class="rek-expand-card">
                                            @if ($rek->status === 'draft')
                                                <form method="POST"
                                                    action="{{ route('unit-bisnis.admin-gu.rekomendasi.finalize', $rek) }}"
                                                    @submit.prevent="openConfirm($event.currentTarget, 'Konfirmasi Selesaikan', 'Setelah selesai, isi dokumen terkunci dan siap export Excel untuk', @js($rek->nomor_rekomendasi), 'Ya, Selesaikan', 'primary')">
                                                    @csrf
                                                    <div class="rek-expand-top">
                                                        <div class="rek-tujuan-group">
                                                            <label class="rek-metric-label" for="edit-tujuan-{{ $rek->id }}">Tujuan:</label>
                                                            <input id="edit-tujuan-{{ $rek->id }}" class="sigma-input rek-tujuan-input" type="text"
                                                                name="tujuan" maxlength="120" list="rek-tujuan-list"
                                                                value="{{ $rek->tujuanLabel() }}"
                                                                placeholder="isi tujuan pengajuan barang">
                                                        </div>
                                                        <div class="rek-sub">Total estimasi: <strong>Rp {{ $fmtMoney($rowEst) }}</strong></div>
                                                    </div>
                                                    <div class="rek-table-wrap">
                                                        <table class="rek-expand-table">
                                                            <thead>
                                                                <tr>
                                                                    <th class="rek-col-no">No.</th>
                                                                    <th>Barang</th>
                                                                    <th class="rek-num rek-col-stok">Stok Saat Ini</th>
                                                                    <th class="rek-num rek-col-qty">Qty Pengajuan</th>
                                                                    <th class="rek-num rek-col-nilai">Estimasi Nilai</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach ($rek->details as $detail)
                                                                    @php
                                                                        $lineEst = (float) $detail->qty_rekomendasi * (float) ($detail->estimasi_hpp ?? 0);
                                                                    @endphp
                                                                    <tr>
                                                                        <td class="rek-col-no">{{ $loop->iteration }}</td>
                                                                        <td class="rek-expand-item">
                                                                            <span class="rek-item-code" style="margin-bottom: 0; margin-right: 6px;">{{ $detail->barang?->kode }}</span>
                                                                            <span class="rek-item-name" style="font-weight: 500;">{{ $detail->barang?->nama }}</span>
                                                                            @if ($detail->barang?->satuan?->nama)
                                                                                <span class="rek-unit-pill">{{ $detail->barang->satuan->nama }}</span>
                                                                            @endif
                                                                        </td>
                                                                        <td class="rek-num rek-col-stok" data-label="Stok Saat Ini">{{ $fmtQty($detail->qty_stok_saat_laporan) }}</td>
                                                                        <td class="rek-num rek-col-qty" data-label="Qty Pengajuan">
                                                                            <input class="sigma-input rek-qty-input" type="text" inputmode="decimal"
                                                                                name="items[{{ $detail->id }}][qty_rekomendasi]"
                                                                                value="{{ $fmtQty($detail->qty_rekomendasi) }}" required
                                                                                placeholder="0,00"
                                                                                aria-label="Qty pengajuan {{ $detail->barang?->nama }}">
                                                                        </td>
                                                                        <td class="rek-num rek-col-nilai" data-label="Estimasi Nilai">Rp {{ $fmtMoney($lineEst) }}</td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                            <tfoot>
                                                                <tr>
                                                                    <td colspan="4" class="rek-num">Total Estimasi Nilai</td>
                                                                    <td class="rek-num rek-col-nilai">Rp {{ $fmtMoney($rowEst) }}</td>
                                                                </tr>
                                                            </tfoot>
                                                        </table>
                                                    </div>
                                                    <div class="rek-expand-footer">
                                                        <input class="sigma-input rek-footer-note" type="text" name="catatan"
                                                            maxlength="1000" value="{{ $rek->catatan }}"
                                                            placeholder="Catatan umum pengajuan (opsional)..."
                                                            aria-label="Catatan umum pengajuan">
                                                        <div class="rek-actions-inline">
                                                            @can('admin_gu.lembar_kerja.create')
                                                                <button class="sigma-btn sigma-btn-primary sigma-btn-sm" type="submit">Selesaikan</button>
                                                            @endcan
                                                        </div>
                                                    </div>
                                                </form>
                                            @else
                                                <div class="rek-expand-top">
                                                    <div class="rek-sub">
                                                        @if ($rek->catatan)
                                                            <strong>Catatan:</strong> {{ $rek->catatan }}
                                                        @else
                                                            Daftar barang dalam dokumen <strong>{{ $rek->nomor_rekomendasi }}</strong>
                                                        @endif
                                                    </div>
                                                    <div class="rek-sub">Total estimasi: <strong>Rp {{ $fmtMoney($rowEst) }}</strong></div>
                                                </div>
                                                <div class="rek-table-wrap">
                                                    <table class="rek-expand-table">
                                                        <thead>
                                                            <tr>
                                                                <th class="rek-col-no">No.</th>
                                                                <th>Barang</th>
                                                                <th class="rek-num rek-col-stok">Stok Saat Ini</th>
                                                                <th class="rek-num rek-col-qty">Qty Pengajuan</th>
                                                                <th class="rek-num rek-col-nilai">Estimasi Nilai</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach ($rek->details as $detail)
                                                                @php
                                                                    $lineEst = (float) $detail->qty_rekomendasi * (float) ($detail->estimasi_hpp ?? 0);
                                                                @endphp
                                                                <tr>
                                                                    <td class="rek-col-no">{{ $loop->iteration }}</td>
                                                                    <td class="rek-expand-item">
                                                                        <span class="rek-item-code" style="margin-bottom: 0; margin-right: 6px;">{{ $detail->barang?->kode }}</span>
                                                                        <span class="rek-item-name" style="font-weight: 500;">{{ $detail->barang?->nama }}</span>
                                                                        @if ($detail->barang?->satuan?->nama)
                                                                            <span class="rek-unit-pill">{{ $detail->barang->satuan->nama }}</span>
                                                                        @endif
                                                                    </td>
                                                                    <td class="rek-num rek-col-stok" data-label="Stok Saat Ini">{{ $fmtQty($detail->qty_stok_saat_laporan) }}</td>
                                                                    <td class="rek-num rek-col-qty" data-label="Qty Pengajuan"><strong>{{ $fmtQty($detail->qty_rekomendasi) }}</strong></td>
                                                                    <td class="rek-num rek-col-nilai" data-label="Estimasi Nilai">Rp {{ $fmtMoney($lineEst) }}</td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                        <tfoot>
                                                            <tr>
                                                                <td colspan="4" class="rek-num">Total Estimasi Nilai</td>
                                                                <td class="rek-num rek-col-nilai">Rp {{ $fmtMoney($rowEst) }}</td>
                                                            </tr>
                                                        </tfoot>
                                                    </table>
                                                </div>
                                                <div class="rek-expand-footer">
                                                    <div class="rek-actions-inline rek-expand-export-dup">
                                                        @if ($rek->status === 'final')
                                                            @can('admin_gu.laporan.export')
                                                                <a class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                                                    href="{{ route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rek) }}">Export Excel</a>
                                                            @endcan
                                                        @endif
                                                    </div>
                                                    @if ($rek->status === 'final')
                                                        @can('admin_gu.lembar_kerja.create')
                                                            <form method="POST"
                                                                action="{{ route('unit-bisnis.admin-gu.rekomendasi.cancel', $rek) }}"
                                                                class="rek-cancel-form"
                                                                @submit.prevent="openConfirm($event.currentTarget, 'Konfirmasi Pembatalan', 'Barang akan otomatis muncul kembali di tab Pengajuan Barang. Batalkan pengajuan', @js($rek->nomor_rekomendasi), 'Ya, Batalkan', 'danger')">
                                                                @csrf
                                                                <input class="sigma-input rek-cancel-input" type="text" name="alasan" maxlength="300"
                                                                    placeholder="Alasan batal (opsional)..."
                                                                    aria-label="Alasan pembatalan">
                                                                <button class="sigma-btn sigma-btn-danger sigma-btn-sm" type="submit">
                                                                    Batalkan Pengajuan
                                                                </button>
                                                            </form>
                                                        @endcan
                                                    @else
                                                        <span class="rek-sub">Dokumen telah dibatalkan (arsip).</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr class="rek-empty-row">
                                    <td colspan="6">
                                        <x-ui.empty-state title="Belum ada riwayat pengajuan"
                                            description="Pilih barang menipis/habis pada tab Pengajuan Barang lalu klik Simpan Draft atau Simpan &amp; Selesai." />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($rekomendasis->hasPages())
                    <div class="rek-pagination">{{ $rekomendasis->links() }}</div>
                @endif
            </div>
        </section>

        <div class="sa-confirm-modal-backdrop" x-cloak x-show="confirmModal.open" x-transition.opacity
            @click.self="closeConfirm()" @keydown.escape.window="closeConfirm()" role="presentation">
            <section class="sa-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="rek-confirm-modal-title"
                @click.stop>
                <h2 id="rek-confirm-modal-title" x-text="confirmModal.title">Konfirmasi</h2>
                <p>
                    <span x-text="confirmModal.description"></span>
                    <strong x-show="confirmModal.target" x-text="confirmModal.target"></strong>?
                </p>

                <div class="sa-confirm-modal-actions">
                    <button type="button" class="btn btn-outline" @click="closeConfirm()">Batal</button>
                    <button type="button" class="btn"
                        :class="confirmModal.tone === 'danger' ? 'btn-danger' : 'btn-primary'"
                        @click="submitConfirm()" x-text="confirmModal.confirmLabel">Ya, Lanjutkan</button>
                </div>
            </section>
        </div>
    </div>
@endsection
