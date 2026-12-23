@extends('layouts.app')

@section('title', 'Histori Pengeluaran — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/histori.css')
@endpush

@php
    $docsJsonMap = [];
    foreach ($pengeluaranList as $doc) {
        if (strtolower((string) $doc->status) !== 'posted') {
            continue;
        }

        $dItems = $doc->details ?? collect();
        $dNomor = $doc->nomor_pengeluaran;
        $dWaktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
        $dPenerima = $doc->penerimaLabel();

        $docsJsonMap[$dNomor] = [
            'nomorKeluar' => $dNomor,
            'waktu' => $dWaktu ? \Carbon\Carbon::parse($dWaktu)->translatedFormat('d F Y') : '—',
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $doc->petugasLabel(),
            'tujuan' => $dPenerima,
            'pemohon' => trim((string) ($doc->pemohon ?? '')) !== '' ? (string) $doc->pemohon : $dPenerima,
            'sumberPencatatan' => $doc->sumber_pencatatan,
            'nomorBuktiAsal' => $doc->nomor_bukti_asal,
            'tanggalBuktiAsal' => $doc->tanggal_bukti_asal?->format('d/m/Y'),
            'catatan' => (string) ($doc->catatan ?? ''),
            'totalJenis' => $dItems->count(),
            'totalQty' => (float) $dItems->sum('qty'),
            'items' => $dItems
                ->values()
                ->map(static function ($it, $idx): array {
                    $hargaSatuan = (float) ($it->hpp_unit_snapshot ?? ($it->hpp_unit_saat_transaksi ?? 0));
                    $totalHarga = (float) ($it->nilai_pengeluaran ?? round((float) $it->qty * $hargaSatuan, 4));

                    return [
                        'no' => $idx + 1,
                        'kode' => $it->barang?->kode ?? '—',
                        'nama' => $it->barang?->nama ?? '—',
                        'kategori' => $it->barang?->kategori?->nama ?? '—',
                        'satuan' => $it->satuan?->nama ?? ($it->barang?->satuan?->nama ?? '—'),
                        'qty' => (float) $it->qty,
                        'harga_satuan' => $hargaSatuan,
                        'total_harga' => $totalHarga,
                    ];
                })
                ->all(),
        ];
    }

    if (isset($printDoc) && $printDoc) {
        $docsJsonMap[$printDoc['nomorKeluar']] = $printDoc;
    }
@endphp

