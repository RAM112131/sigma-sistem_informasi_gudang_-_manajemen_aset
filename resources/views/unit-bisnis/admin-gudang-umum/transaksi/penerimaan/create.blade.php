@extends('layouts.app')

@section('title', 'Form Penerimaan — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page" x-data="{
        source: @js(old('sumber_penerimaan', 'supplier')),
        rows: @js(old('items', [['barang_id' => '', 'qty_receipt' => '', 'qty_real' => 1, 'qty_return' => 0, 'cost' => 0, 'catatan' => '']])),
        addRow() { this.rows.push({ barang_id: '', qty_receipt: '', qty_real: 1, qty_return: 0, cost: 0, catatan: '' }); },
        removeRow(index) {
            if (this.rows.length >
                1) this.rows.splice(index, 1);
        }
    }">
        <x-ui.page-header title="Form Penerimaan Barang" :subtitle="'Pencatatan penerimaan untuk ' . $unit->nama" :back-href="route('unit-bisnis.admin-gu.transaksi.penerimaan.index')" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali data penerimaan">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card title="Informasi Dokumen"
            subtitle="Dokumen tersimpan sebagai draft. Saldo berubah setelah tindakan Posting.">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.store') }}"
                class="gu-transaction-page">
                @csrf
                <div class="gu-transaction-form-grid is-three">
                    <div class="gu-transaction-field">
                        <label for="tanggal-penerimaan">Tanggal penerimaan</label>
                        <input id="tanggal-penerimaan" class="sigma-input" type="date" name="tanggal_penerimaan"
                            value="{{ old('tanggal_penerimaan', $tanggal) }}" required>
                        @error('tanggal_penerimaan')
                            <p class="gu-transaction-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="gu-transaction-field">
                        <label for="sumber-penerimaan">Sumber barang</label>
                        <select id="sumber-penerimaan" class="sigma-select" name="sumber_penerimaan" x-model="source"
                            required>
                            <option value="supplier">Supplier</option>
                            <option value="lainnya">Lainnya</option>
                        </select>
                    </div>
                    <div class="gu-transaction-field" x-show="source === 'supplier'">
                        <label for="supplier-id">Supplier</label>
                        <select id="supplier-id" class="sigma-select" name="supplier_id" :required="source === 'supplier'">
                            <option value="">Pilih supplier</option>
                            @foreach ($suppliers as $supplier)
                                <option value="{{ $supplier->id_supplier }}" @selected((string) old('supplier_id') === (string) $supplier->id_supplier)>
                                    {{ $supplier->nama }}
                                </option>
                            @endforeach
                        </select>
                        @error('supplier_id')
                            <p class="gu-transaction-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="gu-transaction-field">
                        <label for="nomor-pr">Referensi PR eksternal (opsional)</label>
                        <input id="nomor-pr" class="sigma-input" name="nomor_pr_eksternal"
                            value="{{ old('nomor_pr_eksternal') }}" maxlength="80">
                    </div>
                    <div class="gu-transaction-field">
                        <label for="nomor-po">Referensi PO eksternal (opsional)</label>
                        <input id="nomor-po" class="sigma-input" name="nomor_po_eksternal"
                            value="{{ old('nomor_po_eksternal') }}" maxlength="80">
                    </div>
                    <div class="gu-transaction-field">
                        <label for="pelaksana-fisik">Pelaksana fisik (opsional)</label>
                        <select id="pelaksana-fisik" class="sigma-select" name="pelaksana_fisik_id">
                            <option value="">Tidak dipilih</option>
                            @foreach ($pelaksanaFisiks as $pelaksana)
                                <option value="{{ $pelaksana->id }}" @selected((string) old('pelaksana_fisik_id') === (string) $pelaksana->id)>
                                    {{ $pelaksana->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="gu-transaction-page">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>Barang diterima</h3>
                            <p class="gu-transaction-help">Qty real adalah jumlah yang benar-benar diterima dan diposting ke
                                stok.</p>
                        </div>
                        <button type="button" class="sigma-btn sigma-btn-secondary" @click="addRow()">Tambah
                            barang</button>
                    </div>

                    <template x-for="(row, index) in rows" :key="index">
                        <div class="gu-transaction-item">
                            <div class="gu-transaction-items-grid">
                                <div class="gu-transaction-field">
                                    <label :for="`barang-${index}`">Barang</label>
                                    <select class="sigma-select" :id="`barang-${index}`"
                                        :name="`items[${index}][barang_id]`" x-model="row.barang_id" required>
                                        <option value="">Pilih barang</option>
                                        @foreach ($barangs as $barang)
                                            <option value="{{ $barang->id }}">{{ $barang->kode }} — {{ $barang->nama }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`qty-receipt-${index}`">Qty dokumen</label>
                                    <input class="sigma-input" :id="`qty-receipt-${index}`" type="number" min="0"
                                        step="0.0001" :name="`items[${index}][qty_receipt]`" x-model="row.qty_receipt">
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`qty-real-${index}`">Qty real</label>
                                    <input class="sigma-input" :id="`qty-real-${index}`" type="number" min="0.0001"
                                        step="0.0001" :name="`items[${index}][qty_real]`" x-model="row.qty_real" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`qty-return-${index}`">Qty ditolak</label>
                                    <input class="sigma-input" :id="`qty-return-${index}`" type="number" min="0"
                                        step="0.0001" :name="`items[${index}][qty_return]`" x-model="row.qty_return">
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`cost-${index}`">Harga satuan (Rp)</label>
                                    <input class="sigma-input" :id="`cost-${index}`" type="number" min="0"
                                        step="0.01" :name="`items[${index}][cost]`" x-model="row.cost" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`item-note-${index}`">Catatan</label>
                                    <input class="sigma-input" :id="`item-note-${index}`" type="text"
                                        :name="`items[${index}][catatan]`" x-model="row.catatan" maxlength="500">
                                </div>
                            </div>
                            <div class="gu-transaction-line-actions">
                                <span class="gu-transaction-help">Satuan mengikuti master barang.</span>
                                <button type="button" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm"
                                    @click="removeRow(index)" x-show="rows.length > 1">Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="gu-transaction-field">
                    <label for="catatan-penerimaan">Catatan umum</label>
                    <textarea id="catatan-penerimaan" class="sigma-input" name="catatan" rows="3" maxlength="1000">{{ old('catatan') }}</textarea>
                </div>
                <div class="gu-transaction-actions">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.penerimaan.index') }}">Batal</a>
                    <button class="sigma-btn sigma-btn-primary" type="submit">Simpan Draft</button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
