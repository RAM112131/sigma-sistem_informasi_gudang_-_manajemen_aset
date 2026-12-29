@extends('layouts.app')

@section('title', $rekomendasi->nomor_rekomendasi . ' — Rekomendasi Pengadaan')
@section('mobile_title', 'Detail Rekomendasi')

@section('content')
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
        $isDraft = $rekomendasi->status === 'draft';
        $grandEst = 0.0;
    @endphp

    <div class="sigma-stack">
        <x-ui.page-header :title="'Rekomendasi · ' . $rekomendasi->nomor_rekomendasi" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Tanggal: ' .
            $rekomendasi->tanggal_laporan->format('d/m/Y') .
            ' · Analisis pemakaian: ' .
            ($rekomendasi->periode_awal?->format('d/m/Y') ?? '-') .
            ' s/d ' .
            ($rekomendasi->periode_akhir?->format('d/m/Y') ?? '-')" :badge="strtoupper($rekomendasi->status)">
            <x-slot:actions>
                <a class="sigma-btn sigma-btn-secondary" href="{{ route('unit-bisnis.admin-gu.rekomendasi.index') }}">←
                    Kembali</a>
                <a class="sigma-btn sigma-btn-secondary"
                    href="{{ route('unit-bisnis.admin-gu.rekomendasi.export-excel', $rekomendasi) }}">Export Excel</a>
                <a class="sigma-btn sigma-btn-primary"
                    href="{{ route('unit-bisnis.admin-gu.rekomendasi.export-pdf', $rekomendasi) }}">Export PDF</a>
            </x-slot:actions>
        </x-ui.page-header>

        <x-ui.card title="Referensi PR / PO Eksternal (Metadata Opsional)">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.refs', $rekomendasi) }}"
                class="sigma-grid-4">
                @csrf
                @method('PATCH')
                <div>
                    <label class="sigma-label" for="ref-pr">Nomor PR Eksternal</label>
                    <input id="ref-pr" class="sigma-input" type="text" name="nomor_pr_eksternal" maxlength="80"
                        value="{{ old('nomor_pr_eksternal', $rekomendasi->nomor_pr_eksternal) }}"
                        placeholder="Contoh: PR-2026-001">
                </div>
                <div>
                    <label class="sigma-label" for="ref-po">Nomor PO Eksternal</label>
                    <input id="ref-po" class="sigma-input" type="text" name="nomor_po_eksternal" maxlength="80"
                        value="{{ old('nomor_po_eksternal', $rekomendasi->nomor_po_eksternal) }}"
                        placeholder="Contoh: PO-2026-001">
                </div>
                @can('admin_gu.lembar_kerja.create')
                    <div class="flex items-end">
                        <button class="sigma-btn sigma-btn-secondary sigma-btn-full" type="submit">Simpan
                            Referensi</button>
                    </div>
                @endcan
            </form>
        </x-ui.card>

        <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.update', $rekomendasi) }}">
            @csrf
            @method('PUT')
            <x-ui.card title="Rincian Kebutuhan Barang ({{ $rekomendasi->details->count() }} SKU)" :flush="true">
                <div class="overflow-x-auto">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>Kode / Barang</th>
                                <th>Satuan</th>
                                <th class="sigma-text-right">Stok Saat Ini</th>
                                <th class="sigma-text-right">Min Stok</th>
                                <th class="sigma-text-right">Pemakaian</th>
                                <th class="sigma-text-right">Qty Rekomendasi</th>
                                <th class="sigma-text-right">Estimasi HPP</th>
                                <th class="sigma-text-right">Estimasi Nilai</th>
                                <th>Alasan / Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rekomendasi->details as $detail)
                                @php
                                    $est = (float) $detail->qty_rekomendasi * (float) ($detail->estimasi_hpp ?? 0);
                                    $grandEst += $est;
                                @endphp
                                <tr>
                                    <td>
                                        <strong>{{ $detail->barang?->kode }}</strong>
                                        <div class="text-xs text-slate-600">{{ $detail->barang?->nama }}</div>
                                    </td>
                                    <td>{{ $detail->barang?->satuan?->nama ?? '—' }}</td>
                                    <td class="sigma-text-right tabular-nums">{{ $fmtQty($detail->qty_stok_saat_laporan) }}
                                    </td>
                                    <td class="sigma-text-right tabular-nums">
                                        {{ $detail->minimum_stok !== null ? $fmtQty($detail->minimum_stok) : 'Belum diatur' }}
                                    </td>
                                    <td class="sigma-text-right tabular-nums">
                                        {{ $fmtQty($detail->qty_pemakaian_periode ?? 0) }}</td>
                                    <td class="sigma-text-right tabular-nums">
                                        @if ($isDraft)
                                            <input class="sigma-input" style="max-width: 110px; text-align: right;"
                                                type="number" step="0.0001" min="0"
                                                name="items[{{ $detail->id }}][qty_rekomendasi]"
                                                value="{{ (float) $detail->qty_rekomendasi }}" required>
                                        @else
                                            <strong>{{ $fmtQty($detail->qty_rekomendasi) }}</strong>
                                        @endif
                                    </td>
                                    <td class="sigma-text-right tabular-nums">Rp
                                        {{ $fmtMoney($detail->estimasi_hpp ?? 0) }}</td>
                                    <td class="sigma-text-right tabular-nums font-bold">Rp {{ $fmtMoney($est) }}</td>
                                    <td>
                                        <div class="text-xs text-slate-600">{{ $detail->alasan }}</div>
                                        @if ($isDraft)
                                            <input class="sigma-input mt-1" type="text" maxlength="500"
                                                name="items[{{ $detail->id }}][catatan]" value="{{ $detail->catatan }}"
                                                placeholder="Catatan tambahan...">
                                        @elseif ($detail->catatan)
                                            <div class="text-xs text-slate-500">{{ $detail->catatan }}</div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="7" class="sigma-text-right font-bold">TOTAL ESTIMASI</td>
                                <td class="sigma-text-right font-bold tabular-nums">Rp {{ $fmtMoney($grandEst) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                @if ($isDraft)
                    <x-slot:footer>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <input class="sigma-input" style="max-width: 480px;" type="text" name="catatan"
                                maxlength="1000" value="{{ old('catatan', $rekomendasi->catatan) }}"
                                placeholder="Catatan umum laporan kebutuhan...">
                            @can('admin_gu.lembar_kerja.create')
                                <button class="sigma-btn sigma-btn-secondary" type="submit">Simpan Perubahan Draft</button>
                            @endcan
                        </div>
                    </x-slot:footer>
                @endif
            </x-ui.card>
        </form>

        @if ($isDraft)
            @can('admin_gu.lembar_kerja.create')
                <form method="POST" action="{{ route('unit-bisnis.admin-gu.rekomendasi.finalize', $rekomendasi) }}">
                    @csrf
                    <button class="sigma-btn sigma-btn-primary" type="submit">Finalisasi Laporan Kebutuhan</button>
                </form>
            @endcan
        @else
            <x-ui.alert type="info" title="Laporan Sudah Difinalisasi">
                Difinalisasi oleh {{ $rekomendasi->finalizedBy?->name ?? 'Sistem' }} pada
                {{ $rekomendasi->finalized_at?->format('d/m/Y H:i') }}. Isi laporan terkunci; tidak mengubah stok dan
                tidak membuat PR/PO otomatis.
            </x-ui.alert>
        @endif
    </div>
@endsection
