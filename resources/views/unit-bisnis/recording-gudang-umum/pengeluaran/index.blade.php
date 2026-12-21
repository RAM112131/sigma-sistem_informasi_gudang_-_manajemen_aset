@extends('layouts.app')

@section('title', 'Monitoring Pengeluaran — ' . $unit->nama)

@section('content')
    <div class="sigma-stack" x-data="{
        rows: [{ barang_id: '', qty: 1, divisi_peminta_id: '{{ $divisis->count() === 1 ? $divisis->first()->id_divisi_peminta : '' }}', kategori_penggunaan: '{{ array_key_first($kategoriOptions) }}', catatan: '' }],
        addRow() { this.rows.push({ barang_id: '', qty: 1, divisi_peminta_id: '{{ $divisis->count() === 1 ? $divisis->first()->id_divisi_peminta : '' }}', kategori_penggunaan: '{{ array_key_first($kategoriOptions) }}', catatan: '' }); },
        removeRow(idx) { if (this.rows.length > 1) this.rows.splice(idx, 1); }
    }">
        <x-ui.page-header title="Pencatatan &amp; Monitoring Pengeluaran (BPB)" :subtitle="'Unit: ' .
            $unit->nama .
            ' · Catatan lapangan dikirim ke Admin GU untuk rekonsiliasi & posting stok.'" :badge="$hasCustomScope ? 'Cakupan Khusus' : 'Semua Bagian'" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Validasi Pengeluaran Gagal">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($canCreate)
            <x-ui.card title="Catat Pengeluaran Lapangan (Menunggu Rekonsiliasi Admin GU)"
                subtitle="Input fisik per divisi/kategori sesuai cakupan akun Anda. Saldo stok baru berkurang setelah diverifikasi &amp; diposting Admin GU.">
                <form method="POST" action="{{ route('unit-bisnis.recording-gu.pengeluaran.store') }}" class="sigma-stack">
                    @csrf
                    <div class="sigma-grid-3">
                        <div>
                            <label class="sigma-label">Tanggal Pengeluaran</label>
                            <input type="date" name="tanggal_pengeluaran" value="{{ now()->toDateString() }}" required
                                class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">No. BPB / Kertas (Opsional)</label>
                            <input type="text" name="nomor_bukti_asal" placeholder="Contoh: BPB-012" class="sigma-input">
                        </div>
                        <div>
                            <label class="sigma-label">Catatan Umum</label>
                            <input type="text" name="catatan" placeholder="Keterangan pemakaian..." class="sigma-input">
                        </div>
                    </div>

                    <div class="sigma-stack-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="sigma-label">Daftar Barang Keluar</span>
                            <button type="button" @click="addRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">+ Tambah
                                Item</button>
                        </div>

                        <template x-for="(row, index) in rows" :key="index">
                            <div class="sigma-row-card cols-12">
                                <div class="sigma-col-span-4">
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
                                    <label class="sigma-label">Qty</label>
                                    <input type="number" step="0.01" min="0.01" :name="`items[${index}][qty]`"
                                        x-model="row.qty" required class="sigma-input tabular-nums">
                                </div>
                                <div class="sigma-col-span-3">
                                    <label class="sigma-label">Divisi / Area Peminta</label>
                                    <select :name="`items[${index}][divisi_peminta_id]`" x-model="row.divisi_peminta_id"
                                        class="sigma-select">
                                        <option value="">-- Pilih Penerima --</option>
                                        @foreach ($divisis as $d)
                                            <option value="{{ $d->id_divisi_peminta }}">{{ $d->nama }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-2">
                                    <label class="sigma-label">Klasifikasi</label>
                                    <select :name="`items[${index}][kategori_penggunaan]`" x-model="row.kategori_penggunaan"
                                        class="sigma-select">
                                        @foreach ($kategoriOptions as $katKey => $katLabel)
                                            <option value="{{ $katKey }}">{{ $katLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="sigma-col-span-1 flex justify-end">
                                    <button type="button" @click="removeRow(index)" x-show="rows.length > 1"
                                        class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">Hapus</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="sigma-btn sigma-btn-primary">Kirim ke Rekonsiliasi Admin GU</button>
                    </div>
                </form>
            </x-ui.card>
        @endif

        <x-ui.card :flush="true">

            <div class="sigma-mobile-list">
                @forelse ($pengeluarans as $bpb)
                    <div class="sigma-mobile-item sigma-stack-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold">{{ $bpb->nomor_pengeluaran }}</p>
                                <p class="sigma-meta-line mt-1">
                                    {{ $bpb->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }} &middot; Pelaksana:
                                    {{ $bpb->pelaksanaFisik?->name ?? '-' }}
                                </p>
                            </div>
                            <x-ui.status-badge :status="$bpb->status" />
                        </div>
                        <div class="sigma-kv-box">
                            @foreach ($bpb->details as $d)
                                <span class="truncate">{{ $d->barang?->nama ?? '-' }}
                                    ({{ $d->divisiPeminta?->nama ?? '-' }})
                                </span>
                                <span
                                    class="sigma-text-right font-bold tabular-nums">{{ number_format((float) $d->qty, 2, ',', '.') }}
                                    {{ $d->satuan?->nama ?? '' }}</span>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <x-ui.empty-state title="Belum ada data pengeluaran" />
                @endforelse
            </div>


            <div class="sigma-desktop-table">
                <table class="sigma-table">
                    <thead>
                        <tr>
                            <th>Nomor Pengeluaran</th>
                            <th>Tanggal</th>
                            <th>Pelaksana Fisik</th>
                            <th>Status</th>
                            <th>Rincian Item, Penerima &amp; Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($pengeluarans as $bpb)
                            <tr>
                                <td class="font-bold">{{ $bpb->nomor_pengeluaran }}</td>
                                <td class="tabular-nums text-slate-600">
                                    {{ $bpb->tanggal_pengeluaran?->format('d/m/Y') ?? '-' }}</td>
                                <td class="text-slate-600">{{ $bpb->pelaksanaFisik?->name ?? '-' }}</td>
                                <td>
                                    <x-ui.status-badge :status="$bpb->status" />
                                </td>
                                <td class="text-xs">
                                    @foreach ($bpb->details as $d)
                                        <div>{{ $d->barang?->nama ?? '-' }} ({{ $d->divisiPeminta?->nama ?? '-' }}):
                                            <strong
                                                class="tabular-nums">{{ number_format((float) $d->qty, 2, ',', '.') }}</strong>
                                            {{ $d->satuan?->nama ?? '' }}
                                        </div>
                                    @endforeach
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <x-ui.empty-state title="Belum ada data pengeluaran" />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($pengeluarans->hasPages())
                <x-slot:footer>
                    {{ $pengeluarans->links() }}
                </x-slot:footer>
            @endif
        </x-ui.card>
    </div>
@endsection
