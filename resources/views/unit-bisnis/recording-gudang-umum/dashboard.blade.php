@extends('layouts.app')

@section('title', 'Dashboard Recording GU — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Dashboard Operasional Recording GU" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Pencatatan pengeluaran (BPB) sesuai cakupan, pemeriksaan fisik, &amp; pengembalian barang sisa.'" :badge="$unit->nama">
            <x-slot:actions>
                <a href="{{ route('unit-bisnis.stok.index') }}" class="sigma-btn sigma-btn-secondary">
                    Cek Stok Unit
                </a>
                @can('recording_gu.pengeluaran.create')
                    <a href="{{ route('unit-bisnis.recording-gu.pengeluaran.index') }}" class="sigma-btn sigma-btn-primary">
                        + Catat Pengeluaran (BPB)
                    </a>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <div class="sigma-stat-grid-3">
            <x-ui.stat-card label="Total Item Terdaftar" :value="$totalItems" tone="primary" :href="route('unit-bisnis.stok.index')"
                hint="Lihat stok fisik &rarr;" />
            <x-ui.stat-card label="Stok di Bawah Minimum" :value="$lowStockCount" tone="warning" :href="route('unit-bisnis.stok.index', ['status' => 'kritis'])"
                hint="Perlu perhatian &rarr;" />
            <x-ui.stat-card label="Pengeluaran dari Store" :value="$incomingStorePengeluarans->count()" tone="success" :href="route('unit-bisnis.recording-gu.penerimaan.index')"
                hint="Monitoring penerimaan &rarr;" />
        </div>

        <div class="sigma-grid-2">
            <x-ui.card title="Aktivitas Pengeluaran & Pengembalian" :flush="true">
                <div class="sigma-list-row">
                    <div class="min-w-0">
                        <p class="font-bold">Catat Pengeluaran (BPB)</p>
                        <p class="sigma-meta-line mt-1">Pencatatan pemakaian barang oleh bagian/divisi.</p>
                    </div>
                    <a href="{{ route('unit-bisnis.recording-gu.pengeluaran.index') }}" class="sigma-link">Buka &rarr;</a>
                </div>
                <div class="sigma-list-row">
                    <div class="min-w-0">
                        <p class="font-bold">Pengembalian Fisik</p>
                        <p class="sigma-meta-line mt-1">Pemeriksaan dan pencatatan barang sisa dari bagian.</p>
                    </div>
                    <a href="{{ route('unit-bisnis.recording-gu.pengembalian.index') }}" class="sigma-link">Buka &rarr;</a>
                </div>
            </x-ui.card>

            <x-ui.card title="Pengeluaran dari Store" :flush="true">
                @forelse ($incomingStorePengeluarans as $out)
                    <div class="sigma-list-row">
                        <div class="min-w-0">
                            <p class="truncate font-bold">{{ $out->nomor_pengeluaran }}</p>
                            <p class="sigma-meta-line mt-1">{{ $out->unitBisnis?->nama ?? 'Gudang Store' }} &middot;
                                {{ $out->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }} &middot;
                                {{ $out->details_count }} item</p>
                        </div>
                        <x-ui.status-badge :status="$out->status" />
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada pengeluaran dari Store" />
                @endforelse
            </x-ui.card>
        </div>
    </div>
@endsection
