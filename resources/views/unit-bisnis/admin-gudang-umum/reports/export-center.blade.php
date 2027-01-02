@extends('layouts.app')

@section('title', 'Pusat Ekspor Laporan — ' . $activeUnit->nama)
@section('mobile_title', 'Pusat Ekspor')

@push('styles')
    @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/reports/index.css')
@endpush

@section('content')
    <div class="report-dashboard mx-auto max-w-[1600px] pb-10">
        <header
            class="report-surface report-page-header flex flex-col gap-4 p-5 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <div class="mb-2 flex flex-wrap items-center gap-2">
                    <span class="report-context-badge">{{ $activeUnit->nama }} · Pusat Ekspor</span>
                </div>
                <h1>Pusat Ekspor Laporan</h1>
                <p class="report-description mt-1">Unduh seluruh laporan resmi Gudang Umum (Excel &amp; PDF) dari satu
                    halaman serta pantau riwayat ekspor terbaru.</p>
            </div>
            <div class="report-actions flex flex-wrap gap-2">
                <a class="report-action report-action-secondary inline-flex min-h-11 items-center px-4"
                    href="{{ route('unit-bisnis.admin-gu.laporan.index') }}">← Kembali ke Rekap</a>
            </div>
        </header>

        <section class="report-export-grid" aria-label="Daftar laporan yang tersedia untuk diekspor">
            @foreach ([
            [
                'title' => 'Rekap Persediaan & Mutasi Stok',
                'desc' => 'Saldo awal, masuk Store/pembelian, keluar, qty kembali, selisih opname, HPP unit, dan nilai akhir.',
                'tab' => 'mutasi',
                'view' => null,
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap Pengeluaran Matrix (01–31)',
                'desc' => 'Format arsip matrix barang × tanggal 01–31 (Qty atau Rp) beserta grand total baris & kolom.',
                'tab' => 'pengeluaran_matrix',
                'view' => null,
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap Penerimaan — Daftar Dokumen',
                'desc' => 'Seluruh dokumen penerimaan selesai dari Store & supplier eksternal.',
                'tab' => 'pemasukan',
                'view' => 'dokumen',
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap Penerimaan — Per Barang',
                'desc' => 'Ringkasan pembelian per barang, supplier, nomor surat jalan, qty terima/real/selisih, harga unit, dan total nilai.',
                'tab' => 'pemasukan',
                'view' => 'supplier',
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap Penerimaan — Matrix (01–31)',
                'desc' => 'Matriks qty/nilai penerimaan selesai barang × tanggal 01–31.',
                'tab' => 'pemasukan',
                'view' => 'matrix',
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap per Divisi',
                'desc' => 'Matriks pemakaian bersih barang per divisi (Qty atau Rp).',
                'tab' => 'matriks',
                'view' => null,
                'mode' => 'qty',
            ],
            [
                'title' => 'Rekap Hasil Opname & Barang Rusak',
                'desc' => 'Selisih opname yang diterapkan serta catatan pengembalian barang rusak dari divisi.',
                'tab' => 'selisih',
                'view' => null,
                'mode' => 'qty',
            ],
        ] as $card)
                <article class="report-surface report-export-card">
                    <div>
                        <h2>{{ $card['title'] }}</h2>
                        <p>{{ $card['desc'] }}</p>
                    </div>
                    <form class="report-export-form" method="GET"
                        action="{{ route('unit-bisnis.admin-gu.laporan.export-excel') }}">
                        <input type="hidden" name="tab" value="{{ $card['tab'] }}">
                        @if ($card['view'])
                            <input type="hidden" name="view" value="{{ $card['view'] }}">
                        @endif
                        <div class="report-export-fields">
                            <label>
                                <span>Periode</span>
                                <input class="report-control" type="month" name="period" value="{{ $defaultPeriod }}"
                                    required>
                            </label>
                            @if (in_array($card['tab'], ['pengeluaran_matrix', 'matriks'], true) || $card['view'] === 'matrix')
                                <label>
                                    <span>Mode</span>
                                    <select class="report-control" name="matrix_mode">
                                        <option value="qty">Qty</option>
                                        <option value="rupiah">Nilai (Rp)</option>
                                    </select>
                                </label>
                            @endif
                        </div>
                        <div class="report-export-btns">
                            <button type="submit" class="report-action report-action-secondary">Unduh Excel</button>
                            <button type="submit" formaction="{{ route('unit-bisnis.admin-gu.laporan.export-pdf') }}"
                                class="report-action report-action-primary">Unduh PDF</button>
                        </div>
                    </form>
                </article>
            @endforeach

            <article class="report-surface report-export-card">
                <div>
                    <h2>HPP Harian &amp; Rekap Bulanan (01–31)</h2>
                    <p>Kalkulasi HPP harian metode workbook GU (`P`–`AG`) atau ringkasan bulanan lintas tanggal.</p>
                </div>
                <form class="report-export-form" method="GET"
                    action="{{ route('unit-bisnis.stok.hpp-harian.export-excel') }}">
                    <div class="report-export-fields">
                        <label>
                            <span>Mode</span>
                            <select class="report-control" name="mode">
                                <option value="harian">Harian</option>
                                <option value="bulanan">Bulanan (01–31)</option>
                            </select>
                        </label>
                        <label>
                            <span>Tanggal</span>
                            <input class="report-control" type="date" name="tanggal" value="{{ $defaultDate }}">
                        </label>
                        <label>
                            <span>Bulan</span>
                            <input class="report-control" type="month" name="bulan" value="{{ $defaultPeriod }}">
                        </label>
                    </div>
                    <div class="report-export-btns">
                        <button type="submit" class="report-action report-action-secondary">Unduh Excel</button>
                        <button type="submit" formaction="{{ route('unit-bisnis.stok.hpp-harian.export-pdf') }}"
                            class="report-action report-action-primary">Unduh PDF</button>
                    </div>
                </form>
            </article>
        </section>

        <section class="report-surface overflow-hidden">
            <div class="border-b border-slate-200 px-4 py-4 sm:px-5">
                <h2 class="text-base font-bold text-slate-900">Riwayat Ekspor Terbaru</h2>
                <p class="mt-1 text-xs text-slate-500">Tercatat otomatis pada audit log sistem untuk unit
                    {{ $activeUnit->nama }}.</p>
            </div>
            <div class="overflow-x-auto">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Waktu</th>
                            <th>Pengguna</th>
                            <th>Laporan</th>
                            <th>Format</th>
                            <th>Nama Berkas</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $log)
                            <tr>
                                <td class="tabular-nums">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $log->causer?->name ?? 'Sistem' }}</td>
                                <td>{{ strtoupper(str_replace(['_', '-'], ' ', (string) ($log->changes['report_type'] ?? 'laporan'))) }}
                                </td>
                                <td><span
                                        class="report-context-badge">{{ strtoupper((string) ($log->changes['format'] ?? '-')) }}</span>
                                </td>
                                <td class="text-xs text-slate-600">{{ $log->changes['filename'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">Belum ada riwayat
                                    ekspor untuk unit ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
