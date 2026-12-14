@extends('layouts.app')

@section('title', 'PO GU Masuk (Disetujui SVP) — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/permintaan.css')
@endpush

@section('content')
    <div class="sigma-stack">
        <div class="page-header mb-3">
            <div>
                <h1 class="page-title">PO GU Masuk (Disetujui SVP)</h1>
                <p class="page-subtitle">Daftar PO Gudang Umum yang telah disetujui SVP untuk disiapkan dan dikirim melalui dokumen Transfer Stok.</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        @if ($errors->any())
            <div class="alert-toast alert-toast-danger mb-3" role="alert">
                <strong>Proses belum berhasil.</strong>
                <ul style="margin:4px 0 0 16px;">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($draftTransfers->isNotEmpty())
            <x-ui.card title="Transfer dalam Persiapan (Draft / Disiapkan)"
                subtitle="Stok Store baru berkurang dan HPP snapshot dikunci saat Anda klik Kirim &amp; Potong Stok." :flush="true">
                <div class="sigma-stack-sm p-4">
                    @foreach ($draftTransfers as $trf)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50/50 p-3">
                            <div>
                                <p class="font-bold">{{ $trf->nomor_sj }} · PO {{ $trf->pembelian?->nomor_po ?? '-' }} &rarr; {{ $trf->unitTujuan?->nama ?? '-' }}</p>
                                <p class="sigma-meta-line mt-1">{{ $trf->details->count() }} item · Status: <strong>{{ $trf->status }}</strong></p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <a href="{{ route('store.transfer.show', $trf) }}" class="sigma-btn sigma-btn-secondary sigma-btn-sm">Detail</a>
                                @if (strtoupper((string) $trf->status) === 'DRAFT')
                                    <form method="POST" action="{{ route('store.transfer.prepare', $trf) }}">
                                        @csrf
                                        <button type="submit" class="sigma-btn sigma-btn-secondary sigma-btn-sm">Tandai Disiapkan</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('store.transfer.dispatch', $trf) }}">
                                    @csrf
                                    <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">Kirim &amp; Potong Stok</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-ui.card>
        @endif

        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-po-gu-results" :search-value="$search"
            placeholder="Cari no. PO atau unit tujuan..." aria-label="Cari nomor PO atau unit tujuan"
            :reset-url="route('store.pengeluaran.index', ['tab' => 'permintaan'])" :hidden="['tab' => 'permintaan']">
            <label for="store-po-status" class="sr-only">Filter status PO</label>
            <select id="store-po-status" name="status" data-filter-label="Status">
                <option value="">Semua Status</option>
                <option value="DISETUJUI" @selected($status === 'DISETUJUI')>Disetujui SVP (Siap Transfer)</option>
                <option value="DIPESAN" @selected($status === 'DIPESAN')>Sedang Dikirim</option>
                <option value="SEBAGIAN_DITERIMA" @selected($status === 'SEBAGIAN_DITERIMA')>Sebagian Diterima</option>
                <option value="SELESAI" @selected($status === 'SELESAI')>Selesai</option>
            </select>
        </x-search.filter-bar>

        <div id="store-po-gu-results">
            <x-ui.card title="Daftar PO Internal Store (Disetujui SVP)" :flush="true">
                <div class="sigma-desktop-table">
                    <table class="sigma-table">
                        <thead>
                            <tr>
                                <th>Nomor PO</th>
                                <th>Unit Pemohon</th>
                                <th>Disetujui SVP</th>
                                <th>Rincian Item</th>
                                <th>Status</th>
                                <th class="sigma-text-right">Aksi Transfer</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($approvedPos as $po)
                                <tr>
                                    <td class="font-bold">
                                        <div>{{ $po->nomor_po }}</div>
                                        <div class="text-xs font-normal text-slate-500">{{ $po->tanggal?->format('d/m/Y') ?? '-' }}</div>
                                    </td>
                                    <td>{{ $po->unitBisnis?->nama ?? '-' }}</td>
                                    <td class="text-xs text-slate-600">
                                        <div>{{ $po->approver?->name ?? 'SVP' }}</div>
                                        <div>{{ $po->approved_at?->format('d/m/Y H:i') ?? '-' }}</div>
                                    </td>
                                    <td class="text-xs">
                                        @foreach ($po->details as $d)
                                            <div>{{ $d->barang?->nama ?? '-' }}: <strong>{{ number_format((float) $d->qty_diminta, 2, ',', '.') }}</strong> {{ $d->barang?->satuan?->nama ?? '' }}</div>
                                        @endforeach
                                    </td>
                                    <td><x-ui.status-badge :status="$po->status" /></td>
                                    <td class="sigma-text-right">
                                        @if (strtoupper((string) $po->status) === 'DISETUJUI' && $po->transferStok === null)
                                            <form method="POST" action="{{ route('store.transfer.store') }}" class="inline-flex items-center gap-2">
                                                @csrf
                                                <input type="hidden" name="pembelian_id" value="{{ $po->id }}">
                                                <input type="date" name="tanggal" value="{{ now()->toDateString() }}" class="sigma-input">
                                                <button type="submit" class="sigma-btn sigma-btn-primary sigma-btn-sm">Buat Draft Transfer</button>
                                            </form>
                                        @elseif ($po->transferStok)
                                            <a href="{{ route('store.transfer.show', $po->transferStok) }}" class="sigma-btn sigma-btn-secondary sigma-btn-sm">
                                                {{ $po->transferStok->nomor_sj }} ({{ $po->transferStok->status }})
                                            </a>
                                        @else
                                            <span class="text-xs text-slate-400">Diproses</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6">
                                        <x-ui.empty-state title="Belum ada PO Internal Store yang disetujui SVP" />
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if ($approvedPos->hasPages())
                    <x-slot:footer>{{ $approvedPos->links() }}</x-slot:footer>
                @endif
            </x-ui.card>
        </div>
    </div>
@endsection
