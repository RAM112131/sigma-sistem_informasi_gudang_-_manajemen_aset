@extends('layouts.app')

@section('title', 'Buat Transfer / Pengeluaran — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/pemindahan.css')
@endpush

@section('content')
    <div class="sigma-stack" x-data="{
        mode: @js(($tab ?? '') === 'langsung' || request()->query('tab') === 'langsung' ? 'internal' : 'po'),
        issueRows: [{ barang_id: '', qty: 1, catatan: '' }],
        addIssueRow() { this.issueRows.push({ barang_id: '', qty: 1, catatan: '' }); },
        removeIssueRow(idx) { if (this.issueRows.length > 1) this.issueRows.splice(idx, 1); },
        onPoChange(e) {
            const val = e.target.value;
            const url = new URL('{{ route('store.pengeluaran.index') }}', window.location.origin);
            url.searchParams.set('tab', 'pemindahan');
            if (val) { url.searchParams.set('po_id', val); } else { url.searchParams.delete('po_id'); }
            window.location.href = url.toString();
        }
    }">
        <div class="page-header mb-2">
            <div>
                <h1 class="page-title">Buat Transfer / Pengeluaran Store</h1>
                <p class="page-subtitle">Pengiriman ke Unit Bisnis (GU) wajib melalui PO GU yang disetujui SVP. Pengeluaran langsung hanya untuk internal/karyawan Store.</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        @if ($errors->any())
            <x-ui.alert type="danger" title="Validasi Gagal">
                <ul class="mt-1">
                    @foreach ($errors->all() as $message)
                        <li>&bull; {{ $message }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <div class="expense-tabs" role="tablist" aria-label="Jenis pengeluaran Store">
            <button type="button" class="btn" :class="mode === 'po' ? 'btn-primary' : 'btn-outline'"
                @click="mode = 'po'">
                <span aria-hidden="true">▤</span> Transfer ke Unit (Dari PO GU SVP)
            </button>
            <button type="button" class="btn" :class="mode === 'internal' ? 'btn-primary' : 'btn-outline'"
                @click="mode = 'internal'">
                <span aria-hidden="true">➜</span> Pengeluaran Internal / Karyawan Store
            </button>
        </div>

        {{-- MODE 1: TRANSFER KE UNIT DARI PO GU DISETUJUI SVP --}}
        <div x-show="mode === 'po'" x-cloak>
            <x-ui.card title="Buat Draft Transfer dari PO GU Disetujui SVP"
                subtitle="Tahapan PRD v0.7: Buat Draft Transfer → Tandai Disiapkan → Kirim &amp; Potong Stok Store.">
                <div class="mb-4">
                    <label class="sigma-label" for="po-gu-select">Pilih PO GU (Internal Store - Disetujui SVP)</label>
                    <select id="po-gu-select" class="sigma-select" @change="onPoChange($event)">
                        <option value="">-- Pilih PO GU yang sudah disetujui SVP --</option>
                        @foreach ($approvedPos as $po)
                            <option value="{{ $po->id }}" @selected($activePo && (int) $activePo->id === (int) $po->id)>
                                {{ $po->nomor_po }} — {{ $po->unitBisnis?->nama ?? 'GU' }} ({{ $po->details->count() }} item, {{ $po->tanggal?->format('d/m/Y') }})
                            </option>
                        @endforeach
                    </select>
                </div>

                @if ($activePo)
                    <form method="POST" action="{{ route('store.transfer.store') }}" class="sigma-stack">
                        @csrf
                        <input type="hidden" name="pembelian_id" value="{{ $activePo->id }}">

                        <div class="sigma-grid-3">
                            <div>
                                <label class="sigma-label">Tanggal Transfer</label>
                                <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required class="sigma-input">
                            </div>
                            <div>
                                <label class="sigma-label">Supir / Kurir (Opsional)</label>
                                <input type="text" name="supir_pengantar" placeholder="Nama pengantar..." class="sigma-input">
                            </div>
                            <div>
                                <label class="sigma-label">Catatan Transfer</label>
                                <input type="text" name="catatan" placeholder="Catatan surat jalan..." class="sigma-input">
                            </div>
                        </div>

                        <div class="sigma-desktop-table">
                            <table class="sigma-table">
                                <thead>
                                    <tr>
                                        <th>Kode</th>
                                        <th>Barang</th>
                                        <th class="sigma-text-right">Qty Diminta PO</th>
                                        <th class="sigma-text-right">Stok Store Tersedia</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($activePo->details as $d)
                                        @php $tersedia = (float) ($d->stok_store_tersedia ?? 0); @endphp
                                        <tr>
                                            <td class="sigma-mono">{{ $d->barang?->kode ?? '-' }}</td>
                                            <td class="font-semibold">{{ $d->barang?->nama ?? '-' }}</td>
                                            <td class="sigma-text-right tabular-nums font-bold">
                                                {{ number_format((float) $d->qty_diminta, 2, ',', '.') }}
                                                {{ $d->barang?->satuan?->nama ?? '' }}
                                            </td>
                                            <td class="sigma-text-right tabular-nums {{ $tersedia < (float) $d->qty_diminta ? 'text-red-700 font-bold' : 'text-emerald-700' }}">
                                                {{ number_format($tersedia, 2, ',', '.') }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="flex justify-end">
                            <button type="submit" class="sigma-btn sigma-btn-primary">
                                Buat Draft Transfer ke {{ $activePo->unitBisnis?->nama ?? 'Unit' }}
                            </button>
                        </div>
                    </form>
                @else
                    <x-ui.empty-state title="Pilih PO GU di atas untuk menyiapkan transfer"
                        description="Hanya PO GU berstatus DISETUJUI SVP yang dapat diproses menjadi dokumen Transfer Stok." />
                @endif
            </x-ui.card>
        </div>

        {{-- MODE 2: PENGELUARAN INTERNAL / KARYAWAN STORE --}}
        <div x-show="mode === 'internal'" x-cloak>
            <x-ui.card title="Catat Pengeluaran Internal / Karyawan Store"
                subtitle="Hanya untuk pemakaian internal Store atau karyawan (bukan pengiriman ke Unit Bisnis / GU).">
                <form method="POST" action="{{ route('store.pengeluaran.internal.store') }}" class="sigma-stack">
                    @csrf
                    <div class="sigma-grid-3">
                        <div>
                            <label class="sigma-label">No. Dokumen (Auto)</label>
                            <input type="text" value="{{ $nomorDokumenInternal }}" readonly class="sigma-input bg-slate-100">
                        </div>
                        <div>
                            <label class="sigma-label">Tanggal Pengeluaran</label>
                            <input type="date" name="tanggal_pengeluaran" value="{{ now()->toDateString() }}" required class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">Nama Karyawan / Penerima Internal <span class="text-red-600">*</span></label>
                            <input type="text" name="penerima_nama" required placeholder="Contoh: Budi (Operasional Store)" class="sigma-input">
                        </div>
                    </div>

                    <div class="sigma-stack-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="sigma-label">Daftar Barang Keluar</span>
                            <button type="button" @click="addIssueRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">+ Tambah Item</button>
                        </div>

                        <template x-for="(row, index) in issueRows" :key="index">
                            <div class="sigma-row-card cols-12">
                                <div class="sigma-col-span-6">
                                    <label class="sigma-label">Barang (Stok Store)</label>
                                    <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required class="sigma-select">
                                        <option value="">-- Pilih Barang --</option>
                                        @foreach ($barangs as $b)
                                            <option value="{{ $b->id }}">
                                                {{ $b->kode }} - {{ $b->nama }} (Stok: {{ number_format((float) $b->stok_store, 2, ',', '.') }} {{ $b->satuan?->nama }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Qty Keluar</label>
                                    <input type="number" step="0.01" min="0.01" :name="`items[${index}][qty]`" x-model="row.qty" required class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-3">
                                    <label class="sigma-label">Catatan Item</label>
                                    <input type="text" :name="`items[${index}][catatan]`" x-model="row.catatan" placeholder="Opsional" class="sigma-input">
                                </div>
                                <div class="sigma-col-span-1 flex justify-end">
                                    <button type="button" @click="removeIssueRow(index)" x-show="issueRows.length > 1" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Hapus</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <input type="text" name="catatan" placeholder="Keperluan / keterangan pengeluaran internal Store..." class="sigma-input">
                    <div class="flex justify-end">
                        <button type="submit" class="sigma-btn sigma-btn-primary">Simpan &amp; Potong Stok Store</button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>
@endsection
