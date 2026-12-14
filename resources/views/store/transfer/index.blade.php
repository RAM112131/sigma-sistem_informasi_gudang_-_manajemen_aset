@extends('layouts.app')

@section('title', 'Transfer Stok Store ke Unit — ' . config('app.name', 'SIGMA'))

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Transfer Stok ke Unit Bisnis"
            subtitle="Penuhi PO GU berstatus DISETUJUI (Internal Store) dengan snapshot HPP Store." :badge="'Unit Asal: ' . $storeUnit->nama" />

        <x-ui.card title="PO GU Disetujui (Siap Ditransfer)" :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($approvedPos as $po)
                    <form method="POST" action="{{ route('store.transfer.store') }}" class="sigma-mobile-item sigma-stack-sm">
                        @csrf
                        <input type="hidden" name="pembelian_id" value="{{ $po->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $po->nomor_po }}</p>
                                <p class="sigma-meta-line mt-1">
                                    Tujuan: {{ $po->unitBisnis?->nama ?? '-' }} &middot;
                                    {{ $po->tanggal?->format('d/m/Y') ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge status="DISETUJUI" :label="$po->details->count() . ' item'" />
                        </div>
                        <div class="sigma-grid-2">
                            <input type="date" name="tanggal" value="{{ now()->toDateString() }}" class="sigma-input">
                            <input type="text" name="supir_pengantar" placeholder="Supir / Kurir (opsional)"
                                class="sigma-input">
                        </div>
                        <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-full">
                            Buat Draft Transfer
                        </button>
                    </form>
                @empty
                    <x-ui.empty-state title="Tidak ada PO menunggu pengiriman"
                        description="PO Internal Store yang sudah disetujui SVP akan muncul di sini." />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor PO</th>
                            <th>Unit Tujuan</th>
                            <th>Tanggal PO</th>
                            <th>Jumlah Item</th>
                            <th class="sigma-text-right">Aksi Transfer</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($approvedPos as $po)
                            <tr>
                                <td class="font-bold">{{ $po->nomor_po }}</td>
                                <td>{{ $po->unitBisnis?->nama ?? '-' }}</td>
                                <td class="tabular-nums text-slate-600">{{ $po->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                <td class="tabular-nums text-slate-600">{{ $po->details->count() }} item</td>
                                <td class="sigma-text-right">
                                    <form method="POST" action="{{ route('store.transfer.store') }}"
                                        class="inline-flex items-center gap-2">
                                        @csrf
                                        <input type="hidden" name="pembelian_id" value="{{ $po->id }}">
                                        <input type="date" name="tanggal" value="{{ now()->toDateString() }}"
                                            class="sigma-input">
                                        <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">
                                            Buat Draft Transfer
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Tidak ada PO Internal Store yang menunggu pengiriman" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        <x-ui.card title="Riwayat Transfer Store" :flush="true">
            {{-- Mobile Card List --}}
            <div class="sigma-mobile-list">
                @forelse ($transfers as $transfer)
                    <a href="{{ route('store.transfer.show', $transfer) }}" class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $transfer->nomor_sj }}</p>
                                <p class="sigma-meta-line mt-1">PO {{ $transfer->pembelian?->nomor_po ?? '-' }} &rarr;
                                    {{ $transfer->unitTujuan?->nama ?? '-' }}</p>
                            </div>
                            <x-ui.status-badge :status="$transfer->status" />
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-600">
                            <span>{{ $transfer->tanggal?->format('d/m/Y') ?? '-' }}</span>
                            <span class="sigma-link">Lihat detail &rarr;</span>
                        </div>
                    </a>
                @empty
                    <x-ui.empty-state title="Belum ada riwayat transfer stok" />
                @endforelse
            </div>

            {{-- Desktop Table --}}
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor SJ</th>
                            <th>Referensi PO</th>
                            <th>Unit Tujuan</th>
                            <th>Tanggal</th>
                            <th>Status</th>
                            <th class="sigma-text-right">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($transfers as $transfer)
                            <tr>
                                <td class="font-bold">{{ $transfer->nomor_sj }}</td>
                                <td>{{ $transfer->pembelian?->nomor_po ?? '-' }}</td>
                                <td>{{ $transfer->unitTujuan?->nama ?? '-' }}</td>
                                <td class="tabular-nums text-slate-600">{{ $transfer->tanggal?->format('d/m/Y') ?? '-' }}
                                </td>
                                <td>
                                    <x-ui.status-badge :status="$transfer->status" />
                                </td>
                                <td class="sigma-text-right">
                                    <a href="{{ route('store.transfer.show', $transfer) }}" class="sigma-link">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state title="Belum ada riwayat transfer stok" />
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
