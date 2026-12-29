@extends('layouts.app')

@section('title', 'Detail Pengeluaran ' . $pengeluaran->nomor_pengeluaran . ' — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v, int $d = 0): string => number_format((float) $v, $d, ',', '.');
        $totalNilai = $pengeluaran->details->sum(static fn($d): float => (float) ($d->nilai_pengeluaran ?? 0));
    @endphp

    <div class="gu-transaction-page gu-transaction-detail-page">
        <div class="gu-print-only gu-print-header">
            <h2>{{ $unit->nama }} — Bukti Pengeluaran Barang</h2>
            <p>{{ $pengeluaran->nomor_pengeluaran }} · Status: {{ strtoupper($pengeluaran->status) }}</p>
        </div>

        <x-ui.page-header :title="'Detail Pengeluaran · ' . $pengeluaran->nomor_pengeluaran" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Tanggal: ' .
            ($pengeluaran->tanggal_pengeluaran?->format('d/m/Y') ?? '-')" :badge="$unit->nama">
            <x-slot:actions>
                <div class="gu-transaction-actions gu-no-print">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.index') }}">← Kembali</a>
                    <button class="sigma-btn sigma-btn-secondary" type="button" onclick="window.print()">Cetak
                        Bukti</button>
                    @can('admin_gu.lembar_kerja.create')
                        @if (in_array($pengeluaran->status, ['draft', 'menunggu_rekonsiliasi'], true))
                            <form method="POST"
                                action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.post', $pengeluaran) }}">
                                @csrf
                                <button class="sigma-btn sigma-btn-primary" type="submit">Posting Pengeluaran</button>
                            </form>
                        @endif
                    @endcan
                    @can('admin_gu.koreksi.reverse')
                        @if ($pengeluaran->status === 'posted')
                            <a class="sigma-btn sigma-btn-ghost-danger"
                                href="{{ route('unit-bisnis.admin-gu.transaksi.koreksi.create', ['jenis' => 'pengeluaran', 'id' => $pengeluaran->id]) }}">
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
                <x-ui.status-badge :status="$pengeluaran->status" />
            </div>
            <dl class="gu-detail-meta-grid">
                <div>
                    <dt>No. Pengeluaran</dt>
                    <dd>{{ $pengeluaran->nomor_pengeluaran }}</dd>
                </div>
                <div>
                    <dt>Tanggal Pengeluaran</dt>
                    <dd>{{ $pengeluaran->tanggal_pengeluaran?->locale('id')->translatedFormat('d F Y') ?? '—' }}</dd>
                </div>
                <div>
                    <dt>No. Bukti Asal</dt>
                    <dd>{{ $pengeluaran->nomor_bukti_asal ?: '—' }}</dd>
                </div>
                <div>
                    <dt>Sumber Pencatatan</dt>
                    <dd>{{ $pengeluaran->sumber_pencatatan ?: '—' }}</dd>
                </div>
                <div>
                    <dt>Pencatat Sistem</dt>
                    <dd>{{ $pengeluaran->pencatat?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Pelaksana Fisik</dt>
                    <dd>{{ $pengeluaran->pelaksanaFisik?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt>Diposting Oleh / Waktu</dt>
                    <dd>
                        @if ($pengeluaran->postedBy)
                            {{ $pengeluaran->postedBy->name }} · {{ $pengeluaran->posted_at?->format('d/m/Y H:i') }}
                        @else
                            Belum diposting
                        @endif
                    </dd>
                </div>
                <div>
                    <dt>Total Nilai Keluar (HPP)</dt>
                    <dd>
                        @if (in_array($pengeluaran->status, ['posted', 'reversed'], true))
                            Rp {{ $fmtMoney($totalNilai) }}
                        @else
                            Dihitung saat posting
                        @endif
                    </dd>
                </div>
            </dl>

            @if ($pengeluaran->catatan)
                <p class="gu-transaction-note"><strong>Catatan:</strong> {{ $pengeluaran->catatan }}</p>
            @endif

            @if ($pengeluaran->status === 'reversed')
                <p class="gu-transaction-note"><strong>Direversal
                        {{ $pengeluaran->reversed_at?->format('d/m/Y H:i') }}:</strong>
                    {{ $pengeluaran->reversal_reason }}</p>
            @endif
        </section>

        <section class="gu-transaction-card">
            <h3>Rincian Barang Keluar ({{ $pengeluaran->details->count() }} baris)</h3>
            <div class="gu-detail-table-wrap">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Kode / Barang</th>
                            <th>Area / Pemakai</th>
                            <th>Kategori Penggunaan</th>
                            <th class="sigma-text-right">Qty</th>
                            <th>Satuan</th>
                            <th class="sigma-text-right">HPP Harian</th>
                            <th class="sigma-text-right">Nilai Keluar</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pengeluaran->details as $detail)
                            <tr>
                                <td>
                                    <strong>{{ $detail->barang?->kode ?? '—' }}</strong>
                                    <div class="text-xs text-slate-600">{{ $detail->barang?->nama ?? '—' }}</div>
                                </td>
                                <td>{{ $detail->divisiPeminta?->nama ?? '—' }}</td>
                                <td>{{ $detail->kategori_penggunaan ? ucfirst(str_replace('_', ' ', $detail->kategori_penggunaan)) : '—' }}
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">{{ $fmtQty($detail->qty) }}</td>
                                <td>{{ $detail->satuan?->nama ?? ($detail->barang?->satuan?->nama ?? '—') }}</td>
                                <td class="sigma-text-right tabular-nums">
                                    @if (in_array($pengeluaran->status, ['posted', 'reversed'], true))
                                        Rp {{ $fmtMoney($detail->hpp_unit_saat_transaksi ?? 0, 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="sigma-text-right tabular-nums font-bold">
                                    @if (in_array($pengeluaran->status, ['posted', 'reversed'], true))
                                        Rp {{ $fmtMoney($detail->nilai_pengeluaran ?? 0) }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-xs text-slate-600">{{ $detail->keterangan_detail ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <div class="gu-print-only gu-print-signatures">
            <div>Dibuat Oleh (Admin GU)<br><br><br>( {{ $pengeluaran->pencatat?->name ?? '________________' }} )</div>
            <div>Pelaksana Fisik<br><br><br>( {{ $pengeluaran->pelaksanaFisik?->name ?? '________________' }} )</div>
            <div>Penerima<br><br><br>( ________________ )</div>
        </div>
    </div>
@endsection
