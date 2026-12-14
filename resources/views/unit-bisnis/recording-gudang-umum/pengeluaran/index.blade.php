@extends('layouts.app')

@section('title', 'Monitoring Pengeluaran — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Monitoring Pengeluaran Barang Unit" :subtitle="'Tampilan read-only pengeluaran harian ' .
            $unit->nama .
            ' yang dicatat oleh Admin GU (tanpa nominal HPP).'" badge="Read-Only Fisik" />

        <x-ui.card :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($pengeluarans as $bpb)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $bpb->nomor_pengeluaran }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $bpb->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }} &middot; Pelaksana:
                                    {{ $bpb->pelaksanaFisik?->name ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$bpb->status" />
                        </div>
                        <div class="sigma-kv-box">
                            @foreach ($bpb->details as $d)
                                <span class="truncate">{{ $d->barang?->nama ?? '-' }}
                                    ({{ $d->divisiPeminta?->nama ?? '-' }})</span>
                                <span
                                    class="sigma-text-right font-bold tabular-nums">{{ number_format((float) $d->qty, 2, ',', '.') }}
                                    {{ $d->satuan?->nama ?? '' }}</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada data pengeluaran" />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor Pengeluaran</th>
                            <th>Tanggal</th>
                            <th>Pelaksana Fisik</th>
                            <th>Status</th>
                            <th>Rincian Item, Penerima &amp; Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pengeluarans as $bpb)
                            <tr>
                                <td class="font-bold">{{ $bpb->nomor_pengeluaran }}</td>
                                <td class="tabular-nums text-slate-600">
                                    {{ $bpb->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}</td>
                                <td class="text-slate-600">{{ $bpb->pelaksanaFisik?->name ?? '-' }}</td>
                                <td>
                                    <x-ui.status-badge :status="$bpb->status" />
                                </td>
                                <td class="text-xs">
                                    @foreach ($bpb->details as $d)
                                        <div>{{ $d->barang?->nama ?? '-' }} ({{ $d->divisiPeminta?->nama ?? '-' }}):
                                            <strong
                                                class="tabular-nums">{{ number_format((float) $d->qty, 2, ',', '.') }}</strong>
                                            {{ $d->satuan?->nama ?? '' }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Belum ada data pengeluaran" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($pengeluarans->hasPages())
                <x-slot:footer>
                    {{ $pengeluarans->links() }}
                </x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
