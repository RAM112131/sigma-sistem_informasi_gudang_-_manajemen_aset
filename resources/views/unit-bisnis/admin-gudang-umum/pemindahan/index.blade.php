@extends('layouts.app')

@section('title', 'Status Kiriman Store — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack pb-24">
        <x-ui.page-header title="Status Kiriman Store" :subtitle="'Pantau kiriman barang dari Gudang Store menuju ' . $gudang->nama . '.'" :badge="$gudang->nama" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Penerimaan belum dapat disimpan">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card>
            <div class="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h2 class="sigma-card-title">Daftar Kiriman</h2>
                    <p class="sigma-card-subtitle">Gudang tujuan: {{ $gudang->nama }}</p>
                </div>
                <form method="GET" action="{{ route($listingRoute) }}" class="flex flex-wrap items-end gap-2">
                    <div>
                        <label for="status" class="sigma-label">Status kiriman</label>
                        <select id="status" name="status" class="sigma-select">
                            <option value="dikirim" @selected($status === 'dikirim')>Dalam Perjalanan</option>
                            <option value="diterima" @selected($status === 'diterima')>Telah Diterima</option>
                        </select>
                    </div>
                    <button type="submit" class="sigma-btn sigma-btn-primary">Tampilkan</button>
                </form>
            </div>
        </x-ui.card>

        @if (isset($v07Transfers) && $v07Transfers->isNotEmpty())
            <x-ui.card title="Transfer Stok Store (PO Internal Store Disetujui SVP)"
                subtitle="Penerimaan resmi Admin GU memakai HPP snapshot dari Tamanhati Store." :flush="true">
                {{-- Mobile Cards --}}
                <div class="sigma-mobile-list">
                    @foreach ($v07Transfers as $trf)
                        <div class="sigma-mobile-item sigma-stack-sm">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold">{{ $trf->nomor_sj }}</p>
                                    <p class="sigma-meta-line mt-1">PO {{ $trf->pembelian?->nomor_po ?? '-' }} &middot;
                                        {{ $trf->unitAsal?->nama ?? '-' }}</p>
                                </div>
                                <x-ui.status-badge :status="$trf->status" />
                            </div>
                            @if ($trf->status === 'DIKIRIM')
                                <form method="POST"
                                    action="{{ route('unit-bisnis.admin-gu.lembar-kerja.transfer.receive', $trf) }}">
                                    @csrf
                                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full">
                                        Terima &amp; Post ke HPP
                                    </button>
                                </form>
                            @endif
                        </div>
                    @endforeach
                </div>

                {{-- Desktop Table --}}
                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>Nomor SJ</th>
                                <th>PO</th>
                                <th>Asal</th>
                                <th>Status</th>
                                <th class="sigma-text-right">Aksi Admin GU</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($v07Transfers as $trf)
                                <tr>
                                    <td class="font-bold">{{ $trf->nomor_sj }}</td>
                                    <td>{{ $trf->pembelian?->nomor_po ?? '-' }}</td>
                                    <td>{{ $trf->unitAsal?->nama ?? '-' }}</td>
                                    <td>
                                        <x-ui.status-badge :status="$trf->status" />
                                    </td>
                                    <td class="sigma-text-right">
                                        @if ($trf->status === 'DIKIRIM')
                                            <form method="POST"
                                                action="{{ route('unit-bisnis.admin-gu.lembar-kerja.transfer.receive', $trf) }}">
                                                @csrf
                                                <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">
                                                    Terima &amp; Post ke HPP
                                                </button>
                                            </form>
                                        @else
                                            <x-ui.status-badge status="DITERIMA" label="Sudah Diterima" />
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>
        @endif

        @unless ($canConfirmReceipt)
            <x-ui.alert type="info">
                Penerimaan transfer Store ke Gudang Umum diposting secara resmi oleh Admin GU melalui halaman Lembar Kerja
                Harian atau tombol Terima di atas.
            </x-ui.alert>
        @endunless

        <x-ui.card :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($transfers as $transfer)
                    @php
                        $statusUpper = strtoupper((string) $transfer->status);
                    @endphp
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $transfer->nomor_sj }}</p>
                                <p class="sigma-meta-line mt-1">{{ $transfer->unitAsal?->nama ?? 'Gudang Store' }} &middot;
                                    PO {{ $transfer->pembelian?->nomor_po ?? 'Langsung' }}</p>
                            </div>
                            <x-ui.status-badge :status="$statusUpper === 'DITERIMA' ? 'DITERIMA' : 'DIKIRIM'" :label="$statusUpper === 'DITERIMA' ? 'Telah Diterima' : 'Dalam Perjalanan'" />
                        </div>
                        <div class="sigma-kv-box">
                            @foreach ($transfer->details as $detail)
                                <span class="truncate">{{ $detail->barang?->nama ?? '-' }}</span>
                                <span
                                    class="sigma-text-right font-bold tabular-nums">{{ number_format((float) $detail->qty_dikirim, 2, ',', '.') }}
                                    {{ $detail->barang?->satuan?->nama ?? '' }}</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="Tidak ada kiriman dengan status ini" />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor SJ</th>
                            <th>Ref. PO</th>
                            <th>Rincian Barang</th>
                            <th>Total Qty Dikirim</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transfers as $transfer)
                            @php
                                $statusUpper = strtoupper((string) $transfer->status);
                            @endphp
                            <tr>
                                <td>
                                    <div class="font-bold">{{ $transfer->nomor_sj }}</div>
                                    <div class="sigma-meta-line">{{ $transfer->unitAsal?->nama ?? 'Gudang Store' }}</div>
                                </td>
                                <td>{{ $transfer->pembelian?->nomor_po ?? 'Langsung' }}</td>
                                <td class="text-xs">
                                    @foreach ($transfer->details as $detail)
                                        <div>
                                            <strong>{{ $detail->barang?->nama ?? '-' }}</strong>
                                            ({{ number_format((float) $detail->qty_dikirim, 2, ',', '.') }}
                                            {{ $detail->barang?->satuan?->nama ?? '' }})
                                        </div>
                                    @endforeach
                                </td>
                                <td class="tabular-nums font-semibold">
                                    {{ number_format((float) $transfer->details->sum('qty_dikirim'), 2, ',', '.') }}
                                </td>
                                <td>
                                    <x-ui.status-badge :status="$statusUpper === 'DITERIMA' ? 'DITERIMA' : 'DIKIRIM'" :label="$statusUpper === 'DITERIMA' ? 'Telah Diterima' : 'Dalam Perjalanan'" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Tidak ada kiriman dengan status ini" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($transfers->hasPages())
                <x-slot:footer>
                    {{ $transfers->links() }}
                </x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
