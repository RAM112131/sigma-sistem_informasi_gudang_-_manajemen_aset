@extends('layouts.app')

@section('title', 'Detail Transfer ' . $transfer->nomor_sj . ' — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header :title="$transfer->nomor_sj" :subtitle="($transfer->unitAsal?->nama ?? '-') .
            ' → ' .
            ($transfer->unitTujuan?->nama ?? '-') .
            ' · PO ' .
            ($transfer->pembelian?->nomor_po ?? '-')" :backHref="route('store.pengeluaran.index', ['tab' => 'histori'])" backLabel="Kembali ke Histori & Transfer">
            <x-slot:actions>
                <x-ui.status-badge :status="$transfer->status" />
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.detail-grid :cols="4" :items="[
            ['label' => 'Unit Asal', 'value' => $transfer->unitAsal?->nama ?? '-'],
            ['label' => 'Unit Tujuan', 'value' => $transfer->unitTujuan?->nama ?? '-'],
            ['label' => 'Tanggal Kirim', 'value' => $transfer->tanggal?->format('d/m/Y') ?? '-'],
            ['label' => 'Pengirim / Supir', 'value' => $transfer->supir_pengantar ?: $transfer->pengirim?->name ?? '-'],
        ]" />

        @if (in_array(strtoupper((string) $transfer->status), ['DRAFT', 'DISIAPKAN'], true))
            <x-ui.card title="Proses Persiapan &amp; Pengiriman Transfer (PRD v0.7)"
                subtitle="Stok Store baru berkurang dan HPP snapshot dikunci saat status berubah menjadi DIKIRIM.">
                <div class="flex flex-wrap items-center gap-3">
                    @if (strtoupper((string) $transfer->status) === 'DRAFT')
                        <form method="POST" action="{{ route('store.transfer.prepare', $transfer) }}">
                            @csrf
                            <button type="submit" class="sigma-btn sigma-btn-secondary">
                                1. Tandai Barang Disiapkan
                            </button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('store.transfer.dispatch', $transfer) }}"
                        class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="text" name="supir_pengantar" value="{{ $transfer->supir_pengantar }}"
                            placeholder="Nama supir / kurir (opsional)" class="sigma-input">
                        <button type="submit" class="sigma-btn sigma-btn-primary">
                            {{ strtoupper((string) $transfer->status) === 'DRAFT' ? '2. ' : '' }}Kirim Transfer &amp; Potong
                            Stok Store
                        </button>
                    </form>
                </div>
            </x-ui.card>
        @endif

        <x-ui.card title="Rincian Barang Transfer" :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @foreach ($transfer->details as $detail)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold">{{ $detail->barang?->nama ?? '-' }}</p>
                            <span class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</span>
                        </div>
                        <div class="sigma-kv-box">
                            <span>Kirim: <strong>{{ number_format((float) $detail->qty_dikirim, 2, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama ?? '' }}</strong></span>
                            <span class="sigma-text-right">Terima:
                                <strong>{{ number_format((float) $detail->qty_diterima, 2, ',', '.') }}</strong></span>
                            <span>Snapshot HPP: Rp
                                {{ number_format((float) $detail->hpp_asal_snapshot, 0, ',', '.') }}</span>
                            <span class="sigma-text-right font-bold">Rp
                                {{ number_format((float) $detail->qty_dikirim * (float) $detail->hpp_asal_snapshot, 0, ',', '.') }}</span>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Barang</th>
                            <th class="sigma-text-right">Qty Kirim</th>
                            <th class="sigma-text-right">Qty Terima</th>
                            <th class="sigma-text-right">Snapshot HPP Store</th>
                            <th class="sigma-text-right">Subtotal Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($transfer->details as $detail)
                            <tr>
                                <td class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</td>
                                <td class="font-semibold">{{ $detail->barang?->nama ?? '-' }}</td>
                                <td class="sigma-text-right tabular-nums">
                                    {{ number_format((float) $detail->qty_dikirim, 2, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama ?? '' }}</td>
                                <td class="sigma-text-right tabular-nums text-slate-600">
                                    {{ number_format((float) $detail->qty_diterima, 2, ',', '.') }}</td>
                                <td class="sigma-text-right tabular-nums text-slate-600">Rp
                                    {{ number_format((float) $detail->hpp_asal_snapshot, 0, ',', '.') }}</td>
                                <td class="sigma-text-right font-bold tabular-nums">Rp
                                    {{ number_format((float) $detail->qty_dikirim * (float) $detail->hpp_asal_snapshot, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
@endsection
