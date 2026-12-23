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
        $blankItem = [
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
        ];
        $oldItems = array_values(is_array($oldItems ?? null) ? $oldItems : []);
        while (count($oldItems) < 5) {
            $oldItems[] = $blankItem;
        }

        $oldJenisPenerima = (string) old('jenis_penerima', 'karyawan');
        if (!in_array($oldJenisPenerima, ['karyawan', 'divisi', 'unit_bisnis'], true)) {
            $oldJenisPenerima = 'karyawan';
        }
        $oldPemohon = trim((string) old('pemohon', old('nama_penerima', '')));
        $oldUnitTujuanId = (string) old('unit_tujuan_id', '');
        $oldDivisiPemintaId = '';
        foreach ((array) old('items', []) as $oldItem) {
            if (!empty($oldItem['divisi_peminta_id'])) {
                $oldDivisiPemintaId = (string) $oldItem['divisi_peminta_id'];
                break;
            }
        }

        $divisiOptions = [];
        foreach ($divisis as $divisi) {
            $divisiOptions[(string) $divisi->id_divisi_peminta] = (string) $divisi->nama;
        }
        $unitOptions = [];
        foreach ($tujuanUnits as $unit) {
            $unitOptions[(string) $unit->id] = (string) $unit->nama;
        }
    @endphp

    <div x-data="{
        jenisPenerima: @js($oldJenisPenerima),
        pemohon: @js($oldPemohon),
        unitTujuanId: @js($oldUnitTujuanId),
        divisiPemintaId: @js($oldDivisiPemintaId),
        divisiOptions: @js($divisiOptions),
        unitOptions: @js($unitOptions),
        recipientOpen: false,
        items: @js($oldItems),
        isSubmitting: false,
        clientError: '',
        toggleRecipientOpen() {
            this.recipientOpen = !this.recipientOpen;
            this.clientError = '';
        },
        selectJenisPenerima(kind) {
            this.jenisPenerima = kind;
            this.clientError = '';
        },
        get recipientKindLabel() {
            const labels = {
                karyawan: 'Perorangan / Karyawan',
                divisi: 'Divisi / Area Store',
                unit_bisnis: 'Unit Bisnis'
            };
            return labels[this.jenisPenerima] || labels.karyawan;
        },
        get recipientDetailLabel() {
            if (this.jenisPenerima === 'karyawan') {
                return this.pemohon.trim();
            }
            if (this.jenisPenerima === 'divisi') {
                return this.divisiOptions[String(this.divisiPemintaId || '')] || '';
            }
            return this.unitOptions[String(this.unitTujuanId || '')] || '';
        },
        get hasRecipient() {
            if (this.jenisPenerima === 'karyawan') {
                return this.pemohon.trim().length > 0;
            }
            if (this.jenisPenerima === 'divisi') {
                return String(this.divisiPemintaId || '').length > 0;
            }
            return String(this.unitTujuanId || '').length > 0;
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
            const entities = {
                '&': '\x26amp;',
                '<': '\x26lt;',
                '>': '\x26gt;',
                '\x22': '\x26quot;',
                '\x27': '\x26#039;'
            };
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
        get hasSelectedItem() {
            return this.items.some(item => item.id);
        },
        get canSubmit() {
            const selectedItems = this.items.filter(item => item.id);
            return this.hasRecipient && selectedItems.length > 0 && selectedItems.every(
                item => Number(item.qty) > 0 && Number(item.qty) <= Number(item.stok_tersedia)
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
                this.clientError = 'Lengkapi penerima / tujuan sesuai pilihan yang terbuka.';
                this.recipientOpen = true;
                this.$nextTick(() => {
                    const input = this.$root.querySelector('#recipient-accordion-panel input:not([disabled]), #recipient-accordion-panel select:not([disabled])');
                    if (input) input.focus();
                });
                return;
            }
            if (!this.canSubmit) {
                event.preventDefault();
                this.clientError = 'Pilih minimal satu barang dan pastikan qty tidak melebihi stok tersedia sebelum menyimpan.';
                this.$nextTick(() => {
                    const focusTarget = this.$root.querySelector('input.is-invalid:not([disabled]), select.is-invalid:not([disabled]), input[type=number]:not([disabled])');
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

                    <div class="expense-form-field expense-form-field-wide">
                        <label class="form-label">Penerima / Tujuan <span class="required-mark">*</span></label>

                        <div class="recipient-accordion" @click.outside="recipientOpen = false">
                            <button type="button" class="recipient-accordion-trigger" :class="{ 'is-open': recipientOpen }"
                                @click="toggleRecipientOpen()" :aria-expanded="recipientOpen.toString()"
                                aria-controls="recipient-accordion-panel">
                                <span class="recipient-accordion-heading">
                                    <span class="recipient-accordion-title" x-text="recipientKindLabel"></span>
                                    <span class="recipient-accordion-subtitle" x-show="recipientDetailLabel !== ''"
                                        x-text="recipientDetailLabel"></span>
                                </span>
                                <svg class="recipient-accordion-chevron" viewBox="0 0 20 20" fill="none"
                                    aria-hidden="true">
                                    <path d="M5 7.5L10 12.5L15 7.5" stroke="currentColor" stroke-width="1.8"
                                        stroke-linecap="round" stroke-linejoin="round" />
                                </svg>
                            </button>

                            <div id="recipient-accordion-panel" class="recipient-accordion-panel" x-show="recipientOpen"
                                x-cloak>
                                <div class="recipient-kind-options" role="radiogroup" aria-label="Jenis penerima">
                                    <button type="button" class="recipient-kind-option"
                                        :class="{ 'is-active': jenisPenerima === 'karyawan' }"
                                        @click="selectJenisPenerima('karyawan')" role="radio"
                                        :aria-checked="(jenisPenerima === 'karyawan').toString()">
                                        Perorangan / Karyawan
                                    </button>
                                    <button type="button" class="recipient-kind-option"
                                        :class="{ 'is-active': jenisPenerima === 'divisi' }"
                                        @click="selectJenisPenerima('divisi')" role="radio"
                                        :aria-checked="(jenisPenerima === 'divisi').toString()">
                                        Divisi / Area Store
                                    </button>
                                    <button type="button" class="recipient-kind-option"
                                        :class="{ 'is-active': jenisPenerima === 'unit_bisnis' }"
                                        @click="selectJenisPenerima('unit_bisnis')" role="radio"
                                        :aria-checked="(jenisPenerima === 'unit_bisnis').toString()">
                                        Unit Bisnis
                                    </button>
                                </div>

                                <div class="recipient-kind-fields">
                                    <div x-show="jenisPenerima === 'karyawan'" x-cloak>
                                        <label class="form-label" for="pemohon">Nama Penerima</label>
                                        <input id="pemohon" type="text" name="pemohon"
                                            class="form-control @error('pemohon') is-invalid @enderror"
                                            placeholder="Tulis nama penerima..." x-model="pemohon"
                                            :disabled="jenisPenerima !== 'karyawan'"
                                            :required="jenisPenerima === 'karyawan'" autocomplete="off">
                                    </div>

                                    <div x-show="jenisPenerima === 'divisi'" x-cloak>
                                        <label class="form-label" for="divisi-peminta-id">Divisi / Area</label>
                                        <select id="divisi-peminta-id" name="divisi_peminta_id" class="form-control"
                                            x-model="divisiPemintaId" :disabled="jenisPenerima !== 'divisi'"
                                            :required="jenisPenerima === 'divisi'">
                                            <option value="">Pilih divisi / area Store</option>
                                            @foreach ($divisis as $divisi)
                                                <option value="{{ $divisi->id_divisi_peminta }}"
                                                    @selected((string) $oldDivisiPemintaId === (string) $divisi->id_divisi_peminta)>
                                                    {{ $divisi->nama }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @if ($divisis->isEmpty())
                                            <small class="expense-field-hint">Belum ada divisi / area aktif di Store
                                                ini.</small>
                                        @endif
                                    </div>

                                    <div x-show="jenisPenerima === 'unit_bisnis'" x-cloak>
                                        <label class="form-label" for="unit-tujuan-id">Unit Bisnis Tujuan</label>
                                        <select id="unit-tujuan-id" name="unit_tujuan_id"
                                            class="form-control @error('unit_tujuan_id') is-invalid @enderror"
                                            x-model="unitTujuanId" :disabled="jenisPenerima !== 'unit_bisnis'"
                                            :required="jenisPenerima === 'unit_bisnis'">
                                            <option value="">Pilih unit bisnis tujuan</option>
                                            @foreach ($tujuanUnits as $unit)
                                                <option value="{{ $unit->id }}" @selected((string) $oldUnitTujuanId === (string) $unit->id)>
                                                    {{ $unit->nama }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <input type="hidden" name="jenis_penerima" :value="jenisPenerima">
                        @if ($errors->hasAny(['jenis_penerima', 'pemohon', 'unit_tujuan_id']))
                            <small class="expense-field-error" role="alert">
                                {{ $errors->first('jenis_penerima') ?: ($errors->first('pemohon') ?: $errors->first('unit_tujuan_id')) }}
                            </small>
                        @endif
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
                                                        :class="{
                                                            'is-invalid': clientError !== '' && !item.id && !
                                                                hasSelectedItem
                                                        }">
                                                    <div x-show="item.hasSearched && !item.selected" x-cloak
                                                        class="item-search-dropdown">
                                                        <div x-show="item.loading" class="item-search-state">Sedang
                                                            mencari barang...</div>
                                                        <template
                                                            x-if="!item.loading && item.results && item.results.length > 0">
                                                            <div>
                                                                <template x-for="b in item.results"
                                                                    :key="b.id">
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
                                                :value="item.id" :disabled="!item.id">
                                        </td>

                                        <td class="col-center tabular">
                                            <strong
                                                :class="Number(item.stok_tersedia) < 1 ? 'text-danger' : 'text-success'"
                                                x-text="Number(item.stok_tersedia || 0)"></strong>
                                        </td>
                                        <td class="col-right tabular text-nowrap">
                                            <span
                                                x-text="item.selected && Number(item.harga_satuan || 0) > 0 ? 'Rp ' + Number(item.harga_satuan).toLocaleString('id-ID') : '—'"></span>
                                        </td>
                                        <td class="col-center">
                                            <input type="number" :name="'items[' + index + '][qty]'"
                                                class="form-control tabular qty-input" min="0.0001" step="any"
                                                :max="Number(item.stok_tersedia) || 0" x-model.number="item.qty"
                                                :disabled="!item.id" :required="!!item.id">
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
                                            :value="jenisPenerima === 'divisi' ? divisiPemintaId : ''"
                                            :disabled="!item.id">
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
