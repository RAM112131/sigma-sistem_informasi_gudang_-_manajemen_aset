@extends('layouts.app')

@section('title', 'Dashboard SVP — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Dashboard SVP"
            subtitle="Ringkasan persetujuan Purchase Order Gudang Umum lintas unit bisnis.">
            <x-slot:actions>
                <a href="{{ route('svp.po.index') }}" class="sigma-btn sigma-btn-primary">
                    Daftar Approval PO
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        <div class="sigma-stat-grid">
            <x-ui.stat-card label="Menunggu Approval" :value="$counts['diajukan']" tone="warning" :href="route('svp.po.index', ['status' => 'DIAJUKAN'])"
                hint="Tinjau pengajuan &rarr;" />
            <x-ui.stat-card label="Disetujui" :value="$counts['disetujui']" tone="success" :href="route('svp.po.index', ['status' => 'DISETUJUI'])" hint="Lihat arsip &rarr;" />
            <x-ui.stat-card label="Ditolak" :value="$counts['ditolak']" tone="danger" :href="route('svp.po.index', ['status' => 'DITOLAK'])"
                hint="Lihat riwayat &rarr;" />
            <x-ui.stat-card label="Total PO" :value="$counts['total']" tone="primary" :href="route('svp.po.index')" hint="Semua unit &rarr;" />
        </div>

        <x-ui.card title="PO Menunggu Persetujuan" subtitle="Antrean pengajuan terbaru dari Unit Bisnis" :flush="true">
            <x-slot:headerActions>
                <a href="{{ route('svp.po.index', ['status' => 'DIAJUKAN']) }}" class="sigma-link">
                    Lihat semua &rarr;
                </a>
            </x-slot:headerActions>

            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($pending_pos as $po)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-bold">{{ $po->nomor_po }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $po->unitBisnis?->nama ?? '-' }} &middot; {{ $po->tanggal?->format('d/m/Y') ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$po->status" />
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External Supplier' }}</span>
                            <span class="font-bold text-slate-900">{{ $po->details_count }} item</span>
                        </div>
                        <a href="{{ route('svp.po.show', $po) }}" class="sigma-btn sigma-btn-primary sigma-btn-full">
                            Tinjau PO
                        </a>
                    </div>
                @empty
                    <x-ui.empty-state title="Tidak ada PO menunggu persetujuan"
                        description="Seluruh pengajuan PO dari unit bisnis sudah ditindaklanjuti." />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor PO</th>
                            <th>Unit Bisnis</th>
                            <th>Tanggal</th>
                            <th>Tujuan</th>
                            <th>Item</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pending_pos as $po)
                            <tr>
                                <td class="font-bold">{{ $po->nomor_po }}</td>
                                <td>{{ $po->unitBisnis?->nama ?? '-' }}</td>
                                <td class="tabular-nums text-slate-600">{{ $po->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                <td class="text-slate-600">
                                    {{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External Supplier' }}
                                </td>
                                <td class="tabular-nums text-slate-600">{{ $po->details_count }} item</td>
                                <td class="sigma-text-right">
                                    <a href="{{ route('svp.po.show', $po) }}"
                                        class="sigma-btn sigma-btn-soft sigma-btn-sm">
                                        Tinjau
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state title="Tidak ada PO yang menunggu persetujuan" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
@endsection
