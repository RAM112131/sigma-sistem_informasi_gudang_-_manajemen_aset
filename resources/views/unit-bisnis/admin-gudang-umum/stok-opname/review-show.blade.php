@extends('layouts.app')

@section('title', 'Detail Opname ' . $opname->nomor_opname . ' — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Detail Opname')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
@endpush

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ',') ?: '0';
        $isPending = $opname->status === 'diajukan';
        $periodLabel = $opname->periode?->locale('id')->translatedFormat('F Y') ?? '—';
        $selisihCount = (int) ($opname->selisih_count ?? 0);
        $totalCount = (int) ($opname->details_count ?? 0);
        $dateText = $isPending
            ? $opname->diajukan_at?->format('d/m/Y H:i')
            : ($opname->keputusan_at?->format('d/m/Y H:i') ?? $opname->posted_at?->format('d/m/Y H:i'));
        $actorName = $isPending
            ? ($opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia')
            : ($opname->keputusanOleh?->name ?? $opname->approvedBy?->name ?? $opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia');
    @endphp

    <div class="stocktake-page">
        <header class="stocktake-show-header">
            <div class="stocktake-show-title">
                <a class="stocktake-back-link" href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}">
                    &larr; Kembali ke daftar pengajuan
                </a>
                <div class="stocktake-history-title">
                    <h1>{{ $periodLabel }}</h1>
                    <x-ui.status-badge :status="$opname->status" />
                </div>
                <p>
                    {{ $opname->nomor_opname }} · {{ number_format($selisihCount) }} selisih dari
                    {{ number_format($totalCount) }} barang
                    @if ($dateText)
                        · {{ $dateText }}
                    @endif
                    · {{ $actorName }}
                </p>
            </div>
            <div class="stocktake-show-head-action">
                <a class="btn btn-primary"
                    href="{{ route('unit-bisnis.admin-gu.stok-opname.export-excel', $opname) }}">
                    Unduh Excel
                </a>
            </div>
        </header>

        @if ($isPending && $driftedCount > 0)
            <x-ui.alert type="warning" title="Saldo berubah sejak snapshot">
                Ada {{ number_format($driftedCount) }} barang yang saldo sistem terkininya berbeda dari snapshot saat
                hitung fisik. Tolak pengajuan dan lakukan hitung ulang agar transaksi berjalan tidak tertimpa.
            </x-ui.alert>
        @endif

        <section class="stocktake-panel" aria-labelledby="stocktake-show-table-title">
            <form method="GET" action="{{ route('unit-bisnis.admin-gu.stok-opname.review-show', $opname) }}"
                class="stocktake-toolbar">
                <div class="stocktake-search-row">
                    <label class="sr-only" for="review-search">Cari barang</label>
                    <input id="review-search" class="stocktake-control" type="search" name="q"
                        value="{{ $filters['q'] }}" placeholder="Cari kode atau nama barang..."
                        x-data
                        @input.debounce.400ms="if ($el.value.trim() === '' || $el.value.trim().length >= 2) $el.form.requestSubmit()"
                        @search="$el.form.requestSubmit()">
                    <button type="submit" class="btn btn-primary btn-sm stocktake-search-btn">Cari</button>
                    @if ($filters['q'] !== '')
                        <a class="btn btn-outline btn-sm stocktake-reset-btn"
                            href="{{ route('unit-bisnis.admin-gu.stok-opname.review-show', ['opname' => $opname, 'scope' => $filters['scope']]) }}">
                            Reset
                        </a>
                    @endif
                </div>
                <div class="stocktake-select-row">
                    <div class="stocktake-field">
                        <label class="sr-only" for="review-scope">Filter barang</label>
                        <select id="review-scope" class="stocktake-control" name="scope"
                            onchange="this.form.requestSubmit()">
                            <option value="selisih" @selected($filters['scope'] === 'selisih')>Hanya selisih</option>
                            <option value="semua" @selected($filters['scope'] === 'semua')>Semua barang</option>
                        </select>
                    </div>
                    <div class="stocktake-field">
                        <label class="sr-only" for="review-per-page">Baris per halaman</label>
                        <select id="review-per-page" class="stocktake-control" name="per_page"
                            onchange="this.form.requestSubmit()">
                            <option value="25" @selected($filters['per_page'] === 25)>25 / hal</option>
                            <option value="50" @selected($filters['per_page'] === 50)>50 / hal</option>
                        </select>
                    </div>
                </div>
            </form>

            @if ($details->isEmpty())
                <x-ui.empty-state title="Tidak ada barang yang cocok"
                    description="Ubah kata kunci pencarian atau pilih filter Semua barang." />
            @else
                {{-- Mobile compact divider list (< 768px) --}}
                <div class="stocktake-mobile-cards" role="list" aria-label="Detail barang opname">
                    @foreach ($details as $detail)
                        @php
                            $qtySistem = (float) $detail->qty_sistem;
                            $qtyTerkini = (float) $detail->qty_terkini;
                            $selisih = round((float) $detail->selisih_qty, 4);
                            $hasDrift = $isPending && abs($qtyTerkini - $qtySistem) > 0.0001;
                            $diffClass = match (true) {
                                $selisih < -0.0001 => 'is-diff-kurang',
                                $selisih > 0.0001 => 'is-diff-lebih',
                                default => 'stocktake-muted',
                            };
                        @endphp
                        <article class="stocktake-mobile-row" role="listitem">
                            <div class="stocktake-mobile-row-head">
                                <div class="stocktake-mobile-title">
                                    <strong>{{ $detail->barang_nama }}</strong>
                                    <small>{{ $detail->barang_kode }}</small>
                                </div>
                                <strong class="stocktake-mobile-diff-num {{ $diffClass }}">
                                    {{ $selisih > 0 ? '+' : '' }}{{ $fmtQty($selisih) }}
                                </strong>
                            </div>
                            <div class="stocktake-mobile-meta-line">
                                <span>Sistem: <b>{{ $fmtQty($qtySistem) }}</b></span>
                                <span>· Fisik: <b>{{ $detail->qty_fisik !== null ? $fmtQty($detail->qty_fisik) : '—' }}</b></span>
                            </div>
                            @if ($hasDrift)
                                <span class="stocktake-pill is-warning">
                                    Saldo berubah: {{ $fmtQty($qtySistem) }} &rarr; {{ $fmtQty($qtyTerkini) }}
                                </span>
                            @endif
                            @if ($detail->alasan_selisih)
                                <span class="stocktake-item-meta">Alasan: {{ $detail->alasan_selisih }}</span>
                            @endif
                        </article>
                    @endforeach
                </div>

                {{-- Desktop table (>= 768px) --}}
                <div class="table-responsive stocktake-desktop-table">
                    <table class="data-table stocktake-table stocktake-detail-table">
                        <thead>
                            <tr>
                                <th class="is-index">No</th>
                                <th>Barang</th>
                                <th class="is-num">Sistem</th>
                                <th class="is-num">Fisik</th>
                                <th class="is-num">Selisih</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($details as $detail)
                                @php
                                    $qtySistem = (float) $detail->qty_sistem;
                                    $qtyTerkini = (float) $detail->qty_terkini;
                                    $selisih = round((float) $detail->selisih_qty, 4);
                                    $hasDrift = $isPending && abs($qtyTerkini - $qtySistem) > 0.0001;
                                    $diffClass = match (true) {
                                        $selisih < -0.0001 => 'is-diff-kurang',
                                        $selisih > 0.0001 => 'is-diff-lebih',
                                        default => 'stocktake-muted',
                                    };
                                @endphp
                                <tr>
                                    <td class="is-index">{{ ($details->firstItem() ?? 1) + $loop->index }}</td>
                                    <td>
                                        <span class="stocktake-item-name">{{ $detail->barang_nama }}</span>
                                        <span class="stocktake-item-meta">{{ $detail->barang_kode }}</span>
                                        @if ($hasDrift)
                                            <span class="stocktake-pill is-warning">
                                                Saldo berubah: {{ $fmtQty($qtySistem) }} &rarr; {{ $fmtQty($qtyTerkini) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="is-num">{{ $fmtQty($qtySistem) }}</td>
                                    <td class="is-num">{{ $detail->qty_fisik !== null ? $fmtQty($detail->qty_fisik) : '—' }}</td>
                                    <td class="is-num">
                                        <strong class="{{ $diffClass }}">
                                            {{ $selisih > 0 ? '+' : '' }}{{ $fmtQty($selisih) }}
                                        </strong>
                                    </td>
                                    <td>{{ $detail->alasan_selisih ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($details->hasPages())
                    <div class="stocktake-pagination">{{ $details->links() }}</div>
                @endif
            @endif

            @if ($isPending)
                @can('opname.adjust.approve')
                    <div class="stocktake-review-actions">
                        <form method="POST" action="{{ route('unit-bisnis.admin-gu.stok-opname.approve', $opname) }}"
                            class="stocktake-review-form">
                            @csrf
                            <input class="stocktake-control" name="catatan_keputusan" maxlength="1000"
                                placeholder="Catatan keputusan (opsional)">
                            <button class="btn btn-primary btn-sm" type="submit"
                                onclick="return confirm('Setujui dan posting seluruh selisih opname ini?')">
                                Setujui &amp; Posting
                            </button>
                        </form>
                        <form method="POST" action="{{ route('unit-bisnis.admin-gu.stok-opname.reject', $opname) }}"
                            class="stocktake-review-form">
                            @csrf
                            <input class="stocktake-control" name="catatan_keputusan" minlength="5" maxlength="1000"
                                required placeholder="Alasan penolakan (min. 5 karakter)">
                            <button class="btn btn-danger btn-sm" type="submit">Tolak</button>
                        </form>
                    </div>
                @endcan
            @elseif ($opname->catatan_keputusan)
                <p class="stocktake-decision-note">
                    <strong>Catatan keputusan:</strong> {{ $opname->catatan_keputusan }}
                </p>
            @endif
        </section>
    </div>
@endsection
