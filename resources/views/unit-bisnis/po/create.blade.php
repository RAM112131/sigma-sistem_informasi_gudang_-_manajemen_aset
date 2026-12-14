@extends('layouts.app')

@section('title', 'Buat PO Gudang Umum — ' . $unit->nama)

@section('content')
    <div class="sigma-stack" x-data="{
        rows: {{ Js::from($revisiDari ? $revisiDari->details->map(fn($d) => ['barang_id' => $d->barang_id, 'qty_diminta' => (float) $d->qty_diminta, 'estimasi_harga' => (float) $d->estimasi_harga, 'catatan' => $d->catatan ?? ''])->values()->all() : [['barang_id' => '', 'qty_diminta' => 1, 'estimasi_harga' => 0, 'catatan' => '']]) }},
        tujuan: '{{ old('tujuan_type', $revisiDari?->tujuan_type ?? 'internal_store') }}',
        addRow() { this.rows.push({ barang_id: '', qty_diminta: 1, estimasi_harga: 0, catatan: '' }); },
        removeRow(idx) { if (this.rows.length > 1) this.rows.splice(idx, 1); },
        totalEstimasi() {
            return this.rows.reduce((sum, r) => sum + ((parseFloat(r.qty_diminta) || 0) * (parseFloat(r.estimasi_harga) || 0)), 0);
        }
    }">
        <x-ui.page-header :title="$revisiDari ? 'Revisi PO ' . $revisiDari->nomor_po : 'Buat Purchase Order GU Baru'" :subtitle="'Unit Pemilik: ' . $unit->nama" :backHref="route('unit-bisnis.po.index')" backLabel="Kembali ke Daftar PO" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali pengisian form PO">
                <ul class="mt-1">
                    @foreach ($errors->all() as $error)
                        <li>&bull; {{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card>
            <form method="POST" action="{{ route('unit-bisnis.po.store') }}" class="sigma-stack">
                @csrf
                @if ($revisiDari)
                    <input type="hidden" name="revisi_dari_id" value="{{ $revisiDari->id }}">
                @endif

                <div class="sigma-grid-3">
                    <div>
                        <label for="po-tanggal" class="sigma-label">Tanggal PO</label>
                        <input id="po-tanggal" type="date" name="tanggal"
                            value="{{ old('tanggal', now()->toDateString()) }}" required class="sigma-input">
                    </div>
                    <div>
                        <label for="po-tujuan" class="sigma-label">Tujuan Pembelian</label>
                        @if ($isRecordingGu)
                            <input type="hidden" name="tujuan_type" value="internal_store">
                            <input id="po-tujuan" type="text" value="Internal Store (Tamanhati Store)" disabled
                                class="sigma-input">
                        @else
                            <select id="po-tujuan" name="tujuan_type" x-model="tujuan" class="sigma-select">
                                <option value="internal_store">Internal Store</option>
                                <option value="external_supplier">External Supplier</option>
                            </select>
                        @endif
                    </div>
                    <div x-show="tujuan === 'external_supplier'" x-cloak>
                        <label for="po-supplier" class="sigma-label">Supplier Eksternal</label>
                        <select id="po-supplier" name="supplier_id" class="sigma-select">
                            <option value="">-- Pilih Supplier --</option>
                            @foreach ($suppliers as $sup)
                                <option value="{{ $sup->id }}" @selected(old('supplier_id', $revisiDari?->supplier_id) == $sup->id)>{{ $sup->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="sigma-stack-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="sigma-label">Daftar Barang Diminta</span>
                        <button type="button" @click="addRow()" class="sigma-btn sigma-btn-soft sigma-btn-sm">
                            + Tambah Baris
                        </button>
                    </div>

                    <template x-for="(row, index) in rows" :key="index">
                        <div class="sigma-row-card cols-12">
                            <div class="sigma-col-span-5">
                                <label class="sigma-label">Barang</label>
                                <select :name="`items[${index}][barang_id]`" x-model="row.barang_id" required
                                    class="sigma-select">
                                    <option value="">-- Pilih Barang --</option>
                                    @foreach ($barangs as $barang)
                                        <option value="{{ $barang->id }}">{{ $barang->kode }} - {{ $barang->nama }}
                                            ({{ $barang->satuan?->nama ?? '-' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Qty</label>
                                <input type="number" step="0.01" min="0.01" :name="`items[${index}][qty_diminta]`"
                                    x-model="row.qty_diminta" required placeholder="Qty" class="sigma-input tabular-nums">
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Est. Harga</label>
                                <input type="number" step="1" min="0"
                                    :name="`items[${index}][estimasi_harga]`" x-model="row.estimasi_harga" placeholder="Rp"
                                    class="sigma-input tabular-nums">
                            </div>
                            <div class="sigma-col-span-2">
                                <label class="sigma-label">Catatan Baris</label>
                                <input type="text" :name="`items[${index}][catatan]`" x-model="row.catatan"
                                    placeholder="Opsional" class="sigma-input">
                            </div>
                            <div class="sigma-col-span-1 flex items-center justify-between">
                                <span class="sigma-meta-line font-bold tabular-nums"
                                    x-text="'Rp ' + Math.round((parseFloat(row.qty_diminta) || 0) * (parseFloat(row.estimasi_harga) || 0)).toLocaleString('id-ID')"></span>
                                <button type="button" @click="removeRow(index)" x-show="rows.length > 1"
                                    class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>

                    <div class="sigma-total-bar">
                        <span>Estimasi Total PO</span>
                        <span class="sigma-total-amount tabular-nums"
                            x-text="'Rp ' + Math.round(totalEstimasi()).toLocaleString('id-ID')"></span>
                    </div>
                </div>

                <div>
                    <label for="po-catatan" class="sigma-label">Catatan Pemohon</label>
                    <textarea id="po-catatan" name="catatan" rows="2" placeholder="Alasan kebutuhan atau keterangan pengiriman..."
                        class="sigma-textarea">{{ old('catatan', $revisiDari?->catatan) }}</textarea>
                </div>

                <div class="flex flex-wrap gap-3">
                    <button type="submit" name="submit" value="0"
                        class="sigma-btn sigma-btn-secondary sigma-btn-full sigma-btn-auto-sm">
                        Simpan sebagai DRAFT
                    </button>
                    <button type="submit" name="submit" value="1"
                        class="sigma-btn sigma-btn-primary sigma-btn-full sigma-btn-auto-sm">
                        Ajukan ke SVP Sekarang
                    </button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
