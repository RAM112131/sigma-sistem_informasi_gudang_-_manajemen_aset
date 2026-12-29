<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>HPP Barang — {{ $activeUnit->nama }}</title>
    <style>
        @page {
            size: A4 {{ ($printProfile?->orientasi ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape' }};
            margin: 20px 22px 26px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, sans-serif;
            font-size: 8px;
        }

        h1 {
            color: #145C54;
            font-size: 15px;
            margin: 0 0 2px;
        }

        p {
            margin: 2px 0;
        }

        .header {
            border-bottom: 2px solid #145C54;
            margin-bottom: 10px;
            padding-bottom: 7px;
        }

        .muted {
            color: #64748b;
        }

        table {
            border-collapse: collapse;
            margin-top: 6px;
            width: 100%;
        }

        thead {
            display: table-header-group;
        }

        th {
            background: #145C54;
            color: #fff;
            font-size: 6.8px;
            padding: 4px;
            text-align: center;
            border: 1px solid #0f4740;
        }

        td {
            border: 1px solid #cbd5e1;
            padding: 3.5px 4px;
            vertical-align: top;
        }

        td.num {
            text-align: right;
            white-space: nowrap;
        }

        tr.total td {
            background: #f1f5f9;
            font-weight: bold;
        }

        .note {
            margin-top: 8px;
            color: #64748b;
            font-size: 7px;
        }

        .signatures {
            border-collapse: collapse;
            margin-top: 18px;
            width: 100%;
        }

        .signatures td {
            border: 0;
            padding: 2px 10px;
            text-align: center;
            width: 50%;
            font-size: 8px;
        }

        .sign-space {
            height: 36px;
        }
    </style>
</head>

<body>
    @php
        $fmtQty = static fn(mixed $v): string => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
        $fmtMoney = static fn(mixed $v, int $d = 0): string => number_format((float) $v, $d, ',', '.');
    @endphp

    <header class="header">
        @if ($printProfile?->nama_perusahaan)
            <p class="muted"><strong>{{ $printProfile->nama_perusahaan }}</strong>@if ($printProfile->alamat) · {{ $printProfile->alamat }}@endif</p>
        @endif
        <h1>{{ $printProfile?->judul_header ?: 'HPP Barang' }} — {{ $activeUnit->nama }}</h1>
        @if ($mode === 'bulanan')
            <p><strong>Mode: Rekap Bulanan (01–31)</strong> · {{ $periodLabel }}</p>
        @else
            <p><strong>Mode: Harian</strong> ·
                {{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('d F Y') }}</p>
        @endif
        <p class="muted">Metode: rata-rata tertimbang harian dari penerimaan &amp; pengeluaran berstatus posted
            (SUM(Qty Real × Harga) ÷ Qty Masuk). Dicetak {{ now()->format('d/m/Y H:i') }}</p>
    </header>

    @if ($mode === 'bulanan')
        <table>
            <thead>
                <tr>
                    <th>Tanggal</th>
                    <th>Barang Bermutasi</th>
                    <th>Barang Masuk</th>
                    <th>Nilai Masuk (Rp)</th>
                    <th>Nilai Koreksi (Rp)</th>
                    <th>Barang Keluar</th>
                    <th>Nilai Keluar / HPP (Rp)</th>
                    <th>Multi-Harga</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payload['days'] as $day)
                    <tr>
                        <td>{{ \Illuminate\Support\Carbon::parse($day['tanggal'])->format('d/m/Y') }}</td>
                        <td class="num">{{ number_format($day['sku_count']) }}</td>
                        <td class="num">{{ number_format($day['masuk_count'] ?? 0) }}</td>
                        <td class="num">{{ $fmtMoney($day['nilai_beli']) }}</td>
                        <td class="num">{{ $fmtMoney($day['nilai_koreksi']) }}</td>
                        <td class="num">{{ number_format($day['keluar_count'] ?? 0) }}</td>
                        <td class="num">{{ $fmtMoney($day['nilai_keluar']) }}</td>
                        <td class="num">{{ $day['warning_count'] > 0 ? $day['warning_count'] . ' barang' : '—' }}</td>
                    </tr>
                @endforeach
                @if (count($payload['days']) > 0)
                    <tr class="total">
                        <td>TOTAL</td>
                        <td class="num">{{ number_format($payload['totals']['sku_mutasi_total']) }}</td>
                        <td class="num">{{ number_format($payload['totals']['masuk_count'] ?? 0) }}</td>
                        <td class="num">{{ $fmtMoney($payload['totals']['nilai_beli']) }}</td>
                        <td class="num">{{ $fmtMoney($payload['totals']['nilai_koreksi']) }}</td>
                        <td class="num">{{ number_format($payload['totals']['keluar_count'] ?? 0) }}</td>
                        <td class="num">{{ $fmtMoney($payload['totals']['nilai_keluar']) }}</td>
                        <td class="num">{{ $payload['totals']['warning_count'] }} barang</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @else
        <table>
            <thead>
                <tr>
                    <th rowspan="2">Barang</th>
                    <th colspan="3">Saldo Awal</th>
                    <th colspan="3">Masuk</th>
                    <th colspan="2">Koreksi</th>
                    <th colspan="2">Tersedia</th>
                    <th rowspan="2">HPP / Unit</th>
                    <th colspan="2">Keluar</th>
                    <th colspan="3">Saldo Akhir</th>
                    <th colspan="2">Opname</th>
                </tr>
                <tr>
                    <th>Qty</th>
                    <th>HPP</th>
                    <th>Nilai</th>
                    <th>Qty</th>
                    <th>Harga Rata-rata</th>
                    <th>Nilai</th>
                    <th>Qty</th>
                    <th>Nilai</th>
                    <th>Qty</th>
                    <th>Nilai</th>
                    <th>Qty</th>
                    <th>Nilai</th>
                    <th>Qty</th>
                    <th>HPP</th>
                    <th>Nilai</th>
                    <th>Fisik</th>
                    <th>Selisih</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payload['rows'] as $row)
                    <tr>
                        <td>{{ $row->barang?->kode }} — {{ $row->barang?->nama }}
                            @if ($row->is_carry_forward)
                                <br><span class="muted">Saldo dari {{ $row->tanggal_efektif->format('d/m') }}</span>
                            @endif
                        </td>
                        <td class="num">{{ $fmtQty($row->qty_awal) }}</td>
                        <td class="num">{{ $fmtMoney($row->hpp_awal, 2) }}</td>
                        <td class="num">{{ $fmtMoney($row->nilai_awal) }}</td>
                        <td class="num">{{ $fmtQty($row->qty_beli) }}</td>
                        <td class="num">{{ $row->cost_vlookup !== null ? $fmtMoney($row->cost_vlookup, 2) : '—' }}
                        </td>
                        <td class="num">{{ $fmtMoney($row->nilai_beli) }}</td>
                        <td class="num">{{ $fmtQty($row->qty_koreksi) }}</td>
                        <td class="num">{{ $fmtMoney($row->nilai_koreksi) }}</td>
                        <td class="num">{{ $fmtQty($row->qty_tersedia) }}</td>
                        <td class="num">{{ $fmtMoney($row->nilai_tersedia) }}</td>
                        <td class="num">{{ $fmtMoney($row->hpp_harian, 2) }}</td>
                        <td class="num">{{ $fmtQty($row->qty_keluar) }}</td>
                        <td class="num">{{ $fmtMoney($row->nilai_keluar) }}</td>
                        <td class="num">{{ $fmtQty($row->qty_akhir) }}</td>
                        <td class="num">{{ $fmtMoney($row->hpp_harian, 2) }}</td>
                        <td class="num">{{ $fmtMoney($row->nilai_akhir) }}</td>
                        <td class="num">
                            {{ $row->qty_fisik_opname !== null ? $fmtQty($row->qty_fisik_opname) : '—' }}</td>
                        <td class="num">
                            {{ $row->selisih_qty_opname !== null ? $fmtQty($row->selisih_qty_opname) : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="signatures">
        <tr>
            <td>{{ $printProfile?->penandatangan_kiri_label ?? 'Dibuat Oleh: Admin GU' }}</td>
            <td>{{ $printProfile?->penandatangan_kanan_label ?? 'Diperiksa / Disetujui Oleh: Pimpinan / Finance' }}
            </td>
        </tr>
        <tr>
            <td class="sign-space"></td>
            <td class="sign-space"></td>
        </tr>
        <tr>
            <td>( {{ $printProfile?->penandatangan_kiri_nama ?: '__________________________' }} )</td>
            <td>( {{ $printProfile?->penandatangan_kanan_nama ?: '__________________________' }} )</td>
        </tr>
    </table>

    <p class="note">{{ $printProfile?->footer_text ?: 'Dokumen ini dihasilkan otomatis oleh sistem SIGMA2. Nilai rupiah menggunakan perhitungan DECIMAL rata-rata tertimbang harian sesuai baseline PRD v0.9.' }}</p>
</body>

</html>
