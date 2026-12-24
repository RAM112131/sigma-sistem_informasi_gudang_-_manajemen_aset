@extends('layouts.app')

@section('title', 'Pengeluaran Barang — SIGMA Store')
@section('mobile_title', 'Pengeluaran Barang')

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

        $hasStepOneErrors = $errors->hasAny(['tanggal_pengeluaran', 'jenis_penerima', 'pemohon', 'unit_tujuan_id']);
        $hasItemErrors =
            $errors->has('items') ||
            collect($errors->keys())->contains(static fn(string $key): bool => str_starts_with($key, 'items.'));
        $initialStep = !$hasStepOneErrors && $hasItemErrors ? 2 : 1;
    @endphp

    <div class="expense-form-page" x-data="storePengeluaranForm({
        jenisPenerima: @js($oldJenisPenerima),
        pemohon: @js($oldPemohon),
        unitTujuanId: @js($oldUnitTujuanId),
        divisiPemintaId: @js($oldDivisiPemintaId),
        divisiOptions: @js($divisiOptions),
        unitOptions: @js($unitOptions),
        items: @js($oldItems),
        searchUrl: @js(route('store.pengeluaran.barang-search')),
        initialStep: @js($initialStep),
    })" @click.window="handleWindowClick($event)"
        @keydown.escape.window="closeBarangDropdown()" @resize.window="refreshDropdownPosition()">
        <header class="page-header expense-page-header">
            <div>
                <h1 class="page-title">Pengeluaran Barang Store</h1>
                <p class="page-subtitle">Catat barang keluar dari Gudang Store dan pantau riwayatnya.</p>
            </div>
        </header>

        {{-- Tabs + Attached Date Strip (Konsep Penerimaan Store) --}}
        <div class="expense-tabs-bar">
            @include('store.pengeluaran.partials.tabs')

            <div class="expense-date-strip">
                <div class="expense-date-field">
                    <label for="tanggal-pengeluaran" class="expense-date-label">Tanggal Pengeluaran</label>
                    <input id="tanggal-pengeluaran" type="date" name="tanggal_pengeluaran" form="store-pengeluaran-form"
                        class="expense-date-input @error('tanggal_pengeluaran') is-invalid @enderror"
                        value="{{ old('tanggal_pengeluaran', now()->toDateString()) }}" max="{{ now()->toDateString() }}"
                        required>
                </div>
                @error('tanggal_pengeluaran')
                    <small class="expense-date-error" role="alert">{{ $message }}</small>
                @enderror
            </div>
        </div>

        @if ($errors->any())
            <div class="alert-toast alert-toast-danger expense-server-errors" role="alert">
                <div>
                    <strong>Pengeluaran belum berhasil disimpan.</strong>
                    <ul class="expense-error-list">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <form id="store-pengeluaran-form" action="{{ route('store.pengeluaran.store') }}" method="POST" data-turbo="false"
            novalidate @submit="submitForm($event)">
            @csrf

            {{-- Single source of truth for submitted recipient & item fields --}}
            <input type="hidden" name="status" value="posted">
            <input type="hidden" name="jenis_penerima" :value="jenisPenerima">
            <input type="hidden" name="pemohon" :value="pemohon" :disabled="jenisPenerima !== 'karyawan'">
            <input type="hidden" name="divisi_peminta_id" :value="divisiPemintaId"
                :disabled="jenisPenerima !== 'divisi'">
            <input type="hidden" name="unit_tujuan_id" :value="unitTujuanId" :disabled="jenisPenerima !== 'unit_bisnis'">
            <template x-for="(item, index) in selectedItems" :key="'payload-' + item.id">
                <div>
                    <input type="hidden" :name="'items[' + index + '][barang_id]'" :value="item.id">
                    <input type="hidden" :name="'items[' + index + '][qty]'" :value="item.qty">
                    <input type="hidden" :name="'items[' + index + '][divisi_peminta_id]'"
                        :value="jenisPenerima === 'divisi' ? divisiPemintaId : ''">
                </div>
            </template>

            {{-- Mobile Stepper (< 1024px) --}}
            <nav class="expense-stepper" aria-label="Langkah pembuatan pengeluaran">
                <button type="button" class="expense-step-btn" :class="{ 'is-active': step === 1, 'is-done': step === 2 }"
                    :aria-current="step === 1 ? 'step' : null" @click="goToStep(1)">
                    <span class="expense-step-num" aria-hidden="true">1</span>
                    <span class="expense-step-label">Penerima</span>
                </button>
                <span class="expense-step-line" :class="{ 'is-done': step === 2 }" aria-hidden="true"></span>
                <button type="button" class="expense-step-btn" :class="{ 'is-active': step === 2 }"
                    :aria-current="step === 2 ? 'step' : null" @click="goToStep(2)">
                    <span class="expense-step-num" aria-hidden="true">2</span>
                    <span class="expense-step-label" x-text="'Barang (' + totalJenis + ')'">Barang (0)</span>
                </button>
            </nav>

            {{-- Source-style Card (Konsep Penerimaan Store) --}}
            <section class="expense-source-card">
                <header class="expense-source-head">
                    <span class="expense-source-number" aria-hidden="true">1</span>
                    <span class="expense-source-title"
                        x-text="hasRecipient ? recipientDetailLabel : 'Dokumen Pengeluaran Store'"></span>
                    <span class="expense-source-summary"
                        x-text="totalJenis + ' brg · ' + formatNumber(totalQty) + ' qty'"></span>
                    <button type="button" class="btn btn-outline expense-step2-edit-btn" x-show="step === 2" x-cloak
                        @click="prevStep()">Ubah Info</button>
                </header>

                <div class="expense-source-content">
                    {{-- Step 1: Compact Meta Grid --}}
                    <div class="expense-step-panel expense-meta-panel" :class="{ 'is-step-active': step === 1 }"
                        aria-labelledby="expense-step-1-title">
                        <h2 id="expense-step-1-title" class="expense-step-heading">Informasi &amp; Penerima</h2>

                        <div class="expense-meta-grid">
                            <div class="expense-form-field">
                                <label class="form-label" for="nomor-pengeluaran">No. Pengeluaran</label>
                                <input id="nomor-pengeluaran" type="text" class="form-control expense-document-number"
                                    value="{{ $nomorKeluar }}" readonly tabindex="-1">
                            </div>

                            <div class="expense-form-field">
                                <label class="form-label" for="jenis-penerima">Penerima <span
                                        class="required-mark">*</span></label>
                                <select id="jenis-penerima"
                                    class="form-control @error('jenis_penerima') is-invalid @enderror"
                                    x-model="jenisPenerima" @change="selectJenisPenerima($event.target.value)">
                                    <option value="karyawan" @selected($oldJenisPenerima === 'karyawan')>Perorangan / Karyawan
                                    </option>
                                    <option value="divisi" @selected($oldJenisPenerima === 'divisi')>Divisi / Area Store</option>
                                    <option value="unit_bisnis" @selected($oldJenisPenerima === 'unit_bisnis')>Unit Bisnis</option>
                                </select>
                            </div>

                            <div class="expense-form-field expense-meta-span">
                                <label class="form-label"
                                    :for="jenisPenerima === 'karyawan' ? 'recipient-detail' : (
                                        jenisPenerima === 'divisi' ? 'recipient-divisi' : 'recipient-unit')"
                                    for="recipient-detail">Tujuan <span class="required-mark">*</span></label>

                                <div class="expense-recipient-detail">
                                    <div x-show="jenisPenerima === 'karyawan'" x-cloak>
                                        <input id="recipient-detail" type="text"
                                            class="form-control @error('pemohon') is-invalid @enderror"
                                            placeholder="Tulis nama penerima..." x-model="pemohon"
                                            @input="stepError = ''" autocomplete="off" aria-label="Nama penerima">
                                    </div>

                                    <div x-show="jenisPenerima === 'divisi'" x-cloak>
                                        <select id="recipient-divisi" class="form-control" x-model="divisiPemintaId"
                                            @change="stepError = ''" aria-label="Divisi / Area Store">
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
                                        <select id="recipient-unit"
                                            class="form-control @error('unit_tujuan_id') is-invalid @enderror"
                                            x-model="unitTujuanId" @change="stepError = ''"
                                            aria-label="Unit Bisnis Tujuan">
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

                        <p x-show="stepError !== ''" x-cloak class="expense-field-error" role="alert"
                            x-text="stepError"></p>
                        @if ($errors->hasAny(['jenis_penerima', 'pemohon', 'unit_tujuan_id']))
                            <small class="expense-field-error" role="alert">
                                {{ $errors->first('jenis_penerima') ?: ($errors->first('pemohon') ?: $errors->first('unit_tujuan_id')) }}
                            </small>
                        @endif
                    </div>

                    {{-- Step 2: Daftar Barang (Compact Spreadsheet on Desktop, Cards on Mobile) --}}
                    <div class="expense-step-panel expense-items-section" :class="{ 'is-step-active': step === 2 }"
                        aria-labelledby="expense-items-title">
                        <h2 id="expense-items-title" class="expense-step-heading">Daftar Barang yang Dikeluarkan</h2>

                        <div x-show="clientError !== ''" x-cloak class="expense-client-error" role="alert"
                            x-text="clientError"></div>

                        {{-- Mobile Item Cards + Bottom Sheet Trigger (< 1024px) --}}
                        <div class="expense-mobile-items">
                            <template x-if="selectedItems.length === 0">
                                <div class="expense-mobile-empty">
                                    <strong>Belum ada barang dipilih</strong>
                                    <p>Ketuk tombol di bawah untuk mencari dan memilih barang dari stok Store.</p>
                                </div>
                            </template>

                            <div class="expense-item-cards" x-show="selectedItems.length > 0" x-cloak>
                                <template x-for="(item, index) in items" :key="'mcard-' + index">
                                    <article class="expense-item-card" x-show="item.id" :data-mobile-item-id="item.id"
                                        :class="{ 'is-invalid': isQtyInvalid(item) }">
                                        <header class="expense-item-card-head">
                                            <div class="expense-item-card-info">
                                                <strong x-text="item.name"></strong>
                                                <small>
                                                    <span x-text="item.code"></span>
                                                    <span aria-hidden="true">·</span>
                                                    <span x-text="item.satuan || '—'"></span>
                                                </small>
                                            </div>
                                            <button type="button" class="expense-item-remove" @click="removeItem(index)"
                                                :aria-label="'Hapus ' + item.name">&times;</button>
                                        </header>

                                        <div class="expense-item-card-meta">
                                            <span class="expense-stock-pill"
                                                :class="Number(item.stok_tersedia) < 1 ? 'is-empty' : 'is-ok'">
                                                Stok: <strong x-text="formatNumber(item.stok_tersedia)"></strong>
                                            </span>
                                            <span class="expense-unit-price"
                                                x-text="Number(item.harga_satuan || 0) > 0 ? formatRupiah(item.harga_satuan) + ' / unit' : 'HPP: —'"></span>
                                        </div>

                                        <div class="expense-item-card-controls">
                                            <div class="expense-qty-stepper" aria-label="Jumlah keluar">
                                                <button type="button" class="expense-qty-btn"
                                                    @click="decrementQty(index)" :disabled="Number(item.qty) <= 1"
                                                    aria-label="Kurangi qty">&minus;</button>
                                                <input type="number" class="form-control tabular expense-qty-input"
                                                    min="0.0001" step="any" :max="Number(item.stok_tersedia) || 0"
                                                    x-model.number="item.qty" :aria-label="'Qty ' + item.name"
                                                    :class="{ 'is-invalid': isQtyInvalid(item) }">
                                                <button type="button" class="expense-qty-btn"
                                                    @click="incrementQty(index)"
                                                    :disabled="Number(item.qty) >= Number(item.stok_tersedia)"
                                                    aria-label="Tambah qty">+</button>
                                            </div>

                                            <div class="expense-item-subtotal">
                                                <small>Total</small>
                                                <strong
                                                    x-text="Number(item.qty || 0) > 0 && Number(item.harga_satuan || 0) > 0 ? formatRupiah(Number(item.qty) * Number(item.harga_satuan)) : '—'"></strong>
                                            </div>
                                        </div>

                                        <p class="expense-field-error"
                                            x-show="Number(item.qty) > Number(item.stok_tersedia)" x-cloak>
                                            Qty melebihi stok tersedia (<span
                                                x-text="formatNumber(item.stok_tersedia)"></span>).
                                        </p>
                                        <p class="expense-field-error" x-show="Number(item.qty) <= 0" x-cloak>
                                            Qty harus lebih dari 0.
                                        </p>
                                    </article>
                                </template>
                            </div>

                            <button type="button" class="btn expense-add-button expense-pick-trigger"
                                @click="openPicker()">
                                + <span x-text="selectedItems.length > 0 ? 'Tambah Barang' : 'Pilih Barang'">Pilih
                                    Barang</span>
                            </button>
                        </div>

                        {{-- Desktop Compact Spreadsheet Table (>= 1024px, Konsep Penerimaan Store) --}}
                        <div class="expense-desktop-items">
                            <div class="expense-items-wrap">
                                <table class="data-table expense-items-table">
                                    <colgroup>
                                        <col style="width:36%;">
                                        <col style="width:10%;">
                                        <col style="width:14%;">
                                        <col style="width:12%;">
                                        <col style="width:14%;">
                                        <col style="width:4%;">
                                    </colgroup>
                                    <thead>
                                        <tr>
                                            <th>Nama Barang</th>
                                            <th class="col-center">Stok</th>
                                            <th class="col-right">Harga per unit</th>
                                            <th class="col-center">Qty</th>
                                            <th class="col-right">Total harga</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="(item, index) in items" :key="'drow-' + index">
                                            <tr>
                                                <td class="col-item">
                                                    <div class="expense-item-input-wrap" data-expense-autocomplete>
                                                        <input type="text" class="form-control"
                                                            placeholder="Cari nama/kode barang" x-model="item.query"
                                                            data-expense-autocomplete
                                                            @focus="if (!item.selected) { openBarangDropdown(index, $el); }"
                                                            @input="openBarangDropdown(index, $el)"
                                                            @input.debounce.200ms="if (item.selected) { item.id = null; item.selected = false; item.code = ''; item.name = ''; item.satuan = '—'; item.stok_tersedia = 0; item.harga_satuan = 0; } searchBarang(index, $el)"
                                                            autocomplete="off"
                                                            :class="{
                                                                'is-invalid': clientError !== '' && !item.id &&
                                                                    !hasSelectedItem
                                                            }">
                                                        <button type="button" class="expense-item-clear"
                                                            x-show="item.selected" x-cloak @click="resetBarang(index)"
                                                            title="Ganti barang" aria-label="Ganti barang">×</button>
                                                    </div>
                                                </td>

                                                <td class="col-center tabular">
                                                    <span class="expense-cell-readonly"
                                                        :class="Number(item.stok_tersedia) < 1 ? 'is-empty' : 'is-ok'"
                                                        x-text="item.selected ? formatNumber(item.stok_tersedia) : '0'"></span>
                                                </td>

                                                <td class="col-right tabular">
                                                    <span class="expense-cell-readonly"
                                                        x-text="item.selected && Number(item.harga_satuan || 0) > 0 ? formatRupiah(item.harga_satuan) : '—'"></span>
                                                </td>

                                                <td class="col-center">
                                                    <input type="number" class="form-control tabular qty-input"
                                                        min="0.0001" step="any"
                                                        :max="Number(item.stok_tersedia) || 0" x-model.number="item.qty"
                                                        :disabled="!item.id" placeholder="0"
                                                        :class="{ 'is-invalid': isQtyInvalid(item) }">
                                                </td>

                                                <td class="col-right tabular">
                                                    <span class="expense-cell-readonly is-total"
                                                        x-text="item.selected && Number(item.qty || 0) > 0 ? formatRupiah(Number(item.qty || 0) * Number(item.harga_satuan || 0)) : '—'"></span>
                                                </td>

                                                <td class="col-action">
                                                    <button type="button" class="btn btn-outline expense-row-del-btn"
                                                        @click="removeItem(index)" title="Hapus barang"
                                                        aria-label="Hapus barang">×</button>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            <button type="button" class="btn expense-add-button" @click="addItem()">+ Tambah
                                Barang</button>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Desktop Footer Actions (Konsep Penerimaan Store) --}}
            <div class="expense-desktop-actions">
                <span class="expense-form-note">
                    Harga per unit dan total harga mengikuti HPP stok Store.
                    <strong x-show="totalJenis > 0" x-cloak
                        x-text="'(' + totalJenis + ' jenis · ' + formatRupiah(totalNilai) + ')'"></strong>
                    Setelah tersimpan, Surat Jalan akan terbuka otomatis untuk dicetak.
                </span>
                <div class="expense-form-actions">
                    <a href="{{ route('store.pengeluaran.index', ['tab' => 'histori']) }}"
                        class="btn btn-outline expense-cancel-btn">Batal</a>
                    <button type="submit" class="btn btn-primary expense-submit-btn" :disabled="isSubmitting">
                        <span x-text="isSubmitting ? 'Menyimpan...' : '✓ Simpan & Cetak Surat Jalan'">✓ Simpan &amp;
                            Cetak Surat Jalan</span>
                    </button>
                </div>
            </div>

            {{-- Mobile Contextual Sticky Bottom Bar (< 1024px) --}}
            <div class="expense-sticky-bar">
                <div class="expense-sticky-step1" x-show="step === 1">
                    <div class="expense-sticky-summary">
                        <small>Penerima</small>
                        <strong x-text="hasRecipient ? recipientDetailLabel : 'Belum dilengkapi'"></strong>
                    </div>
                    <button type="button" class="btn btn-primary expense-sticky-btn" @click="nextStep()">
                        Lanjut Barang &rarr;
                    </button>
                </div>

                <div class="expense-sticky-step2" x-show="step === 2" x-cloak>
                    <button type="button" class="btn btn-outline expense-sticky-back" @click="prevStep()"
                        aria-label="Kembali ke info dan penerima">&larr; Info</button>
                    <div class="expense-sticky-summary">
                        <small x-text="totalJenis + ' brg · ' + formatNumber(totalQty) + ' qty'"></small>
                        <strong
                            x-text="totalNilai > 0 ? formatRupiah(totalNilai) : formatNumber(totalQty) + ' qty'"></strong>
                    </div>
                    <button type="submit" class="btn btn-primary expense-sticky-btn" :disabled="isSubmitting">
                        <span x-text="isSubmitting ? 'Menyimpan...' : '✓ Simpan & Cetak'">✓ Simpan &amp; Cetak</span>
                    </button>
                </div>
            </div>
        </form>

        {{-- Desktop Floating Autocomplete Dropdown (tidak terpotong overflow-x tabel) --}}
        <div x-show="dropdownOpen && dropdownItem && !dropdownItem.selected && dropdownItem.hasSearched" x-cloak
            data-expense-autocomplete class="expense-floating-dropdown" :style="dropdownStyle">
            <div x-show="dropdownItem?.loading" class="expense-floating-state">Sedang mencari barang...</div>
            <template
                x-if="dropdownItem && !dropdownItem.loading && dropdownItem.results && dropdownItem.results.length > 0">
                <div>
                    <template x-for="b in dropdownItem.results" :key="b.id">
                        <button type="button" class="expense-picker-row" @mousedown.prevent
                            @click="selectBarang(dropdownRowIndex, b)">
                            <strong>
                                <span x-html="highlight(b.kode, dropdownItem.query)"></span>
                                —
                                <span x-html="highlight(b.nama, dropdownItem.query)"></span>
                            </strong>
                            <small>
                                <span x-text="b.kategori || '—'"></span>
                                ·
                                <span x-text="b.satuan || '—'"></span>
                                · Stok:
                                <span x-text="formatNumber(b.stok_tersedia)"></span>
                            </small>
                        </button>
                    </template>
                </div>
            </template>
            <div x-show="dropdownItem && !dropdownItem.loading && dropdownItem.results && dropdownItem.results.length === 0"
                class="expense-floating-empty">
                Tidak ada barang yang cocok dengan kata kunci pencarian.
            </div>
        </div>

        {{-- Bottom Sheet Pencari Barang (Mobile) --}}
        <div class="expense-picker-sheet-wrap">
            <x-ui.bottom-sheet name="store-pengeluaran-picker" title="Cari & Pilih Barang" maxWidth="560px">
                <div class="expense-picker-sheet">
                    <div class="expense-picker-search">
                        <svg viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7" />
                            <path d="m20 20-3.5-3.5" />
                        </svg>
                        <input type="search" x-ref="pickerSearchInput" x-model="pickerQuery"
                            @input.debounce.250ms="searchPicker()" placeholder="Ketik nama atau kode barang..."
                            aria-label="Cari barang stok Store" class="form-control expense-picker-input">
                    </div>

                    <p class="expense-picker-error" x-show="pickerError !== ''" x-cloak role="alert"
                        x-text="pickerError"></p>

                    <div class="expense-picker-state" x-show="pickerLoading" x-cloak role="status">
                        Mencari barang di stok Store...
                    </div>

                    <div class="expense-picker-state" x-show="!pickerHasSearched && !pickerLoading" x-cloak>
                        Ketik minimal 1 karakter nama atau kode barang untuk melihat stok yang tersedia.
                    </div>

                    <div class="expense-picker-state is-empty"
                        x-show="pickerHasSearched && !pickerLoading && pickerError === '' && pickerResults.length === 0"
                        x-cloak>
                        Tidak ada barang yang cocok dengan "<span x-text="pickerQuery"></span>".
                    </div>

                    <div class="expense-picker-results" x-show="!pickerLoading && pickerResults.length > 0" x-cloak>
                        <template x-for="b in pickerResults" :key="'pick-' + b.id">
                            <button type="button" class="expense-picker-option"
                                :class="{ 'is-picked': isItemAlreadyPicked(b.id) }" @click="pickBarang(b)">
                                <div class="expense-picker-option-main">
                                    <strong x-html="highlight(b.nama, pickerQuery)"></strong>
                                    <small>
                                        <span x-html="highlight(b.kode, pickerQuery)"></span>
                                        <span aria-hidden="true">·</span>
                                        <span x-text="b.satuan || '—'"></span>
                                    </small>
                                </div>
                                <div class="expense-picker-option-side">
                                    <span class="expense-stock-pill"
                                        :class="Number(b.stok_tersedia) < 1 ? 'is-empty' : 'is-ok'">
                                        Stok <strong x-text="formatNumber(b.stok_tersedia)"></strong>
                                    </span>
                                    <span class="expense-picked-badge" x-show="isItemAlreadyPicked(b.id)">Sudah
                                        dipilih</span>
                                </div>
                            </button>
                        </template>
                    </div>
                </div>
            </x-ui.bottom-sheet>
        </div>
    </div>
@endsection
