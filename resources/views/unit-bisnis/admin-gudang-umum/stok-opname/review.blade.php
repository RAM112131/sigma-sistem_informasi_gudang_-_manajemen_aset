@extends('layouts.app')

@section('title', 'Pengajuan Stok Opname — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Pengajuan Opname')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
@endpush

@section('content')
    <div class="stocktake-page">
        <header class="stocktake-header">
            <div>
                <h1>Pengajuan &amp; Riwayat Opname</h1>
                <p>Pilih periode untuk melihat detail barang atau unduh Excel pengajuan.</p>
            </div>
        </header>

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'review'])

        <section class="stocktake-panel" aria-labelledby="stocktake-review-title">
            <header class="stocktake-panel-head">
                <h2 id="stocktake-review-title">Daftar Periode Opname</h2>
                <span class="stocktake-pill is-primary">{{ number_format($opnames->total()) }} periode</span>
            </header>

            @if ($opnames->isEmpty())
                <x-ui.empty-state title="Belum ada pengajuan atau riwayat opname"
                    description="Pengajuan aktif dan hasil opname yang sudah selesai akan tampil di sini." />
            @else
                {{-- Mobile compact divider list (< 768px) --}}
                <div class="stocktake-mobile-cards" role="list" aria-label="Daftar periode opname">
                    @foreach ($opnames as $opname)
                        @php
                            $isPending = $opname->status === 'diajukan';
                            $selisihCount = (int) ($opname->selisih_count ?? 0);
                            $totalCount = (int) ($opname->details_count ?? 0);
                            $periodLabel = $opname->periode?->locale('id')->translatedFormat('F Y') ?? '—';
                            $dateText = $isPending
                                ? $opname->diajukan_at?->format('d/m/Y H:i')
                                : ($opname->keputusan_at?->format('d/m/Y H:i') ?? $opname->posted_at?->format('d/m/Y H:i'));
                            $actorName = $isPending
                                ? ($opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia')
                                : ($opname->keputusanOleh?->name ?? $opname->approvedBy?->name ?? $opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia');
                        @endphp
                        <article class="stocktake-mobile-row" role="listitem">
                            <div class="stocktake-mobile-row-head">
                                <div class="stocktake-mobile-title">
                                    <strong>{{ $periodLabel }}</strong>
                                    <small>{{ $opname->nomor_opname }}</small>
                                </div>
                                <x-ui.status-badge :status="$opname->status" />
                            </div>

                            <div class="stocktake-mobile-meta-line">
                                <span class="{{ $selisihCount > 0 ? 'is-diff-kurang' : 'stocktake-meta-ok' }}">
                                    {{ $selisihCount === 0 ? 'Sesuai' : number_format($selisihCount) . ' selisih' }}
                                </span>
                                <span>· {{ number_format($totalCount) }} barang</span>
                                @if ($dateText)
                                    <span>· {{ $dateText }}</span>
                                @endif
                            </div>
                            <span class="stocktake-item-meta">{{ $actorName }}</span>

                            <div class="stocktake-mobile-row-actions">
                                <a class="btn btn-outline"
                                    href="{{ route('unit-bisnis.admin-gu.stok-opname.review-show', $opname) }}">
                                    Detail
                                </a>
                                <a class="btn btn-primary"
                                    href="{{ route('unit-bisnis.admin-gu.stok-opname.export-excel', $opname) }}">
                                    Unduh Excel
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>

                {{-- Desktop table (>= 768px) --}}
                <div class="table-responsive stocktake-desktop-table">
                    <table class="data-table stocktake-table stocktake-list-table">
                        <thead>
                            <tr>
                                <th class="is-index">No</th>
                                <th>Periode</th>
                                <th>Ringkasan</th>
                                <th class="is-status">Status</th>
                                <th>Tanggal &amp; Petugas</th>
                                <th class="is-actions">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($opnames as $opname)
                                @php
                                    $isPending = $opname->status === 'diajukan';
                                    $selisihCount = (int) ($opname->selisih_count ?? 0);
                                    $totalCount = (int) ($opname->details_count ?? 0);
                                    $periodLabel = $opname->periode?->locale('id')->translatedFormat('F Y') ?? '—';
                                    $dateText = $isPending
                                        ? $opname->diajukan_at?->format('d/m/Y H:i')
                                        : ($opname->keputusan_at?->format('d/m/Y H:i') ?? $opname->posted_at?->format('d/m/Y H:i'));
                                    $actorName = $isPending
                                        ? ($opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia')
                                        : ($opname->keputusanOleh?->name ?? $opname->approvedBy?->name ?? $opname->dibuatOleh?->name ?? 'Pengguna tidak tersedia');
                                @endphp
                                <tr>
                                    <td class="is-index">{{ ($opnames->firstItem() ?? 1) + $loop->index }}</td>
                                    <td>
                                        <span class="stocktake-item-name">{{ $periodLabel }}</span>
                                        <span class="stocktake-item-meta">{{ $opname->nomor_opname }}</span>
                                    </td>
                                    <td>
                                        <span class="{{ $selisihCount > 0 ? 'is-diff-kurang' : 'stocktake-item-name' }}">
                                            {{ $selisihCount === 0 ? 'Sesuai' : number_format($selisihCount) . ' selisih' }}
                                        </span>
                                        <span class="stocktake-item-meta">{{ number_format($totalCount) }} barang</span>
                                    </td>
                                    <td class="is-status">
                                        <x-ui.status-badge :status="$opname->status" />
                                    </td>
                                    <td>
                                        <span class="stocktake-item-name">{{ $actorName }}</span>
                                        <span class="stocktake-item-meta">{{ $dateText ?: '—' }}</span>
                                    </td>
                                    <td class="is-actions">
                                        <div class="stocktake-row-actions">
                                            <a class="btn btn-outline btn-sm"
                                                href="{{ route('unit-bisnis.admin-gu.stok-opname.review-show', $opname) }}">
                                                Detail
                                            </a>
                                            <a class="btn btn-primary btn-sm"
                                                href="{{ route('unit-bisnis.admin-gu.stok-opname.export-excel', $opname) }}">
                                                Unduh Excel
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($opnames->hasPages())
                    <div class="stocktake-pagination">{{ $opnames->links() }}</div>
                @endif
            @endif
        </section>
    </div>
@endsection
