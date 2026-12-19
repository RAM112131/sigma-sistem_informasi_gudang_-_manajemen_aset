@extends('layouts.app')

@section('title', 'Pengembalian Barang Sisa — Admin GU')

@section('content')
    <div class="sigma-stack" x-data="{
        rows: [{ barang_id: '', qty_dikembalikan: 1, kondisi: 'layak', catatan: '' }],
        addRow() { this.rows.push({ barang_id: '', qty_dikembalikan: 1, kondisi: 'layak', catatan: '' }); },
        removeRow(idx) { if (this.rows.length > 1) this.rows.splice(idx, 1); }
    }">
        <x-ui.page-header title="Pengembalian Barang Sisa (Admin GU)"
            subtitle="Pencatatan administratif pengembalian sisa dari divisi/area. Sesuai release gate PRD v0.7, dokumen tersimpan sebagai draft/pemeriksaan tanpa mutasi stok otomatis."
            badge="Release Gate" />

        <x-ui.card title="Catat Pengembalian Barang Sisa">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.pengembalian.store') }}" class="sigma-stack">
                @csrf
                <div class="sigma-grid-3">
                    <div>
                        <label class="sigma-label">Tanggal Pengembalian</label>
                        <input type="date" name="tanggal_pengembalian" value="{{ now()->toDateString() }}" required
                            class="sigma-input">
                    </div>
                    <div>
                        <label class="sigma-label">Referensi Pengeluaran Asal</label>
                        <select name="pengeluaran_asal_id" class="sigma-select">
                            <option value="">-- Pilih Pengeluaran Posted (Opsional) --</option>
                            @foreach ($postedPengeluarans as $out)
                                <option value="{{ $out->id }}">{{ $out->nomor_pengeluaran }}
                                    ({{ $out->tanggal_pengeluaran?->format('d/m/Y') }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="sigma-label">Dikembalikan Oleh (Divisi/Petugas)</label>
                        <input type="text" name="dikembalikan_oleh_nama" placeholder="Nama pengembali..."
                            class="sigma-input">
                    </div>
                </div>

                <div class="sigma-stack-sm">
                    <div class="flex items-center justify-between gap-2">
                        <span class="sigma-label">Rincian Barang Dikembalikan</span>
                        <button type="button" @click="addRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">+ Tambah
                            Item</button>
                    </div>
                    <template x-for="(row, index) in rows" :key="index">
                        <div class="sigma-row-card cols-12">
                            <div class="sigma-col-span-5">
                                <label class="sigma-label">Barang</label>
                                <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required
                                    class="sigma-select">
                                    <option value="">-- Pilih Barang --</option>
                                    @foreach ($barangs as $b)
                                        <option value="{{ $b->id }}">{{ $b->kode }} - {{ $b->nama }}
                                            ({{ $b->satuan?->nama }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Qty Kembali</label>
                                <input type="number" step="0.01" min="0.01"
                                    :name="`items[${index}][qty_dikembalikan]`" x-model="row.qty_dikembalikan" required
                                    class="sigma-input tabular-nums">
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Kondisi</label>
                                <select :name="`items[${index}][kondisi]`" x-model="row.kondisi" class="sigma-select">
                                    <option value="layak">Layak Pakai</option>
                                    <option value="rusak">Rusak</option>
                                    <option value="karantina">Karantina</option>
                                </select>
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Catatan</label>
                                <input type="text" :name="`items[${index}][catatan]`" x-model="row.catatan"
                                    class="sigma-input" placeholder="Opsional">
                            </div>
                            <div class="sigma-col-span-1 flex justify-end">
                                <button type="button" @click="removeRow(index)" x-show="rows.length > 1"
                                    class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>

                <input type="text" name="catatan" placeholder="Catatan umum pengembalian..." class="sigma-input">
                <div class="flex justify-end">
                    <button type="submit" class="sigma-btn sigma-btn-primary">Simpan Draft Pengembalian</button>
                </div>
            </form>
        </x-ui.card>

        <x-ui.card title="Riwayat Pengembalian Barang Sisa" :flush="true">
            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor</th>
                            <th>Tanggal</th>
                            <th>Ref. Pengeluaran</th>
                            <th>Pemeriksa / Pencatat</th>
                            <th>Status</th>
                            <th>Rincian Item</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pengembalians as $ret)
                            <tr>
                                <td class="font-bold">{{ $ret->nomor_pengembalian }}</td>
                                <td class="tabular-nums text-slate-600">{{ $ret->tanggal_pengembalian?->format('d/m/Y') }}
                                </td>
                                <td>{{ $ret->pengeluaranAsal?->nomor_pengeluaran ?? '-' }}</td>
                                <td class="text-xs text-slate-600">
                                    {{ $ret->pemeriksa?->name ?? ($ret->pencatat?->name ?? '-') }}</td>
                                <td><x-ui.status-badge :status="$ret->status" /></td>
                                <td class="text-xs">
                                    @foreach ($ret->details as $d)
                                        <div>{{ $d->barang?->nama ?? '-' }}:
                                            <strong>{{ number_format((float) $d->qty_dikembalikan, 2, ',', '.') }}</strong>
                                            ({{ $d->kondisi }})
                                        </div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6"><x-ui.empty-state title="Belum ada data pengembalian barang sisa" /></td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($pengembalians->hasPages())
                <x-slot:footer>{{ $pengembalians->links() }}</x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
