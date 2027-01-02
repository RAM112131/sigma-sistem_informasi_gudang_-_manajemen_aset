<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Rekapitulasi Laporan Gudang Umum</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 24px 28px 30px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            color: #1f2937;
            font-family: DejaVu Sans, sans-serif;
            font-size: 9px;
        }

        h1 {
            color: #145C54;
            font-size: 17px;
            margin: 0 0 3px;
        }

        h2 {
            color: #0F4740;
            font-size: 12px;
            margin: 18px 0 7px;
        }

        p {
            margin: 3px 0;
        }

        .header {
            border-bottom: 2px solid #145C54;
            margin-bottom: 13px;
            padding-bottom: 9px;
        }

        .muted {
            color: #64748b;
        }

        .status {
            color: #9a5c1f;
            font-weight: bold;
        }

        table {
            border-collapse: collapse;
            margin-top: 8px;
            width: 100%;
        }

        thead {
            display: table-header-group;
        }

        th {
            background: #145C54;
            color: #fff;
            font-size: 8px;
            text-align: left;
        }

        th,
        td {
            border: 1px solid #cbd5e1;
            padding: 5px 6px;
            vertical-align: top;
        }

        td.num,
        th.num {
            text-align: right;
            white-space: nowrap;
        }

        tbody tr {
            page-break-inside: avoid;
        }

        .summary {
            background: #f1f5f9;
            font-weight: bold;
        }

        .signatures {
            margin-top: 42px;
            page-break-inside: avoid;
            width: 100%;
        }

        .signatures td {
            border: 0;
            padding: 4px;
            text-align: center;
            width: 50%;
        }

        .sign-space {
            height: 54px;
        }

        .note {
            color: #64748b;
            font-size: 8px;
            margin-top: 6px;
        }
    </style>
</head>

