@extends('layouts.app')

@section('title', 'Riwayat Stok Opname — ' . config('app.name', 'SIGMA'))
@section('mobile_title', 'Riwayat Opname')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/stok-opname/index.css')
@endpush

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',') ?: '0';
    @endphp

    <div class="stocktake-page">
        <header class="stocktake-header">
            <div>
                <h1>Riwayat Stok Opname</h1>
                <p>Daftar opname yang sudah selesai atau ditolak beserta selisih yang diproses.</p>
            </div>
        </header>

        @include('unit-bisnis.admin-gudang-umum.stok-opname._tabs', ['activeTab' => 'adjustments'])

        @forelse ($opnames as $opname)
            <section class="stocktake-panel">
                <header class="stocktake-panel-head">
                    <div>
                        <h2>{{ $opname->nomor_opname }}</h2>
                        <span class="stocktake-item-meta">
                            Periode {{ $opname->periode?->locale('id')->translatedFormat('F Y') }}
                            · {{ $opname->keputusan_at?->format('d/m/Y H:i') ?? '—' }}
                            · {{ $opname->keputusanOleh?->name ?? 'Sistem' }}
                        </span>
                    </div>
                    <x-ui.status-badge :status="$opname->status" />
                </header>

                @if ($opname->catatan_keputusan)
                    <p class="stocktake-decision-note">{{ $opname->catatan_keputusan }}</p>
                @endif

                <div class="table-responsive">
                    <table class="data-table stocktake-table">
                        <thead>
                            <tr>
                                <th>Barang</th>
                                <th class="is-num">Selisih</th>
                                <th>Tindak Lanjut</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($opname->details->filter(fn($detail) => (float) $detail->selisih_qty !== 0.0) as $detail)
                                <tr>
                                    <td>
                                        <span class="stocktake-item-name">{{ $detail->barang?->nama }}</span>
                                        <span class="stocktake-item-meta">{{ $detail->barang?->kode }}</span>
                                    </td>
                                    <td class="is-num"><strong>{{ $fmtQty($detail->selisih_qty) }}</strong></td>
                                    <td>{{ ucfirst($detail->status_tindak_lanjut) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="stocktake-muted">Seluruh barang sesuai (selisih 0).</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @empty
            <section class="stocktake-panel">
                <x-ui.empty-state title="Belum ada riwayat opname"
                    description="Keputusan dan hasil penyesuaian akan tampil di sini." />
            </section>
        @endforelse

        @if ($opnames->hasPages())
            <div class="stocktake-pagination">{{ $opnames->links() }}</div>
        @endif
    </div>
@endsection