@section('content')
    @include('store.pengeluaran.partials.print_script')

    <script>
        (function() {
            function historiPengeluaranApp() {
                return {
                    expandedDoc: null,
                    docsMap: @js($docsJsonMap),

                    init() {
                        @if (session('print_sj'))
                            const targetNomor = @js(session('print_sj'));
                            this.$nextTick(() => {
                                setTimeout(() => {
                                    this.printSuratJalan(targetNomor);
                                }, 300);
                            });
                        @endif
                    },

                    printSuratJalan(nomorKeluar) {
                        const doc = this.docsMap[nomorKeluar];
                        if (!doc) {
                            alert('Data dokumen ' + nomorKeluar + ' tidak ditemukan atau belum diposting.');
                            return;
                        }
                        window.printSuratJalanDirect(doc);
                    }
                };
            }

            window.historiPengeluaranApp = historiPengeluaranApp;
            if (window.Alpine) {
                window.Alpine.data('historiPengeluaranApp', historiPengeluaranApp);
            }
            document.addEventListener('alpine:init', function() {
                Alpine.data('historiPengeluaranApp', historiPengeluaranApp);
            });
        })();
    </script>

    <div class="expense-history-page" x-data="historiPengeluaranApp()" x-init="init()">

        <div class="page-header mb-3">
            <div>
                <h1 class="page-title">Histori Pengeluaran</h1>
                <p class="page-subtitle">Riwayat dokumen pengeluaran barang dari Gudang Store ke divisi, karyawan, dan unit
                    bisnis lain.</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-pengeluaran-results" :search-value="$search"
            placeholder="Cari no. dokumen, barang, kode, penerima, petugas, bukti, catatan..."
            aria-label="Cari histori pengeluaran" :reset-url="route('store.pengeluaran.index', ['tab' => 'histori'])" :hidden="['tab' => 'histori']">
            <label for="histori-status-filter" class="sr-only">Filter status pengeluaran</label>
            <select id="histori-status-filter" name="status" data-filter-label="Status"
                aria-label="Filter status pengeluaran">
                <option value="">Semua Status</option>
                <option value="draft" @selected(($status ?? '') === 'draft')>Draft</option>
                <option value="posted" @selected(($status ?? '') === 'posted')>Posted</option>
            </select>

            <label for="histori-tgl-awal" class="sr-only">Tanggal awal</label>
            <input id="histori-tgl-awal" type="date" name="tgl_awal" data-filter-label="Dari" aria-label="Tanggal awal"
                value="{{ $tglAwal ?? '' }}">

            <label for="histori-tgl-akhir" class="sr-only">Tanggal akhir</label>
            <input id="histori-tgl-akhir" type="date" name="tgl_akhir" data-filter-label="Sampai"
                aria-label="Tanggal akhir" value="{{ $tglAkhir ?? '' }}">
        </x-search.filter-bar>

        <div id="store-pengeluaran-results">
            <div class="expense-history-summary" role="status">
                Menampilkan
                <strong>{{ $pengeluaranList->firstItem() ?? 0 }}–{{ $pengeluaranList->lastItem() ?? 0 }}</strong>
                dari <strong>{{ $pengeluaranList->total() }}</strong> dokumen pengeluaran
            </div>

            <div class="expense-history-list">
                @forelse($pengeluaranList as $doc)
                    @php
                        $groupKey = $doc->nomor_pengeluaran;
                        $items = $doc->details ?? collect();
                        $nomorKeluar = $doc->nomor_pengeluaran;
                        $penerima = $doc->penerimaLabel();
                        $pemohon = trim((string) ($doc->pemohon ?? ''));
                        $petugas = $doc->petugasLabel();
                        $waktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
                        $statusLower = strtolower((string) $doc->status);
                        $receivingStatus = $doc->getAttribute('receiving_status');
                        $sumberLabel = match ($doc->sumber_pencatatan) {
                            'bukti_kertas' => 'Bukti Kertas',
                            'impor_excel' => 'Impor Excel',
                            default => 'Dokumen Internal',
                        };
                    @endphp

                    <article class="card expense-history-card">
                        <div class="expense-history-card-header">
                            <div>
                                <h2 class="expense-history-document">
                                    <span class="expense-history-document-number">{{ $nomorKeluar }}</span>
                                    <span class="expense-history-header-meta">
                                        <span>Penerima: <strong>{{ $penerima }}</strong></span>
                                        @if ($pemohon !== '' && $pemohon !== $penerima)
                                            <span>Pemohon: <strong>{{ $pemohon }}</strong></span>
                                        @endif
                                        <span>Petugas: <strong>{{ $petugas }}</strong></span>
                                    </span>
                                </h2>
                                <div class="expense-history-card-meta">
                                    <span>{{ $waktu ? \Carbon\Carbon::parse($waktu)->translatedFormat('d M Y') : '—' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ ucfirst(str_replace('_', ' ', (string) ($doc->jenis_penerima ?? 'karyawan'))) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $items->count() }} item</span>
                                    @if ($doc->unit_peminta_teks)
                                        <span aria-hidden="true">·</span>
                                        <span>Unit: {{ $doc->unit_peminta_teks }}</span>
                                    @endif
                                    @if ($doc->catatan)
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $doc->catatan }}</span>
                                    @endif
                                </div>
                                <div class="expense-history-card-meta">
                                    <span>Sumber: {{ $sumberLabel }}</span>
                                    @if ($doc->nomor_bukti_asal)
                                        <span aria-hidden="true">·</span>
                                        <span>No. Bukti: {{ $doc->nomor_bukti_asal }}</span>
                                    @endif
                                    @if ($doc->tanggal_bukti_asal)
                                        <span aria-hidden="true">·</span>
                                        <span>Tgl. Bukti: {{ $doc->tanggal_bukti_asal->format('d/m/Y') }}</span>
                                    @endif
                                    @if ($doc->file_bukti_path)
                                        <span aria-hidden="true">·</span>
                                        <span>Lampiran: {{ basename((string) $doc->file_bukti_path) }}</span>
                                    @endif
                                </div>
                            </div>

                            <div class="expense-history-card-actions">
                                @if ($statusLower === 'draft')
                                    <span class="badge expense-history-badge expense-history-badge-partial">Draft</span>
                                @else
                                    <span class="expense-history-badge expense-history-badge-received">Posted</span>
                                @endif

                                @if ($statusLower === 'posted' && $doc->jenis_penerima === 'unit_bisnis')
                                    @if ($receivingStatus === 'diterima_lengkap')
                                        <span class="expense-history-badge expense-history-badge-received">
                                            Diterima lengkap
                                            {{ number_format((float) $doc->getAttribute('total_diterima'), 0, ',', '.') }}/{{ number_format((float) $doc->getAttribute('total_qty'), 0, ',', '.') }}
                                        </span>
                                    @elseif ($receivingStatus === 'diterima_sebagian')
                                        <span class="expense-history-badge expense-history-badge-partial">
                                            Diterima sebagian
                                            {{ number_format((float) $doc->getAttribute('total_diterima'), 0, ',', '.') }}/{{ number_format((float) $doc->getAttribute('total_qty'), 0, ',', '.') }}
                                        </span>
                                    @else
                                        <span class="expense-history-badge expense-history-badge-dispatched">
                                            Belum diterima
                                        </span>
                                    @endif
                                @endif

                                @if ($statusLower === 'draft' && ($canPostPengeluaran ?? false))
                                    <form method="POST" action="{{ route('store.pengeluaran.post', $doc) }}"
                                        style="display:inline;">
                                        @csrf
                                        <button type="submit" class="btn btn-primary"
                                            style="min-height:32px; padding:4px 12px; font-size:0.8rem;">
                                            Posting ke Stok
                                        </button>
                                    </form>
                                @endif

                                @if ($statusLower === 'posted')
                                    <button type="button" class="btn btn-outline expense-history-print"
                                        @click="printSuratJalan(@js($nomorKeluar))">
                                        Cetak Surat Jalan
                                    </button>
                                @endif
                                <button type="button" class="btn btn-outline"
                                    aria-controls="expense-history-details-{{ $loop->index }}"
                                    :aria-expanded="expandedDoc === @js($groupKey)"
                                    @click="expandedDoc = (expandedDoc === @js($groupKey) ? null : @js($groupKey))">
                                    <span
                                        x-text="expandedDoc === @js($groupKey) ? 'Tutup Detail' : 'Detail Barang'"></span>
                                </button>
                            </div>
                        </div>

                        <div id="expense-history-details-{{ $loop->index }}" class="expense-history-details"
                            x-show="expandedDoc === @js($groupKey)" x-cloak>
                            <div class="table-responsive expense-history-detail-table">
                                <table class="data-table" style="width:100%;margin:0;">
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th>Kode</th>
                                            <th>Kategori</th>
                                            <th>Satuan</th>
                                            <th style="text-align:center;">Qty</th>
                                            <th style="text-align:right;">Harga per unit</th>
                                            <th style="text-align:right;">Total harga</th>
                                            <th>Kategori Penggunaan</th>
                                            <th>Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($items as $item)
                                            @php
                                                $hargaSatuan =
                                                    (float) ($item->hpp_unit_snapshot ??
                                                        ($item->hpp_unit_saat_transaksi ?? 0));
                                                $totalHarga =
                                                    (float) ($item->nilai_pengeluaran ??
                                                        round((float) $item->qty * $hargaSatuan, 4));
                                                $kategoriPenggunaanLabel = match ($item->kategori_penggunaan) {
                                                    'produksi' => 'Produksi',
                                                    'teknisi' => 'Teknisi',
                                                    'operasional' => 'Operasional',
                                                    'lainnya' => 'Lainnya',
                                                    default => 'Belum Diklasifikasikan',
                                                };
                                            @endphp
                                            <tr>
                                                <td><strong>{{ optional($item->barang)->nama ?? '—' }}</strong></td>
                                                <td class="tabular">{{ optional($item->barang)->kode ?? '—' }}</td>
                                                <td>{{ optional(optional($item->barang)->kategori)->nama ?? '—' }}</td>
                                                <td>{{ optional($item->satuan)->nama ?? (optional(optional($item->barang)->satuan)->nama ?? '—') }}
                                                </td>
                                                <td class="tabular" style="text-align:center;font-weight:700;">
                                                    {{ number_format((float) $item->qty, 0, ',', '.') }}</td>
                                                <td class="tabular" style="text-align:right;white-space:nowrap;">
                                                    {{ $hargaSatuan > 0 ? 'Rp ' . number_format($hargaSatuan, 0, ',', '.') : '—' }}
                                                </td>
                                                <td class="tabular"
                                                    style="text-align:right;font-weight:700;white-space:nowrap;">
                                                    {{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}
                                                </td>
                                                <td>{{ $kategoriPenggunaanLabel }}</td>
                                                <td>{{ $item->keterangan_detail ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </article>
                @empty
                    <div class="card expense-history-empty">
                        <strong>Belum ada histori pengeluaran</strong>
                        <p>
                            @if ($search || ($tglAwal ?? null) || ($tglAkhir ?? null))
                                Tidak ada dokumen yang sesuai dengan pencarian atau rentang tanggal. Coba ubah filter yang
                                dipilih.
                            @else
                                Transaksi pengeluaran yang dicatat Store akan tampil di sini.
                            @endif
                        </p>
                    </div>
                @endforelse
            </div>

            @if ($pengeluaranList->hasPages())
                <div class="mt-4">
                    {{ $pengeluaranList->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
