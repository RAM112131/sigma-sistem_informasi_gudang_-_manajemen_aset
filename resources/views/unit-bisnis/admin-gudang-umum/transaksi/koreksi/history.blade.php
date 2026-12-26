@extends('layouts.app')

@section('title', 'Riwayat Reversal — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page">
        <x-ui.page-header title="Riwayat Reversal & Perhitungan Ulang HPP" :subtitle="'Mutasi pembalik yang tercatat pada ' . $unit->nama . '.'" :back-href="route('unit-bisnis.admin-gu.transaksi.koreksi.index')" />

        <div class="gu-transaction-cards">
            @forelse ($reversals as $mutation)
                <article class="gu-transaction-card">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>{{ $mutation->referensi?->nomor_penerimaan ?? ($mutation->referensi?->nomor_pengeluaran ?? 'Reversal #' . $mutation->getKey()) }}
                            </h3>
                            <div class="gu-transaction-card-meta">
                                <span>{{ $mutation->tanggal?->format('d/m/Y') }}</span>
                                <span>{{ $mutation->creator?->name ?? 'Pengguna tidak tersedia' }}</span>
                                <span>{{ $mutation->barang?->kode }} — {{ $mutation->barang?->nama }}</span>
                            </div>
                        </div>
                        <span class="sigma-page-badge">Mutasi pembalik</span>
                    </div>
                    <div class="gu-transaction-detail-list">
                        <div class="gu-transaction-detail-row">
                            <span>Qty asal</span>
                            <span>{{ number_format((float) ($mutation->reversalOf?->qty_perubahan ?? 0), 4, ',', '.') }}</span>
                        </div>
                        <div class="gu-transaction-detail-row">
                            <span>Qty pembalik</span>
                            <span>{{ number_format((float) $mutation->qty_perubahan, 4, ',', '.') }}</span>
                        </div>
                        <div class="gu-transaction-detail-row">
                            <span>Harga satuan referensi</span>
                            <span>Rp {{ number_format((float) $mutation->harga_satuan, 2, ',', '.') }}</span>
                        </div>
                    </div>
                    <p class="gu-transaction-note">{{ $mutation->keterangan }}</p>
                </article>
            @empty
                <x-ui.empty-state title="Belum ada reversal"
                    description="Mutasi pembalik dan hasil perhitungan ulang HPP akan tercatat di sini." />
            @endforelse
        </div>

        @if ($reversals->hasPages())
            <div>{{ $reversals->links() }}</div>
        @endif
    </div>
@endsection
