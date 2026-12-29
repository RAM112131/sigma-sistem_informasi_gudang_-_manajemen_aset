@extends('layouts.app')

@section('title', 'Detail Penerimaan ' . $penerimaan->nomor_penerimaan . ' — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v, int $d = 0): string => number_format((float) $v, $d, ',', '.');
        $totalNetto = $penerimaan->details->sum(
            static fn($d): float => (float) ((float) ($d->total_netto ?? 0) > 0
                ? $d->total_netto
                : (float) $d->qty_real * (float) $d->cost),
        );
    @endphp

    <div class="gu-transaction-page gu-transaction-detail-page">
        <div class="gu-print-only gu-print-header">
            <h2>{{ $unit->nama }} — Bukti Penerimaan Barang</h2>
            <p>{{ $penerimaan->nomor_penerimaan }} · Status: {{ strtoupper($penerimaan->status) }}</p>
        </div>

        <x-ui.page-header :title="'Detail Penerimaan · ' . $penerimaan->nomor_penerimaan" :subtitle="'Unit: ' . $unit->nama . ' · Tanggal: ' . ($penerimaan->tanggal_penerimaan?->format('d/m/Y') ?? '-')" :badge="$unit->nama">
            <x-slot:actions>
                <div class="gu-transaction-actions gu-no-print">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">← Kembali</a>
                    <button class="sigma-btn sigma-btn-secondary" type="button" onclick="window.print()">Cetak
                        Bukti</button>
                    @can('admin_gu.lembar_kerja.create')
                        @if ($penerimaan->status === 'draft')
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.post', $penerimaan) }}">
                                @csrf
                                <button class="sigma-btn sigma-btn-primary" type="submit">Posting ke Stok</button>
                            </form>
                        @endif
                    @endcan
                    @can('admin_gu.koreksi.reverse')
                        @if ($penerimaan->status === 'posted')
                            <a class="sigma-btn sigma-btn-ghost-danger"
                                href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.create', ['jenis' => 'penerimaan', 'id' => $penerimaan->id]) }}">
                                Reversal Dokumen
                            </a>
                        @endif
                    @endcan
                </div>
            </x-slot:actions>
        </x-ui.page-header>

        <section class="gu-transaction-card">
            <div class="gu-transaction-card-heading">
                <h3>Informasi Header Dokumen</h3>
                <x-ui.status-badge :status="$penerimaan->status" />
            </div>
            <dl class="gu-detail-meta-grid">
                <div>
                    <dt>No. Penerimaan</dt>
                    <dd>{{ $penerimaan->nomor_penerimaan }}</dd>
                </div>
                <div>
                    <dt>Tanggal Penerimaan</dt>
                    <dd>{{ $penerimaan->tanggal_penerimaan?->locale('id')->translatedFormat('d F Y') ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Sumber Penerimaan</dt>
                    <dd>{{ ucfirst($penerimaan->sumber_penerimaan ?? 'lainnya') }}</dd>
                </div>
                <div>
                    <dt>Supplier / Referensi Store</dt>
                    <dd>
                        @if ($penerimaan->supplier)
                            {{ $penerimaan->supplier->nama }}
                        @elseif ($penerimaan->pengeluaranStore)
                            {{ $penerimaan->pengeluaranStore->nomor_pengeluaran }}
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>No. PO Eksternal (Ref)</dt>
                    <dd>{{ $penerimaan->nomor_po_eksternal ?: '—' }}</dd>
                </div>
                <div>
                    <dt>No. PR Eksternal (Ref)</dt>
                    <dd>{{ $penerimaan->nomor_pr_eksternal ?: '—' }}</dd>
                </div>
                <div>
                    <dt>Pencatat Sistem</dt>
                    <dd>{{ $penerimaan->pencatat?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Pelaksana Fisik</dt>
                    <dd>{{ $penerimaan->pelaksanaFisik?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Diposting Oleh / Waktu</dt>
                    <dd>
                        @if ($penerimaan->postedBy)
                            {{ $penerimaan->postedBy->name }} · {{ $penerimaan->posted_at?->format('d/m/Y H:i') }}
                        @else
                            Belum diposting
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>Total Nilai Netto</dt>
                    <dd>Rp {{ $fmtMoney($totalNetto) }}</dd>
                </div>
            </dl>

            @if ($penerimaan->catatan)
                <p class="gu-transaction-note"><strong>Catatan:</strong> {{ $penerimaan->catatan }}</p>
            @endif

            @if ($penerimaan->status === 'reversed')
                <p class="gu-transaction-note"><strong>Direversal
                        {{ $penerimaan->reversed_at?->format('d/m/Y H:i') }}:</strong>
                    {{ $penerimaan->reversal_reason }}</p>
            @endif
        </section>

        <section class="gu-transaction-card">
            <h3>Rincian Barang Diterima ({{ $penerimaan->details->count() }} baris)</h3>
            <div class="gu-detail-table-wrap">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Kode / Barang</th>
                            <th>Satuan</th>
                            <th class="sigma-text-right">Qty Receipt</th>
                            <th class="sigma-text-right">Qty Real</th>
                            <th class="sigma-text-right">Qty Return</th>
                            <th class="sigma-text-right">Cost</th>
                            <th class="sigma-text-right">Total Netto</th>
                            <th>Sumber Baris</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($penerimaan->details as $detail)
                            <tr>
                                <td>
                                    <strong>{{ $detail->barang?->kode ?? '—' }}</strong>
                                    <div class="text-xs text-slate-600">
                                        {{ $detail->barang?->nama ?? $detail->deskripsi_barang }}</div>
                                </td>
                                <td>{{ $detail->satuan?->nama ?? ($detail->barang?->satuan?->nama ?? '—') }}</td>
                                <td class="sigma-text-right tabular-nums">
                                    {{ $fmtQty($detail->qty_receipt ?? $detail->qty_real) }}</td>
                                <td class="sigma-text-right tabular-nums font-bold">{{ $fmtQty($detail->qty_real) }}
                                </td>
                                <td class="sigma-text-right tabular-nums">{{ $fmtQty($detail->qty_return ?? 0) }}</td>
                                <td class="sigma-text-right tabular-nums">Rp {{ $fmtMoney($detail->cost ?? 0, 2) }}
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">
                                    Rp
                                    {{ $fmtMoney((float) ($detail->total_netto ?? 0) > 0 ? $detail->total_netto : (float) $detail->qty_real * (float) $detail->cost) }}
                                </td>
                                <td class="text-xs text-slate-500">
                                    @if ($detail->source_sheet || $detail->source_row_number)
                                        {{ $detail->source_sheet ?? 'web' }}
                                        @if ($detail->source_row_number)
                                            baris {{ $detail->source_row_number }}
                                        @endif
                                    @else
                                        web
                                    @endif
                                    @if ($detail->user_create_text)
                                        <div>User Create: {{ $detail->user_create_text }}</div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="gu-print-only gu-print-signatures">
            <div>Dibuat Oleh (Admin GU)<br><br><br>( {{ $penerimaan->pencatat?->name ?? '________________' }} )</div>
            <div>Pelaksana Fisik<br><br><br>( {{ $penerimaan->pelaksanaFisik?->name ?? '________________' }} )</div>
            <div>Disetujui Oleh<br><br><br>( ________________ )</div>
        </div>
    </div>
@endsection
