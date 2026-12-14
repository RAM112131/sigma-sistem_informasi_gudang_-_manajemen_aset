@extends('layouts.app')

@section('title', 'PO GU Masuk (Disetujui SVP) — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/permintaan.css')
@endpush

@section('content')
    <div x-data="{ expandedRow: null }">
        <div class="page-header mb-3">
            <div>
                <h1 class="page-title">PO GU Masuk (Disetujui SVP)</h1>
                <p class="page-subtitle">Daftar PO Gudang Umum ke Tamanhati Store yang telah disetujui SVP dan siap diproses menjadi Transfer Stok.</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        <x-search.filter-bar :action="route('store.pengeluaran.index')" target="#store-po-results" :search-value="$search"
            placeholder="Cari no. PO, unit pemohon, atau nama barang..."
            aria-label="Cari PO GU masuk" :reset-url="route('store.pengeluaran.index', ['tab' => 'permintaan'])"
            :hidden="['tab' => 'permintaan']">
            <label for="store-po-status" class="sr-only">Filter status PO</label>
            <select id="store-po-status" name="status" data-filter-label="Status" aria-label="Filter status PO">
                <option value="">Semua status</option>
                <option value="DISETUJUI" @selected(strtoupper($status) === 'DISETUJUI')>Disetujui SVP (Siap Transfer)</option>
                <option value="DIPESAN" @selected(strtoupper($status) === 'DIPESAN')>Dalam Pengiriman (Dipesan)</option>
                <option value="SEBAGIAN_DITERIMA" @selected(strtoupper($status) === 'SEBAGIAN_DITERIMA')>Sebagian Diterima</option>
                <option value="SELESAI" @selected(strtoupper($status) === 'SELESAI')>Selesai</option>
            </select>
        </x-search.filter-bar>

        <div id="store-po-results" class="sigma-stack-sm">
            @forelse($pos as $po)
                <div class="card" style="margin-bottom:0 !important; border:1px solid #E2E8F0; border-radius:8px; padding:12px 16px; background:#FFFFFF;">
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                        <div>
                            <h3 style="font-size:0.95rem; font-weight:700; color:#0F172A; margin:0 0 2px 0;">
                                {{ $po->nomor_po }} &middot;
                                <span style="color:#145C54;">{{ $po->unitBisnis?->nama ?? 'Gudang Umum' }}</span>
                            </h3>
                            <p style="font-size:0.8rem; color:#64748B; margin:0;">
                                Pemohon: <strong style="color:#334155;">{{ $po->pembuat?->name ?? '—' }}</strong>
                                &middot; Disetujui SVP: <strong style="color:#334155;">{{ $po->approver?->name ?? 'SVP' }}</strong>
                                ({{ $po->approved_at?->format('d/m/Y H:i') ?? $po->tanggal?->format('d/m/Y') }})
                            </p>
                            @if ($po->decision_note)
                                <p style="font-size:0.78rem; color:#0F766E; margin:4px 0 0 0;">
                                    Catatan SVP: {{ $po->decision_note }}
                                </p>
                            @endif
                        </div>

                        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                            <x-ui.status-badge :status="$po->status" />

                            @if ($po->transferStok)
                                <a href="{{ route('store.transfer.show', $po->transferStok) }}" class="btn btn-outline"
                                    style="min-height:30px; padding:2px 10px; font-size:0.78rem; font-weight:600; border-radius:6px;">
                                    Lihat Transfer ({{ $po->transferStok->nomor_sj }})
                                </a>
                            @elseif(($canCreatePengeluaran ?? false) && strtoupper((string) $po->status) === 'DISETUJUI')
                                <a href="{{ route('store.pengeluaran.index', ['tab' => 'pemindahan', 'po_id' => $po->id]) }}"
                                    class="btn btn-primary"
                                    style="min-height:30px; padding:2px 12px; font-size:0.78rem; font-weight:600; border-radius:6px;">
                                    Siapkan Transfer &rarr;
                                </a>
                            @endif

                            <button type="button" class="btn btn-outline"
                                @click="expandedRow = (expandedRow === {{ $po->id }} ? null : {{ $po->id }})"
                                style="min-height:30px; padding:2px 10px; font-size:0.78rem; font-weight:600; border-radius:6px;">
                                Detail Item ({{ $po->details->count() }})
                            </button>
                        </div>
                    </div>

                    <div x-show="expandedRow === {{ $po->id }}" x-cloak style="margin-top:12px; padding-top:12px; border-top:1px solid #E2E8F0;">
                        <table class="sigma-table">
                            <thead>
                                <tr>
                                    <th>Kode</th>
                                    <th>Nama Barang</th>
                                    <th class="sigma-text-right">Qty Diminta</th>
                                    <th class="sigma-text-right">Qty Diterima GU</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($po->details as $detail)
                                    <tr>
                                        <td class="sigma-mono">{{ $detail->barang?->kode ?? '-' }}</td>
                                        <td class="font-semibold">{{ $detail->barang?->nama ?? '-' }}</td>
                                        <td class="sigma-text-right tabular-nums">
                                            {{ number_format((float) $detail->qty_diminta, 2, ',', '.') }}
                                            {{ $detail->barang?->satuan?->nama ?? '' }}
                                        </td>
                                        <td class="sigma-text-right tabular-nums text-slate-600">
                                            {{ number_format((float) $detail->qty_diterima, 2, ',', '.') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <x-ui.empty-state title="Belum ada PO GU disetujui SVP"
                    description="PO Internal Store yang diajukan oleh Admin GU / Recording GU dan disetujui SVP akan muncul di sini." />
            @endforelse
        </div>

        @if ($pos->hasPages())
            <div class="mt-4">{{ $pos->links() }}</div>
        @endif
    </div>
@endsection
