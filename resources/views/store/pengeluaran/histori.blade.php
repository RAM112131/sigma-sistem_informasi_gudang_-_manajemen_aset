@extends('layouts.app')

@section('title', 'Pengeluaran Barang — SIGMA Store')
@section('mobile_title', 'Pengeluaran Barang')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/histori.css')
@endpush

@php
    $docsJsonMap = [];
    $detailJsonMap = [];
    foreach ($pengeluaranList as $doc) {
        $dItems = $doc->details ?? collect();
        $dNomor = (string) $doc->nomor_pengeluaran;
        $dWaktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
        $dWaktuLabel = $dWaktu ? \Carbon\Carbon::parse($dWaktu)->translatedFormat('d F Y') : '—';
        $dPenerima = $doc->penerimaLabel();
        $dStatus = strtolower((string) $doc->status);
        $dJenisLabel = ucfirst(str_replace('_', ' ', (string) ($doc->jenis_penerima ?? 'karyawan')));
        $dReceivingStatus = $doc->getAttribute('receiving_status');

        $mappedItems = $dItems
            ->values()
            ->map(static function ($it, $idx): array {
                $hargaSatuan = (float) ($it->hpp_unit_snapshot ?? ($it->hpp_unit_saat_transaksi ?? 0));
                $totalHarga = (float) ($it->nilai_pengeluaran ?? round((float) $it->qty * $hargaSatuan, 4));

                return [
                    'no' => $idx + 1,
                    'kode' => (string) ($it->barang?->kode ?? '—'),
                    'nama' => (string) ($it->barang?->nama ?? '—'),
                    'kategori' => (string) ($it->barang?->kategori?->nama ?? '—'),
                    'satuan' => (string) ($it->satuan?->nama ?? ($it->barang?->satuan?->nama ?? '—')),
                    'qty' => (float) $it->qty,
                    'harga_satuan' => $hargaSatuan,
                    'total_harga' => $totalHarga,
                ];
            })
            ->all();

        $totalNilai = array_sum(array_column($mappedItems, 'total_harga'));
        $totalQty = (float) $dItems->sum('qty');

        $detailJsonMap[$dNomor] = [
            'nomorKeluar' => $dNomor,
            'waktu' => $dWaktuLabel,
            'penerima' => $dPenerima,
            'jenisLabel' => $dJenisLabel,
            'jenisRaw' => (string) ($doc->jenis_penerima ?? 'karyawan'),
            'status' => $dStatus,
            'receivingStatus' => $dReceivingStatus,
            'totalDiterima' => (float) $doc->getAttribute('total_diterima'),
            'totalQtyDokumen' => (float) $doc->getAttribute('total_qty'),
            'totalJenis' => $dItems->count(),
            'totalQty' => $totalQty,
            'totalNilai' => $totalNilai,
            'postUrl' =>
                $dStatus === 'draft' && ($canPostPengeluaran ?? false) ? route('store.pengeluaran.post', $doc) : null,
            'items' => $mappedItems,
        ];

        if ($dStatus !== 'posted') {
            continue;
        }

        $docsJsonMap[$dNomor] = [
            'nomorKeluar' => $dNomor,
            'waktu' => $dWaktuLabel,
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $doc->petugasLabel(),
            'tujuan' => $dPenerima,
            'pemohon' => trim((string) ($doc->pemohon ?? '')) !== '' ? (string) $doc->pemohon : $dPenerima,
            'totalJenis' => $dItems->count(),
            'totalQty' => $totalQty,
            'items' => $mappedItems,
        ];
    }

    if (isset($printDoc) && $printDoc) {
        $docsJsonMap[$printDoc['nomorKeluar']] = [
            'nomorKeluar' => $printDoc['nomorKeluar'],
            'waktu' => $printDoc['waktu'],
            'isLangsung' => true,
            'showKepada' => true,
            'petugas' => $printDoc['petugas'] ?? null,
            'tujuan' => $printDoc['tujuan'] ?? null,
            'totalJenis' => $printDoc['totalJenis'] ?? 0,
            'totalQty' => $printDoc['totalQty'] ?? 0,
            'items' => $printDoc['items'] ?? [],
        ];
    }

    $currentStatus = strtolower((string) ($status ?? ''));
    $baseQuery = array_filter([
        'tab' => 'histori',
        'search' => $search !== '' ? $search : null,
        'tgl_awal' => $tglAwal ?: null,
        'tgl_akhir' => $tglAkhir ?: null,
    ]);
    $hasActiveFilter = $search !== '' || $currentStatus !== '' || !empty($tglAwal) || !empty($tglAkhir);
@endphp

