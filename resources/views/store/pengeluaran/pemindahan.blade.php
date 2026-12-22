@extends('layouts.app')

@section('title', 'Buat Pengeluaran — SIGMA Store')

@push('styles')
    @vite('resources/css/pages/store/pengeluaran/pemindahan.css')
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
        $oldItems = collect(old('items', []))
            ->map(
                static fn($item): array => [
                    'id' => !empty($item['barang_id']) ? (int) $item['barang_id'] : null,
                    'query' => '',
                    'code' => '',
                    'name' => !empty($item['barang_id']) ? 'Barang #' . (int) $item['barang_id'] : '',
                    'kategori' => '—',
                    'satuan' => '—',
                    'stok_tersedia' => 0,
                    'harga_satuan' => 0,
                    'qty' => (float) ($item['qty'] ?? 1),
                    'divisi_peminta_id' => (string) ($item['divisi_peminta_id'] ?? ''),
                    'keterangan_detail' => (string) ($item['keterangan_detail'] ?? ''),
                    'results' => [],
                    'selected' => !empty($item['barang_id']),
                    'loading' => false,
                    'hasSearched' => false,
                ],
            )
            ->values()
            ->all();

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
                    'keterangan_detail' => '',
                    'results' => [],
                    'selected' => false,
                    'loading' => false,
                    'hasSearched' => false,
                ],
            ];
        }
    @endphp

    <div x-data="{
        jenisPenerima: @js(old('jenis_penerima', 'karyawan')),
        items: @js($oldItems),
        addItem() {
            this.items.push({ id: null, query: '', code: '', name: '', kategori: '—', satuan: '—', stok_tersedia: 0, harga_satuan: 0, qty: 1, divisi_peminta_id: '', keterangan_detail: '', results: [], selected: false, loading: false, hasSearched: false });
        },
        removeItem(index) {
            if (this.items.length > 1) {
                this.items.splice(index, 1);
            }
        },
        async searchBarang(index) {
            const item = this.items[index];
            const q = item.query.trim();
            if (q.length < 1) {
                item.results = [];
                item.hasSearched = false;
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
        },
        highlight(text, query) {
            return window.highlightSearchText ? window.highlightSearchText(text, query) : text;
        },
        get canSubmit() {
            return this.items.length > 0 && this.items.every(i => i.id && Number(i.qty) > 0 && Number(i.qty) <= i.stok_tersedia);
        }
    }">
        <div class="page-header mb-4">
            <div>
                <h1 class="page-title">Buat Pengeluaran Store</h1>
                <p class="page-subtitle">Catat pengeluaran barang dari Gudang Store ke divisi, karyawan, atau unit bisnis
                    lain
                    (termasuk Gudang Umum).</p>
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

        <div class="card mb-4" style="padding:22px;">
            <form action="{{ route('store.pengeluaran.store') }}" method="POST">
                @csrf

                <div
                    style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:16px; margin-bottom:20px;">
                    <div>
                        <label class="form-label" for="nomor-pengeluaran">No. Dokumen Keluar</label>
                        <input id="nomor-pengeluaran" type="text" name="nomor_pengeluaran" class="form-control"
                            value="{{ old('nomor_pengeluaran', $nomorKeluar) }}"
                            style="font-family:monospace; font-size:0.84rem; font-weight:700; background:#F1F5F9;" readonly
                            tabindex="-1">
                    </div>

                    <div>
                        <label class="form-label" for="tanggal-pengeluaran">Tanggal Pengeluaran <span
                                style="color:#DC2626;">*</span></label>
                        <input id="tanggal-pengeluaran" type="date" name="tanggal_pengeluaran" class="form-control"
                            value="{{ old('tanggal_pengeluaran', now()->toDateString()) }}" required>
                    </div>

                    <div>
                        <label class="form-label" for="nomor-bukti-asal">No. Bukti Pengiriman / Pengeluaran</label>
                        <input id="nomor-bukti-asal" type="text" name="nomor_bukti_asal" class="form-control"
                            value="{{ old('nomor_bukti_asal') }}" placeholder="Contoh: SJ-001 / BPB-012">
                    </div>

                    <div>
                        <label class="form-label" for="tanggal-bukti-asal">Tanggal Bukti</label>
                        <input id="tanggal-bukti-asal" type="date" name="tanggal_bukti_asal" class="form-control"
                            value="{{ old('tanggal_bukti_asal') }}">
                    </div>

                    <div>
                        <label class="form-label" for="sumber-pencatatan">Sumber Pencatatan</label>
                        <select id="sumber-pencatatan" name="sumber_pencatatan" class="form-control">
                            <option value="dokumen_internal" @selected(old('sumber_pencatatan', 'dokumen_internal') === 'dokumen_internal')>
                                Dokumen Internal</option>
                            <option value="bukti_kertas" @selected(old('sumber_pencatatan') === 'bukti_kertas')>Bukti Kertas</option>
                            <option value="impor_excel" @selected(old('sumber_pencatatan') === 'impor_excel')>Impor Excel</option>
                        </select>
                    </div>

                    <div>
                        <label class="form-label" for="jenis-penerima">Jenis Penerima <span
                                style="color:#DC2626;">*</span></label>
                        <select id="jenis-penerima" name="jenis_penerima" class="form-control" x-model="jenisPenerima"
                            required>
                            <option value="karyawan" @selected(old('jenis_penerima', 'karyawan') === 'karyawan')>Karyawan / Perorangan
                            </option>
                            <option value="divisi" @selected(old('jenis_penerima') === 'divisi')>Divisi / Area Store</option>
                            <option value="unit_bisnis" @selected(old('jenis_penerima') === 'unit_bisnis')>Unit Bisnis Lain (Gudang Umum)
                            </option>
                        </select>
                    </div>

                    <div x-show="jenisPenerima === 'unit_bisnis'" x-cloak>
                        <label class="form-label" for="unit-tujuan-id">Unit Tujuan <span
                                style="color:#DC2626;">*</span></label>
                        <select id="unit-tujuan-id" name="unit_tujuan_id" class="form-control"
                            :required="jenisPenerima === 'unit_bisnis'">
                            <option value="">Pilih unit tujuan</option>
                            @foreach ($tujuanUnits as $unit)
                                <option value="{{ $unit->id }}" @selected((string) old('unit_tujuan_id') === (string) $unit->id)>
                                    {{ $unit->nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div x-show="jenisPenerima === 'karyawan'" x-cloak>
                        <label class="form-label" for="pemohon">Nama Penerima / Pemohon <span
                                style="color:#DC2626;">*</span></label>
                        <input id="pemohon" type="text" name="pemohon" class="form-control"
                            value="{{ old('pemohon', old('nama_penerima')) }}" :required="jenisPenerima === 'karyawan'"
                            placeholder="Nama karyawan penerima...">
                    </div>

                    <div>
                        <label class="form-label" for="pelaksana-fisik-id">Petugas / Pelaksana</label>
                        <select id="pelaksana-fisik-id" name="pelaksana_fisik_id" class="form-control">
                            <option value="">Default ({{ auth()->user()->name ?? 'Admin Store' }})</option>
                            @foreach ($unitUsers as $u)
                                <option value="{{ $u->id }}" @selected((string) old('pelaksana_fisik_id') === (string) $u->id)>
                                    {{ $u->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="form-label" for="status-pengeluaran">Status</label>
                        <select id="status-pengeluaran" name="status" class="form-control">
                            <option value="posted" @selected(old('status', 'posted') === 'posted')>Posting (kurangi stok)</option>
                            <option value="draft" @selected(old('status') === 'draft')>Draft (belum mengurangi stok)</option>
                        </select>
                    </div>
                </div>

                <div style="margin-bottom:20px;">
                    <label class="form-label" for="catatan">Catatan</label>
                    <textarea id="catatan" name="catatan" class="form-control" rows="2"
                        placeholder="Catatan pengeluaran (opsional)...">{{ old('catatan') }}</textarea>
                </div>

                <div style="border-top:1px solid var(--surface-border); padding-top:16px;">
                    <h3 style="font-size:1rem; font-weight:700; margin-bottom:12px; color:#1E293B;">Daftar Barang yang
                        Dikeluarkan</h3>

                    <div class="table-responsive" style="margin-bottom:12px; overflow-x:auto;">
                        <table class="data-table" style="width:100%; border-collapse:collapse;">
                            <thead>
                                <tr style="background:#F8FAFC; border-bottom:1px solid #E2E8F0;">
                                    <th style="padding:10px 12px; text-align:left; min-width:240px;">Barang</th>
                                    <th style="padding:10px 12px; text-align:center; width:120px;">Kategori</th>
                                    <th style="padding:10px 12px; text-align:center; width:100px;">Satuan</th>
                                    <th style="padding:10px 12px; text-align:center; width:130px;">Stok Tersedia</th>
                                    <th style="padding:10px 12px; text-align:right; width:130px;">Harga per unit</th>
                                    <th style="padding:10px 12px; text-align:center; width:130px;">Qty Dikeluarkan</th>
                                    <th style="padding:10px 12px; text-align:right; width:140px;">Total harga</th>
                                    <th x-show="jenisPenerima === 'divisi'"
                                        style="padding:10px 12px; text-align:left; width:180px;">
                                        Divisi / Area</th>
                                    <th style="padding:10px 12px; text-align:left; min-width:180px;">Keterangan</th>
                                    <th style="padding:10px 12px; text-align:center; width:45px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, index) in items" :key="index">
                                    <tr style="border-bottom:1px solid #F1F5F9;">
                                        <td style="padding:10px 12px; position:relative;">
                                            <template x-if="!item.selected">
                                                <div>
                                                    <input type="text" class="form-control"
                                                        placeholder="Cari nama/kode barang" x-model="item.query"
                                                        @input.debounce.200ms="searchBarang(index)" autocomplete="off">
                                                    <div x-show="item.hasSearched && !item.selected" x-cloak
                                                        style="position:absolute; z-index:50; top:100%; left:12px; right:12px; max-height:240px; overflow-y:auto; background:#FFFFFF; border:1px solid #CBD5E1; border-radius:6px; box-shadow:0 8px 20px rgba(0,0,0,0.15);">
                                                        <div x-show="item.loading"
                                                            style="padding:12px; font-size:0.82rem; color:#64748B; text-align:center;">
                                                            Sedang mencari barang...</div>
                                                        <template
                                                            x-if="!item.loading && item.results && item.results.length > 0">
                                                            <div>
                                                                <template x-for="b in item.results" :key="b.id">
                                                                    <button type="button" @click="selectBarang(index, b)"
                                                                        style="display:block; width:100%; padding:9px 12px; text-align:left; border:0; border-bottom:1px solid #F1F5F9; background:transparent; cursor:pointer;">
                                                                        <div style="font-weight:700; color:#0F172A;"
                                                                            x-html="highlight(b.nama, item.query)"></div>
                                                                        <div style="font-size:0.78rem; color:#64748B;">
                                                                            Kode: <span
                                                                                x-html="highlight(b.kode, item.query)"></span>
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
                                                            style="padding:12px; font-size:0.82rem; color:#DC2626; text-align:center;">
                                                            Tidak ada barang yang cocok dengan kata kunci pencarian.</div>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="item.selected">
                                                <div
                                                    style="display:flex; align-items:center; justify-content:space-between; background:#F8FAFC; padding:6px 10px; border:1px solid #E2E8F0; border-radius:6px;">
                                                    <div>
                                                        <strong style="color:#0F172A;" x-text="item.name"></strong>
                                                        <div style="font-size:0.75rem; color:#64748B;">Kode: <span
                                                                x-text="item.code"></span></div>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline"
                                                        style="padding:2px 8px; font-size:0.75rem;"
                                                        @click="resetBarang(index)">Ganti</button>
                                                </div>
                                            </template>
                                            <input type="hidden" :name="'items[' + index + '][barang_id]'"
                                                :value="item.id">
                                        </td>

                                        <td style="padding:10px 12px; text-align:center; vertical-align:middle;">
                                            <span x-text="item.kategori || '—'"></span>
                                        </td>
                                        <td style="padding:10px 12px; text-align:center; vertical-align:middle;">
                                            <span x-text="item.satuan || '—'"></span>
                                        </td>
                                        <td class="tabular"
                                            style="padding:10px 12px; text-align:center; vertical-align:middle;">
                                            <strong :style="item.stok_tersedia < 1 ? 'color:#DC2626' : 'color:#166534'"
                                                x-text="item.stok_tersedia"></strong>
                                        </td>
                                        <td class="tabular"
                                            style="padding:10px 12px; text-align:right; vertical-align:middle; white-space:nowrap;">
                                            <span
                                                x-text="item.selected && Number(item.harga_satuan || 0) > 0 ? 'Rp ' + Number(item.harga_satuan).toLocaleString('id-ID') : '—'"></span>
                                        </td>
                                        <td style="padding:10px 12px; text-align:center; vertical-align:middle;">
                                            <input type="number" :name="'items[' + index + '][qty]'"
                                                class="form-control tabular" min="1"
                                                :max="item.stok_tersedia || 999999" x-model.number="item.qty"
                                                style="width:110px; margin:0 auto; text-align:center; font-weight:700;"
                                                placeholder="0" required>
                                        </td>
                                        <td class="tabular"
                                            style="padding:10px 12px; text-align:right; vertical-align:middle; white-space:nowrap;">
                                            <span
                                                x-text="item.selected && Number(item.qty || 0) > 0 ? 'Rp ' + Math.round(Number(item.qty || 0) * Number(item.harga_satuan || 0)).toLocaleString('id-ID') : '—'"></span>
                                        </td>
                                        <td x-show="jenisPenerima === 'divisi'"
                                            style="padding:10px 12px; vertical-align:middle;">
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
                                        <td style="padding:10px 12px; vertical-align:middle;">
                                            <input type="text" class="form-control"
                                                :name="'items[' + index + '][keterangan_detail]'"
                                                x-model="item.keterangan_detail" placeholder="Keterangan pemakaian...">
                                        </td>
                                        <td style="padding:10px 12px; text-align:center; vertical-align:middle;">
                                            <button type="button" @click="removeItem(index)"
                                                style="border:0; background:transparent; color:#94A3B8; font-size:1.2rem; cursor:pointer; padding:4px 8px; line-height:1;"
                                                title="Hapus baris" :disabled="items.length <= 1">✕</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div style="margin-bottom:20px;">
                        <button type="button" @click="addItem()"
                            style="width:100%; border:2px dashed #CBD5E1; background:#F8FAFC; color:#0284C7; font-weight:700; padding:12px; border-radius:8px; cursor:pointer;">
                            + Tambah Barang
                        </button>
                    </div>
                </div>

                <div
                    style="display:flex; justify-content:space-between; align-items:center; padding-top:14px; border-top:1px solid var(--surface-border); gap:12px; flex-wrap:wrap;">
                    <span style="font-size:0.82rem; color:var(--text-muted);">Harga per unit dan total harga mengikuti HPP
                        stok Store sendiri.</span>
                    <div style="display:flex; gap:10px;">
                        <a href="{{ route('store.pengeluaran.index', ['tab' => 'langsung']) }}"
                            class="btn btn-outline">Reset</a>
                        <button type="submit" class="btn btn-primary" style="font-weight:700;" :disabled="!canSubmit">
                            Simpan Pengeluaran
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        window.highlightSearchText = function(text, query) {
            if (!text) return '';
            if (!query || String(query).trim() === '') return text;
            const q = String(query).trim();
            const escaped = q.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp('(' + escaped + ')', 'gi');
            return String(text).replace(regex,
                '<mark style="background:#FEF08A; color:#854D0E; font-weight:800; padding:1px 3px; border-radius:3px; font-style:normal;">$1</mark>'
            );
        };
    </script>
@endpush
