@extends('layouts.app')

@section('title', 'Monitoring Penerimaan — ' . $unit->nama)

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Monitoring Penerimaan Barang Unit" :subtitle="'Tampilan read-only riwayat penerimaan fisik ' .
            $unit->nama .
            ' yang diposting oleh Admin GU (tanpa nominal harga/HPP).'" badge="Read-Only Fisik" />

        <x-ui.card :flush="true">

            <div class="sigma-mobile-list">
                @forelse ($penerimaans as $rcv)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $rcv->nomor_penerimaan }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $rcv->tanggal_penerimaan?->format('d/m/Y') ?? '-' }} &middot;
                                    {{ $rcv->supplier?->nama ?? ($rcv->sumber_penerimaan === 'transfer_store' ? 'Transfer Store' : ($rcv->sumber_penerimaan === 'store' ? 'Pengeluaran Store' : '-')) }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$rcv->status" />
                        </div>
                        <p class="sigma-meta-line">Pelaksana: <strong>{{ $rcv->pelaksanaFisik?->name ?? '-' }}</strong></p>
                        <div class="sigma-kv-box">
                            @foreach ($rcv->details as $d)
                                <span class="truncate">{{ $d->barang?->nama ?? '-' }}</span>
                                <span
                                    class="sigma-text-right font-bold tabular-nums">{{ number_format((float) $d->qty_real, 2, ',', '.') }}
                                    {{ $d->satuan?->nama ?? '' }}</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada data penerimaan" />
                @endforelse
            </div>


            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor Penerimaan</th>
                            <th>Tanggal</th>
                            <th>Sumber / Supplier</th>
                            <th>Pelaksana Fisik</th>
                            <th>Status</th>
                            <th>Rincian Item &amp; Qty Real</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($penerimaans as $rcv)
                            <tr>
                                <td class="font-bold">{{ $rcv->nomor_penerimaan }}</td>
                                <td class="tabular-nums text-slate-600">
                                    {{ $rcv->tanggal_penerimaan?->format('d/m/Y') ?? '-' }}</td>
                                <td>{{ $rcv->supplier?->nama ?? ($rcv->sumber_penerimaan === 'transfer_store' ? 'Transfer Store' : ($rcv->sumber_penerimaan === 'store' ? 'Pengeluaran Store' : '-')) }}
                                </td>
                                <td class="text-slate-600">{{ $rcv->pelaksanaFisik?->name ?? '-' }}</td>
                                <td>
                                    <x-ui.status-badge :status="$rcv->status" />
                                </td>
                                <td class="text-xs">
                                    @foreach ($rcv->details as $d)
                                        <div>{{ $d->barang?->nama ?? '-' }}: <strong
                                                class="tabular-nums">{{ number_format((float) $d->qty_real, 2, ',', '.') }}</strong>
                                            {{ $d->satuan?->nama ?? '' }}</div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state title="Belum ada data penerimaan" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($penerimaans->hasPages())
                <x-slot:footer>
                    {{ $penerimaans->links() }}
                </x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
