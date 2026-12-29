<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Berita Acara Stok Opname {{ $opname->periode->format('m/Y') }}</title>
    <style>
        body {
            color: #1f2523;
            font-family: DejaVu Sans, sans-serif;
            font-size: 10px;
        }

        h1 {
            margin: 0 0 4px;
            font-size: 18px;
        }

        p {
            margin: 3px 0;
            color: #52615d;
        }

        .header {
            border-bottom: 2px solid #145c54;
            margin-bottom: 16px;
            padding-bottom: 10px;
        }

        .meta {
            margin: 12px 0 16px;
            width: 100%;
        }

        .meta td {
            padding: 3px 0;
        }

        table.items {
            border-collapse: collapse;
            width: 100%;
        }

        .items th,
        .items td {
            border: 1px solid #d7ddd9;
            padding: 6px;
        }

        .items th {
            background: #e8f1ef;
            color: #34403c;
            font-size: 8px;
            text-align: left;
            text-transform: uppercase;
        }

        .number {
            text-align: right;
            white-space: nowrap;
        }

        .signatures {
            margin-top: 40px;
            width: 100%;
        }

        .signatures td {
            padding-top: 48px;
            text-align: center;
            width: 50%;
        }
    </style>
</head>

<body>
    @php $isPending = $opname->status === 'diajukan'; @endphp
    <header class="header">
        <h1>{{ $isPending ? 'Lembar Pengajuan Stok Opname Bulanan' : 'Berita Acara Stok Opname Bulanan' }}</h1>
        <p>{{ $isPending ? 'Menunggu persetujuan & tanda tangan sebelum penyesuaian stok' : 'Dokumen penyesuaian stok fisik Gudang Umum' }}</p>
    </header>

    <table class="meta">
        <tr>
            <td><strong>Unit</strong></td>
            <td>{{ $opname->unitBisnis?->nama ?? 'Unit Bisnis' }}</td>
            <td><strong>Periode</strong></td>
            <td>{{ $opname->periode?->translatedFormat('F Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td><strong>Tanggal opname</strong></td>
            <td>{{ $opname->tanggal_opname?->translatedFormat('d F Y') ?? '—' }}</td>
            <td><strong>{{ $isPending ? 'Diajukan' : 'Diterapkan' }}</strong></td>
            <td>{{ $isPending ? ($opname->diajukan_at?->translatedFormat('d F Y, H:i') ?? '—') : ($opname->posted_at?->translatedFormat('d F Y, H:i') ?? '—') }}</td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th>Kode SKU</th>
                <th>Nama barang</th>
                <th>Satuan</th>
                <th class="number">Saldo sistem</th>
                <th class="number">Stok fisik</th>
                <th>Waktu hitung</th>
                <th class="number">Selisih qty</th>
                <th class="number">Nilai selisih</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @php $nilaiBersih = 0.0; @endphp
            @foreach ($opname->details as $detail)
                @php
                    $selisih = (float) $detail->qty_fisik - (float) $detail->qty_sistem;
                    $nilai = $selisih * (float) ($detail->hpp_referensi ?? 0);
                    $nilaiBersih += $nilai;
                @endphp
                <tr>
                    <td>{{ $detail->barang?->kode ?? '—' }}</td>
                    <td>{{ $detail->barang?->nama ?? '—' }}</td>
                    <td>{{ $detail->barang?->satuan?->nama ?? '—' }}</td>
                    <td class="number">{{ number_format((float) $detail->qty_sistem, 3, ',', '.') }}</td>
                    <td class="number">{{ number_format((float) $detail->qty_fisik, 3, ',', '.') }}</td>
                    <td>{{ $detail->updated_at?->locale('id')->translatedFormat('d M Y, H:i') ?? ($opname->tanggal_opname?->translatedFormat('d M Y') ?? '—') }}
                    </td>
                    <td class="number">{{ $selisih > 0 ? '+' : '' }}{{ number_format($selisih, 3, ',', '.') }}</td>
                    <td class="number">Rp {{ number_format($nilai, 0, ',', '.') }}</td>
                    <td>{{ $detail->alasan_selisih ?: '—' }}</td>
                </tr>
            @endforeach
            <tr>
                <th colspan="7" class="number">Total selisih nilai</th>
                <th class="number">Rp {{ number_format($nilaiBersih, 0, ',', '.') }}</th>
                <td></td>
            </tr>
        </tbody>
    </table>

    <table class="signatures">
        <tr>
            <td><strong>Petugas Hitung</strong></td>
            <td><strong>{{ $isPending || $opname->approved_by !== null ? 'Disetujui Oleh' : 'Status Sesi' }}</strong></td>
        </tr>
        <tr>
            <td>{{ $opname->dihitungOleh?->name ?? '—' }}<br>( ____________________ )</td>
            <td>
                @if ($isPending)
                    <br>( ____________________ )
                @elseif ($opname->approved_by !== null)
                    {{ $opname->postedBy?->name ?? '—' }}<br>( ____________________ )
                @else
                    Selesai otomatis (selisih 0)<br>( Tanpa penyesuaian saldo )
                @endif
            </td>
        </tr>
    </table>
</body>

</html>
