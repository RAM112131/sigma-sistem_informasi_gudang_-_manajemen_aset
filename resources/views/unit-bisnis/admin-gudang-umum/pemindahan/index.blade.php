@extends('layouts.app')

@section('title', 'Penerimaan Barang Store — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack pb-24">
        <x-ui.page-header title="Penerimaan Barang Store" :subtitle="'Daftar pengeluaran Store yang ditujukan ke ' .
            $gudang->nama .
            ' dan menunggu penerimaan resmi Admin GU.'" :badge="$gudang->nama" />

        <x-ui.card title="Pengeluaran Store Menunggu Penerimaan"
            subtitle="Penerimaan resmi Admin GU memakai HPP snapshot dari Store." :flush="true">
            <div class="sigma-mobile-list">
                @forelse ($pendingStorePengeluarans as $out)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $out->nomor_pengeluaran }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $out->unitBisnis?->nama ?? 'Gudang Store' }} &middot;
                                    {{ $out->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge status="DIKIRIM" label="Menunggu Diterima" />
                        </div>
                        <div class="sigma-kv-box">
                            @foreach ($out->details as $detail)
                                <span class="truncate">{{ $detail->barang?->nama ?? '-' }}</span>
                                <span class="sigma-text-right font-bold tabular-nums">
                                    {{ number_format((float) $detail->qty_sisa, 2, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama ?? '' }}
                                </span>
                            @endforeach
                        </div>
                        <form method="POST"
                            action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $out) }}">
                            @csrf
                            <input type="hidden" name="tanggal_penerimaan" value="{{ now()->toDateString() }}">
                            @can('admin_gu.lembar_kerja.create')
                                <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full">
                                    Buat draft penerimaan
                                </button>
                            @endcan
                        </form>
                    </div>
                @empty
                    <x-ui.empty-state title="Tidak ada pengeluaran Store yang menunggu penerimaan" />
                @endforelse
            </div>

            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor Pengeluaran</th>
                            <th>Asal</th>
                            <th>Rincian Barang</th>
                            <th>Tanggal</th>
                            <th class="sigma-text-right">Aksi Admin GU</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pendingStorePengeluarans as $out)
                            <tr>
                                <td class="font-bold">{{ $out->nomor_pengeluaran }}</td>
                                <td>{{ $out->unitBisnis?->nama ?? '-' }}</td>
                                <td class="text-xs">
                                    @foreach ($out->details as $detail)
                                        <div>
                                            <strong>{{ $detail->barang?->nama ?? '-' }}</strong>
                                            ({{ number_format((float) $detail->qty_sisa, 2, ',', '.') }}
                                            {{ $detail->barang?->satuan?->nama ?? '' }})
                                        </div>
                                    @endforeach
                                </td>
                                <td>{{ $out->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}</td>
                                <td class="sigma-text-right">
                                    <form method="POST"
                                        action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store-queue.receive', $out) }}">
                                        @csrf
                                        <input type="hidden" name="tanggal_penerimaan"
                                            value="{{ now()->toDateString() }}">
                                        @can('admin_gu.lembar_kerja.create')
                                            <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">
                                                Buat draft penerimaan
                                            </button>
                                        @endcan
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Tidak ada pengeluaran Store yang menunggu penerimaan" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    </div>
@endsection
