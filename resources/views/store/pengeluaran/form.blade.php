@extends('layouts.app')

@section('title', 'Buat Pengeluaran — SIGMA Store')
@section('mobile_title', 'Buat Pengeluaran')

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
    })">
        <header class="page-header expense-page-header">
            <div>
                <h1 class="page-title">Buat Pengeluaran Store</h1>
                <p class="page-subtitle">Catat barang keluar dari Gudang Store.</p>
            </div>
        </header>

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

        @include('store.pengeluaran.partials.tabs')

        <div class="card expense-form-card">
            <form action="{{ route('store.pengeluaran.store') }}" method="POST" @submit="submitForm($event)">
                @csrf

                {{-- Single source of truth for submitted recipient & item fields --}}
                <input type="hidden" name="jenis_penerima" :value="jenisPenerima">
                <input type="hidden" name="pemohon" :value="pemohon" :disabled="jenisPenerima !== 'karyawan'">
                <input type="hidden" name="divisi_peminta_id" :value="divisiPemintaId"
                    :disabled="jenisPenerima !== 'divisi'">
                <input type="hidden" name="unit_tujuan_id" :value="unitTujuanId"
                    :disabled="jenisPenerima !== 'unit_bisnis'">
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
                    <button type="button" class="expense-step-btn"
                        :class="{ 'is-active': step === 1, 'is-done': step === 2 }"
                        :aria-current="step === 1 ? 'step' : null" @click="goToStep(1)">
                        <span class="expense-step-num" aria-hidden="true">1</span>
                        <span class="expense-step-label">Info &amp; Penerima</span>
                    </button>
                    <span class="expense-step-line" :class="{ 'is-done': step === 2 }" aria-hidden="true"></span>
                    <button type="button" class="expense-step-btn" :class="{ 'is-active': step === 2 }"
                        :aria-current="step === 2 ? 'step' : null" @click="goToStep(2)">
                        <span class="expense-step-num" aria-hidden="true">2</span>
                        <span class="expense-step-label">Daftar Barang</span>
                    </button>
                </nav>

                {{-- Step 1: Info & Penerima --}}
                <section class="expense-step-panel" :class="{ 'is-step-active': step === 1 }"
                    aria-labelledby="expense-step-1-title">
                    <h2 id="expense-step-1-title" class="expense-step-heading">Informasi &amp; Penerima</h2>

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

                        {{-- Desktop Recipient Accordion (>= 1024px) --}}
                        <div class="expense-form-field expense-form-field-wide expense-recipient-desktop">
                            <label class="form-label">Penerima / Tujuan <span class="required-mark">*</span></label>

                            <div class="recipient-accordion" @click.outside="recipientOpen = false">
                                <button type="button" class="recipient-accordion-trigger"
                                    :class="{ 'is-open': recipientOpen }" @click="toggleRecipientOpen()"
                                    :aria-expanded="recipientOpen.toString()" aria-controls="recipient-accordion-panel">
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
                                            <label class="form-label" for="pemohon-desktop">Nama Penerima</label>
                                            <input id="pemohon-desktop" type="text"
                                                class="form-control @error('pemohon') is-invalid @enderror"
                                                placeholder="Tulis nama penerima..." x-model="pemohon"
                                                autocomplete="off">
                                        </div>

                                        <div x-show="jenisPenerima === 'divisi'" x-cloak>
                                            <label class="form-label" for="divisi-peminta-id-desktop">Divisi /
                                                Area</label>
                                            <select id="divisi-peminta-id-desktop" class="form-control"
                                                x-model="divisiPemintaId">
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
                                            <label class="form-label" for="unit-tujuan-id-desktop">Unit Bisnis
                                                Tujuan</label>
                                            <select id="unit-tujuan-id-desktop"
                                                class="form-control @error('unit_tujuan_id') is-invalid @enderror"
                                                x-model="unitTujuanId">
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

                            @if ($errors->hasAny(['jenis_penerima', 'pemohon', 'unit_tujuan_id']))
                                <small class="expense-field-error" role="alert">
                                    {{ $errors->first('jenis_penerima') ?: ($errors->first('pemohon') ?: $errors->first('unit_tujuan_id')) }}
                                </small>
                            @endif
                        </div>

                        {{-- Mobile Open Recipient Selector (< 1024px) --}}
                        <div class="expense-form-field expense-recipient-mobile">
                            <span class="form-label">Penerima / Tujuan <span class="required-mark">*</span></span>
                            <div class="expense-recipient-cards" role="radiogroup" aria-label="Penerima atau tujuan">
                                <button type="button" class="expense-recipient-card"
                                    :class="{ 'is-active': jenisPenerima === 'karyawan' }"
                                    @click="selectJenisPenerima('karyawan')" role="radio"
                                    :aria-checked="(jenisPenerima === 'karyawan').toString()">
                                    <span class="expense-radio-dot" aria-hidden="true"></span>
                                    <span>Perorangan / Karyawan</span>
                                </button>
                                <button type="button" class="expense-recipient-card"
                                    :class="{ 'is-active': jenisPenerima === 'divisi' }"
                                    @click="selectJenisPenerima('divisi')" role="radio"
                                    :aria-checked="(jenisPenerima === 'divisi').toString()">
                                    <span class="expense-radio-dot" aria-hidden="true"></span>
                                    <span>Divisi / Area Store</span>
                                </button>
                                <button type="button" class="expense-recipient-card"
                                    :class="{ 'is-active': jenisPenerima === 'unit_bisnis' }"
                                    @click="selectJenisPenerima('unit_bisnis')" role="radio"
                                    :aria-checked="(jenisPenerima === 'unit_bisnis').toString()">
                                    <span class="expense-radio-dot" aria-hidden="true"></span>
                                    <span>Unit Bisnis</span>
                                </button>
                            </div>

                            <div class="expense-recipient-mobile-input">
                                <div x-show="jenisPenerima === 'karyawan'" x-cloak>
                                    <label class="form-label" for="pemohon-mobile">Nama Penerima <span
                                            class="required-mark">*</span></label>
                                    <input id="pemohon-mobile" type="text"
                                        class="form-control @error('pemohon') is-invalid @enderror"
                                        placeholder="Tulis nama penerima..." x-model="pemohon" autocomplete="off">
                                </div>

                                <div x-show="jenisPenerima === 'divisi'" x-cloak>
                                    <label class="form-label" for="divisi-peminta-id-mobile">Divisi / Area <span
                                            class="required-mark">*</span></label>
                                    <select id="divisi-peminta-id-mobile" class="form-control" x-model="divisiPemintaId">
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
                                    <label class="form-label" for="unit-tujuan-id-mobile">Unit Bisnis Tujuan <span
                                            class="required-mark">*</span></label>
                                    <select id="unit-tujuan-id-mobile"
                                        class="form-control @error('unit_tujuan_id') is-invalid @enderror"
                                        x-model="unitTujuanId">
                                        <option value="">Pilih unit bisnis tujuan</option>
                                        @foreach ($tujuanUnits as $unit)
                                            <option value="{{ $unit->id }}" @selected((string) $oldUnitTujuanId === (string) $unit->id)>
                                                {{ $unit->nama }}
                                            </option>
                                        @endforeach
                                    </select>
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
                    </div>
                </section>

                {{-- Step 2: Daftar Barang --}}
                <section class="expense-step-panel expense-items-section" :class="{ 'is-step-active': step === 2 }"
                    aria-labelledby="expense-items-title">
                    <div class="expense-items-header">
                        <h2 id="expense-items-title" class="expense-items-title">Daftar Barang yang Dikeluarkan</h2>
                        <span class="expense-mobile-recipient-pill" x-show="hasRecipient" x-cloak
                            x-text="recipientDetailLabel"></span>
                    </div>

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
                                            <button type="button" class="expense-qty-btn" @click="decrementQty(index)"
                                                :disabled="Number(item.qty) <= 1"
                                                aria-label="Kurangi qty">&minus;</button>
                                            <input type="number" class="form-control tabular expense-qty-input"
                                                min="0.0001" step="any" :max="Number(item.stok_tersedia) || 0"
                                                x-model.number="item.qty" :aria-label="'Qty ' + item.name"
                                                :class="{ 'is-invalid': isQtyInvalid(item) }">
                                            <button type="button" class="expense-qty-btn" @click="incrementQty(index)"
                                                :disabled="Number(item.qty) >= Number(item.stok_tersedia)"
                                                aria-label="Tambah qty">+</button>
                                        </div>

                                        <div class="expense-item-subtotal">
                                            <small>Total</small>
                                            <strong
                                                x-text="Number(item.qty || 0) > 0 && Number(item.harga_satuan || 0) > 0 ? formatRupiah(Number(item.qty) * Number(item.harga_satuan)) : '—'"></strong>
                                        </div>
                                    </div>

                                    <p class="expense-field-error" x-show="Number(item.qty) > Number(item.stok_tersedia)"
                                        x-cloak>
                                        Qty melebihi stok tersedia (<span
                                            x-text="formatNumber(item.stok_tersedia)"></span>).
                                    </p>
                                    <p class="expense-field-error" x-show="Number(item.qty) <= 0" x-cloak>
                                        Qty harus lebih dari 0.
                                    </p>
                                </article>
                            </template>
                        </div>

                        <button type="button" class="btn btn-outline expense-pick-trigger" @click="openPicker()">
                            <svg viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M12 5v14M5 12h14" />
                            </svg>
                            <span x-text="selectedItems.length > 0 ? 'Tambah Barang Lain' : 'Pilih Barang'">Pilih
                                Barang</span>
                        </button>
                    </div>

                    {{-- Desktop Spreadsheet Table (>= 1024px) --}}
                    <div class="expense-desktop-items">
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
                                    <template x-for="(item, index) in items" :key="'drow-' + index">
                                        <tr>
                                            <td class="col-item">
                                                <template x-if="!item.selected">
                                                    <div class="item-search-wrap">
                                                        <input type="text" class="form-control"
                                                            placeholder="Cari nama/kode barang" x-model="item.query"
                                                            @input.debounce.200ms="searchBarang(index)" autocomplete="off"
                                                            :class="{
                                                                'is-invalid': clientError !== '' && !item.id &&
                                                                    !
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
                                                                                x-html="highlight(b.nama, item.query)">
                                                                            </div>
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
                                                                class="item-search-empty">Tidak ada barang yang cocok
                                                                dengan kata kunci pencarian.</div>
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
                                                        <button type="button"
                                                            class="btn btn-sm btn-outline item-change-btn"
                                                            @click="resetBarang(index)">Ganti</button>
                                                    </div>
                                                </template>
                                            </td>

                                            <td class="col-center tabular">
                                                <strong
                                                    :class="Number(item.stok_tersedia) < 1 ? 'text-danger' : 'text-success'"
                                                    x-text="Number(item.stok_tersedia || 0)"></strong>
                                            </td>
                                            <td class="col-right tabular text-nowrap">
                                                <span
                                                    x-text="item.selected && Number(item.harga_satuan || 0) > 0 ? formatRupiah(item.harga_satuan) : '—'"></span>
                                            </td>
                                            <td class="col-center">
                                                <input type="number" class="form-control tabular qty-input"
                                                    min="0.0001" step="any" :max="Number(item.stok_tersedia) || 0"
                                                    x-model.number="item.qty" :disabled="!item.id"
                                                    :class="{ 'is-invalid': isQtyInvalid(item) }">
                                            </td>
                                            <td class="col-right tabular text-nowrap">
                                                <span
                                                    x-text="item.selected && Number(item.qty || 0) > 0 ? formatRupiah(Number(item.qty || 0) * Number(item.harga_satuan || 0)) : '—'"></span>
                                            </td>
                                            <td class="col-action">
                                                <button type="button" @click="removeItem(index)" class="remove-item-btn"
                                                    title="Hapus baris" aria-label="Hapus baris"
                                                    :disabled="items.length <= 1">✕</button>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>

                        <button type="button" @click="addItem()" class="add-item-btn">+ Tambah Barang</button>
                    </div>
                </section>

                {{-- Desktop Footer (>= 1024px) --}}
                <div class="expense-form-footer">
                    <span class="expense-form-note">
                        Harga per unit dan total harga mengikuti HPP stok Store.
                        <strong x-show="totalJenis > 0" x-cloak
                            x-text="'(' + totalJenis + ' jenis · ' + formatRupiah(totalNilai) + ')'"></strong>
                    </span>
                    <div class="expense-form-actions">
                        <button type="submit" class="btn btn-primary expense-submit-btn" :disabled="isSubmitting">
                            <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan Pengeluaran'">Simpan
                                Pengeluaran</span>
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
                            Lanjut &rarr;
                        </button>
                    </div>

                    <div class="expense-sticky-step2" x-show="step === 2" x-cloak>
                        <button type="button" class="btn btn-outline expense-sticky-back" @click="prevStep()"
                            aria-label="Kembali ke info dan penerima">&larr; Info</button>
                        <div class="expense-sticky-summary">
                            <small x-text="totalJenis + ' jenis barang'"></small>
                            <strong
                                x-text="totalNilai > 0 ? formatRupiah(totalNilai) : formatNumber(totalQty) + ' qty'"></strong>
                        </div>
                        <button type="submit" class="btn btn-primary expense-sticky-btn" :disabled="isSubmitting">
                            <span x-text="isSubmitting ? 'Menyimpan...' : 'Simpan'">Simpan</span>
                        </button>
                    </div>
                </div>
            </form>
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
