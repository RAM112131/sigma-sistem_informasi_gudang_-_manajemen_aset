@extends('layouts.app')

@section('title', 'Distribusi Barang — Permintaan Masuk — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/permintaan.css')
@endpush

@section('content')
    <div x-data="{
        expandedRow: null,
        activePermintaan: { id: null, nomor_pr: '' },
        modalTolakOpen: false,
        openTolak(id, nomor) {
            this.activePermintaan = { id, nomor_pr: nomor };
            this.modalTolakOpen = true;
        }
    }">
        <div class="page-header mb-3">
            <div>
                <h1 class="page-title">Permintaan Masuk (PO GU Disetujui SVP)</h1>
                <p class="page-subtitle">Daftar PO Gudang Umum yang telah disetujui SVP untuk diproses menjadi transfer stok dari Gudang Store.</p>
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

        <x-search.filter-bar :action="route('store.permintaan.index')" target="#store-permintaan-results" :search-value="$search"
            placeholder="Cari no. permintaan, departemen, pemohon, barang..."
            aria-label="Cari no. permintaan, departemen, pemohon, barang" :reset-url="route('store.permintaan.index')">
            <label for="store-permintaan-status" class="sr-only">Filter status permintaan</label>
            <select id="store-permintaan-status" name="status" data-filter-label="Status"
                aria-label="Filter status permintaan">
                <option value="">Semua status</option>
                <option value="DISETUJUI" @selected(strtoupper($status) === 'DISETUJUI')>Disetujui SVP (Siap Transfer)</option>
                <option value="DIPESAN" @selected(strtoupper($status) === 'DIPESAN')>Sedang Ditransfer</option>
                <option value="SEBAGIAN_DITERIMA" @selected(strtoupper($status) === 'SEBAGIAN_DITERIMA')>Sebagian Diterima</option>
                <option value="SELESAI" @selected(strtoupper($status) === 'SELESAI')>Selesai</option>
            </select>
        </x-search.filter-bar>

        <!-- Tight & Compact List of Permintaan Cards -->
        <div id="store-permintaan-results" style="display:flex; flex-direction:column; gap:6px;">
            @forelse($permintaans as $permintaan)
                <div class="card"
                    style="margin-bottom:0 !important; border:1px solid var(--surface-border, #E2E8F0); border-radius:8px; padding:8px 14px; box-shadow:0 1px 2px rgba(0,0,0,0.02); background:#FFFFFF;">
                    <!-- Card Header Row -->
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap;">
                        <!-- Left: Meta Info -->
                        <div>
                            <h3 style="font-size:0.93rem; font-weight:700; color:#0F172A; margin:0 0 2px 0;">
                                PO GU <span
                                    style="color:var(--brand-primary, #0284C7);">{{ $permintaan->nomor_po }}</span>
                            </h3>
                            <p style="font-size:0.8rem; color:#64748B; margin:0;">
                                Pemohon <strong
                                    style="color:#334155;">{{ $permintaan->pembuat?->name ?? '—' }}</strong>
                                · Unit <strong
                                    style="color:#334155;">{{ $permintaan->unitBisnis?->nama ?? 'Unit Bisnis' }}</strong>
                                · Disetujui SVP: <strong style="color:#334155;">{{ $permintaan->approver?->name ?? 'SVP' }}</strong>
                                ({{ ($permintaan->approved_at ?? $permintaan->created_at)?->translatedFormat('d M Y, H:i') }})
                            </p>
                        </div>

                        <!-- Right: Status Badge & Accordion Toggle Button -->
                        <div style="display:flex; align-items:center; gap:8px;">
                            <!-- Status Badge -->
                            @php $poStatus = strtoupper((string) $permintaan->status); @endphp
                            @if ($poStatus === 'DISETUJUI')
                                <span class="badge"
                                    style="background:#FEF3D6; color:#B45309; border:none; padding:3px 10px; font-weight:600; font-size:0.78rem; border-radius:14px;">
                                    Disetujui SVP (Siap Transfer)
                                </span>
                            @elseif(in_array($poStatus, ['DIPESAN', 'SEBAGIAN_DITERIMA'], true))
                                <span class="badge"
                                    style="background:#DCFCE7; color:#15803D; border:none; padding:3px 10px; font-weight:600; font-size:0.78rem; border-radius:14px;">
                                    {{ str_replace('_', ' ', $poStatus) }}
                                </span>
                            @elseif($poStatus === 'SELESAI')
                                <span class="badge"
                                    style="background:#E0F2FE; color:#0369A1; border:none; padding:3px 10px; font-weight:600; font-size:0.78rem; border-radius:14px;">
                                    Selesai
                                </span>
                            @else
                                <span class="badge"
                                    style="background:#FEE2E2; color:#B91C1C; border:none; padding:3px 10px; font-weight:600; font-size:0.78rem; border-radius:14px;">
                                    {{ $poStatus }}
                                </span>
                            @endif

                            <!-- Button Accordion Detail Barang -->
                            <button type="button" class="btn btn-outline"
                                @click="expandedRow = (expandedRow === {{ $permintaan->id }} ? null : {{ $permintaan->id }})"
                                style="min-height:30px; padding:2px 10px; font-size:0.78rem; font-weight:600; border-radius:6px; display:inline-flex; align-items:center; gap:4px;">
                                <span>Detail Barang</span>
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24"
                                    fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :style="expandedRow === {{ $permintaan->id }} ?
                                        'transform: rotate(180deg); transition: transform 0.2s;' :
                                        'transition: transform 0.2s;'">
                                    <path d="m6 9 6 6 6-6" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Accordion Item Table & Actions -->
                    <div x-show="expandedRow === {{ $permintaan->id }}" x-cloak
                        x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 transform -translate-y-1"
                        x-transition:enter-end="opacity-100 transform translate-y-0"
                        style="margin-top:10px; padding-top:10px; border-top:1px solid #F1F5F9;">

                        <div class="table-responsive"
                            style="border:1px solid #E2E8F0; border-radius:6px; overflow:hidden; background:#FFFFFF;">
                            <table class="data-table" style="width:100%; margin:0; border-collapse:collapse;">
                                <thead>
                                    <tr
                                        style="background:#FAF8F5; border-bottom:1px solid #E2E8F0; font-size:0.72rem; text-transform:uppercase; letter-spacing:0.04em; color:#64748B;">
                                        <th style="padding:8px 12px; text-align:left;">NAMA BARANG</th>
                                        <th style="padding:8px 12px; text-align:left;">KATEGORI</th>
                                        <th style="padding:8px 12px; text-align:center;">SATUAN</th>
                                        <th style="padding:8px 12px; text-align:center;">QTY DIMINTA</th>

                                        <th style="padding:8px 12px; text-align:center;">STOK STORE TERSEDIA</th>
                                        <th style="padding:8px 12px; text-align:center;">STATUS ITEM</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($permintaan->details as $detail)
                                        @php $satuanNama = $detail->satuan?->nama ?? $detail->barang?->satuan?->nama; @endphp
                                        <tr style="border-bottom:1px solid #F1F5F9; font-size:0.83rem;">
                                            <td style="padding:8px 12px;">
                                                <strong
                                                    style="color:#1E293B;">{{ $detail->barang?->nama ?? 'Barang' }}</strong>
                                            </td>
                                            <td style="padding:8px 12px;">
                                                @if ($detail->barang?->kategori?->nama)
                                                    <span
                                                        style="display:inline-block; background:#EFF6FF; color:#1D4ED8; font-size:0.72rem; font-weight:600; padding:2px 9px; border-radius:12px; white-space:nowrap;">
                                                        {{ $detail->barang->kategori->nama }}
                                                    </span>
                                                @else
                                                    <span style="color:#94A3B8; font-size:0.78rem;">—</span>
                                                @endif
                                            </td>
                                            <td style="padding:8px 12px; text-align:center;">
                                                @if ($satuanNama)
                                                    <span
                                                        style="display:inline-block; background:#F1F5F9; color:#475569; font-size:0.72rem; font-weight:600; padding:2px 9px; border-radius:12px; white-space:nowrap;">
                                                        {{ $satuanNama }}
                                                    </span>
                                                @else
                                                    <span style="color:#94A3B8; font-size:0.78rem;">—</span>
                                                @endif
                                            </td>
                                            <td class="tabular"
                                                style="padding:8px 12px; text-align:center; font-weight:700; color:#334155;">
                                                {{ $detail->qty_diminta }}
                                            </td>

                                            <td class="tabular"
                                                style="padding:8px 12px; text-align:center; font-weight:700; color: {{ $detail->stok_store_tersedia < $detail->qty_sisa ? '#DC2626' : '#166534' }};">
                                                {{ $detail->stok_store_tersedia }}
                                            </td>
                                            <td style="padding:8px 12px; text-align:center;">
                                                @php $qtyDisetujui = (float) ($detail->qty_disetujui ?? 0); @endphp
                                                @if ($qtyDisetujui >= (float) $detail->qty_diminta)
                                                    <span class="badge"
                                                        style="background:#DCFCE7; color:#15803D; font-size:0.75rem; padding:3px 10px; border-radius:14px; font-weight:600;">Terpenuhi</span>
                                                @elseif($qtyDisetujui > 0)
                                                    <span class="badge"
                                                        style="background:#FEF3D6; color:#B45309; font-size:0.75rem; padding:3px 10px; border-radius:14px; font-weight:600;">Sebagian
                                                        ({{ $qtyDisetujui }})
                                                    </span>
                                                @else
                                                    <span class="badge"
                                                        style="background:#FFEDD5; color:#C2410C; font-size:0.75rem; padding:3px 10px; border-radius:14px; font-weight:600;">Belum
                                                        Dikeluarkan</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <!-- Bottom Row: Catatan di Kiri & Action Buttons di Kanan -->
                        <div
                            style="display:flex; justify-content:space-between; align-items:center; gap:12px; margin-top:10px; flex-wrap:wrap;">
                            <div>
                                @if ($permintaan->decision_note || $permintaan->catatan)
                                    <div
                                        style="padding:6px 10px; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:6px; font-size:0.8rem; color:#475569; max-width:520px;">
                                        <strong style="color:#1E293B;">Catatan SVP / Pemohon:</strong>
                                        {{ $permintaan->decision_note ?? $permintaan->catatan }}
                                    </div>
                                @endif
                            </div>

                            @if ($canCreatePengeluaran)
                                <div style="display:flex; align-items:center; gap:8px; margin-left:auto;">
                                    @if ($permintaan->transferStok)
                                        <a href="{{ route('store.transfer.show', $permintaan->transferStok) }}"
                                            class="btn"
                                            style="min-height:34px; padding:5px 16px; font-size:0.82rem; font-weight:700; border-radius:6px; background:#0284C7; color:#ffffff; text-decoration:none; display:inline-flex; align-items:center; gap:4px; border:none;">
                                            Lihat Transfer ({{ $permintaan->transferStok->nomor_sj }} · {{ $permintaan->transferStok->status }}) &rarr;
                                        </a>
                                    @elseif (strtoupper((string) $permintaan->status) === 'DISETUJUI')
                                        <form method="POST" action="{{ route('store.transfer.store') }}">
                                            @csrf
                                            <input type="hidden" name="pembelian_id" value="{{ $permintaan->id }}">
                                            <input type="hidden" name="tanggal" value="{{ now()->toDateString() }}">
                                            <button type="submit" class="btn"
                                                style="min-height:34px; padding:5px 16px; font-size:0.82rem; font-weight:700; border-radius:6px; background:#047857; color:#ffffff; display:inline-flex; align-items:center; gap:4px; border:none; cursor:pointer;">
                                                ⚡ Buat Draft Transfer (PO GU)
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="card"
                    style="margin-bottom:0 !important; text-align:center; padding:28px; color:var(--text-muted); border-radius:8px;">
                    Tidak ada data permintaan barang yang sesuai dengan filter.
                </div>
            @endforelse

            @if ($permintaans->hasPages())
                <div style="padding:4px 0;">{{ $permintaans->links() }}</div>
            @endif
        </div>

        @if ($canCreatePengeluaran)
            <!-- Modal Tolak Permintaan -->
            <div class="modal-backdrop" x-show="modalTolakOpen" x-cloak x-transition.opacity>
                <div class="modal-card" style="max-width:440px;">
                    <div class="modal-header">
                        <h3 class="modal-title">Tolak Permintaan <span x-text="activePermintaan.nomor_pr"></span></h3>
                        <button type="button" class="modal-close" @click="modalTolakOpen = false">&times;</button>
                    </div>
                    <form :action="'{{ url('/store/pengeluaran/permintaan') }}/' + activePermintaan.id + '/tolak'"
                        method="POST">
                        @csrf
                        <div class="modal-body">
                            <label class="form-label" for="alasan-penolakan">Alasan penolakan (wajib)</label>
                            <textarea id="alasan-penolakan" name="alasan_penolakan" class="form-control" required rows="3"
                                maxlength="1000" placeholder="Ketik alasan penolakan..."></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline" @click="modalTolakOpen = false">Batal</button>
                            <button type="submit" class="btn btn-danger">Tolak Permintaan</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
