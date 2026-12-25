@extends('layouts.app')

@section('title', 'Dashboard Recording GU — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Dashboard Operasional Recording GU" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Laporkan aktivitas fisik dan pantau tindak lanjut Admin GU.'" :badge="$unit->nama">
            <x-slot:actions>
                <a href="{{ route('unit-bisnis.stok.index') }}" class="sigma-btn sigma-btn-secondary">
                    Cek Stok Unit
                </a>
                @can('recording_gu.operasional.report')
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengeluaran']) }}"
                        class="sigma-btn sigma-btn-primary">
                        + Laporkan Pengeluaran Fisik
                    </a>
                @endcan
            </x-slot:actions>
        </x-ui.page-header>

        <div class="sigma-stat-grid">
            <x-ui.stat-card label="Total Item Terdaftar" :value="$totalItems" tone="primary" :href="route('unit-bisnis.stok.index')"
                hint="Lihat stok fisik &rarr;" />
            <x-ui.stat-card label="Stok di Bawah Minimum" :value="$lowStockCount" tone="warning" :href="route('unit-bisnis.stok.index', ['status' => 'critical'])"
                hint="Perlu perhatian &rarr;" />
            <x-ui.stat-card label="Laporan Fisik Belum Selesai" :value="$pendingPhysicalReports" tone="warning"
                :href="route('unit-bisnis.operasional-gu.index')"
                hint="Pantau tindak lanjut &rarr;" />
            <x-ui.stat-card label="Pengeluaran dari Store" :value="$incomingStorePengeluaranCount" tone="success"
                :href="route('unit-bisnis.recording-gu.penerimaan.index')"
                hint="Monitoring penerimaan &rarr;" />
        </div>

        <div class="sigma-grid-2">
            <x-ui.card title="Laporkan Aktivitas Fisik" :flush="true">
                <div class="sigma-list-row">
                    <div class="min-w-0">
                        <p class="font-bold">Laporkan Pengeluaran Fisik</p>
                        <p class="sigma-meta-line mt-1">Catat barang yang diserahkan kepada divisi peminta.</p>
                    </div>
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengeluaran']) }}"
                        class="sigma-link">Buka &rarr;</a>
                </div>
                <div class="sigma-list-row">
                    <div class="min-w-0">
                        <p class="font-bold">Laporkan Penerimaan Fisik</p>
                        <p class="sigma-meta-line mt-1">Catat barang yang tiba dan hasil pemeriksaan fisik.</p>
                    </div>
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'penerimaan']) }}"
                        class="sigma-link">Buka &rarr;</a>
                </div>
                <div class="sigma-list-row">
                    <div class="min-w-0">
                        <p class="font-bold">Laporkan Pengembalian Fisik</p>
                        <p class="sigma-meta-line mt-1">Catat sisa barang beserta kondisi fisiknya.</p>
                    </div>
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengembalian']) }}"
                        class="sigma-link">Buka &rarr;</a>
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
