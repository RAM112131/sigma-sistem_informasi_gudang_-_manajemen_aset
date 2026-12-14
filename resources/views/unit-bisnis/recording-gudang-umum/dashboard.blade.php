@extends('layouts.app')

@section('title', 'Dashboard Recording GU — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Dashboard Operasional Recording GU" :subtitle="'Unit: ' . $unit->nama . ' · Pencatatan pengeluaran (BPB) sesuai cakupan, pemeriksaan fisik, &amp; pengajuan PO Internal Store.'" :badge="$unit->nama">
            <x-slot:actions>
                <a href="{{ route('unit-bisnis.stok.index') }}" class="sigma-btn sigma-btn-secondary">
                    Cek Stok Unit
                </a>
                @can('recording_gu.pengeluaran.create')
                    <a href="{{ route('unit-bisnis.recording-gu.pengeluaran.index') }}" class="sigma-btn sigma-btn-secondary">
                        + Catat Pengeluaran (BPB)
                    </a>
                @endcan
                <a href="{{ route('unit-bisnis.po.create') }}" class="sigma-btn sigma-btn-primary">
                    + Ajukan PO Internal Store
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="sigma-stat-grid-3">
            <x-ui.stat-card label="Total Item Terdaftar" :value="$totalItems" tone="primary" :href="route('unit-bisnis.stok.index')"
                hint="Lihat stok fisik &rarr;" />
            <x-ui.stat-card label="Stok di Bawah Minimum" :value="$lowStockCount" tone="warning" :href="route('unit-bisnis.stok.index', ['status' => 'kritis'])"
                hint="Perlu perhatian &rarr;" />
            <x-ui.stat-card label="PO Internal Store Terbaru" :value="$recentPos->count()" tone="success" :href="route('unit-bisnis.po.index')"
                hint="Lihat daftar PO &rarr;" />
        </div>

        <div class="sigma-grid-2">
            <x-ui.card title="PO ke Internal Store" :flush="true">
                <x-slot:headerActions>
                    <a href="{{ route('unit-bisnis.po.index') }}" class="sigma-link">Lihat semua &rarr;</a>
                </x-slot:headerActions>

                @forelse ($recentPos as $po)
                    <a href="{{ route('unit-bisnis.po.show', $po) }}" class="sigma-list-row">
                        <div class="min-w-0">
                            <p class="truncate font-bold">{{ $po->nomor_po }}</p>
                            <p class="sigma-meta-line mt-1">{{ $po->tanggal?->format('d/m/Y') }} &middot;
                                {{ $po->details_count }} item</p>
                        </div>
                        <x-ui.status-badge :status="$po->status" />
                    </a>
                @empty
                    <x-ui.empty-state title="Belum ada PO Internal Store" />
                @endforelse
            </x-ui.card>

            <x-ui.card title="Pengiriman dari Store" :flush="true">
                @forelse ($incomingTransfers as $trf)
                    <div class="sigma-list-row">
                        <div class="min-w-0">
                            <p class="truncate font-bold">{{ $trf->nomor_sj }}</p>
                            <p class="sigma-meta-line mt-1">{{ $trf->unitAsal?->nama }} &middot; PO
                                {{ $trf->pembelian?->nomor_po ?? '-' }}</p>
                        </div>
                        <x-ui.status-badge :status="$trf->status" />
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada pengiriman dari Store" />
                @endforelse
            </x-ui.card>
        </div>
    </div>
@endsection
