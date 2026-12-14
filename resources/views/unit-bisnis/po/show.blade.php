@extends('layouts.app')

@section('title', 'Detail PO ' . $pembelian->nomor_po . ' — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header :title="$pembelian->nomor_po"
            :subtitle="$unit->nama . ' · Tanggal ' . ($pembelian->tanggal?->format('d/m/Y') ?? '-')"
            :backHref="route('unit-bisnis.po.index')"
            backLabel="Kembali ke Daftar PO GU">
            <x-slot:actions>
                <x-ui.status-badge :status="$pembelian->status" />
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.detail-grid :cols="3" :items="[
            ['label' => 'Tujuan Pembelian', 'value' => $pembelian->tujuan_type === 'internal_store' ? 'Internal Store' : 'External Supplier'],
            ['label' => 'Supplier / Tujuan', 'value' => $pembelian->supplier?->nama ?? $pembelian->tujuanUnitBisnis?->nama ?? '-'],
            ['label' => 'Pemohon', 'value' => $pembelian->pembuat?->name ?? '-'],
        ]" />

        @if ($pembelian->status === 'DITOLAK' && $pembelian->decision_note)
            <x-ui.alert type="danger" title="Alasan Penolakan SVP">
                <p>{{ $pembelian->decision_note }}</p>
                <div class="mt-3">
                    <a href="{{ route('unit-bisnis.po.create', ['revisi_dari_id' => $pembelian->id]) }}"
                        class="sigma-btn sigma-btn-danger sigma-btn-sm">
                        Buat Revisi PO Baru
                    </a>
                </div>
            </x-ui.alert>
        @endif

        <x-ui.card title="Rincian Barang PO" :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @foreach ($pembelian->details as $detail)
                    @php $sub = (float) $detail->qty_diminta * (float) $detail->estimasi_harga; @endphp
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <p class="font-bold">{{ $detail->barang?->nama ?? '-' }}</p>
                            <span class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ number_format((float) $detail->qty_diminta, 2, ',', '.') }} {{ $detail->barang?->satuan?->nama ?? '' }} &times; Rp {{ number_format((float) $detail->estimasi_harga, 0, ',', '.') }}</span>
                            <span class="font-bold tabular-nums text-slate-900">Rp {{ number_format($sub, 0, ',', '.') }}</span>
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
                            <th>Nama Barang</th>
                            <th class="sigma-text-right">Qty Diminta</th>
                            <th class="sigma-text-right">Est. Harga</th>
                            <th class="sigma-text-right">Subtotal Est.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pembelian->details as $detail)
                            @php $sub = (float) $detail->qty_diminta * (float) $detail->estimasi_harga; @endphp
                            <tr>
                                <td class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</td>
                                <td class="font-semibold">{{ $detail->barang?->nama ?? '-' }}</td>
                                <td class="sigma-text-right tabular-nums">{{ number_format((float) $detail->qty_diminta, 2, ',', '.') }} {{ $detail->barang?->satuan?->nama ?? '' }}</td>
                                <td class="sigma-text-right tabular-nums text-slate-600">Rp {{ number_format((float) $detail->estimasi_harga, 0, ',', '.') }}</td>
                                <td class="sigma-text-right font-bold tabular-nums">Rp {{ number_format($sub, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        @if ($pembelian->status === 'DRAFT')
            @can('submit', $pembelian)
                <form method="POST" action="{{ route('unit-bisnis.po.submit', $pembelian) }}">
                    @csrf
                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                        Ajukan Draft Ini ke SVP
                    </button>
                </form>
            @endcan
        @endif
    </div>
@endsection
