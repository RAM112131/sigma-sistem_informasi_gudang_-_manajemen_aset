@extends('layouts.app')

@section('title', 'Riwayat Pengeluaran — SIGMA Store')
@section('mobile_title', 'Pengeluaran Store')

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
    $statusChips = [
        ['label' => 'Semua', 'value' => '', 'url' => route('store.pengeluaran.index', $baseQuery)],
        [
            'label' => 'Draft',
            'value' => 'draft',
            'url' => route('store.pengeluaran.index', [...$baseQuery, 'status' => 'draft']),
        ],
        [
            'label' => 'Posted',
            'value' => 'posted',
            'url' => route('store.pengeluaran.index', [...$baseQuery, 'status' => 'posted']),
        ],
    ];
    $hasActiveFilter = $search !== '' || $currentStatus !== '' || !empty($tglAwal) || !empty($tglAkhir);
@endphp

@section('content')
    @include('store.pengeluaran.partials.print_script')

    <div class="expense-history-page" x-data="historiPengeluaranApp({
        docsMap: @js($docsJsonMap),
        detailMap: @js($detailJsonMap),
        autoPrintNomor: @js(session('print_sj')),
    })" x-init="init()"
        @resize.window="if (window.matchMedia('(min-width: 1024px)').matches) $dispatch('close-sheet', 'store-pengeluaran-detail')">

        <header class="page-header expense-history-header">
            <div>
                <h1 class="page-title">Riwayat Pengeluaran</h1>
                <p class="page-subtitle">Riwayat pengeluaran barang dari Gudang Store ke karyawan, divisi, dan unit
                    bisnis lain.</p>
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

        <nav class="expense-status-chips" aria-label="Filter cepat status pengeluaran">
            @foreach ($statusChips as $chip)
                <a href="{{ $chip['url'] }}"
                    class="expense-status-chip {{ $currentStatus === $chip['value'] ? 'is-active' : '' }}"
                    @if ($currentStatus === $chip['value']) aria-current="true" @endif>
                    {{ $chip['label'] }}
                </a>
            @endforeach
        </nav>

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
                        $waktu = $doc->tanggal_pengeluaran ?? $doc->created_at;
                        $statusLower = strtolower((string) $doc->status);
                        $receivingStatus = $doc->getAttribute('receiving_status');
                        $docTotalNilai = (float) $items->sum(static function ($it): float {
                            $h = (float) ($it->hpp_unit_snapshot ?? ($it->hpp_unit_saat_transaksi ?? 0));

                            return (float) ($it->nilai_pengeluaran ?? round((float) $it->qty * $h, 4));
                        });
                    @endphp

                    <article class="card expense-history-card">
                        <div class="expense-history-card-header">
                            <div class="expense-history-card-info">
                                <div class="expense-history-title-row">
                                    <h2 class="expense-history-document-number">{{ $nomorKeluar }}</h2>
                                    @if ($statusLower === 'draft')
                                        <span class="badge expense-history-badge expense-history-badge-partial">Draft</span>
                                    @else
                                        <span
                                            class="badge expense-history-badge expense-history-badge-received">Posted</span>
                                    @endif
                                </div>

                                <p class="expense-history-recipient">Penerima: <strong>{{ $penerima }}</strong></p>

                                <div class="expense-history-card-meta">
                                    <span>{{ $waktu ? \Carbon\Carbon::parse($waktu)->translatedFormat('d M Y') : '—' }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ ucfirst(str_replace('_', ' ', (string) ($doc->jenis_penerima ?? 'karyawan'))) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $items->count() }} item</span>
                                    @if ($docTotalNilai > 0)
                                        <span aria-hidden="true">·</span>
                                        <strong class="tabular">Rp
                                            {{ number_format($docTotalNilai, 0, ',', '.') }}</strong>
                                    @endif
                                </div>

                                @if ($statusLower === 'posted' && $doc->jenis_penerima === 'unit_bisnis')
                                    <div class="expense-history-receiving">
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
                                    </div>
                                @endif
                            </div>

                            <div class="expense-history-card-actions">
                                @if ($statusLower === 'draft' && ($canPostPengeluaran ?? false))
                                    <form method="POST" action="{{ route('store.pengeluaran.post', $doc) }}"
                                        class="expense-post-form">
                                        @csrf
                                        <button type="submit" class="btn btn-primary expense-action-btn">
                                            Posting ke Stok
                                        </button>
                                    </form>
                                @endif

                                @if ($statusLower === 'posted')
                                    <button type="button"
                                        class="btn btn-outline expense-history-print expense-desktop-only-btn"
                                        @click="printSuratJalan(@js($nomorKeluar))">
                                        Cetak Surat Jalan
                                    </button>
                                @endif

                                <button type="button" class="btn btn-outline expense-action-btn"
                                    aria-controls="expense-history-details-{{ $loop->index }}"
                                    :aria-expanded="(expandedDoc === @js($groupKey)).toString()"
                                    @click="toggleDesktopDetail(@js($groupKey))">
                                    <span
                                        x-text="expandedDoc === @js($groupKey) ? 'Tutup Detail' : 'Detail Barang'">Detail
                                        Barang</span>
                                </button>
                            </div>
                        </div>

                        <div id="expense-history-details-{{ $loop->index }}" class="expense-history-details"
                            x-show="expandedDoc === @js($groupKey)" x-cloak>
                            <div class="table-responsive expense-history-detail-table">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th>Kode</th>
                                            <th>Satuan</th>
                                            <th class="col-center">Qty</th>
                                            <th class="col-right">Harga per unit</th>
                                            <th class="col-right">Total harga</th>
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
                                            @endphp
                                            <tr>
                                                <td><strong>{{ optional($item->barang)->nama ?? '—' }}</strong></td>
                                                <td class="tabular">{{ optional($item->barang)->kode ?? '—' }}</td>
                                                <td>{{ optional($item->satuan)->nama ?? (optional(optional($item->barang)->satuan)->nama ?? '—') }}
                                                </td>
                                                <td class="tabular col-center col-bold">
                                                    {{ number_format((float) $item->qty, 0, ',', '.') }}</td>
                                                <td class="tabular col-right text-nowrap">
                                                    {{ $hargaSatuan > 0 ? 'Rp ' . number_format($hargaSatuan, 0, ',', '.') : '—' }}
                                                </td>
                                                <td class="tabular col-right col-bold text-nowrap">
                                                    {{ $totalHarga > 0 ? 'Rp ' . number_format($totalHarga, 0, ',', '.') : '—' }}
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
                        @endif
                    </div>
                @endforelse
            </div>

            @if ($pengeluaranList->hasPages())
                <div class="expense-history-pagination">
                    {{ $pengeluaranList->links() }}
                </div>
            @endif
        </div>

        {{-- Bottom Sheet Detail Dokumen (Khusus Mobile < 1024px) --}}
        <div class="expense-detail-sheet-wrap">
            <x-ui.bottom-sheet name="store-pengeluaran-detail" title="Detail Pengeluaran" maxWidth="560px">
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
                            <dt>Total Nilai</dt>
                            <dd x-text="selectedDoc?.totalNilai > 0 ? formatRupiah(selectedDoc?.totalNilai) : '—'"></dd>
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
