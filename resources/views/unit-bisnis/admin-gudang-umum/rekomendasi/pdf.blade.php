<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekomendasi Pengadaan {{ $rekomendasi->nomor_rekomendasi }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 22px 24px 28px;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8.5px;
        }

        h1 {
            color: #145C54;
            font-size: 16px;
            margin: 0 0 3px;
        }

        .header {
            border-bottom: 2px solid #145C54;
            margin-bottom: 12px;
            padding-bottom: 8px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            margin-top: 8px;
        }

        th {
            background: #145C54;
            color: #fff;
            border: 1px solid #0f4740;
            padding: 5px;
            text-align: left;
        }

        td {
            border: 1px solid #cbd5e1;
            padding: 4px 5px;
        }

        .num {
            text-align: right;
            white-space: nowrap;
        }

        .note {
            margin-top: 10px;
            color: #64748b;
            font-size: 7.5px;
        }
    </style>
</head>

<body>
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v): string => number_format((float) $v, 0, ',', '.');
        $grandEst = 0.0;
    @endphp
    <header class="header">
        <h1>Laporan Kebutuhan / Rekomendasi Pengadaan — {{ $unit->nama }}</h1>
        <p><strong>{{ $rekomendasi->nomor_rekomendasi }}</strong> · Tanggal:
            {{ $rekomendasi->tanggal_laporan->format('d/m/Y') }} · Status: {{ strtoupper($rekomendasi->status) }} ·
            Analisis Pemakaian: {{ $rekomendasi->periode_awal?->format('d/m/Y') }} s/d
            {{ $rekomendasi->periode_akhir?->format('d/m/Y') }}</p>
        @if ($rekomendasi->nomor_pr_eksternal || $rekomendasi->nomor_po_eksternal)
            <p>Ref Eksternal — PR: {{ $rekomendasi->nomor_pr_eksternal ?: '—' }} · PO:
                {{ $rekomendasi->nomor_po_eksternal ?: '—' }}</p>
        @endif
    </header>

    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Nama Barang</th>
                <th>Kategori</th>
                <th>Satuan</th>
                <th class="num">Stok Saat Ini</th>
                <th class="num">Min Stok</th>
                <th class="num">Pemakaian</th>
                <th class="num">Qty Rekomendasi</th>
                <th class="num">Estimasi HPP</th>
                <th class="num">Estimasi Nilai</th>
                <th>Alasan / Catatan</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rekomendasi->details as $d)
                @php
                    $estVal = (float) $d->qty_rekomendasi * (float) ($d->estimasi_hpp ?? 0);
                    $grandEst += $estVal;
                @endphp
                <tr>
                    <td>{{ $d->barang?->kode }}</td>
                    <td>{{ $d->barang?->nama }}</td>
                    <td>{{ $d->barang?->kategori?->nama ?? 'Umum' }}</td>
                    <td>{{ $d->barang?->satuan?->nama ?? '—' }}</td>
                    <td class="num">{{ $fmtQty($d->qty_stok_saat_laporan) }}</td>
                    <td class="num">{{ $d->minimum_stok !== null ? $fmtQty($d->minimum_stok) : '—' }}</td>
                    <td class="num">{{ $fmtQty($d->qty_pemakaian_periode ?? 0) }}</td>
                    <td class="num"><strong>{{ $fmtQty($d->qty_rekomendasi) }}</strong></td>
                    <td class="num">Rp {{ $fmtMoney($d->estimasi_hpp ?? 0) }}</td>
                    <td class="num">Rp {{ $fmtMoney($estVal) }}</td>
                    <td>{{ $d->alasan }}{{ $d->catatan ? ' · ' . $d->catatan : '' }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="9" class="num"><strong>TOTAL ESTIMASI</strong></td>
                <td class="num"><strong>Rp {{ $fmtMoney($grandEst) }}</strong></td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <p class="note">Dokumen ini merupakan laporan kebutuhan internal WMS (bukan PR/PO resmi dan tidak mengubah saldo
        stok). Proses pengajuan &amp; persetujuan pengadaan dilakukan di sistem perusahaan.</p>
</body>

</html>
