@extends('layouts.app')

@section('title', 'Approval PO GU — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Approval PO Gudang Umum"
            subtitle="Tinjau, setujui, atau tolak pengajuan Purchase Order dari seluruh unit bisnis." />

        <form method="GET" action="{{ route('svp.po.index') }}" class="sigma-filter-bar cols-4">
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                placeholder="Cari nomor PO atau supplier..." class="sigma-input">
            <select name="unit_bisnis_id" class="sigma-select">
                <option value="">Semua Unit Bisnis</option>
                @foreach ($unitBisnisList as $unit)
                    <option value="{{ $unit->id }}" @selected(($filters['unit_bisnis_id'] ?? null) === $unit->id)>{{ $unit->nama }}</option>
                @endforeach
            </select>
            <select name="status" class="sigma-select">
                <option value="">Semua Status</option>
                @foreach (['DIAJUKAN', 'DISETUJUI', 'DITOLAK', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'SELESAI', 'DRAFT'] as $status)
                    <option value="{{ $status }}" @selected(($filters['status'] ?? null) === $status)>{{ $status }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="sigma-btn sigma-btn-primary flex-1">Filter</button>
                <a href="{{ route('svp.po.index') }}" class="sigma-btn sigma-btn-secondary">Reset</a>
            </div>
        </form>

        <x-ui.card :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($purchaseOrders as $po)
                    <a href="{{ route('svp.po.show', $po) }}" class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="font-bold">{{ $po->nomor_po }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $po->unitBisnis?->nama ?? '-' }} &middot;
                                    {{ $po->tanggal?->format('d/m/Y') ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$po->status" />
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External' }}</span>
                            <span class="sigma-link">{{ $po->details_count }} item &middot; Detail &rarr;</span>
                        </div>
                    </a>
                @empty
                    <x-ui.empty-state title="Belum ada data PO"
                        description="Ubah filter pencarian untuk menampilkan PO lain." />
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
                            <th>Status</th>
                            <th>Item</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($purchaseOrders as $po)
                            <tr>
                                <td class="font-bold">{{ $po->nomor_po }}</td>
                                <td>{{ $po->unitBisnis?->nama ?? '-' }}</td>
                                <td class="tabular-nums text-slate-600">{{ $po->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                <td class="text-slate-600">
                                    {{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External' }}
                                </td>
                                <td>
                                    <x-ui.status-badge :status="$po->status" />
                                </td>
                                <td class="tabular-nums text-slate-600">{{ $po->details_count }} item</td>
                                <td class="sigma-text-right">
                                    <a href="{{ route('svp.po.show', $po) }}" class="sigma-link">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <x-ui.empty-state title="Belum ada data PO" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($purchaseOrders->hasPages())
                <x-slot:footer>
                    {{ $purchaseOrders->links() }}
                </x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