@section('content')
    @include('store.pengeluaran.partials.print_script')

    <div class="expense-history-page" x-data="historiPengeluaranApp({
        docsMap: @js($docsJsonMap),
        detailMap: @js($detailJsonMap),
        autoPrintNomor: @js(session('print_sj')),
    })">

        <header class="page-header expense-history-header">
            <div>
                <h1 class="page-title">Pengeluaran Barang Store</h1>
                <p class="page-subtitle">Catat barang keluar dari Gudang Store dan pantau riwayatnya.</p>
            </div>
        </header>

        @include('store.pengeluaran.partials.tabs')

        <div class="alert-toast alert-toast-danger expense-inline-error" role="alert" x-show="noticeError !== ''" x-cloak>
            <div class="flex-1" x-text="noticeError"></div>
            <button type="button" class="sigma-toast-close" @click="noticeError = ''"
                aria-label="Tutup pesan">&times;</button>
        </div>

        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-pengeluaran-results" :search-value="$search"
            placeholder="Cari nomor dokumen, barang, atau penerima..." aria-label="Cari riwayat pengeluaran"
            :reset-url="route('store.pengeluaran.index', ['tab' => 'histori'])" :hidden="['tab' => 'histori']">
            <label class="sr-only" for="expense-status-filter">Filter status</label>
            <select id="expense-status-filter" name="status" data-filter-label="Status" aria-label="Filter status">
                <option value="">Semua status</option>
                <option value="draft" @selected($currentStatus === 'draft')>Draft</option>
                <option value="posted" @selected($currentStatus === 'posted')>Posted</option>
            </select>

            <label class="sr-only" for="expense-date-from">Tanggal awal</label>
            <input id="expense-date-from" type="date" name="tgl_awal" data-filter-label="Dari" aria-label="Tanggal awal"
                value="{{ $tglAwal ?? '' }}">

            <label class="sr-only" for="expense-date-to">Tanggal akhir</label>
            <input id="expense-date-to" type="date" name="tgl_akhir" data-filter-label="Sampai"
                aria-label="Tanggal akhir" value="{{ $tglAkhir ?? '' }}">
        </x-search.filter-bar>

        <div id="store-pengeluaran-results">
            <div class="expense-history-section-title">
                <h2>Dokumen Pengeluaran</h2>
                <span>{{ number_format($pengeluaranList->total(), 0, ',', '.') }} dokumen</span>
            </div>

            @php
                $expenseHistoryGroups = $pengeluaranList->getCollection()->groupBy(function ($doc) {
                    $waktu = $doc->tanggal_pengeluaran ?? $doc->created_at;

                    return $waktu ? \Carbon\Carbon::parse($waktu)->toDateString() : 'tanpa-tanggal';
                });
            @endphp

            @if ($pengeluaranList->isNotEmpty())
                <div class="expense-mobile-history-list">
                    @foreach ($expenseHistoryGroups as $dateKey => $dayDocs)
                        @php
                            $dateLabel =
                                $dateKey !== 'tanpa-tanggal'
                                    ? \Carbon\Carbon::parse($dateKey)->translatedFormat('d M Y')
                                    : 'Tanpa tanggal';
                        @endphp
                        <section class="expense-mobile-history-group">
                            <div class="expense-mobile-history-date">
                                <span>{{ $dateLabel }}</span>
                                <span>{{ $dayDocs->count() }} dok</span>
                            </div>

                            @foreach ($dayDocs as $doc)
                                @php
                                    $nomorKeluar = (string) $doc->nomor_pengeluaran;
                                    $items = $doc->details ?? collect();
                                    $penerima = $doc->penerimaLabel();
                                    $waktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
                                    $statusLower = strtolower((string) $doc->status);
                                    $jenisLabel = ucfirst(
                                        str_replace('_', ' ', (string) ($doc->jenis_penerima ?? 'karyawan')),
                                    );
                                    $docTotalQty = (float) $items->sum('qty');
                                    $docTotalNilai = (float) $items->sum(static function ($item): float {
                                        $hargaSatuan =
                                            (float) ($item->hpp_unit_snapshot ?? ($item->hpp_unit_saat_transaksi ?? 0));

                                        return (float) ($item->nilai_pengeluaran ??
                                            round((float) $item->qty * $hargaSatuan, 4));
                                    });
                                    $receivingStatus = $doc->getAttribute('receiving_status');
                                    [$unifiedStatusLabel, $unifiedStatusClass] = match (true) {
                                        $statusLower === 'draft' => ['Draft', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'diterima_lengkap'
                                            => ['Diterima lengkap', 'expense-history-badge-received'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'diterima_sebagian'
                                            => ['Diterima sebagian', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'menunggu_posting'
                                            => ['Menunggu posting GU', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' => [
                                            'Menunggu diterima',
                                            'expense-history-badge-dispatched',
                                        ],
                                        default => ['Diserahkan', 'expense-history-badge-received'],
                                    };
                                @endphp

                                <button type="button" class="expense-mobile-history-row"
                                    @click="openDetail(@js($nomorKeluar))"
                                    aria-label="Lihat detail pengeluaran {{ $nomorKeluar }}">
                                    <span class="expense-mobile-history-main">
                                        <span class="expense-mobile-history-top">
                                            <strong class="expense-history-document-number">{{ $nomorKeluar }}</strong>
                                            <span class="expense-history-badge {{ $unifiedStatusClass }}">
                                                {{ $unifiedStatusLabel }}
                                            </span>
                                        </span>
                                        <strong class="expense-mobile-history-recipient">{{ $penerima }}</strong>
                                        <span class="expense-mobile-history-meta">
                                            {{ $jenisLabel }} · {{ $items->count() }} item ·
                                            {{ number_format($docTotalQty, 0, ',', '.') }} qty
                                        </span>
                                    </span>
                                    <span class="expense-mobile-history-side">
                                        <strong class="tabular">
                                            {{ $docTotalNilai > 0 ? 'Rp ' . number_format($docTotalNilai, 0, ',', '.') : '—' }}
                                        </strong>
                                        <span>{{ $waktu ? \Carbon\Carbon::parse($waktu)->format('H:i') : '' }}</span>
                                    </span>
                                    <span class="expense-mobile-history-chevron" aria-hidden="true">›</span>
                                </button>
                            @endforeach
                        </section>
                    @endforeach
                </div>

                <div class="expense-history-table-wrap">
                    <table class="expense-history-table">
                        <thead>
                            <tr>
                                <th style="width:44px;text-align:center;">No</th>
                                <th>No. Pengeluaran</th>
                                <th>Tanggal</th>
                                <th>Penerima</th>
                                <th>Jenis</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pengeluaranList as $doc)
                                @php
                                    $nomorKeluar = (string) $doc->nomor_pengeluaran;
                                    $items = $doc->details ?? collect();
                                    $penerima = $doc->penerimaLabel();
                                    $waktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
                                    $statusLower = strtolower((string) $doc->status);
                                    $jenisLabel = ucfirst(
                                        str_replace('_', ' ', (string) ($doc->jenis_penerima ?? 'karyawan')),
                                    );
                                    $receivingStatus = $doc->getAttribute('receiving_status');
                                    [$unifiedStatusLabel, $unifiedStatusClass] = match (true) {
                                        $statusLower === 'draft' => ['Draft', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'diterima_lengkap'
                                            => ['Diterima lengkap', 'expense-history-badge-received'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'diterima_sebagian'
                                            => ['Diterima sebagian', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' &&
                                            $receivingStatus === 'menunggu_posting'
                                            => ['Menunggu posting GU', 'expense-history-badge-partial'],
                                        $doc->jenis_penerima === 'unit_bisnis' => [
                                            'Menunggu diterima',
                                            'expense-history-badge-dispatched',
                                        ],
                                        default => ['Diserahkan', 'expense-history-badge-received'],
                                    };
                                @endphp
                                <tr>
                                    <td class="tabular" style="text-align:center;color:var(--text-muted);font-weight:700;">
                                        {{ ($pengeluaranList->firstItem() ?? 1) + $loop->index }}
                                    </td>
                                    <td>
                                        <strong class="expense-history-document-number">{{ $nomorKeluar }}</strong>
                                    </td>
                                    <td>{{ $waktu ? \Carbon\Carbon::parse($waktu)->translatedFormat('d M Y') : '—' }}</td>
                                    <td>{{ $penerima }}</td>
                                    <td>{{ $jenisLabel }}</td>
                                    <td>
                                        <span class="expense-history-badge {{ $unifiedStatusClass }}">
                                            {{ $unifiedStatusLabel }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="expense-history-table-actions">
                                            <button type="button" class="btn btn-outline"
                                                @click="openDetail(@js($nomorKeluar))">Detail</button>
                                            @if ($statusLower === 'posted')
                                                <button type="button" class="btn btn-outline"
                                                    @click="printSuratJalan(@js($nomorKeluar))">
                                                    Cetak SJ
                                                </button>
                                            @elseif ($statusLower === 'draft' && ($canPostPengeluaran ?? false))
                                                <form method="POST" action="{{ route('store.pengeluaran.post', $doc) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-primary">Posting</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="card expense-history-empty">
                    <strong>Belum ada riwayat pengeluaran</strong>
                    <p>
                        @if ($hasActiveFilter)
                            Tidak ada dokumen yang sesuai dengan filter saat ini. Coba ubah kata kunci atau reset
                            filter.
                        @else
                            Transaksi pengeluaran yang dicatat Store akan tampil di sini.
                        @endif
                    </p>
                    @if ($hasActiveFilter)
                        <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
                            class="btn btn-outline expense-reset-btn">
                            Reset filter
                        </a>
                    @elseif ($canCreatePengeluaran ?? false)
                        <a href="{{ route('store.pengeluaran.index', ['tab' => 'langsung']) }}"
                            class="btn btn-primary expense-reset-btn">
                            Buat pengeluaran
                        </a>
                    @endif
                </div>
            @endif

            @if ($pengeluaranList->hasPages())
                <div class="expense-history-pagination">
                    {{ $pengeluaranList->links() }}
                </div>
            @endif
        </div>

        {{-- Detail dokumen: bottom sheet di mobile, dialog terpusat di desktop --}}
        <div class="expense-detail-sheet-wrap">
            <x-ui.bottom-sheet name="store-pengeluaran-detail" title="Detail Pengeluaran" maxWidth="760px">
                <div class="expense-detail-sheet" x-show="selectedDoc">
                    <div class="expense-detail-sheet-head">
                        <div>
                            <strong class="expense-history-document-number" x-text="selectedDoc?.nomorKeluar"></strong>
                            <p class="expense-detail-sheet-sub" x-text="selectedDoc?.waktu"></p>
                        </div>
                        <span class="badge expense-history-badge"
                            :class="selectedDoc?.status === 'draft' ? 'expense-history-badge-partial' :
                                'expense-history-badge-received'"
                            x-text="selectedDoc?.status === 'draft' ? 'Draft' : 'Posted'"></span>
                    </div>

                    <dl class="expense-detail-sheet-meta">
                        <div>
                            <dt>Penerima</dt>
                            <dd x-text="selectedDoc?.penerima"></dd>
                        </div>
                        <div>
                            <dt>Jenis</dt>
                            <dd x-text="selectedDoc?.jenisLabel"></dd>
                        </div>
                        <div>
                            <dt>Jumlah Item</dt>
                            <dd
                                x-text="(selectedDoc?.totalJenis || 0) + ' jenis (' + formatNumber(selectedDoc?.totalQty) + ' qty)'">
                            </dd>
                        </div>
                        <div>
                            <dt>Total Harga</dt>
                            <dd x-text="selectedDoc?.totalNilai > 0 ? formatRupiah(selectedDoc?.totalNilai) : '—'"></dd>
                        </div>
                        <div x-show="selectedDoc?.jenisRaw === 'unit_bisnis' && selectedDoc?.status === 'posted'">
                            <dt>Status Terima</dt>
                            <dd
                                x-text="selectedDoc?.receivingStatus === 'diterima_lengkap' ? 'Diterima lengkap' : (selectedDoc?.receivingStatus === 'diterima_sebagian' ? 'Diterima sebagian' : (selectedDoc?.receivingStatus === 'menunggu_posting' ? 'Menunggu posting GU' : 'Belum diterima'))">
                            </dd>
                        </div>
                    </dl>

                    <div class="expense-detail-sheet-items">
                        <h3>Daftar Barang</h3>
                        <template x-for="it in (selectedDoc?.items || [])" :key="'sitem-' + it.no">
                            <article class="expense-detail-item-card">
                                <div class="expense-detail-item-top">
                                    <strong x-text="it.nama"></strong>
                                    <span class="expense-detail-item-qty"
                                        x-text="formatNumber(it.qty) + ' ' + (it.satuan || '')"></span>
                                </div>
                                <div class="expense-detail-item-bottom">
                                    <small x-text="it.kode"></small>
                                    <span x-text="it.total_harga > 0 ? formatRupiah(it.total_harga) : '—'"></span>
                                </div>
                            </article>
                        </template>
                    </div>

                    <div class="expense-detail-sheet-actions">
                        <template x-if="selectedDoc?.postUrl">
                            <form method="POST" :action="selectedDoc.postUrl">
                                @csrf
                                <button type="submit" class="btn btn-primary expense-sheet-cta">
                                    Posting ke Stok
                                </button>
                            </form>
                        </template>
                        <template x-if="selectedDoc?.status === 'posted'">
                            <button type="button" class="btn btn-primary expense-sheet-cta"
                                @click="printSuratJalan(selectedDoc.nomorKeluar)">
                                Cetak Surat Jalan
                            </button>
                        </template>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        </div>
    </div>
@endsection
