@extends('layouts.app')

@section('title', 'Form Pengembalian — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page" x-data="{
        rows: @js(old('items', [['barang_id' => '', 'qty_dikembalikan' => 1, 'qty_layak_pakai' => 1, 'qty_rusak' => 0, 'kondisi' => 'layak', 'catatan' => '']])),
        addRow() { this.rows.push({ barang_id: '', qty_dikembalikan: 1, qty_layak_pakai: 1, qty_rusak: 0, kondisi: 'layak', catatan: '' }); },
        removeRow(index) {
            if (this.rows.length >
                1) this.rows.splice(index, 1);
        }
    }">
        <x-ui.page-header title="Form Pengembalian Barang Sisa" :subtitle="'Pengembalian harus mengacu pada pengeluaran posted di ' . $unit->nama . '.'" :back-href="route('unit-bisnis.admin-gu.transaksi.pengembalian.index')" />

        <div class="gu-transaction-note">
            Draft tidak mengubah stok. Saat diposting, hanya Qty Layak Pakai yang masuk ke persediaan dan HPP dihitung
            ulang.
            Total qty layak + rusak/karantina harus sama dengan qty pengembalian.
        </div>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali data pengembalian">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card title="Informasi Dokumen">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.store') }}"
                class="gu-transaction-page">
                @csrf
                <div class="gu-transaction-form-grid">
                    <div class="gu-transaction-field">
                        <label for="return-date">Tanggal pengembalian</label>
                        <input id="return-date" class="sigma-input" type="date" name="tanggal_pengembalian"
                            value="{{ old('tanggal_pengembalian', $tanggal) }}" required>
                    </div>
                    <div class="gu-transaction-field">
                        <label for="source-issue">Pengeluaran asal (wajib)</label>
                        <select id="source-issue" class="sigma-select" name="pengeluaran_asal_id" required>
                            <option value="">Pilih pengeluaran posted</option>
                            @foreach ($postedPengeluarans as $pengeluaran)
                                <option value="{{ $pengeluaran->id }}" @selected((string) old('pengeluaran_asal_id', request('pengeluaran_asal_id')) === (string) $pengeluaran->id)>
                                    {{ $pengeluaran->nomor_pengeluaran }} ·
                                    {{ $pengeluaran->tanggal_pengeluaran?->format('d/m/Y') }}
                                </option>
                            @endforeach
                        </select>
                        @error('pengeluaran_asal_id')
                            <p class="gu-transaction-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="gu-transaction-field">
                        <label for="returned-by">Dikembalikan oleh</label>
                        <input id="returned-by" class="sigma-input" name="dikembalikan_oleh_nama"
                            value="{{ old('dikembalikan_oleh_nama') }}" maxlength="150">
                    </div>
                </div>

                <div class="gu-transaction-page">
                    <div class="gu-transaction-card-heading">
                        <div>
                            <h3>Rincian barang</h3>
                            <p class="gu-transaction-help">Barang harus ada pada dokumen pengeluaran yang dipilih.</p>
                        </div>
                        <button type="button" class="sigma-btn sigma-btn-secondary" @click="addRow()">Tambah
                            barang</button>
                    </div>

                    <template x-for="(row, index) in rows" :key="index">
                        <div class="gu-transaction-item">
                            <div class="gu-transaction-items-grid">
                                <div class="gu-transaction-field">
                                    <label :for="`return-item-${index}`">Barang</label>
                                    <select class="sigma-select" :id="`return-item-${index}`"
                                        :name="`items[${index}][barang_id]`" x-model="row.barang_id" required>
                                        <option value="">Pilih barang</option>
                                        @foreach ($barangs as $barang)
                                            <option value="{{ $barang->id }}">{{ $barang->kode }} — {{ $barang->nama }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`return-qty-${index}`">Qty kembali</label>
                                    <input class="sigma-input" :id="`return-qty-${index}`" type="number" min="0.0001"
                                        step="0.0001" :name="`items[${index}][qty_dikembalikan]`"
                                        x-model="row.qty_dikembalikan" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`return-usable-${index}`">Qty layak pakai</label>
                                    <input class="sigma-input" :id="`return-usable-${index}`" type="number" min="0"
                                        step="0.0001" :name="`items[${index}][qty_layak_pakai]`"
                                        x-model="row.qty_layak_pakai" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`return-damaged-${index}`">Qty rusak / karantina</label>
                                    <input class="sigma-input" :id="`return-damaged-${index}`" type="number"
                                        min="0" step="0.0001" :name="`items[${index}][qty_rusak]`"
                                        x-model="row.qty_rusak" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`return-condition-${index}`">Kondisi</label>
                                    <select class="sigma-select" :id="`return-condition-${index}`"
                                        :name="`items[${index}][kondisi]`" x-model="row.kondisi" required>
                                        <option value="layak">Layak</option>
                                        <option value="rusak">Rusak</option>
                                        <option value="karantina">Karantina</option>
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`return-note-${index}`">Catatan item</label>
                                    <input class="sigma-input" :id="`return-note-${index}`" type="text"
                                        :name="`items[${index}][catatan]`" x-model="row.catatan" maxlength="500">
                                </div>
                            </div>
                            <div class="gu-transaction-line-actions">
                                <span class="gu-transaction-help">Qty layak + qty rusak harus sama dengan qty
                                    kembali.</span>
                                <button type="button" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm"
                                    @click="removeRow(index)" x-show="rows.length > 1">Hapus</button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="gu-transaction-field">
                    <label for="return-note">Catatan umum</label>
                    <textarea id="return-note" class="sigma-input" name="catatan" rows="3" maxlength="1000">{{ old('catatan') }}</textarea>
                </div>
                <div class="gu-transaction-actions">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengembalian.index') }}">Batal</a>
                    <button class="sigma-btn sigma-btn-primary" type="submit">Simpan Draft Pengembalian</button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
