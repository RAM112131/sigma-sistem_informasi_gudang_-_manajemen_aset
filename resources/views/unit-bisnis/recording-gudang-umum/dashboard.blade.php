@extends('layouts.app')

@section('title', 'Dashboard Recording GU — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Dashboard Operasional Recording GU" :subtitle="'Unit: ' . $unit->nama . ' · Laporkan aktivitas fisik dan pantau tindak lanjut Admin GU.'" :badge="$unit->nama">
            <x-slot:actions>
                @can('recording_gu.stok.read')
                    <a href="{{ route('unit-bisnis.stok.index') }}" class="sigma-btn sigma-btn-secondary">
                        Cek Stok Unit
                    </a>
                @endcan
                @canany(['recording_gu.operasional.report', 'recording_gu.pengeluaran.create'])
                    <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengeluaran']) }}"
                        class="sigma-btn sigma-btn-primary">
                        + Laporkan Pengeluaran Fisik
                    </a>
                @endcanany
            </x-slot:actions>
        </x-ui.page-header>

        <div class="sigma-stat-grid">
            @can('recording_gu.stok.read')
                <x-ui.stat-card label="Total Item Terdaftar" :value="$totalItems" tone="primary" :href="route('unit-bisnis.stok.index')"
                    hint="Lihat stok fisik &rarr;" />
                <x-ui.stat-card label="Stok di Bawah Minimum" :value="$lowStockCount" tone="warning" :href="route('unit-bisnis.stok.index', ['status' => 'critical'])"
                    hint="Perlu perhatian &rarr;" />
            @endcan
            @canany(['recording_gu.operasional.read', 'recording_gu.operasional.report', 'recording_gu.penerimaan.read',
                'recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create', 'recording_gu.pengembalian.read',
                'recording_gu.pengembalian.create'])
                <x-ui.stat-card label="Laporan Fisik Belum Selesai" :value="$pendingPhysicalReports" tone="warning" :href="route('unit-bisnis.operasional-gu.index')"
                    hint="Pantau tindak lanjut &rarr;" />
            @endcanany
            @can('recording_gu.penerimaan.read')
                <x-ui.stat-card label="Pengeluaran dari Store" :value="$incomingStorePengeluaranCount" tone="success" :href="route('unit-bisnis.recording-gu.penerimaan.index')"
                    hint="Monitoring penerimaan &rarr;" />
            @endcan
        </div>

        @canany(['recording_gu.penerimaan.read', 'recording_gu.operasional.read', 'recording_gu.operasional.report',
            'recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create', 'recording_gu.pengembalian.read',
            'recording_gu.pengembalian.create'])
            <div class="sigma-grid-2">
                @canany(['recording_gu.operasional.read', 'recording_gu.operasional.report', 'recording_gu.penerimaan.read',
                    'recording_gu.pengeluaran.read', 'recording_gu.pengeluaran.create', 'recording_gu.pengembalian.read',
                    'recording_gu.pengembalian.create'])
                    <x-ui.card title="Aktivitas Fisik" :flush="true">
                        @canany(['recording_gu.operasional.report', 'recording_gu.pengeluaran.read',
                            'recording_gu.pengeluaran.create'])
                            <div class="sigma-list-row">
                                <div class="min-w-0">
                                    <p class="font-bold">
                                        @canany(['recording_gu.operasional.report', 'recording_gu.pengeluaran.create'])
                                            Laporkan Pengeluaran Fisik
                                        @else
                                            Pantau Pengeluaran Fisik
                                        @endcanany
                                    </p>
                                    <p class="sigma-meta-line mt-1">
                                        @canany(['recording_gu.operasional.report', 'recording_gu.pengeluaran.create'])
                                            Catat barang yang diserahkan kepada divisi peminta.
                                        @else
                                            Lihat laporan barang yang diserahkan kepada divisi peminta.
                                        @endcanany
                                    </p>
                                </div>
                                <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengeluaran', 'jenis_filter' => 'pengeluaran']) }}"
                                    class="sigma-link">Buka &rarr;</a>
                            </div>
                        @endcanany
                        @canany(['recording_gu.operasional.read', 'recording_gu.operasional.report',
                            'recording_gu.penerimaan.read'])
                            <div class="sigma-list-row">
                                <div class="min-w-0">
                                    <p class="font-bold">Penerimaan Fisik</p>
                                    <p class="sigma-meta-line mt-1">Catat barang yang tiba dan hasil pemeriksaan fisik.</p>
                                </div>
                                <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'penerimaan']) }}"
                                    class="sigma-link">Buka &rarr;</a>
                            </div>
                        @endcanany
                        @canany(['recording_gu.operasional.read', 'recording_gu.operasional.report',
                            'recording_gu.pengembalian.read', 'recording_gu.pengembalian.create'])
                            <div class="sigma-list-row">
                                <div class="min-w-0">
                                    <p class="font-bold">Pengembalian Fisik</p>
                                    <p class="sigma-meta-line mt-1">Catat sisa barang beserta kondisi fisiknya.</p>
                                </div>
                                <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'pengembalian', 'jenis_filter' => 'pengembalian']) }}"
                                    class="sigma-link">Buka &rarr;</a>
                            </div>
                        @endcanany
                        @canany(['recording_gu.operasional.read', 'recording_gu.operasional.report'])
                            <div class="sigma-list-row">
                                <div class="min-w-0">
                                    <p class="font-bold">Hasil Opname Operasional</p>
                                    <p class="sigma-meta-line mt-1">Lihat atau kirim hasil hitung fisik kepada Admin GU.</p>
                                </div>
                                <a href="{{ route('unit-bisnis.operasional-gu.index', ['jenis' => 'opname', 'jenis_filter' => 'opname']) }}"
                                    class="sigma-link">Buka &rarr;</a>
                            </div>
                        @endcanany
                    </x-ui.card>
                @endcanany

                @can('recording_gu.penerimaan.read')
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
                @endcan
            </div>
        @endcanany
    </div>
@endsection
