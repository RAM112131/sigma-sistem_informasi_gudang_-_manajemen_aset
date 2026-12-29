@extends('layouts.app')

@section('title', 'Persetujuan Terpadu — ' . $unit->nama)
@section('mobile_title', 'Persetujuan')

@section('content')
    <div class="sigma-stack">
        <x-ui.page-header title="Persetujuan Terpadu" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Antrean keputusan stok opname, pengembalian barang, serta pantauan reversal terbaru.'" :badge="$unit->nama" />

        <section class="sigma-grid-4" aria-label="Ringkasan antrean persetujuan">
            <x-ui.card title="Opname Menunggu">
                <strong class="text-2xl font-bold">{{ $pendingOpnames->count() }}</strong>
            </x-ui.card>
            <x-ui.card title="Pengembalian Menunggu">
                <strong class="text-2xl font-bold">{{ $pendingReturns->count() }}</strong>
            </x-ui.card>
            <x-ui.card title="Reversal Terbaru">
                <strong class="text-2xl font-bold">{{ $recentReversals->count() }}</strong>
            </x-ui.card>
            <x-ui.card title="Total Perlu Tindakan">
                <strong class="text-2xl font-bold">{{ $pendingOpnames->count() + $pendingReturns->count() }}</strong>
            </x-ui.card>
        </section>

        <x-ui.card title="1. Pengajuan Stok Opname (Menunggu Keputusan)" :flush="true">
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>No. Opname</th>
                            <th>Periode</th>
                            <th class="sigma-text-right">Jumlah Barang</th>
                            <th>Diajukan Oleh</th>
                            <th>Waktu Pengajuan</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pendingOpnames as $opname)
                            <tr>
                                <td class="font-bold">{{ $opname->nomor_opname }}</td>
                                <td>{{ $opname->periode?->locale('id')->translatedFormat('F Y') ?? '—' }}</td>
                                <td class="sigma-text-right tabular-nums">{{ number_format($opname->details_count) }}</td>
                                <td>{{ $opname->dibuatOleh?->name ?? '—' }}</td>
                                <td>{{ $opname->diajukan_at?->format('d/m/Y H:i') ?? '—' }}</td>
                                <td class="sigma-text-right">
                                    <a class="sigma-btn sigma-btn-primary sigma-btn-sm"
                                        href="{{ route('unit-bisnis.admin-gu.stok-opname.review') }}">Tinjau</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state title="Tidak ada pengajuan opname menunggu keputusan" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        <x-ui.card title="2. Pengembalian Barang dari Area (RG-02)" :flush="true">
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>No. Pengembalian</th>
                            <th>Dokumen Asal</th>
                            <th>Tanggal</th>
                            <th class="sigma-text-right">Jumlah Item</th>
                            <th>Status</th>
                            <th class="sigma-text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pendingReturns as $return)
                            <tr>
                                <td class="font-bold">{{ $return->nomor_pengembalian }}</td>
                                <td>{{ $return->pengeluaranAsal?->nomor_pengeluaran ?? '—' }}</td>
                                <td>{{ $return->tanggal_pengembalian?->format('d/m/Y') ?? '—' }}</td>
                                <td class="sigma-text-right tabular-nums">{{ number_format($return->details_count) }}</td>
                                <td><x-ui.status-badge :status="$return->status" /></td>
                                <td class="sigma-text-right">
                                    <a class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.index') }}">Buka</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-ui.empty-state title="Tidak ada pengembalian menunggu tindakan" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>

        <x-ui.card title="3. Riwayat Reversal Terbaru (Audit Read-Only)" :flush="true">
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Barang</th>
                            <th class="sigma-text-right">Qty Perubahan</th>
                            <th>Oleh</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recentReversals as $rev)
                            <tr>
                                <td>{{ $rev->tanggal?->format('d/m/Y') ?? '—' }}</td>
                                <td>
                                    <strong>{{ $rev->barang?->kode ?? '—' }}</strong>
                                    <div class="text-xs text-slate-600">{{ $rev->barang?->nama ?? '—' }}</div>
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">
                                    {{ rtrim(rtrim(number_format((float) $rev->qty_perubahan, 4, ',', '.'), '0'), ',') }}
                                </td>
                                <td>{{ $rev->creator?->name ?? '—' }}</td>
                                <td class="text-xs text-slate-600">{{ $rev->keterangan ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Belum ada mutasi reversal tercatat" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <x-slot:footer>
                <a class="sigma-btn sigma-btn-secondary sigma-btn-sm"
                    href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.history') }}">Lihat Semua Riwayat Reversal</a>
            </x-slot:footer>
        </x-ui.card>
    </div>
@endsection
