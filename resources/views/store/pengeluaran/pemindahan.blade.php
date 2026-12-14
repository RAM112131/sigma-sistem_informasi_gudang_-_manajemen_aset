@extends('layouts.app')

@section('title', 'Pengeluaran Internal Store — SIGMA Store')

@section('content')
    <div class="sigma-stack" x-data="{
        rows: [{ barang_id: '', qty: 1, catatan: '' }],
        addRow() { this.rows.push({ barang_id: '', qty: 1, catatan: '' }); },
        removeRow(idx) { if (this.rows.length > 1) this.rows.splice(idx, 1); }
    }">
        <div class="page-header mb-3">
            <div>
                <h1 class="page-title">Pengeluaran Internal Store</h1>
                <p class="page-subtitle">Pengeluaran barang untuk pihak/karyawan di internal Store (tanpa persetujuan SVP). Untuk pengiriman ke unit bisnis/GU, gunakan tab PO GU Masuk (SVP).</p>
            </div>
        </div>

        @include('store.pengeluaran.partials.tabs')

        @if ($errors->any())
            <x-ui.alert type="danger" title="Pengeluaran Internal Gagal">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card title="Catat Pengeluaran Internal / Karyawan Store"
            subtitle="Langsung memotong saldo stok Store dan tercatat pada kartu stok unit Store.">
            <form method="POST" action="{{ route('store.pengeluaran.internal.store') }}" class="sigma-stack">
                @csrf
                <div class="sigma-grid-3">
                    <div>
                        <label class="sigma-label">Tanggal Pengeluaran</label>
                        <input type="date" name="tanggal_pengeluaran" value="{{ now()->toDateString() }}" required class="sigma-input">
                    </div>
                    <div>
                        <label class="sigma-label">Penerima / Pihak di Store</label>
                        <input type="text" name="penerima_nama" required placeholder="Nama karyawan / bagian internal Store" class="sigma-input">
                    </div>
                    <div>
                        <label class="sigma-label">No. Bukti (Opsional)</label>
                        <input type="text" name="nomor_bukti_asal" placeholder="Contoh: BPB-STR-01" class="sigma-input">
                    </div>
                </div>

                <div class="sigma-stack-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="sigma-label">Daftar Barang Keluar</span>
                        <button type="button" @click="addRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">+ Tambah Item</button>
                    </div>
                    <template x-for="(row, index) in rows" :key="index">
                        <div class="sigma-row-card cols-12">
                            <div class="sigma-col-span-5">
                                <label class="sigma-label">Barang</label>
                                <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required class="sigma-select">
                                    <option value="">-- Pilih Barang --</option>
                                    @foreach ($barangs as $b)
                                        <option value="{{ $b->id }}">{{ $b->kode }} - {{ $b->nama }} ({{ $b->satuan?->nama }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Qty</label>
                                <input type="number" step="0.01" min="0.01" :name="`items[${index}][qty]`" x-model="row.qty" required class="sigma-input tabular-nums">
                            </div>
                            <div class="sigma-col-span-4">
                                <label class="sigma-label">Keterangan Item</label>
                                <input type="text" :name="`items[${index}][catatan]`" x-model="row.catatan" placeholder="Keperluan internal..." class="sigma-input">
                            </div>
                            <div class="sigma-col-span-1 flex justify-end">
                                <button type="button" @click="removeRow(index)" x-show="rows.length > 1" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>

                <input type="text" name="catatan" placeholder="Catatan umum pengeluaran internal Store..." class="sigma-input">
                <div class="flex justify-end">
                    <button type="submit" class="sigma-btn sigma-btn-primary">Simpan &amp; Potong Stok Store</button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card title="Riwayat Pengeluaran Internal Store" :flush="true">
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Tanggal</th>
                            <th>Penerima &amp; Catatan</th>
                            <th>Pencatat</th>
                            <th>Rincian Barang</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($internalPengeluarans as $out)
                            <tr>
                                <td class="font-bold">{{ $out->nomor_pengeluaran }}</td>
                                <td class="tabular-nums text-slate-600">{{ $out->tanggal_pengeluaran?->format('d/m/Y') }}</td>
                                <td class="text-xs text-slate-600">{{ $out->catatan ?? '-' }}</td>
                                <td class="text-xs text-slate-600">{{ $out->pencatat?->name ?? '-' }}</td>
                                <td class="text-xs">
                                    @foreach ($out->details as $d)
                                        <div>{{ $d->barang?->nama ?? '-' }}: <strong>{{ number_format((float) $d->qty, 2, ',', '.') }}</strong> {{ $d->barang?->satuan?->nama ?? '' }}</div>
                                    @endforeach
                                </td>
                                <td><x-ui.status-badge :status="$out->status" /></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6"><x-ui.empty-state title="Belum ada pengeluaran internal Store" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($internalPengeluarans->hasPages())
                <x-slot:footer>{{ $internalPengeluarans->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
