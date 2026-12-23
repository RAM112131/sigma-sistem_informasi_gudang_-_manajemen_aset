@extends('layouts.app')

@section('title', 'Buat Pengeluaran — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/form.css')
@endpush

@section('content')
    @include('store.pengeluaran.partials.print_script')

    @if (isset($printDoc) && $printDoc)
        <script>
            (function() {
                const printAfterVisit = function() {
                    setTimeout(function() {
                        window.printSuratJalanDirect(@js($printDoc));
                    }, 350);
                };

                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', printAfterVisit, {
                        once: true
                    });
                } else {
                    document.addEventListener('turbo:load', printAfterVisit, {
                        once: true
                    });
                }
            })();
        </script>
    @endif

    @php
        $oldItems = $oldItems ?? [];
        if ($oldItems === []) {
            $oldItems = [
                [
                    'id' => null,
                    'query' => '',
                    'code' => '',
                    'name' => '',
                    'kategori' => '—',
                    'satuan' => '—',
                    'stok_tersedia' => 0,
                    'harga_satuan' => 0,
                    'qty' => 1,
                    'divisi_peminta_id' => '',
                    'kategori_penggunaan' => 'belum_diklasifikasikan',
                    'keterangan_detail' => '',
                    'results' => [],
                    'selected' => false,
                    'loading' => false,
                    'hasSearched' => false,
                ],
            ];
        }
        $kategoriPenggunaanOptions = [
            'belum_diklasifikasikan' => 'Belum Diklasifikasikan',
            'produksi' => 'Produksi',
            'teknisi' => 'Teknisi',
            'operasional' => 'Operasional',
            'lainnya' => 'Lainnya',
        ];
        $sumberPencatatanOptions = [
            'dokumen_internal' => 'Dokumen Internal',
            'bukti_kertas' => 'Bukti Kertas',
            'impor_excel' => 'Impor Excel',
        ];
    @endphp

    <div x-data="{
        jenisPenerima: @js(old('jenis_penerima', 'karyawan')),
        unitTujuanId: @js((string) old('unit_tujuan_id', '')),
        items: @js($oldItems),
        isSubmitting: false,
        clientError: '',
        addItem() {
            this.items.push({
                id: null,
                query: '',
                code: '',
                name: '',
                kategori: '—',
                satuan: '—',
                stok_tersedia: 0,
                harga_satuan: 0,
                qty: 1,
                divisi_peminta_id: '',
                kategori_penggunaan: 'belum_diklasifikasikan',
                keterangan_detail: '',
                results: [],
                selected: false,
                loading: false,
                hasSearched: false
            });
        },
        removeItem(index) {
            if (this.items.length > 1) {
                this.items.splice(index, 1);
            }
        },
        onJenisChange() {
            if (this.jenisPenerima !== 'divisi') {
                this.items.forEach(item => { item.divisi_peminta_id = ''; });
            }
            if (this.jenisPenerima !== 'unit_bisnis') {
                this.unitTujuanId = '';
            }
            this.clientError = '';
        },
        async searchBarang(index) {
            const item = this.items[index];
            const q = item.query.trim();
            if (q.length < 1) {
                item.results = [];
                item.hasSearched = false;
                item.loading = false;
                return;
            }
            item.loading = true;
            item.hasSearched = true;
            try {
                const res = await fetch('{{ route('store.pengeluaran.barang-search') }}?q=' + encodeURIComponent(q), {
                    headers: { Accept: 'application/json' }
                });
                if (!res.ok) throw new Error('Search failed');
                const payload = await res.json();
                item.results = payload.data || [];
            } catch (e) {
                item.results = [];
            } finally {
                item.loading = false;
            }
        },
        selectBarang(index, b) {
            const item = this.items[index];
            item.id = b.id;
            item.code = b.kode;
            item.name = b.nama;
            item.kategori = b.kategori || '—';
            item.satuan = b.satuan || '—';
            item.stok_tersedia = Number(b.stok_tersedia || 0);
            item.harga_satuan = Number(b.harga_satuan || 0);
            item.qty = item.stok_tersedia > 0 ? 1 : 0;
            item.query = b.nama;
            item.selected = true;
            item.results = [];
            item.hasSearched = false;
            this.clientError = '';
        },
        resetBarang(index) {
            const item = this.items[index];
            item.id = null;
            item.code = '';
            item.name = '';
            item.kategori = '—';
            item.satuan = '—';
            item.stok_tersedia = 0;
            item.harga_satuan = 0;
            item.qty = 1;
            item.query = '';
            item.selected = false;
            item.results = [];
            item.hasSearched = false;
            this.clientError = '';
        },
        escapeHtml(value) {
            const entities = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '\x22': '&quot;', '\x27': '&#039;' };
            return String(value ?? '').replace(/[&<>\x22\x27]/g, character => entities[character] || character);
        },
        highlight(text, query) {
            const raw = String(text ?? '');
            const term = String(query ?? '').trim();
            if (!term) return this.escapeHtml(raw);
            const escaped = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp('(' + escaped + ')', 'gi');
            return raw.split(regex).map((part, index) => index % 2 === 1 ?
                '<mark>' + this.escapeHtml(part) + '</mark>' :
                this.escapeHtml(part)).join('');
        },
        get canSubmit() {
            return this.items.length > 0 && this.items.every(
                item => item.id && Number(item.qty) > 0 && Number(item.qty) <= Number(item.stok_tersedia)
            );
        },
        submitForm(event) {
            if (this.isSubmitting) {
                event.preventDefault();
                return;
            }
            this.clientError = '';
            if (!this.canSubmit) {
                event.preventDefault();
                this.clientError = 'Lengkapi barang dan pastikan qty tidak melebihi stok tersedia sebelum menyimpan.';
                this.$nextTick(() => {
                    const focusTarget = this.$root.querySelector('input.is-invalid, select.is-invalid, input[type=number]');
                    if (focusTarget) focusTarget.focus();
                });
                return;
            }
            this.isSubmitting = true;
        }
    }">
        <div class="page-header mb-4">
            <div>
                <h1 class="page-title">Buat Pengeluaran Store</h1>
                <p class="page-subtitle">Catat pengeluaran barang dari Gudang Store ke divisi, karyawan, atau unit bisnis
                    lain (termasuk Gudang Umum).</p>
            </div>
        </div>

        @if ($errors->any())
            <div class="alert-toast alert-toast-danger mb-4" role="alert">
                <strong>Pengeluaran belum berhasil disimpan.</strong>
                <ul style="margin:6px 0 0 20px;">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('store.pengeluaran.partials.tabs')

        <div class="card expense-form-card">
            <form action="{{ route('store.pengeluaran.store') }}" method="POST" enctype="multipart/form-data"
                @submit="submitForm($event)">
                @csrf

                <div class="expense-form-grid">
                    <div class="expense-form-field">
                        <label class="form-label" for="nomor-pengeluaran">No. Dokumen Keluar</label>
                        <input id="nomor-pengeluaran" type="text" class="form-control expense-document-number"
                            value="{{ $nomorKeluar }}" readonly tabindex="-1">
                        <small class="expense-field-hint">Nomor dibuat otomatis oleh sistem saat disimpan.</small>
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="tanggal-pengeluaran">Tanggal Pengeluaran <span
                                class="required-mark">*</span></label>
                        <input id="tanggal-pengeluaran" type="date" name="tanggal_pengeluaran"
                            class="form-control @error('tanggal_pengeluaran') is-invalid @enderror"
                            value="{{ old('tanggal_pengeluaran', now()->toDateString()) }}"
                            max="{{ now()->toDateString() }}" required>
                        @error('tanggal_pengeluaran')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="jenis-penerima">Jenis Penerima <span
                                class="required-mark">*</span></label>
                        <select id="jenis-penerima" name="jenis_penerima"
                            class="form-control @error('jenis_penerima') is-invalid @enderror" x-model="jenisPenerima"
                            @change="onJenisChange()" required>
                            <option value="karyawan" @selected(old('jenis_penerima', 'karyawan') === 'karyawan')>Karyawan / Perorangan
                            </option>
                            <option value="divisi" @selected(old('jenis_penerima') === 'divisi')>Divisi / Area Store</option>
                            <option value="unit_bisnis" @selected(old('jenis_penerima') === 'unit_bisnis')>Unit Bisnis Lain (Gudang Umum)
                            </option>
                        </select>
                        @error('jenis_penerima')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field" x-show="jenisPenerima === 'unit_bisnis'" x-cloak>
                        <label class="form-label" for="unit-tujuan-id">Unit Tujuan <span
                                class="required-mark">*</span></label>
                        <select id="unit-tujuan-id" name="unit_tujuan_id" x-model="unitTujuanId"
                            class="form-control @error('unit_tujuan_id') is-invalid @enderror"
                            :required="jenisPenerima === 'unit_bisnis'">
                            <option value="">Pilih unit tujuan</option>
                            @foreach ($tujuanUnits as $unit)
                                <option value="{{ $unit->id }}" @selected((string) old('unit_tujuan_id') === (string) $unit->id)>
                                    {{ $unit->nama }}
                                </option>
                            @endforeach
                        </select>
                        @error('unit_tujuan_id')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field" x-show="jenisPenerima === 'karyawan'" x-cloak>
                        <label class="form-label" for="pemohon">Nama Penerima / Pemohon <span
                                class="required-mark">*</span></label>
                        <input id="pemohon" type="text" name="pemohon"
                            class="form-control @error('pemohon') is-invalid @enderror"
                            value="{{ old('pemohon', old('nama_penerima')) }}" :required="jenisPenerima === 'karyawan'"
                            placeholder="Nama karyawan penerima...">
                        @error('pemohon')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="petugas">Petugas / Pelaksana Fisik</label>
                        <input id="petugas" type="text" name="petugas"
                            class="form-control @error('petugas') is-invalid @enderror" value="{{ old('petugas') }}"
                            placeholder="Nama petugas yang menyerahkan barang...">
                        @error('petugas')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="unit-peminta-teks">Unit / Bagian Peminta</label>
                        <input id="unit-peminta-teks" type="text" name="unit_peminta_teks"
                            class="form-control @error('unit_peminta_teks') is-invalid @enderror"
                            value="{{ old('unit_peminta_teks') }}" placeholder="Misal: Produksi Line 1">
                        @error('unit_peminta_teks')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="status-pengeluaran">Status</label>
                        <select id="status-pengeluaran" name="status" class="form-control">
                            <option value="posted" @selected(old('status', 'posted') === 'posted')>Posting (kurangi stok)</option>
                            <option value="draft" @selected(old('status') === 'draft')>Draft (belum mengurangi stok)</option>
                        </select>
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="sumber-pencatatan">Sumber Pencatatan</label>
                        <select id="sumber-pencatatan" name="sumber_pencatatan"
                            class="form-control @error('sumber_pencatatan') is-invalid @enderror">
                            @foreach ($sumberPencatatanOptions as $value => $label)
                                <option value="{{ $value }}" @selected(old('sumber_pencatatan', 'dokumen_internal') === $value)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('sumber_pencatatan')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="nomor-bukti-asal">No. Bukti Asal</label>
                        <input id="nomor-bukti-asal" type="text" name="nomor_bukti_asal"
                            class="form-control @error('nomor_bukti_asal') is-invalid @enderror"
                            value="{{ old('nomor_bukti_asal') }}" placeholder="Nomor bukti/kertas sumber...">
                        @error('nomor_bukti_asal')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="tanggal-bukti-asal">Tanggal Bukti Asal</label>
                        <input id="tanggal-bukti-asal" type="date" name="tanggal_bukti_asal"
                            class="form-control @error('tanggal_bukti_asal') is-invalid @enderror"
                            value="{{ old('tanggal_bukti_asal') }}" max="{{ now()->toDateString() }}">
                        @error('tanggal_bukti_asal')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field">
                        <label class="form-label" for="foto-dokumen">Lampiran Bukti</label>
                        <input id="foto-dokumen" type="file" name="foto_dokumen"
                            class="form-control @error('foto_dokumen') is-invalid @enderror"
                            accept="image/jpeg,image/png,image/webp">
                        <small class="expense-field-hint">Opsional, maksimal 5 MB (JPG, PNG, atau WEBP).</small>
                        @error('foto_dokumen')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>

                    <div class="expense-form-field expense-form-field-wide">
                        <label class="form-label" for="catatan">Catatan</label>
                        <textarea id="catatan" name="catatan" class="form-control @error('catatan') is-invalid @enderror" rows="2"
                            placeholder="Catatan pengeluaran (opsional)...">{{ old('catatan') }}</textarea>
                        @error('catatan')
                            <small class="expense-field-error" role="alert">{{ $message }}</small>
                        @enderror
                    </div>
                </div>

                <div class="expense-items-section">
                    <h3 class="expense-items-title">Daftar Barang yang Dikeluarkan</h3>

                    <div x-show="clientError !== ''" x-cloak class="expense-client-error" role="alert"
                        x-text="clientError"></div>

                    <div class="table-responsive expense-table-wrap">
                        <table class="data-table expense-items-table">
                            <thead>
                                <tr>
                                    <th class="col-item">Barang</th>
                                    <th class="col-center">Kategori</th>
                                    <th class="col-center">Satuan</th>
                                    <th class="col-center">Stok Tersedia</th>
                                    <th class="col-right">Harga per unit</th>
                                    <th class="col-center">Qty Dikeluarkan</th>
                                    <th class="col-right">Total harga</th>
                                    <th x-show="jenisPenerima === 'divisi'" x-cloak>Divisi / Area</th>
                                    <th>Kategori Penggunaan</th>
                                    <th>Keterangan</th>
                                    <th class="col-action"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, index) in items" :key="index">
                                    <tr>
                                        <td class="col-item">
                                            <template x-if="!item.selected">
                                                <div class="item-search-wrap">
                                                    <input type="text" class="form-control"
                                                        placeholder="Cari nama/kode barang" x-model="item.query"
                                                        @input.debounce.200ms="searchBarang(index)" autocomplete="off"
                                                        :class="{ 'is-invalid': clientError !== '' && !item.id }">
                                                    <div x-show="item.hasSearched && !item.selected" x-cloak
                                                        class="item-search-dropdown">
                                                        <div x-show="item.loading" class="item-search-state">Sedang
                                                            mencari
                                                            barang...</div>
                                                        <template
                                                            x-if="!item.loading && item.results && item.results.length > 0">
                                                            <div>
                                                                <template x-for="b in item.results" :key="b.id">
                                                                    <button type="button" class="item-search-option"
                                                                        @click="selectBarang(index, b)">
                                                                        <div class="item-search-name"
                                                                            x-html="highlight(b.nama, item.query)"></div>
                                                                        <div class="item-search-meta">
                                                                            Kode: <span
                                                                                x-html="highlight(b.kode, item.query)"></span>
                                                                            <span aria-hidden="true">·</span> Stok:
                                                                            <span
                                                                                x-text="Number(b.stok_tersedia || 0)"></span>
                                                                            <span aria-hidden="true">·</span> Harga per
                                                                            unit:
                                                                            <span
                                                                                x-text="Number(b.harga_satuan || 0) > 0 ? 'Rp ' + Number(b.harga_satuan).toLocaleString('id-ID') : '—'"></span>
                                                                        </div>
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </template>
                                                        <div x-show="!item.loading && item.results && item.results.length === 0"
                                                            class="item-search-empty">Tidak ada barang yang cocok dengan
                                                            kata
                                                            kunci pencarian.</div>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="item.selected">
                                                <div class="item-selected-box">
                                                    <div>
                                                        <strong x-text="item.name"></strong>
                                                        <div class="item-selected-code">Kode: <span
                                                                x-text="item.code"></span></div>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline item-change-btn"
                                                        @click="resetBarang(index)">Ganti</button>
                                                </div>
                                            </template>
                                            <input type="hidden" :name="'items[' + index + '][barang_id]'"
                                                :value="item.id">
                                        </td>

                                        <td class="col-center" x-text="item.kategori || '—'"></td>
                                        <td class="col-center" x-text="item.satuan || '—'"></td>
                                        <td class="col-center tabular">
                                            <strong :class="Number(item.stok_tersedia) < 1 ? 'text-danger' : 'text-success'"
                                                x-text="Number(item.stok_tersedia || 0)"></strong>
                                        </td>
                                        <td class="col-right tabular text-nowrap">
                                            <span
                                                x-text="item.selected && Number(item.harga_satuan || 0) > 0 ? 'Rp ' + Number(item.harga_satuan).toLocaleString('id-ID') : '—'"></span>
                                        </td>
                                        <td class="col-center">
                                            <input type="number" :name="'items[' + index + '][qty]'"
                                                class="form-control tabular qty-input" min="0.0001" step="any"
                                                :max="Number(item.stok_tersedia) || 0" x-model.number="item.qty" required>
                                        </td>
                                        <td class="col-right tabular text-nowrap">
                                            <span
                                                x-text="item.selected && Number(item.qty || 0) > 0 ? 'Rp ' + Math.round(Number(item.qty || 0) * Number(item.harga_satuan || 0)).toLocaleString('id-ID') : '—'"></span>
                                        </td>
                                        <td x-show="jenisPenerima === 'divisi'">
                                            <select :name="'items[' + index + '][divisi_peminta_id]'" class="form-control"
                                                x-model="item.divisi_peminta_id"
                                                :required="jenisPenerima === 'divisi'">
                                                <option value="">Pilih divisi</option>
                                                @foreach ($divisis as $divisi)
                                                    <option value="{{ $divisi->id_divisi_peminta }}">{{ $divisi->nama }}
                                                    </option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <select :name="'items[' + index + '][kategori_penggunaan]'"
                                                class="form-control" x-model="item.kategori_penggunaan">
                                                @foreach ($kategoriPenggunaanOptions as $value => $label)
                                                    <option value="{{ $value }}">{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <input type="text" class="form-control"
                                                :name="'items[' + index + '][keterangan_detail]'"
                                                x-model="item.keterangan_detail" placeholder="Keterangan pemakaian...">
                                        </td>
                                        <td class="col-action">
                                            <button type="button" @click="removeItem(index)" class="remove-item-btn"
                                                title="Hapus baris" :disabled="items.length <= 1">✕</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <button type="button" @click="addItem()" class="add-item-btn">+ Tambah Barang</button>
                </div>

                <div class="expense-form-footer">
                    <span class="expense-form-note">Harga per unit dan total harga mengikuti HPP stok Store
                        sendiri.</span>
                    <div class="expense-form-actions">
                        <a href="{{ route('store.pengeluaran.index', ['tab' => 'langsung']) }}"
                            class="btn btn-outline">Reset</a>
                        <button type="submit" class="btn btn-primary expense-submit-btn" :disabled="isSubmitting">
                            <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengeluaran'">Simpan Pengeluaran</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
