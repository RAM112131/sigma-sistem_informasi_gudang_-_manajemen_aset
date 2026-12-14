@extends('layouts.app')

@section('title', 'PO Gudang Umum — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Purchase Order Gudang Umum" :subtitle="$isRecordingGu
            ? 'Unit: ' . $unit->nama . ' · Mode Recording GU (khusus PO Internal Store).'
            : 'Unit: ' . $unit->nama . ' · Pengajuan ke Internal Store atau Supplier Eksternal (approval SVP).'" :badge="$unit->nama">
            <x-slot:actions>
                <a href="{{ route('unit-bisnis.po.create') }}" class="sigma-btn sigma-btn-primary">
                    + Buat PO Baru
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        <form method="GET" action="{{ route('unit-bisnis.po.index') }}" class="sigma-filter-bar cols-2">
            <select name="status" class="sigma-select">
                <option value="">Semua Status</option>
                @foreach (['DRAFT', 'DIAJUKAN', 'DISETUJUI', 'DITOLAK', 'DIPESAN', 'SEBAGIAN_DITERIMA', 'SELESAI'] as $opt)
                    <option value="{{ $opt }}" @selected($status === $opt)>{{ $opt }}</option>
                @endforeach
            </select>
            <div class="flex gap-2">
                <button type="submit" class="sigma-btn sigma-btn-primary flex-1">Filter</button>
                <a href="{{ route('unit-bisnis.po.index') }}" class="sigma-btn sigma-btn-secondary">Reset</a>
            </div>
        </form>

        <x-ui.card :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($purchaseOrders as $po)
                    @php $latestTransfer = $po->transfers->first(); @endphp
                    <a href="{{ route('unit-bisnis.po.show', $po) }}" class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $po->nomor_po }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $po->tanggal?->format('d/m/Y') ?? '-' }} &middot;
                                    {{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External Supplier' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$po->status" />
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ $latestTransfer ? 'SJ: ' . $latestTransfer->nomor_sj . ' (' . $latestTransfer->status . ')' : 'Belum ada transfer' }}</span>
                            <span class="sigma-link">{{ $po->details_count }} item &rarr;</span>
                        </div>
                    </a>
                @empty
                    <x-ui.empty-state title="Belum ada PO untuk unit ini"
                        description="Klik Buat PO Baru untuk mengajukan kebutuhan stok." />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor PO</th>
                            <th>Tanggal</th>
                            <th>Tujuan</th>
                            <th>Status</th>
                            <th>Transfer Store</th>
                            <th>Item</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($purchaseOrders as $po)
                            @php $latestTransfer = $po->transfers->first(); @endphp
                            <tr>
                                <td class="font-bold">{{ $po->nomor_po }}</td>
                                <td class="tabular-nums text-slate-600">{{ $po->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                <td>{{ $po->tujuan_type === 'internal_store' ? 'Internal Store' : $po->supplier?->nama ?? 'External Supplier' }}
                                </td>
                                <td>
                                    <x-ui.status-badge :status="$po->status" />
                                </td>
                                <td class="text-xs text-slate-600">
                                    @if ($latestTransfer)
                                        {{ $latestTransfer->nomor_sj }} ({{ $latestTransfer->status }})
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="tabular-nums text-slate-600">{{ $po->details_count }} item</td>
                                <td class="sigma-text-right">
                                    <a href="{{ route('unit-bisnis.po.show', $po) }}" class="sigma-link">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7">
                                    <x-ui.empty-state title="Belum ada PO untuk unit ini" />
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
