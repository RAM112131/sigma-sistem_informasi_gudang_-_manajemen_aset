@extends('layouts.app')

@section('title', 'Form Pengeluaran — ' . $unit->nama)

@section('content')
    @push('styles')
        @vite('resources/css/pages/unit-bisnis/admin-gudang-umum/transaksi.css')
    @endpush

    <div class="gu-transaction-page" x-data="{
        rows: @js(old('items', [['barang_id' => '', 'qty' => 1, 'divisi_peminta_id' => '', 'kategori_penggunaan' => 'belum_diklasifikasikan', 'catatan' => '']])),
        addRow() { this.rows.push({ barang_id: '', qty: 1, divisi_peminta_id: '', kategori_penggunaan: 'belum_diklasifikasikan', catatan: '' }); },
        removeRow(index) {
            if (this.rows.length >
                1) this.rows.splice(index, 1);
        }
    }">
        <x-ui.page-header title="Form Pencatatan Pengeluaran Harian" :subtitle="'Catat barang keluar dari ' . $unit->nama . '. Draft tidak mengurangi saldo sebelum diposting.'" :back-href="route('unit-bisnis.admin-gu.transaksi.pengeluaran.index')" />

        @if ($errors->any())
            <x-ui.alert type="danger" title="Periksa kembali data pengeluaran">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        <x-ui.card title="Informasi Pengeluaran">
            <form method="POST" action="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.store') }}"
                class="gu-transaction-page">
                @csrf
                <div class="gu-transaction-form-grid is-three">
                    <div class="gu-transaction-field">
                        <label for="tanggal-pengeluaran">Tanggal pengeluaran</label>
                        <input id="tanggal-pengeluaran" class="sigma-input" type="date" name="tanggal_pengeluaran"
                            value="{{ old('tanggal_pengeluaran', $tanggal) }}" required>
                    </div>
                    <div class="gu-transaction-field">
                        <label for="sumber-pencatatan">Sumber pencatatan</label>
                        <select id="sumber-pencatatan" class="sigma-select" name="sumber_pencatatan" required>
                            @foreach (['dokumen_internal' => 'Dokumen internal', 'bukti_kertas' => 'Bukti kertas', 'impor_excel' => 'Impor Excel'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('sumber_pencatatan', 'dokumen_internal') === $value)>{{ $label }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="gu-transaction-field">
                        <label for="nomor-bukti">Nomor bukti asal (opsional)</label>
                        <input id="nomor-bukti" class="sigma-input" name="nomor_bukti_asal"
                            value="{{ old('nomor_bukti_asal') }}" maxlength="80">
                    </div>
                    <div class="gu-transaction-field">
                        <label for="tanggal-bukti">Tanggal bukti asal (opsional)</label>
                        <input id="tanggal-bukti" class="sigma-input" type="date" name="tanggal_bukti_asal"
                            value="{{ old('tanggal_bukti_asal') }}">
                    </div>
                    <div class="gu-transaction-field">
                        <label for="pelaksana">Pelaksana fisik (opsional)</label>
                        <select id="pelaksana" class="sigma-select" name="pelaksana_fisik_id">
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
                            <h3>Barang keluar</h3>
                            <p class="gu-transaction-help">Setiap baris wajib memiliki divisi peminta yang aktif pada unit
                                ini.</p>
                        </div>
                        <button type="button" class="sigma-btn sigma-btn-secondary" @click="addRow()">Tambah
                            barang</button>
                    </div>

                    <template x-for="(row, index) in rows" :key="index">
                        <div class="gu-transaction-item">
                            <div class="gu-transaction-items-grid">
                                <div class="gu-transaction-field">
                                    <label :for="`issue-barang-${index}`">Barang</label>
                                    <select class="sigma-select" :id="`issue-barang-${index}`"
                                        :name="`items[${index}][barang_id]`" x-model="row.barang_id" required>
                                        <option value="">Pilih barang</option>
                                        @foreach ($barangs as $barang)
                                            <option value="{{ $barang->id }}">{{ $barang->kode }} — {{ $barang->nama }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`issue-qty-${index}`">Qty</label>
                                    <input class="sigma-input" :id="`issue-qty-${index}`" type="number" min="0.0001"
                                        step="0.0001" :name="`items[${index}][qty]`" x-model="row.qty" required>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`issue-divisi-${index}`">Divisi peminta</label>
                                    <select class="sigma-select" :id="`issue-divisi-${index}`"
                                        :name="`items[${index}][divisi_peminta_id]`" x-model="row.divisi_peminta_id"
                                        required>
                                        <option value="">Pilih divisi</option>
                                        @foreach ($divisis as $divisi)
                                            <option value="{{ $divisi->id_divisi_peminta }}">{{ $divisi->nama }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`issue-category-${index}`">Kategori penggunaan</label>
                                    <select class="sigma-select" :id="`issue-category-${index}`"
                                        :name="`items[${index}][kategori_penggunaan]`" x-model="row.kategori_penggunaan">
                                        <option value="belum_diklasifikasikan">Belum diklasifikasikan</option>
                                        <option value="produksi">Produksi</option>
                                        <option value="teknisi">Teknisi</option>
                                        <option value="operasional">Operasional</option>
                                        <option value="lainnya">Lainnya</option>
                                    </select>
                                </div>
                                <div class="gu-transaction-field">
                                    <label :for="`issue-note-${index}`">Catatan item</label>
                                    <input class="sigma-input" :id="`issue-note-${index}`" type="text"
                                        :name="`items[${index}][catatan]`" x-model="row.catatan" maxlength="500">
                                </div>
                                <button type="button" class="sigma-btn sigma-btn-ghost-danger sigma-btn-sm"
                                    @click="removeRow(index)" x-show="rows.length > 1"
                                    :aria-label="`Hapus barang baris ${index + 1}`">
                                    Hapus
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <div class="gu-transaction-field">
                    <label for="issue-note">Catatan umum</label>
                    <textarea id="issue-note" class="sigma-input" name="catatan" rows="3" maxlength="1000">{{ old('catatan') }}</textarea>
                </div>
                <div class="gu-transaction-actions">
                    <a class="sigma-btn sigma-btn-secondary"
                        href="{{ route('unit-bisnis.admin-gu.transaksi.pengeluaran.index') }}">Batal</a>
                    <button class="sigma-btn sigma-btn-primary" type="submit">Simpan Draft</button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
