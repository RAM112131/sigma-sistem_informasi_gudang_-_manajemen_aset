@extends('layouts.app')

@section('title', 'Histori Pengeluaran — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/histori.css')
@endpush

@php
    $docsJsonMap = [];
    foreach ($paginatedDocs as $doc) {
        $dItems = $doc->details ?? collect();
        $dNomorKeluar = $doc->nomor_sj;
        $dCatatan = (string) ($doc->catatan ?? '');
        $dIsLangsung = $doc->pembelian_id === null;
        $dNomorPr = $doc->pembelian?->nomor_po;
        $dPemohon = $doc->penerima?->name ?? '—';
        $dPetugas = $doc->pengirim?->name ?? 'Admin Store';
        $dTujuan = $doc->unitTujuan?->nama ?? 'Unit Bisnis';
        $dWaktu = $doc->dikirim_at ?? ($doc->tanggal ?? $doc->created_at);

        $docsJsonMap[$dNomorKeluar] = [
            'nomorKeluar' => $dNomorKeluar,
            'waktu' => $dWaktu ? \Carbon\Carbon::parse($dWaktu)->translatedFormat('d F Y') : '—',
            'nomorPr' => $dNomorPr,
            'isLangsung' => $dIsLangsung,
            'showKepada' => true,
            'petugas' => $dPetugas,
            'tujuan' => $dTujuan,
            'pemohon' => $dPemohon,
            'catatan' => $dCatatan,
            'totalJenis' => $dItems->count(),
            'totalQty' => (int) $dItems->sum('qty_dikirim'),
            'items' => $dItems
                ->values()
                ->map(static function ($it, $idx): array {
                    $hargaSatuan = (float) ($it->hpp_asal_snapshot ?? 0);

                    return [
                        'no' => $idx + 1,
                        'kode' => $it->barang?->kode ?? '—',
                        'nama' => $it->barang?->nama ?? '—',
                        'kategori' => $it->barang?->kategori?->nama ?? '—',
                        'satuan' => $it->barang?->satuan?->nama ?? '—',
                        'qty' => (int) $it->qty_dikirim,
                        'harga_satuan' => $hargaSatuan,
                        'total_harga' => round((float) $it->qty_dikirim * $hargaSatuan, 4),
                    ];
                })
                ->all(),
        ];
    }

    foreach ($internalIssues ?? collect() as $issue) {
        $iItems = $issue->details ?? collect();
        $iNomor = $issue->nomor_pengeluaran;
        $iWaktu = $issue->tanggal_pengeluaran ?? $issue->created_at;

        $docsJsonMap[$iNomor] = [
            'nomorKeluar' => $iNomor,
            'waktu' => $iWaktu ? \Carbon\Carbon::parse($iWaktu)->translatedFormat('d F Y') : '—',
            'nomorPr' => null,
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $issue->pencatat?->name ?? 'Admin Store',
            'tujuan' => 'Internal Store',
            'pemohon' => 'Internal / Karyawan',
            'catatan' => (string) ($issue->catatan ?? ''),
            'totalJenis' => $iItems->count(),
            'totalQty' => (float) $iItems->sum('qty'),
            'items' => $iItems
                ->values()
                ->map(static function ($it, $idx): array {
                    $hargaSatuan = (float) ($it->hpp_unit_saat_transaksi ?? 0);
                    $totalHarga = (float) ($it->nilai_pengeluaran ?? 0);
                    if ($hargaSatuan <= 0 && (float) $it->qty > 0 && $totalHarga > 0) {
                        $hargaSatuan = round($totalHarga / (float) $it->qty, 6);
                    }
                    if ($totalHarga <= 0) {
                        $totalHarga = round((float) $it->qty * $hargaSatuan, 4);
                    }

                    return [
                        'no' => $idx + 1,
                        'kode' => $it->barang?->kode ?? '—',
                        'nama' => $it->barang?->nama ?? '—',
                        'kategori' => $it->barang?->kategori?->nama ?? '—',
                        'satuan' => $it->barang?->satuan?->nama ?? '—',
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
                            alert('Data dokumen ' + nomorKeluar + ' tidak ditemukan.');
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
                <h1 class="page-title">Histori Distribusi</h1>
                <p class="page-subtitle">Riwayat seluruh dokumen pengeluaran barang yang telah diproses oleh Gudang Store.
                </p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')


        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-pengeluaran-results" :search-value="$search"
            placeholder="Cari no. dokumen, barang, kode, req, pemohon..." aria-label="Cari histori pengeluaran"
            :reset-url="route('store.pengeluaran.index', ['tab' => 'histori'])" :hidden="['tab' => 'histori']">
            <label for="histori-status-filter" class="sr-only">Filter status pengeluaran</label>
            <select id="histori-status-filter" name="status" data-filter-label="Status"
                aria-label="Filter status pengeluaran">
                <option value="">Semua Status</option>
                <option value="diminta" @selected(($status ?? '') === 'diminta')>Menunggu Pengiriman</option>
                <option value="dikirim" @selected(($status ?? '') === 'dikirim')>Dalam Pengiriman</option>
                <option value="diterima" @selected(($status ?? '') === 'diterima')>Selesai / Diterima</option>
            </select>

            <label for="histori-tgl-awal" class="sr-only">Tanggal awal</label>
            <input id="histori-tgl-awal" type="date" name="tgl_awal" data-filter-label="Dari" aria-label="Tanggal awal"
                value="{{ $tglAwal }}">

            <label for="histori-tgl-akhir" class="sr-only">Tanggal akhir</label>
            <input id="histori-tgl-akhir" type="date" name="tgl_akhir" data-filter-label="Sampai"
                aria-label="Tanggal akhir" value="{{ $tglAkhir }}">
        </x-search.filter-bar>

        <div id="store-pengeluaran-results">

            <div class="expense-history-summary" role="status">
                Menampilkan <strong>{{ $paginatedDocs->firstItem() ?? 0 }}–{{ $paginatedDocs->lastItem() ?? 0 }}</strong>
                dari <strong>{{ $paginatedDocs->total() }}</strong> dokumen pengeluaran
            </div>

            <div class="expense-history-list">
                @forelse($paginatedDocs as $doc)
                    @php
                        $groupKey = $doc->nomor_sj;
                        $items = $doc->details ?? collect();
                        $nomorKeluar = $doc->nomor_sj;
                        $isLangsung = $doc->pembelian_id === null;
                        $nomorPr = $doc->pembelian?->nomor_po;
                        $tujuan = $doc->unitTujuan?->nama ?? 'Unit Bisnis';
                        $petugas = $doc->pengirim?->name ?? 'Admin Store';
                        $waktu = $doc->dikirim_at ?? ($doc->tanggal ?? $doc->created_at);
                        $statusLower = strtolower((string) $doc->status);
                        $pemohon = $doc->penerima?->name ?? '—';
                    @endphp

                    <article class="card expense-history-card">
                        <div class="expense-history-card-header">
                            <div>
                                <h2 class="expense-history-document">
                                    <span class="expense-history-document-number">{{ $nomorKeluar }}</span>
                                    @if ($isLangsung)
                                        <span class="expense-history-direct">Langsung</span>
                                    @endif
                                    <span class="expense-history-header-meta">
                                        <span>Pemohon: <strong>{{ $pemohon }}</strong></span>
                                        <span>Petugas: <strong>{{ $petugas }}</strong></span>
                                    </span>
                                </h2>
                                <div class="expense-history-card-meta">
                                    <span>{{ $waktu ? \Carbon\Carbon::parse($waktu)->translatedFormat('d M Y, H:i') : '—' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>No. PO/Ref: <strong>{{ $nomorPr ?: '—' }}</strong></span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $items->count() }} item</span>
                                </div>
                            </div>

                            <div class="expense-history-card-actions">
                                @if (in_array($statusLower, ['draft', 'disiapkan', 'diminta'], true))
                                    <span class="badge"
                                        style="background:#FEF3D6; color:#B45309; padding:4px 10px; font-weight:700; border-radius:999px; font-size:var(--history-helper);">Menunggu
                                        Pengiriman</span>
                                @elseif ($statusLower === 'diterima')
                                    <span class="expense-history-badge expense-history-badge-received">Diterima</span>
                                @elseif ($statusLower === 'diterima_sebagian')
                                    <span class="expense-history-badge expense-history-badge-partial">Sebagian
                                        diterima</span>
                                @else
                                    <span class="expense-history-badge expense-history-badge-dispatched">Dikirim</span>
                                @endif
                                <span class="expense-history-item-count">Tujuan: {{ $tujuan }}</span>
                                @if (in_array($statusLower, ['draft', 'disiapkan'], true))
                                    <form method="POST" action="{{ route('store.transfer.dispatch', $doc) }}"
                                        style="display:inline;">
                                        @csrf
                                        <button type="submit" class="btn btn-primary"
                                            style="min-height:32px; padding:4px 12px; font-size:0.8rem;">
                                            Kirim &amp; Potong Stok
                                        </button>
                                    </form>
                                @endif
                                <button type="button" class="btn btn-outline expense-history-print"
                                    @click="printSuratJalan(@js($nomorKeluar))">
                                    <svg aria-hidden="true" width="15" height="15" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2">
                                        <polyline points="6 9 6 2 18 2 18 9" />
                                        <path
                                            d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2" />
                                        <rect x="6" y="14" width="12" height="8" />
                                    </svg>
                                    Cetak Surat Jalan
                                </button>
                                <button type="button" class="btn btn-outline"
                                    aria-controls="expense-history-details-{{ $loop->index }}"
                                    :aria-expanded="expandedDoc === @js($groupKey)"
                                    @click="expandedDoc = (expandedDoc === @js($groupKey) ? null : @js($groupKey))">
                                    <span
                                        x-text="expandedDoc === @js($groupKey) ? 'Tutup Detail' : 'Detail Barang'"></span>
                                    <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="2"
                                        :style="expandedDoc === @js($groupKey) ? 'transform:rotate(180deg)' : ''">
                                        <path d="m6 9 6 6 6-6" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div id="expense-history-details-{{ $loop->index }}" class="expense-history-details"
                            x-show="expandedDoc === @js($groupKey)" x-cloak
                            x-transition:enter="transition ease-out duration-150"
                            x-transition:enter-start="opacity-0 transform -translate-y-1"
                            x-transition:enter-end="opacity-100 transform translate-y-0">
                            <div class="table-responsive expense-history-detail-table">
                                <table class="data-table" style="width:100%;margin:0;">
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th>Kode</th>
                                            <th>Satuan</th>
                                            <th style="text-align:center;">Qty Dikirim</th>
                                            <th style="text-align:center;">Qty Diterima</th>
                                            <th style="text-align:right;">Harga per unit</th>
                                            <th style="text-align:right;">Total harga</th>
                                            <th>Status</th>
                                            <th>Info Pengiriman</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($items as $item)
                                            <tr>
                                                <td><strong>{{ optional($item->barang)->nama ?? '—' }}</strong></td>
                                                <td class="tabular">{{ optional($item->barang)->kode ?? '—' }}</td>
                                                <td>{{ optional(optional($item->barang)->satuan)->nama ?? '—' }}</td>
                                                <td class="tabular" style="text-align:center;font-weight:700;">
                                                    {{ number_format((float) $item->qty_dikirim, 0, ',', '.') }}</td>
                                                <td class="tabular"
                                                    style="text-align:center;font-weight:700; color:{{ (float) $item->qty_diterima > 0 ? '#15803D' : '#94A3B8' }};">
                                                    {{ (float) $item->qty_diterima > 0 ? number_format((float) $item->qty_diterima, 0, ',', '.') : '—' }}
                                                </td>
                                                <td class="tabular" style="text-align:right;white-space:nowrap;">
                                                    {{ (float) $item->hpp_asal_snapshot > 0 ? 'Rp ' . number_format((float) $item->hpp_asal_snapshot, 0, ',', '.') : '—' }}
                                                </td>
                                                <td class="tabular"
                                                    style="text-align:right;font-weight:700;white-space:nowrap;">
                                                    {{ (float) $item->hpp_asal_snapshot > 0 ? 'Rp ' . number_format((float) $item->qty_dikirim * (float) $item->hpp_asal_snapshot, 0, ',', '.') : '—' }}
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge badge-neutral">{{ ucfirst(strtolower((string) $doc->status)) }}</span>
                                                </td>
                                                <td>
                                                    <div style="font-size:0.78rem; color:#64748B;">
                                                        {{ $doc->dikirim_at ? $doc->dikirim_at->translatedFormat('d M Y, H:i') : '—' }}
                                                    </div>
                                                </td>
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
                            @if ($search || $tglAwal || $tglAkhir)
                                Tidak ada dokumen yang sesuai dengan pencarian atau rentang tanggal. Coba ubah filter yang
                                dipilih.
                            @else
                                Transaksi yang telah diproses oleh Store akan tampil di sini.
                            @endif
                        </p>
                    </div>
                @endforelse
            </div>

            @if ($paginatedDocs->hasPages())
                <div class="mt-4">
                    {{ $paginatedDocs->links() }}
                </div>
            @endif

            @if (($internalIssues ?? collect())->isNotEmpty())
                <div class="expense-history-summary mt-6" role="status">
                    Pengeluaran Internal / Karyawan Store (<strong>{{ $internalIssues->count() }}</strong> dokumen terbaru)
                </div>
                <div class="expense-history-list">
                    @foreach ($internalIssues as $issue)
                        @php
                            $iNomor = $issue->nomor_pengeluaran;
                            $iItems = $issue->details ?? collect();
                            $iWaktu = $issue->tanggal_pengeluaran ?? $issue->created_at;
                        @endphp
                        <article class="card expense-history-card">
                            <div class="expense-history-card-header">
                                <div>
                                    <h2 class="expense-history-document">
                                        <span class="expense-history-document-number">{{ $iNomor }}</span>
                                        <span class="expense-history-direct">Internal Store</span>
                                        <span class="expense-history-header-meta">
                                            <span>Petugas:
                                                <strong>{{ $issue->pencatat?->name ?? 'Admin Store' }}</strong></span>
                                        </span>
                                    </h2>
                                    <div class="expense-history-card-meta">
                                        <span>{{ $iWaktu ? \Carbon\Carbon::parse($iWaktu)->translatedFormat('d M Y') : '—' }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $issue->catatan ?? '—' }}</span>
                                        <span aria-hidden="true">·</span>
                                        <span>{{ $iItems->count() }} item</span>
                                    </div>
                                </div>
                                <div class="expense-history-card-actions">
                                    <span class="expense-history-badge expense-history-badge-received">Posted</span>
                                    <button type="button" class="btn btn-outline expense-history-print"
                                        @click="printSuratJalan(@js($iNomor))">
                                        Cetak Surat Jalan
                                    </button>
                                    <button type="button" class="btn btn-outline"
                                        aria-controls="expense-history-details-internal-{{ $loop->index }}"
                                        :aria-expanded="expandedDoc === @js($iNomor)"
                                        @click="expandedDoc = (expandedDoc === @js($iNomor) ? null : @js($iNomor))">
                                        <span
                                            x-text="expandedDoc === @js($iNomor) ? 'Tutup Detail' : 'Detail Barang'"></span>
                                        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24"
                                            fill="none" stroke="currentColor" stroke-width="2"
                                            :style="expandedDoc === @js($iNomor) ? 'transform:rotate(180deg)' :
                                                ''">
                                            <path d="m6 9 6 6 6-6" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <div id="expense-history-details-internal-{{ $loop->index }}"
                                class="expense-history-details" x-show="expandedDoc === @js($iNomor)"
                                x-cloak x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 transform -translate-y-1"
                                x-transition:enter-end="opacity-100 transform translate-y-0">
                                <div class="table-responsive expense-history-detail-table">
                                    <table class="data-table" style="width:100%;margin:0;">
                                        <thead>
                                            <tr>
                                                <th>Nama Barang</th>
                                                <th>Kode</th>
                                                <th>Satuan</th>
                                                <th style="text-align:center;">Qty</th>
                                                <th style="text-align:right;">Harga per unit</th>
                                                <th style="text-align:right;">Total harga</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($iItems as $item)
                                                @php
                                                    $internalHarga = (float) ($item->hpp_unit_saat_transaksi ?? 0);
                                                    $internalTotal = (float) ($item->nilai_pengeluaran ?? 0);
                                                    if (
                                                        $internalHarga <= 0 &&
                                                        (float) $item->qty > 0 &&
                                                        $internalTotal > 0
                                                    ) {
                                                        $internalHarga = $internalTotal / (float) $item->qty;
                                                    }
                                                    if ($internalTotal <= 0) {
                                                        $internalTotal = (float) $item->qty * $internalHarga;
                                                    }
                                                @endphp
                                                <tr>
                                                    <td><strong>{{ optional($item->barang)->nama ?? '—' }}</strong></td>
                                                    <td class="tabular">{{ optional($item->barang)->kode ?? '—' }}</td>
                                                    <td>{{ optional(optional($item->barang)->satuan)->nama ?? '—' }}</td>
                                                    <td class="tabular" style="text-align:center;font-weight:700;">
                                                        {{ number_format((float) $item->qty, 0, ',', '.') }}</td>
                                                    <td class="tabular" style="text-align:right;white-space:nowrap;">
                                                        {{ $internalHarga > 0 ? 'Rp ' . number_format($internalHarga, 0, ',', '.') : '—' }}
                                                    </td>
                                                    <td class="tabular"
                                                        style="text-align:right;font-weight:700;white-space:nowrap;">
                                                        {{ $internalTotal > 0 ? 'Rp ' . number_format($internalTotal, 0, ',', '.') : '—' }}
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </div>

    </div>
@endsection
