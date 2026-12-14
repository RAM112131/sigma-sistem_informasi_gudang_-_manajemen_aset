@extends('layouts.app')

@section('title', 'Histori Pengeluaran & Transfer — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/histori.css')
@endpush

@php
    $docsJsonMap = [];
    foreach ($transfers as $doc) {
        $dItems = $doc->details ?? collect();
        $dNomorKeluar = $doc->nomor_sj;
        $dCatatan = (string) ($doc->catatan ?? '');
        $dNomorPr = $doc->pembelian?->nomor_po;
        $dPetugas = $doc->pengirim?->name ?? 'Admin Store';
        $dTujuan = $doc->unitTujuan?->nama ?? 'Unit Bisnis';
        $dWaktu = $doc->dikirim_at ?? ($doc->tanggal ?? $doc->created_at);

        $docsJsonMap[$dNomorKeluar] = [
            'nomorKeluar' => $dNomorKeluar,
            'waktu' => $dWaktu ? \Carbon\Carbon::parse($dWaktu)->translatedFormat('d F Y') : '—',
            'nomorPr' => $dNomorPr,
            'isLangsung' => $dNomorPr === null,
            'showKepada' => true,
            'petugas' => $dPetugas,
            'tujuan' => $dTujuan,
            'pemohon' => '—',
            'catatan' => $dCatatan,
            'totalJenis' => $dItems->count(),
            'totalQty' => (float) $dItems->sum('qty_dikirim'),
            'items' => $dItems
                ->values()
                ->map(static function ($it, $idx): array {
                    return [
                        'no' => $idx + 1,
                        'kode' => $it->barang?->kode ?? '—',
                        'nama' => $it->barang?->nama ?? '—',
                        'kategori' => $it->barang?->kategori?->nama ?? '—',
                        'satuan' => $it->barang?->satuan?->nama ?? '—',
                        'qty' => (float) $it->qty_dikirim,
                    ];
                })
                ->all(),
        ];
    }
@endphp

@section('content')
    @include('store.pengeluaran.partials.print_script')

    <script>
        (function() {
            function historiPengeluaranApp() {
                return {
                    docsMap: @js($docsJsonMap),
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

    <div class="sigma-stack" x-data="historiPengeluaranApp()">
        <div class="page-header mb-2">
            <div>
                <h1 class="page-title">Histori Transfer &amp; Pengeluaran Store</h1>
                <p class="page-subtitle">Pantau status persiapan/pengiriman Transfer PO GU, cetak Surat Jalan, serta riwayat pengeluaran internal Store.</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-histori-results" :search-value="$search"
            placeholder="Cari no. SJ, no. PO, unit tujuan, atau catatan..." aria-label="Cari histori pengeluaran"
            :reset-url="route('store.pengeluaran.index', ['tab' => 'histori'])" :hidden="['tab' => 'histori']">
            <label for="histori-status-filter" class="sr-only">Filter status transfer</label>
            <select id="histori-status-filter" name="status" data-filter-label="Status" aria-label="Filter status transfer">
                <option value="">Semua Status</option>
                <option value="DRAFT" @selected(strtoupper($status) === 'DRAFT')>Draft</option>
                <option value="DISIAPKAN" @selected(strtoupper($status) === 'DISIAPKAN')>Disiapkan</option>
                <option value="DIKIRIM" @selected(strtoupper($status) === 'DIKIRIM')>Dikirim</option>
                <option value="DITERIMA_SEBAGIAN" @selected(strtoupper($status) === 'DITERIMA_SEBAGIAN')>Diterima Sebagian</option>
                <option value="DITERIMA" @selected(strtoupper($status) === 'DITERIMA')>Diterima</option>
            </select>
        </x-search.filter-bar>

        <div id="store-histori-results" class="sigma-stack">
            <x-ui.card title="Riwayat Transfer ke Unit (PO GU)" :flush="true">
                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>No. SJ</th>
                                <th>Ref. PO GU</th>
                                <th>Unit Tujuan</th>
                                <th>Tanggal</th>
                                <th>Status</th>
                                <th class="sigma-text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($transfers as $trf)
                                <tr>
                                    <td class="font-bold">{{ $trf->nomor_sj }}</td>
                                    <td class="sigma-mono">{{ $trf->pembelian?->nomor_po ?? '-' }}</td>
                                    <td>{{ $trf->unitTujuan?->nama ?? '-' }}</td>
                                    <td class="tabular-nums text-slate-600">{{ $trf->tanggal?->format('d/m/Y') ?? '-' }}</td>
                                    <td><x-ui.status-badge :status="$trf->status" /></td>
                                    <td class="sigma-text-right">
                                        <div class="inline-flex flex-wrap items-center justify-end gap-1">
                                            @if (strtoupper((string) $trf->status) === 'DRAFT')
                                                <form method="POST" action="{{ route('store.transfer.prepare', $trf) }}">
                                                    @csrf
                                                    <button type="submit" class="sigma-btn sigma-btn-secondary sigma-btn-sm">Siapkan</button>
                                                </form>
                                            @endif
                                            @if (in_array(strtoupper((string) $trf->status), ['DRAFT', 'DISIAPKAN'], true))
                                                <form method="POST" action="{{ route('store.transfer.dispatch', $trf) }}">
                                                    @csrf
                                                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">Kirim</button>
                                                </form>
                                            @endif
                                            <button type="button" @click="printSuratJalan('{{ $trf->nomor_sj }}')"
                                                class="sigma-btn sigma-btn-soft sigma-btn-sm">Cetak SJ</button>
                                            <a href="{{ route('store.transfer.show', $trf) }}" class="sigma-btn sigma-btn-secondary sigma-btn-sm">Detail</a>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6"><x-ui.empty-state title="Belum ada riwayat transfer ke unit" /></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($transfers->hasPages())
                    <x-slot:footer>{{ $transfers->links() }}</x-slot:footer>
                @endif
            </x-ui.card>

            <x-ui.card title="Riwayat Pengeluaran Internal / Karyawan Store" :flush="true">
                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>No. Dokumen</th>
                                <th>Tanggal</th>
                                <th>Penerima &amp; Keperluan</th>
                                <th>Status</th>
                                <th>Rincian Barang</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($internalIssues as $issue)
                                <tr>
                                    <td class="font-bold">{{ $issue->nomor_pengeluaran }}</td>
                                    <td class="tabular-nums text-slate-600">{{ $issue->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}</td>
                                    <td class="text-xs text-slate-700">{{ $issue->catatan ?? '-' }}</td>
                                    <td><x-ui.status-badge :status="$issue->status" /></td>
                                    <td class="text-xs">
                                        @foreach ($issue->details as $d)
                                            <div>{{ $d->barang?->nama ?? '-' }}: <strong>{{ number_format((float) $d->qty, 2, ',', '.') }}</strong> {{ $d->barang?->satuan?->nama ?? '' }}</div>
                                        @endforeach
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5"><x-ui.empty-state title="Belum ada pengeluaran internal Store" /></td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($internalIssues->hasPages())
                    <x-slot:footer>{{ $internalIssues->links() }}</x-slot:footer>
                @endif
            </x-ui.card>
        </div>
    </div>
@endsection
