@extends('layouts.app')

@section('title', 'Stok Opname — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Stok Opname')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
@endpush

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0';
        $fmtInputQty = static function (mixed $v): string {
            if ($v === null || $v === '') {
                return '';
            }
            $formatted = rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');

            return str_replace('.', ',', $formatted === '' ? '0' : $formatted);
        };
        $isEditable = (bool) ($isEditable ?? (!$opname || in_array($opname->status, ['draft', 'ditolak'], true)));
        $isCurrentPeriod = (bool) ($isCurrentPeriod ?? true);

        $rowsConfig = [];
        foreach ($items->values() as $idx => $item) {
            $barang = $item['barang'];
            $oldQty = old("items.{$idx}.qty_fisik");
            $rawQty = $oldQty !== null ? (string) $oldQty : $fmtInputQty($item['qty_fisik']);
            $rowsConfig[] = [
                'barang_id' => (int) $barang->id,
                'saldo_sistem' => (float) $item['saldo_sistem'],
                'hpp' => (float) ($barang->unit_stok_hpp ?? 0),
                'raw_qty' => $rawQty,
                'status' => (string) $item['status'],
                'catatan' => (string) old("items.{$idx}.catatan", $item['catatan']),
            ];
        }

        $opnamePageConfig = [
            'isEditable' => $isEditable,
            'metrics' => $metrics,
            'rows' => $rowsConfig,
        ];
    @endphp

    <div class="stocktake-page" x-data="stokOpnamePage(@js($opnamePageConfig))">
        <header class="stocktake-header">
            <div>
                <h1>Stok Opname</h1>
            </div>
        </header>

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'input'])

        @if ($errors->any())
            <x-ui.alert type="danger" title="Data opname belum dapat disimpan">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if (!$opname && !$isCurrentPeriod)
            <x-ui.alert type="info" title="Periode sudah lewat">
                Tidak ada opname pada periode ini. Pencatatan opname baru hanya dapat dibuat untuk bulan berjalan.
            </x-ui.alert>
        @elseif ($opname && $opname->status === 'ditolak' && $opname->catatan_keputusan)
            <x-ui.alert type="warning" title="Ditolak">
                {{ $opname->catatan_keputusan }}
            </x-ui.alert>
        @endif

        <section class="stocktake-kpis" aria-label="Ringkasan stok opname">
            <article class="stocktake-kpi is-neutral">
                <span class="stocktake-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="m12 3 9 5-9 5-9-5 9-5Z" />
                        <path d="m3 12 9 5 9-5M3 16l9 5 9-5" />
                    </svg>
                </span>
                <span class="stocktake-kpi-label">Total Barang</span>
                <strong class="stocktake-kpi-value" x-text="liveMetrics.total">{{ number_format($metrics['total']) }}</strong>
            </article>
            <article class="stocktake-kpi is-success">
                <span class="stocktake-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="m9 12 2 2 4-4" />
                        <circle cx="12" cy="12" r="9" />
                    </svg>
                </span>
                <span class="stocktake-kpi-label">Sudah Dihitung</span>
                <strong class="stocktake-kpi-value" x-text="liveMetrics.dihitung">{{ number_format($metrics['dihitung']) }}</strong>
            </article>
            <article class="stocktake-kpi is-danger">
                <span class="stocktake-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="12" r="9" />
                        <path d="M12 8v4m0 4h.01" />
                    </svg>
                </span>
                <span class="stocktake-kpi-label">Belum Dihitung</span>
                <strong class="stocktake-kpi-value" x-text="liveMetrics.belum">{{ number_format($metrics['belum']) }}</strong>
            </article>
            <article class="stocktake-kpi is-warning">
                <span class="stocktake-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 5v14m0 0-5-5m5 5 5-5" />
                    </svg>
                </span>
                <span class="stocktake-kpi-label">Selisih Kurang</span>
                <strong class="stocktake-kpi-value" x-text="liveMetrics.kurang">{{ number_format($metrics['kurang']) }}</strong>
            </article>
            <article class="stocktake-kpi is-primary">
                <span class="stocktake-kpi-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 19V5m0 0-5 5m5-5 5 5" />
                    </svg>
                </span>
                <span class="stocktake-kpi-label">Selisih Lebih</span>
                <strong class="stocktake-kpi-value" x-text="liveMetrics.lebih">{{ number_format($metrics['lebih']) }}</strong>
            </article>
        </section>

        <section class="stocktake-panel">
            <form method="GET" action="{{ route('unit-bisnis.admin-gu.stok-opname.index') }}" class="stocktake-toolbar">
                <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">
                <div class="stocktake-search-row">
                    <label class="sr-only" for="stocktake-search">Cari barang</label>
                    <input id="stocktake-search" class="stocktake-control" type="search" name="q"
                        value="{{ $filters['q'] }}" placeholder="Cari kode atau nama barang..."
                        @input.debounce.450ms="if (!hasUnsavedChanges && ($el.value.trim() === '' || $el.value.trim().length >= 2)) $el.form.requestSubmit()"
                        @search="if (!hasUnsavedChanges) $el.form.requestSubmit()">
                    <button class="btn btn-primary btn-sm stocktake-search-btn" type="submit">Cari</button>
                    @if ($filters['q'] !== '' || $filters['status'] !== 'semua')
                        <a class="btn btn-outline btn-sm stocktake-reset-btn"
                            href="{{ route('unit-bisnis.admin-gu.stok-opname.index', ['periode' => $period]) }}"
                            aria-label="Reset filter">Reset</a>
                    @endif
                </div>
                <div class="stocktake-select-row">
                    <div class="stocktake-field">
                        <label class="sr-only" for="stocktake-period">Periode</label>
                        <input id="stocktake-period" class="stocktake-control" type="month" name="periode"
                            value="{{ $period }}"
                            min="{{ now()->startOfMonth()->subMonthsNoOverflow(11)->format('Y-m') }}"
                            max="{{ now()->startOfMonth()->format('Y-m') }}"
                            onchange="if (this.value) this.form.requestSubmit()">
                    </div>
                    <div class="stocktake-field">
                        <label class="sr-only" for="stocktake-status">Status hitung</label>
                        <select id="stocktake-status" class="stocktake-control" name="status"
                            onchange="this.form.requestSubmit()">
                            @foreach (['semua' => 'Semua status', 'belum' => 'Belum dihitung', 'sesuai' => 'Sesuai', 'kurang' => 'Selisih kurang', 'lebih' => 'Selisih lebih'] as $value => $label)
                                <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </form>

            @if ($items->isEmpty())
                <x-ui.empty-state title="Tidak ada barang yang cocok"
                    description="Ubah filter pencarian atau pastikan barang aktif tersedia pada unit ini." />
            @else
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.stok-opname.draft') }}"
                    @submit="if (hasInvalidQty) { $event.preventDefault(); alert('Periksa kembali angka Qty Fisik yang tidak valid.'); }">
                    @csrf
                    <input type="hidden" name="periode" value="{{ $period }}">
                    <input type="hidden" name="status" value="{{ $filters['status'] }}">
                    <input type="hidden" name="q" value="{{ $filters['q'] }}">
                    <input type="hidden" name="per_page" value="{{ $filters['per_page'] }}">

                    {{-- Canonical submission fields (single source of truth for both mobile & desktop) --}}
                    @foreach ($items->values() as $index => $item)
                        <input type="hidden" name="items[{{ $index }}][barang_id]"
                            value="{{ $item['barang']->id }}">
                        <input type="hidden" name="items[{{ $index }}][qty_fisik]"
                            :value="canonicalQty(rows[{{ $index }}])">
                        <input type="hidden" name="items[{{ $index }}][catatan]"
                            :value="rows[{{ $index }}].catatan">
                    @endforeach

                    {{-- Mobile compact list (< 960px) --}}
                    <div class="stocktake-mobile-list" role="list" aria-label="Daftar barang opname">
                        @foreach ($items->values() as $index => $item)
                            @php $barang = $item['barang']; @endphp
                            <article class="stocktake-mobile-item" role="listitem">
                                <div class="stocktake-mobile-head">
                                    <div class="stocktake-mobile-title">
                                        <strong>{{ $barang->nama }}</strong>
                                        <small>{{ $barang->kode }} · {{ $barang->satuan?->nama }} · Sistem:
                                            <b>{{ $fmtQty($item['saldo_sistem']) }}</b></small>
                                    </div>
                                    <span class="stocktake-pill"
                                        :class="rowStatusClass(rows[{{ $index }}])"
                                        x-text="rowStatusLabel(rows[{{ $index }}])">{{ ucfirst($item['status']) }}</span>
                                </div>

                                <div class="stocktake-mobile-controls">
                                    <label class="sr-only" for="mobile-physical-{{ $barang->id }}">
                                        Qty fisik {{ $barang->nama }}
                                    </label>
                                    <input id="mobile-physical-{{ $barang->id }}"
                                        class="stocktake-control stocktake-mobile-qty"
                                        type="text" inputmode="decimal" autocomplete="off"
                                        x-model="rows[{{ $index }}].rawQty"
                                        placeholder="Fisik" @disabled(!$isEditable)>
                                    @if ($isEditable)
                                        <button type="button" class="stocktake-match-btn"
                                            @click="setMatch({{ $index }})"
                                            aria-label="Samakan {{ $barang->nama }} dengan saldo sistem {{ $fmtQty($item['saldo_sistem']) }}">
                                            Sesuai
                                        </button>
                                    @endif
                                    <button type="button" class="stocktake-note-toggle"
                                        :class="{ 'is-filled': (rows[{{ $index }}].catatan || '').trim() !== '', 'is-open': shouldShowNote(rows[{{ $index }}]) }"
                                        @click="toggleNote({{ $index }})"
                                        :aria-expanded="shouldShowNote(rows[{{ $index }}]).toString()"
                                        aria-label="Catatan untuk {{ $barang->nama }}"
                                        title="Catatan selisih">
                                        <svg viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />
                                        </svg>
                                    </button>
                                </div>

                                <div class="stocktake-mobile-diff"
                                    x-show="rowDiff(rows[{{ $index }}]) !== null && rowDiff(rows[{{ $index }}]) !== 0"
                                    x-cloak>
                                    <span>Selisih:
                                        <strong x-text="formatQty(rowDiff(rows[{{ $index }}]))"></strong>
                                    </span>
                                    <span x-text="formatRupiah(rowDiffValue(rows[{{ $index }}]))"></span>
                                </div>

                                <div class="stocktake-mobile-note-wrap"
                                    x-show="shouldShowNote(rows[{{ $index }}])" x-cloak>
                                    <label class="sr-only" for="mobile-reason-{{ $barang->id }}">
                                        Catatan {{ $barang->nama }}
                                    </label>
                                    <input id="mobile-reason-{{ $barang->id }}" class="stocktake-control"
                                        :class="{ 'is-required-empty': missingReason(rows[{{ $index }}]) }"
                                        type="text" x-model="rows[{{ $index }}].catatan"
                                        maxlength="1000"
                                        :placeholder="needsReason(rows[{{ $index }}]) ? 'Wajib isi alasan selisih' : 'Catatan (opsional)'"
                                        @disabled(!$isEditable)>
                                    <span class="stocktake-note-hint"
                                        x-show="missingReason(rows[{{ $index }}])" x-cloak>
                                        Wajib diisi karena ada selisih.
                                    </span>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    {{-- Desktop table (>= 960px) --}}
                    <div class="table-responsive stocktake-table-wrap">
                        <table class="data-table stocktake-table">
                            <thead>
                                <tr>
                                    <th class="is-index">No</th>
                                    <th>Barang</th>
                                    <th class="is-num">Sistem</th>
                                    <th class="is-input">Qty Fisik</th>
                                    <th class="is-num">Selisih</th>
                                    <th class="is-note">Catatan</th>
                                    <th class="is-status">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($items->values() as $index => $item)
                                    @php $barang = $item['barang']; @endphp
                                    <tr>
                                        <td class="is-index">{{ ($items->firstItem() ?? 1) + $loop->index }}</td>
                                        <td>
                                            <span class="stocktake-item-name">{{ $barang->nama }}</span>
                                            <span class="stocktake-item-meta">{{ $barang->kode }} ·
                                                {{ $barang->satuan?->nama }}</span>
                                        </td>
                                        <td class="is-num">{{ $fmtQty($item['saldo_sistem']) }}</td>
                                        <td class="is-input">
                                            <div class="stocktake-qty-group is-compact">
                                                <input class="stocktake-control is-compact" type="text"
                                                    inputmode="decimal" autocomplete="off"
                                                    aria-label="Qty fisik {{ $barang->nama }}"
                                                    x-model="rows[{{ $index }}].rawQty"
                                                    placeholder="—" @disabled(!$isEditable)>
                                                @if ($isEditable)
                                                    <button type="button" class="stocktake-match-btn is-compact"
                                                        @click="setMatch({{ $index }})"
                                                        title="Isi sama dengan saldo sistem ({{ $fmtQty($item['saldo_sistem']) }})">
                                                        Sesuai
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="is-num">
                                            <template x-if="rowDiff(rows[{{ $index }}]) !== null">
                                                <div>
                                                    <strong x-text="formatQty(rowDiff(rows[{{ $index }}]))"></strong>
                                                    <span class="stocktake-item-meta"
                                                        x-show="rowDiff(rows[{{ $index }}]) !== 0"
                                                        x-text="formatRupiah(rowDiffValue(rows[{{ $index }}]))"></span>
                                                </div>
                                            </template>
                                            <template x-if="rowDiff(rows[{{ $index }}]) === null">
                                                <span class="stocktake-muted">—</span>
                                            </template>
                                        </td>
                                        <td class="is-note">
                                            <input class="stocktake-control is-compact"
                                                :class="{ 'is-required-empty': missingReason(rows[{{ $index }}]) }"
                                                type="text"
                                                aria-label="Catatan {{ $barang->nama }}"
                                                x-model="rows[{{ $index }}].catatan"
                                                maxlength="1000"
                                                :placeholder="needsReason(rows[{{ $index }}]) ? 'Wajib isi alasan selisih' : 'Catatan (opsional)'"
                                                @disabled(!$isEditable)>
                                        </td>
                                        <td class="is-status">
                                            <span class="stocktake-pill"
                                                :class="rowStatusClass(rows[{{ $index }}])"
                                                x-text="rowStatusLabel(rows[{{ $index }}])">{{ ucfirst($item['status']) }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if ($items->hasPages())
                        <div class="stocktake-pagination">{{ $items->links() }}</div>
                    @endif

                    @if ($isEditable)
                        <div class="stocktake-footer-actions">
                            <span class="stocktake-unsaved-badge" x-show="hasUnsavedChanges" x-cloak>
                                Perubahan belum disimpan
                            </span>
                            <div class="stocktake-footer-btns">
                                <button class="btn btn-outline" type="submit"
                                    formaction="{{ route('unit-bisnis.admin-gu.stok-opname.draft') }}">
                                    Simpan Draf
                                </button>
                                <button class="btn btn-primary" type="submit"
                                    formaction="{{ route('unit-bisnis.admin-gu.stok-opname.submit') }}">
                                    Selesaikan / Ajukan
                                </button>
                            </div>
                        </div>
                    @endif
                </form>
            @endif
        </section>
    </div>
@endsection