<body>
    @php
        $formatQty = static fn(mixed $value): string => rtrim(
            rtrim(number_format((float) $value, 3, ',', '.'), '0'),
            ',',
        );
        $formatMoney = static fn(mixed $value): string => ((float) $value < 0 ? '-Rp ' : 'Rp ') .
            number_format(abs((float) $value), 0, ',', '.');
    @endphp

    <header class="header">
        <h1>{{ $printProfile?->nama_perusahaan ?? 'CV Sukahati Pratama' }} — Gudang Umum</h1>
        @if ($printProfile?->alamat)
            <p class="muted">{{ $printProfile->alamat }}</p>
        @endif
        <p><strong>{{ $printProfile?->judul_header ?? 'Rekapitulasi Laporan Matriks' }}</strong> · {{ $periodLabel }}
        </p>
        <p class="muted">{{ $activeUnit->nama ?? 'Unit Bisnis' }} · Status: <span
                class="status">{{ $reportStatus }}</span></p>
    </header>

    @if ($filters['tab'] === 'mutasi')
        <h2>Mutasi Stok &amp; Nilai Persediaan</h2>
        <table>
            <thead>
                <tr>
                    <th>Kode SKU</th>
                    <th>Nama Barang</th>
                    <th>Satuan</th>
                    <th>Kategori</th>
                    <th class="num">Saldo Awal</th>
                    <th class="num">Masuk Store</th>
                    <th class="num">Masuk Beli Umum</th>
                    <th class="num">Keluar</th>
                    <th class="num">Qty Kembali</th>
                    <th class="num">Selisih Opname</th>
                    <th class="num">Saldo Akhir</th>
                    <th class="num">HPP Unit</th>
                    <th class="num">Nilai Stok</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['items'] as $item)
                    <tr>
                        <td>{{ $item['kode'] }}</td>
                        <td>{{ $item['nama'] }}</td>
                        <td>{{ $item['satuan'] }}</td>
                        <td>{{ $item['kategori'] }}</td>
                        <td class="num">{{ $formatQty($item['saldo_awal']) }}</td>
                        <td class="num">{{ $formatQty($item['masuk_store']) }}</td>
                        <td class="num">{{ $formatQty($item['masuk_beli_umum']) }}</td>
                        <td class="num">{{ $formatQty($item['keluar_bersih']) }}</td>
                        <td class="num">{{ $formatQty($item['retur_layak'] ?? 0) }}</td>
                        <td class="num">{{ $formatQty($item['selisih_opname']) }}</td>
                        <td class="num">{{ $formatQty($item['saldo_akhir']) }}</td>
                        <td class="num">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="num">{{ $formatMoney($item['nilai_stok']) }}</td>
                    </tr>
                @endforeach
                <tr class="summary">
                    <td colspan="4">GRAND TOTAL</td>
                    <td class="num">{{ $formatQty($report['totals']['saldo_awal']) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['masuk_store']) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['masuk_beli_umum']) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['keluar_bersih']) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['retur_layak'] ?? 0) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['selisih_opname']) }}</td>
                    <td class="num">{{ $formatQty($report['totals']['saldo_akhir']) }}</td>
                    <td class="num">—</td>
                    <td class="num">{{ $formatMoney($report['totals']['nilai_stok']) }}</td>
                </tr>
            </tbody>
        </table>
        <p class="note">HPP menggunakan snapshot resmi akhir periode (jika sudah tutup buku) atau HPP historis per
            akhir bulan terpilih (hpp_histories / mutasi_stoks).</p>
    @elseif($filters['tab'] === 'matriks')
        <h2>Matriks Pemakaian per Divisi · Mode {{ $filters['matrix_mode'] === 'qty' ? 'Qty' : 'Rp' }}</h2>
        <table>
            <thead>
                <tr>
                    <th>Kode SKU</th>
                    <th>Nama Barang</th>
                    <th>Satuan</th>
                    @foreach ($report['divisions'] as $division)
                        <th class="num">{{ $division['nama'] }}</th>
                    @endforeach
                    <th class="num">
                        Total Pemakaian</th>
                    <th class="num">Total Biaya</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['items'] as $item)
                    <tr>
                        <td>{{ $item['kode'] }}</td>
                        <td>{{ $item['nama'] }}</td>
                        <td>{{ $item['satuan'] }}</td>
                        @foreach ($report['divisions'] as $division)
                            <td class="num">
                                {{ $filters['matrix_mode'] === 'qty' ? $formatQty($item['divisions'][$division['id']]['qty']) : $formatMoney($item['divisions'][$division['id']]['value']) }}
                            </td>
                        @endforeach
                        <td class="num">
                            {{ $formatQty($item['total_qty']) }}</td>
                        <td class="num">{{ $formatMoney($item['total_value']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif(
        $filters['tab'] === 'pengeluaran_matrix' ||
            ($filters['tab'] === 'pemasukan' && ($filters['view'] ?? 'dokumen') === 'matrix'))
        @php
            $daysInMonth = (int) ($report['days_in_month'] ?? 31);
            $isOutbound = $filters['tab'] === 'pengeluaran_matrix';
            $mode = $filters['matrix_mode'] ?? 'qty';
        @endphp
        <h2>{{ $isOutbound ? 'Rekap Pengeluaran Matrix' : 'Matrix Pembelian Barang × Tanggal' }}
            (01–{{ $daysInMonth }}) · Mode {{ $mode === 'qty' ? 'Qty' : 'Rp' }}</h2>
        <table style="font-size: 6px;">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Barang</th>
                    @for ($day = 1; $day <= $daysInMonth; $day++)
                        <th class="num">{{ str_pad((string) $day, 2, '0', STR_PAD_LEFT) }}</th>
                    @endfor
                    <th class="num">Total Qty</th>
                    <th class="num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['items'] ?? [] as $item)
                    <tr>
                        <td>{{ $item['kode'] }}</td>
                        <td>{{ $item['nama'] }}</td>
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            @php($cell = $item['days'][$day] ?? ['qty' => 0, 'value' => 0])
                            <td class="num">
                                @if ((float) $cell['qty'] > 0)
                                    {{ $mode === 'qty' ? $formatQty($cell['qty']) : number_format((float) $cell['value'], 0, ',', '.') }}
                                @else
                                    -
                                @endif
                            </td>
                        @endfor
                        <td class="num">{{ $formatQty($item['total_qty']) }}</td>
                        <td class="num">{{ $formatMoney($item['total_value']) }}</td>
                    </tr>
                @endforeach
                @if (count($report['items'] ?? []) > 0)
                    <tr class="summary">
                        <td colspan="2">TOTAL</td>
                        @for ($day = 1; $day <= $daysInMonth; $day++)
                            @php($col = $report['column_totals'][$day] ?? ['qty' => 0, 'value' => 0])
                            <td class="num">
                                {{ $mode === 'qty' ? $formatQty($col['qty']) : number_format((float) $col['value'], 0, ',', '.') }}
                            </td>
                        @endfor
                        <td class="num">{{ $formatQty($report['totals']['qty']) }}</td>
                        <td class="num">{{ $formatMoney($report['totals']['value']) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @elseif($filters['tab'] === 'pemasukan' && ($filters['view'] ?? 'supplier') === 'supplier')
        <h2>Rekap Penerimaan per Barang</h2>
        <p>Pengeluaran Store: {{ $formatMoney($report['kpi']['store_value']) }} · Pembelian Umum:
            {{ $formatMoney($report['kpi']['purchase_value']) }} · Total:
            {{ $formatMoney($report['kpi']['total_value']) }}</p>
        <table>
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama Barang</th>
                    <th>Satuan</th>
                    <th>Supplier</th>
                    <th>No. Surat Jalan</th>
                    <th class="num">Qty Terima</th>
                    <th class="num">Qty Real</th>
                    <th class="num">Qty Selisih</th>
                    <th class="num">Harga Unit</th>
                    <th class="num">Total Nilai</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['items'] ?? [] as $row)
                    <tr>
                        <td>{{ $row['kode'] }}</td>
                        <td>{{ $row['nama'] }}</td>
                        <td>{{ $row['satuan'] }}</td>
                        <td>{{ $row['supplier_name'] }}</td>
                        <td>{{ ($row['nomor_pengeluaran'] ?? []) !== [] ? implode(', ', $row['nomor_pengeluaran']) : '—' }}</td>
                        <td class="num">{{ $formatQty($row['qty_receipt'] ?? 0) }}</td>
                        <td class="num">{{ $formatQty($row['qty_real'] ?? 0) }}</td>
                        <td class="num">{{ $formatQty($row['qty_return'] ?? 0) }}</td>
                        <td class="num">{{ $formatMoney($row['harga_unit'] ?? 0) }}</td>
                        <td class="num">{{ $formatMoney($row['total_value'] ?? 0) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif($filters['tab'] === 'pemasukan')
        <h2>Rekap Pemasukan</h2>
        <p>Pengeluaran Store: {{ $formatMoney($report['kpi']['store_value']) }}
            ({{ $report['kpi']['store_documents'] }}
            dokumen) · Pembelian Umum: {{ $formatMoney($report['kpi']['purchase_value']) }}
            ({{ $report['kpi']['purchase_documents'] }} dokumen) · Total:
            {{ $formatMoney($report['kpi']['total_value']) }}</p>
        <table>
            <thead>
                <tr>
                    <th>No. Dokumen</th>
                    <th>Tanggal Verifikasi</th>
                    <th>Sumber / Supplier</th>
                    <th>No. Nota / Surat Jalan</th>
                    <th class="num">Jumlah SKU</th>
                    <th>Kondisi Fisik</th>
                    <th class="num">Nilai Masuk</th>
                    <th>Catatan Tindak Lanjut / Klaim</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['documents'] as $document)
                    <tr>
                        <td>{{ $document['document_number'] }}</td>
                        <td>{{ \Illuminate\Support\Carbon::parse($document['verified_at'])->format('d/m/Y H:i') }}</td>
                        <td>{{ $document['source_name'] }}</td>
                        <td>{{ $document['reference_number'] }}</td>
                        <td class="num">{{ $document['sku_count'] }}</td>
                        <td>{{ $document['physical_condition'] }}</td>
                        <td class="num">{{ $formatMoney($document['total_value']) }}</td>
                        <td>{{ $document['follow_up'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <h2>A · Selisih Stok Opname Bulanan</h2>
        <table>
            <thead>
                <tr>
                    <th>Kode SKU</th>
                    <th>Nama Barang</th>
                    <th>Satuan</th>
                    <th class="num">Saldo Sistem</th>
                    <th class="num">Stok Fisik</th>
                    <th class="num">Selisih Qty</th>
                    <th class="num">HPP</th>
                    <th class="num">Selisih Nilai</th>
                    <th>Alasan / Catatan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['opname_items'] as $item)
                    <tr>
                        <td>{{ $item['kode'] }}</td>
                        <td>{{ $item['nama'] }}</td>
                        <td>{{ $item['satuan'] }}</td>
                        <td class="num">{{ $formatQty($item['saldo_sistem']) }}</td>
                        <td class="num">{{ $formatQty($item['stok_fisik']) }}</td>
                        <td class="num">{{ $formatQty($item['selisih_qty']) }}</td>
                        <td class="num">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="num">{{ $formatMoney($item['selisih_nilai']) }}</td>
                        <td>{{ $item['catatan'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <h2>B · Pengembalian Barang Rusak</h2>
        <table>
            <thead>
                <tr>
                    <th>No. Retur</th>
                    <th>Divisi Pengembali</th>
                    <th>Kode SKU</th>
                    <th>Nama Barang</th>
                    <th class="num">Qty Rusak</th>
                    <th class="num">HPP</th>
                    <th class="num">Nilai Dampak</th>
                    <th>Status</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['damaged_items'] as $item)
                    <tr>
                        <td>{{ $item['document_number'] }}</td>
                        <td>{{ $item['source_name'] }}</td>
                        <td>{{ $item['kode'] }}</td>
                        <td>{{ $item['nama'] }}</td>
                        <td class="num">{{ $formatQty($item['damaged_qty']) }}</td>
                        <td class="num">{{ $formatMoney($item['hpp']) }}</td>
                        <td class="num">{{ $formatMoney($item['impact_value']) }}</td>
                        <td>{{ $item['handling_status'] }} (Riwayat saja)</td>
                        <td>{{ $item['note'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="note">Bagian ini memuat barang berstatus Rusak dari Pengembalian Barang divisi (hanya tercatat sebagai
            riwayat, tidak menambah stok dan tidak mengurangi pemakaian divisi).</p>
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
    @if ($printProfile?->footer_text)
        <p class="note">{{ $printProfile->footer_text }}</p>
    @endif
</body>

</html>
