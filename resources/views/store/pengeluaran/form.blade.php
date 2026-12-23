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
                    'keterangan_detail' => '',
                    'results' => [],
                    'selected' => false,
                    'loading' => false,
                    'hasSearched' => false,
                ],
            ];
        }

        $recipientOptions = [];
        foreach ($tujuanUnits as $unit) {
            $recipientOptions[] = [
                'kind' => 'unit_bisnis',
                'id' => (string) $unit->id,
                'label' => (string) $unit->nama,
                'meta' => 'Unit Bisnis',
            ];
        }
        foreach ($divisis as $divisi) {
            $recipientOptions[] = [
                'kind' => 'divisi',
                'id' => (string) $divisi->id_divisi_peminta,
                'label' => (string) $divisi->nama,
                'meta' => 'Divisi / Area',
            ];
        }

        $oldJenisPenerima = (string) old('jenis_penerima', 'karyawan');
        if (!in_array($oldJenisPenerima, ['karyawan', 'divisi', 'unit_bisnis'], true)) {
            $oldJenisPenerima = 'karyawan';
        }
        $oldPemohon = trim((string) old('pemohon', old('nama_penerima', '')));
        $oldRecipientId = '';
        if ($oldJenisPenerima === 'unit_bisnis') {
            $oldRecipientId = (string) old('unit_tujuan_id', '');
        } elseif ($oldJenisPenerima === 'divisi') {
            foreach ((array) old('items', []) as $oldItem) {
                if (!empty($oldItem['divisi_peminta_id'])) {
                    $oldRecipientId = (string) $oldItem['divisi_peminta_id'];
                    break;
                }
            }
        }

        $oldRecipientLabel = $oldPemohon;
        if ($oldJenisPenerima !== 'karyawan' && $oldRecipientId !== '') {
            foreach ($recipientOptions as $option) {
                if ($option['kind'] === $oldJenisPenerima && $option['id'] === $oldRecipientId) {
                    $oldRecipientLabel = $option['label'];
                    break;
                }
            }
        }
    @endphp

    <div x-data="{
        recipientOptions: @js($recipientOptions),
        recipientQuery: @js($oldRecipientLabel),
        recipientKind: @js($oldJenisPenerima),
        recipientId: @js($oldRecipientId),
        recipientOpen: false,
        items: @js($oldItems),
        isSubmitting: false,
        clientError: '',
        get filteredRecipients() {
            const term = this.recipientQuery.trim().toLowerCase();
            return this.recipientOptions.filter(option => {
                const matchLabel = option.label.toLowerCase().includes(term);
                const matchMeta = option.meta.toLowerCase().includes(term);
                const isSelected = this.recipientKind === option.kind && String(this.recipientId) === String(option.id) &&
                    option.label.toLowerCase() === term;
                return !isSelected && (term === '' || matchLabel || matchMeta);
            }).slice(0, 12);
        },
        get hasRecipient() {
            return this.recipientKind === 'karyawan' ? this.recipientQuery.trim().length > 0 : String(this.recipientId || '').length > 0;
        },
        onRecipientInput() {
            this.recipientOpen = true;
            this.recipientKind = 'karyawan';
            this.recipientId = '';
            this.clientError = '';
        },
        selectRecipient(option) {
            this.recipientKind = option.kind;
            this.recipientId = String(option.id);
            this.recipientQuery = option.label;
            this.recipientOpen = false;
            this.clientError = '';
        },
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
            return this.hasRecipient && this.items.length > 0 && this.items.every(
                item => item.id && Number(item.qty) > 0 && Number(item.qty) <= Number(item.stok_tersedia)
            );
        },
        submitForm(event) {
            if (this.isSubmitting) {
                event.preventDefault();
                return;
            }
            this.clientError = '';
            if (!this.hasRecipient) {
                event.preventDefault();
                this.clientError = 'Penerima / tujuan wajib diisi. Pilih dari daftar atau ketik nama penerima.';
                this.$nextTick(() => {
                    const input = this.$root.querySelector('#penerima-tujuan');
                    if (input) input.focus();
                });
                return;
            }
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
                <p class="page-subtitle">Catat barang keluar dari Gudang Store.</p>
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
            <form action="{{ route('store.pengeluaran.store') }}" method="POST" @submit="submitForm($event)">
                @csrf

                <div class="expense-form-grid">
                    <div class="expense-form-field">
                        <label class="form-label" for="nomor-pengeluaran">No. Pengeluaran</label>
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

                    <div class="expense-form-field" @click.outside="recipientOpen = false">
                        <label class="form-label" for="penerima-tujuan">Penerima / Tujuan <span
                                class="required-mark">*</span></label>
                        <div class="item-search-wrap">
                            <input id="penerima-tujuan" type="text"
                                class="form-control @error('pemohon') is-invalid @enderror @error('unit_tujuan_id') is-invalid @enderror @error('jenis_penerima') is-invalid @enderror"
                                placeholder="Ketik nama penerima, atau pilih divisi/unit tujuan..." x-model="recipientQuery"
                                @input="onRecipientInput()" @focus="recipientOpen = true" autocomplete="off">
                            <div x-show="recipientOpen && filteredRecipients.length > 0" x-cloak
                                class="item-search-dropdown">
                                <template x-for="option in filteredRecipients" :key="option.kind + '-' + option.id">
                                    <button type="button" class="item-search-option" @click="selectRecipient(option)">
                                        <div class="item-search-name" x-text="option.label"></div>
                                        <div class="item-search-meta" x-text="option.meta"></div>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <small class="expense-field-hint">Ketik nama karyawan, atau pilih divisi/unit tujuan dari
                            daftar.</small>
                        <p class="expense-field-hint" x-show="hasRecipient" x-cloak>
                            Tercatat sebagai:
                            <strong x-show="recipientKind === 'unit_bisnis'">Pengiriman ke Unit Bisnis</strong>
                            <strong x-show="recipientKind === 'divisi'">Pengeluaran untuk Divisi / Area Store</strong>
                            <strong x-show="recipientKind === 'karyawan'">Penerima Perorangan / Karyawan</strong>
                        </p>
                        @if ($errors->hasAny(['jenis_penerima', 'pemohon', 'unit_tujuan_id']))
                            <small class="expense-field-error" role="alert">
                                {{ $errors->first('jenis_penerima') ?: ($errors->first('pemohon') ?: $errors->first('unit_tujuan_id')) }}
                            </small>
                        @endif
                        <input type="hidden" name="jenis_penerima" :value="recipientKind">
                        <input type="hidden" name="pemohon"
                            :value="recipientKind === 'karyawan' ? recipientQuery.trim() : ''">
                        <input type="hidden" name="unit_tujuan_id"
                            :value="recipientKind === 'unit_bisnis' ? recipientId : ''">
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
                                    <th class="col-center">Stok</th>
                                    <th class="col-right">Harga per unit</th>
                                    <th class="col-center">Qty</th>
                                    <th class="col-right">Total harga</th>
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
                                                            mencari barang...</div>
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
                                                                        </div>
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </template>
                                                        <div x-show="!item.loading && item.results && item.results.length === 0"
                                                            class="item-search-empty">Tidak ada barang yang cocok dengan
                                                            kata kunci pencarian.</div>
                                                    </div>
                                                </div>
                                            </template>
                                            <template x-if="item.selected">
                                                <div class="item-selected-box">
                                                    <div>
                                                        <strong x-text="item.name"></strong>
                                                        <div class="item-selected-code">
                                                            Kode: <span x-text="item.code"></span>
                                                            <span aria-hidden="true">·</span>
                                                            <span x-text="item.satuan || '—'"></span>
                                                        </div>
                                                    </div>
                                                    <button type="button" class="btn btn-sm btn-outline item-change-btn"
                                                        @click="resetBarang(index)">Ganti</button>
                                                </div>
                                            </template>
                                            <input type="hidden" :name="'items[' + index + '][barang_id]'"
                                                :value="item.id">
                                        </td>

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
                                        <td class="col-action">
                                            <button type="button" @click="removeItem(index)" class="remove-item-btn"
                                                title="Hapus baris" :disabled="items.length <= 1">✕</button>
                                        </td>
                                        <input type="hidden" :name="'items[' + index + '][divisi_peminta_id]'"
                                            :value="recipientKind === 'divisi' ? recipientId : ''">
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <button type="button" @click="addItem()" class="add-item-btn">+ Tambah Barang</button>
                </div>

                <div class="expense-form-footer">
                    <span class="expense-form-note">Harga per unit dan total harga mengikuti HPP stok Store.</span>
                    <div class="expense-form-actions">
                        <button type="submit" class="btn btn-primary expense-submit-btn" :disabled="isSubmitting">
                            <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengeluaran'">Simpan Pengeluaran</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
