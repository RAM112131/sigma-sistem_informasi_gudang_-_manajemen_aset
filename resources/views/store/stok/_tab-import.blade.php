@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

@php
    $storeImportConfig = [
        'excelUrl' => route('store.stok.import-excel'),
        'analyzeUrl' => route('store.stok.import-analyze'),
        'processUrl' => route('store.stok.import-process'),
        'afterSaveUrl' => route('store.stok.index', ['tab' => 'stok_saat_ini']),
        'defaultDate' => now()->toDateString(),
        'initialRows' => [],
        'includeHarga' => true,
    ];
    $storeImportKategoriList = ($kategoriList ?? collect())->pluck('nama')->filter()->unique()->values();
    $storeImportSatuanList = ($satuanList ?? collect())
        ->filter(static fn($satuan): bool => filled($satuan->nama ?? $satuan->nama_panjang))
        ->unique(static fn($satuan): string => (string) ($satuan->nama ?: $satuan->nama_panjang))
        ->values();
    $storeImportLokasiList = ($lokasiList ?? collect())
        ->where('is_aktif', true)
        ->filter(static fn($lokasi): bool => filled($lokasi->kode ?? $lokasi->nama))
        ->unique(static fn($lokasi): string => (string) ($lokasi->kode ?: $lokasi->nama))
        ->values();
@endphp

<div id="store-stock-panel-import" role="tabpanel" aria-labelledby="store-stock-tab-import"
    x-show="currentTab === 'import_data_awal'" x-cloak>
    <div class="mbi-page ssi-page" x-data="storeStockPasteGrid(@js($storeImportConfig))" @keydown.escape.window="hideNote(true)"
        @scroll.window="hideNote()" @focusin="onFieldFocusIn($event)" @focusout="onFieldFocusOut()">

        <div class="mbi-alert ssi-alert-banner" x-show="errorMessage !== ''" x-cloak role="alert" aria-live="polite">
            <span class="ssi-alert-text" x-text="errorMessage"></span>
            <button type="button" class="ssi-alert-action" x-show="errorCount() > 0"
                @click="jumpToIssues()">Lihat error</button>
        </div>

        <div class="ssi-alert-success" x-show="successMessage !== ''" x-cloak role="status" aria-live="polite"
            x-text="successMessage"></div>

        <div class="ssi-paste-toast" x-show="pasteFeedback !== ''" x-cloak role="status" aria-live="polite">
            <span x-text="pasteFeedback"></span>
            <button type="button" class="ssi-paste-toast-close" aria-label="Tutup pemberitahuan"
                @click="pasteFeedback = ''">&times;</button>
        </div>

        <datalist id="ssi-category-suggestions">
            @foreach ($storeImportKategoriList as $kategoriOption)
                <option value="{{ $kategoriOption }}"></option>
            @endforeach
        </datalist>
        <datalist id="ssi-unit-suggestions">
            @foreach ($storeImportSatuanList as $satuanOption)
                <option value="{{ $satuanOption->nama ?: $satuanOption->nama_panjang }}">
                    {{ $satuanOption->nama ?: $satuanOption->nama_panjang }}
                </option>
            @endforeach
        </datalist>
        <datalist id="ssi-lokasi-suggestions">
            @foreach ($storeImportLokasiList as $lokasiOption)
                <option value="{{ $lokasiOption->kode ?: $lokasiOption->nama }}">
                    {{ $lokasiOption->kode ? "{$lokasiOption->kode} — {$lokasiOption->nama}" : $lokasiOption->nama }}
                </option>
            @endforeach
        </datalist>

        <nav class="ssi-stepper" aria-label="Langkah impor stok awal">
            <button type="button" class="ssi-step-btn"
                :class="{ 'is-active': mobileStep === 1, 'is-done': mobileStep > 1 && hasFilledRows() }"
                :aria-current="mobileStep === 1 ? 'step' : null" @click="goToStep(1)">
                <span class="ssi-step-num" x-text="mobileStep > 1 && hasFilledRows() ? '✓' : '1'">1</span>
                <span class="ssi-step-label">Input</span>
            </button>
            <span class="ssi-step-divider" aria-hidden="true"></span>
            <button type="button" class="ssi-step-btn"
                :class="{
                    'is-active': mobileStep === 2,
                    'is-error': errorCount() > 0 && mobileStep !== 2,
                    'is-done': mobileStep > 2 && errorCount() === 0 && hasFilledRows()
                }"
                :aria-current="mobileStep === 2 ? 'step' : null" @click="goToStep(2)">
                <span class="ssi-step-num"
                    x-text="errorCount() > 0 ? '!' : (mobileStep > 2 && hasFilledRows() ? '✓' : '2')">2</span>
                <span class="ssi-step-label">Tinjau</span>
                <span class="ssi-step-badge" x-show="errorCount() > 0" x-cloak x-text="errorCount()"></span>
            </button>
            <span class="ssi-step-divider" aria-hidden="true"></span>
            <button type="button" class="ssi-step-btn"
                :class="{ 'is-active': mobileStep === 3 }"
                :aria-current="mobileStep === 3 ? 'step' : null" @click="goToStep(3)">
                <span class="ssi-step-num">3</span>
                <span class="ssi-step-label">Simpan</span>
            </button>
        </nav>

        <section class="mbi-card ssi-step-panel ssi-step-upload"
            :class="{ 'is-mobile-active': mobileStep === 1 }"
            aria-label="Pilih cara input Import Stok Awal Store">

            <div class="ssi-input-mode-toggle" role="tablist" aria-label="Metode input data">
                <button type="button" role="tab" class="ssi-mode-btn"
                    :class="{ 'is-active': mobileInputMode === 'paste' }"
                    :aria-selected="mobileInputMode === 'paste'"
                    @click="setMobileInputMode('paste')">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="8" y="2" width="8" height="4" rx="1" />
                        <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                    </svg>
                    <span>Tempel Massal</span>
                </button>
                <button type="button" role="tab" class="ssi-mode-btn"
                    :class="{ 'is-active': mobileInputMode === 'upload' }"
                    :aria-selected="mobileInputMode === 'upload'"
                    @click="setMobileInputMode('upload')">
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="17 8 12 3 7 8" />
                        <line x1="12" y1="3" x2="12" y2="15" />
                    </svg>
                    <span>Unggah File</span>
                </button>
            </div>

            <div class="mbi-methods-grid">
                <div class="mbi-dropzone ssi-upload-card"
                    :class="{ 'is-dragging': draggingFile, 'is-mobile-hidden': mobileInputMode !== 'upload' }"
                    @dragover.prevent="draggingFile = true" @dragleave.prevent="draggingFile = false"
                    @drop.prevent="handleDrop($event)">
                    <div class="mbi-method-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                            <polyline points="17 8 12 3 7 8" />
                            <line x1="12" y1="3" x2="12" y2="15" />
                        </svg>
                    </div>
                    <div class="mbi-method-body">
                        <h2 id="ssi-excel-heading" class="mbi-method-title">Unggah file Excel</h2>
                        <p class="mbi-method-desc">
                            Seret &amp; lepas file di sini, data langsung masuk ke tabel
                        </p>
                        <p class="mbi-method-meta">
                            .xlsx, .xls, .csv &middot; maks. 50 MB &middot;
                            <a class="mbi-template-link ssi-template-link"
                                href="{{ route('store.stok.import-template') }}" data-turbo="false">Unduh template
                                .xlsx</a>
                        </p>
                        <p class="mbi-method-file ssi-upload-status"
                            x-show="loadedFileName !== '' || uploadingExcel" x-cloak>
                            <span class="ssi-inline-loading" x-show="uploadingExcel">
                                <span class="ssi-spinner" aria-hidden="true"></span>
                                Sedang membaca file Excel…
                            </span>
                            <span x-show="!uploadingExcel && loadedFileName !== ''">
                                File: <strong x-text="loadedFileName"></strong>
                            </span>
                        </p>
                    </div>
                    <form class="mbi-upload-action" method="POST" action="{{ route('store.stok.import-excel') }}"
                        enctype="multipart/form-data" data-turbo="false">
                        @csrf
                        <input class="sr-only" id="store-stock-excel" name="file" type="file" x-ref="excelInput"
                            aria-label="Pilih file Excel"
                            accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
                            @change="autoSubmitExcel($event)">
                        <button class="btn btn-primary mbi-pick-btn" type="button" :disabled="uploadingExcel"
                            @click="$refs.excelInput.click()">
                            <span x-show="!uploadingExcel">Pilih file</span>
                            <span x-show="uploadingExcel" x-cloak>Membaca…</span>
                        </button>
                    </form>
                </div>

                <div class="mbi-paste-box">
                    <div class="mbi-method-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="8" y="2" width="8" height="4" rx="1" />
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                            <line x1="9" y1="12" x2="15" y2="12" />
                            <line x1="9" y1="16" x2="13" y2="16" />
                        </svg>
                    </div>
                    <div class="mbi-method-body">
                        <h2 id="ssi-paste-heading" class="mbi-method-title">Tempel dari Excel</h2>
                        <p class="mbi-method-desc">
                            Salin (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">C</kbd>) &rarr; klik sel
                            pertama tabel &rarr; tempel (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">V</kbd>)
                        </p>
                        <p class="mbi-method-meta">
                            Urutan kolom: Kode, Nama, Kategori, Satuan, Qty, Harga per unit, Min. Stok, Lokasi, Catatan.
                        </p>
                    </div>
                </div>

                <div class="ssi-quick-paste" :class="{ 'is-mobile-active': mobileInputMode === 'paste' }">
                    <div class="ssi-col-picker">
                        <span class="ssi-col-picker-label">Mulai tempel dari kolom (bisa ratusan–1.000+ baris sekaligus):</span>
                        <div class="ssi-col-chips" role="radiogroup" aria-label="Pilih kolom awal tempel">
                            <template x-for="opt in pasteStartFieldOptions()" :key="'qp-col-' + opt.field">
                                <button type="button" role="radio" class="ssi-col-chip"
                                    :aria-checked="pasteStartCol === opt.index ? 'true' : 'false'"
                                    :class="{ 'is-active': pasteStartCol === opt.index }"
                                    @click="setPasteStartCol(opt.index)"
                                    x-text="opt.label"></button>
                            </template>
                        </div>
                    </div>

                    <label class="ssi-paste-field">
                        <span class="sr-only">Area tempel massal data dari Excel atau Google Sheets</span>
                        <textarea class="ssi-paste-textarea" x-model="quickPasteText"
                            :placeholder="`Tekan lama lalu Tempel banyak baris sekaligus di sini (mulai kolom ${fieldLabel(pasteStartCol, true)})…`"
                            rows="5"></textarea>
                    </label>

                    <div class="ssi-paste-target" x-show="hasFilledRows()" x-cloak>
                        <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'append' }">
                            <input type="radio" name="ssi_paste_target" value="append" x-model="quickPasteTarget">
                            <span>Tambahkan di bawah</span>
                        </label>
                        <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'replace' }">
                            <input type="radio" name="ssi_paste_target" value="replace" x-model="quickPasteTarget">
                            <span>Ganti mulai baris 1</span>
                        </label>
                    </div>

                    <p class="ssi-inline-error" x-show="quickPasteError !== ''" x-cloak x-text="quickPasteError"></p>

                    <div class="ssi-quick-paste-footer">
                        <span class="ssi-paste-preview"
                            x-text="pastePreviewCount() > 0 ? `${pastePreviewCount()} baris terdeteksi & siap diterapkan` : 'Salin dari Excel / Sheets (Tab / ;) atau daftar 1 kolom (Enter)'"></span>
                        <button type="button" class="btn btn-primary ssi-apply-paste-btn"
                            :disabled="pastePreviewCount() === 0"
                            @click="applyQuickPaste(false)"
                            x-text="pastePreviewCount() > 0 ? `Terapkan ${pastePreviewCount()} Baris` : 'Terapkan ke Daftar'"></button>
                    </div>
                </div>
            </div>

            <div class="mbi-unit-bar ssi-meta-bar">
                <div class="ssi-meta-field ssi-meta-date">
                    <label for="ssi-tanggal-acuan" class="ssi-meta-label">
                        Tanggal Acuan <span class="mbi-required">*</span>
                    </label>
                    <input id="ssi-tanggal-acuan" type="date" class="form-control" x-model="tanggalAcuan" required>
                </div>
                <div class="ssi-meta-field ssi-meta-note">
                    <button type="button" class="ssi-meta-toggle"
                        @click="metaExpanded = !metaExpanded"
                        :aria-expanded="metaExpanded ? 'true' : 'false'">
                        <span>Catatan Umum (opsional)</span>
                        <span class="ssi-meta-toggle-icon" x-text="metaExpanded ? '−' : '+'">+</span>
                    </button>
                    <label for="ssi-catatan-umum" class="ssi-meta-label ssi-desktop-only-label">Catatan Umum (opsional)</label>
                    <input id="ssi-catatan-umum" type="text" class="form-control ssi-meta-note-input"
                        :class="{ 'is-expanded': metaExpanded }"
                        x-model="catatanUmum" maxlength="500"
                        placeholder="Contoh: Stok opname awal Tamanhati Store">
                </div>
            </div>

            <div class="ssi-mobile-manual-alt">
                <button type="button" class="btn btn-outline ssi-full-btn" @click="startManualEntry()">
                    + Input Satu Barang Manual
                </button>
            </div>
        </section>

        <section class="mbi-card ssi-step-panel ssi-step-review"
            :class="{ 'is-mobile-active': mobileStep === 2 }"
            aria-labelledby="ssi-paste-heading">

            <div class="ssi-mobile-review-tools">
                <div class="ssi-review-actions-row">
                    <button type="button" class="btn btn-outline btn-sm" @click="addRows(1)">+ Baris</button>
                    <button type="button" class="btn btn-outline btn-sm" @click="openQuickPasteSheet()">+ Tempel Data</button>
                    <button type="button" class="btn btn-outline btn-sm" @click="analyze()" :disabled="analyzing"
                        x-text="analyzing ? 'Memeriksa…' : 'Periksa'"></button>
                </div>

                <div class="ssi-review-alert-chip" x-show="errorCount() > 0" x-cloak>
                    <span x-text="`${errorCount()} baris perlu diperbaiki`"></span>
                    <button type="button" @click="setStatusFilter('fix')">Lihat</button>
                </div>
            </div>

            <div class="mbi-filter-chips ssi-filter-chips" role="tablist" aria-label="Filter status baris">
                <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'all' }"
                    @click="setStatusFilter('all')" x-text="`Semua (${filterCount('all')})`"></button>
                <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'valid' }"
                    @click="setStatusFilter('valid')" x-text="`Valid (${filterCount('valid')})`"></button>
                <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'registered' }"
                    @click="setStatusFilter('registered')"
                    x-text="`Sudah Ada (${filterCount('registered')})`"></button>
                <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'fix' }"
                    @click="setStatusFilter('fix')" x-text="`Perlu Diperbaiki (${filterCount('fix')})`"></button>
            </div>

            <div class="mbi-card-editor ssi-mobile-editor" aria-label="Daftar baris Import Stok Awal untuk mobile">
                <div class="ssi-empty-state" x-show="!hasFilledRows() && statusFilter === 'all'" x-cloak>
                    <div class="ssi-empty-icon" aria-hidden="true">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z" />
                            <polyline points="14 2 14 8 20 8" />
                            <line x1="12" y1="18" x2="12" y2="12" />
                            <line x1="9" y1="15" x2="15" y2="15" />
                        </svg>
                    </div>
                    <h3 class="ssi-empty-title">Belum ada data stok awal</h3>
                    <p class="ssi-empty-desc">
                        Tempel langsung ratusan–1.000+ baris dari Excel/Sheets, unggah file .xlsx/.csv, atau input manual.
                    </p>
                    <div class="ssi-empty-actions">
                        <button type="button" class="btn btn-primary"
                            @click="setMobileInputMode('paste'); goToStep(1)">Tempel Massal</button>
                        <button type="button" class="btn btn-outline"
                            @click="setMobileInputMode('upload'); goToStep(1)">Unggah File</button>
                        <button type="button" class="btn btn-outline" @click="startManualEntry()">+ Tambah Manual</button>
                    </div>
                </div>

                <div class="ssi-mobile-list" x-show="hasFilledRows() || statusFilter !== 'all'">
                    <template x-for="item in visibleRows()" :key="'ssi-mcard-' + item.index">
                        <article class="ssi-row-card" :class="rowBorderClass(item.row)">
                            <button type="button" class="ssi-row-card-head" @click="openRowEditor(item.index)"
                                :aria-label="`Buka detail baris ${item.index + 1}`">
                                <span class="mbi-row-num" x-text="`#${item.index + 1}`"></span>
                                <div class="ssi-row-card-summary">
                                    <span class="ssi-row-card-title"
                                        x-text="String(item.row.nama_barang || '').trim() || 'Ketuk untuk isi detail lengkap'"></span>
                                    <span class="ssi-row-card-meta">
                                        <span x-text="String(item.row.kode_barang || '').trim() || 'Tanpa kode'"></span>
                                        <template x-if="item.row.qty !== ''">
                                            <span
                                                x-text="` · ${item.row.qty} ${String(item.row.satuan || '').trim()}`.trim()"></span>
                                        </template>
                                        <template x-if="String(item.row.lokasi || '').trim() !== ''">
                                            <span x-text="` · ${String(item.row.lokasi).trim()}`"></span>
                                        </template>
                                    </span>
                                </div>
                                <div class="ssi-row-card-right">
                                    <span class="mbi-status" :class="statusBadgeClass(item.row)"
                                        x-text="item.row.status_label"></span>
                                    <span class="ssi-row-chevron" aria-hidden="true">&rsaquo;</span>
                                </div>
                            </button>

                            <p class="ssi-row-inline-note"
                                x-show="hasRowNotes(item.row)" x-cloak
                                :class="noteTone(item.row)"
                                x-text="rowNotes(item.row)[0]"></p>

                            <div class="ssi-row-quick-fields">
                                <label class="ssi-quick-field">
                                    <span>Kode</span>
                                    <input type="text" x-model="item.row.kode_barang"
                                        @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 0)"
                                        maxlength="100"
                                        :aria-label="`Kode barang baris ${item.index + 1}`"
                                        placeholder="Tempel / ketik">
                                </label>
                                <label class="ssi-quick-field">
                                    <span>Nama Barang</span>
                                    <input type="text" x-model="item.row.nama_barang"
                                        @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 1)"
                                        maxlength="255"
                                        :aria-label="`Nama barang baris ${item.index + 1}`"
                                        placeholder="Tempel / ketik">
                                </label>
                            </div>
                        </article>
                    </template>
                </div>

                <div class="mbi-card-empty"
                    x-show="(hasFilledRows() || statusFilter !== 'all') && visibleRows().length === 0" x-cloak>
                    Tidak ada baris dengan status ini.
                    <button type="button" class="ssi-link-btn" @click="setStatusFilter('all')">Tampilkan semua</button>
                </div>
            </div>

            <div class="mbi-grid-wrap mbi-desktop-grid ssi-grid-wrap">
                <table class="mbi-grid ssi-grid" aria-label="Grid import stok awal Gudang Store">
                    <colgroup>
                        <col class="ssi-col-row">
                        <col class="ssi-col-kode">
                        <col class="ssi-col-nama">
                        <col class="ssi-col-kat">
                        <col class="ssi-col-sat">
                        <col class="ssi-col-qty">
                        <col class="ssi-col-harga">
                        <col class="ssi-col-min">
                        <col class="ssi-col-lok">
                        <col class="ssi-col-cat">
                        <col class="ssi-col-status">
                        <col class="ssi-col-aksi">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mbi-col-center">Baris</th>
                            <th scope="col">Kode barang <span class="mbi-required">*</span></th>
                            <th scope="col">Nama barang <span class="mbi-required">*</span></th>
                            <th scope="col">Kategori <span class="mbi-required">*</span></th>
                            <th scope="col">Satuan <span class="mbi-required">*</span></th>
                            <th scope="col">Qty <span class="mbi-required">*</span></th>
                            <th scope="col">Harga per unit</th>
                            <th scope="col">Min. Stok</th>
                            <th scope="col">Lokasi / Rak</th>
                            <th scope="col">Catatan</th>
                            <th scope="col">Status</th>
                            <th scope="col" class="mbi-col-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="item in visibleRows()" :key="item.index">
                            <tr>
                                <td x-text="item.index + 1"></td>
                                <td>
                                    <input type="text" x-model="item.row.kode_barang"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 0)"
                                        aria-label="Kode barang" maxlength="100">
                                </td>
                                <td>
                                    <input type="text" x-model="item.row.nama_barang"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 1)"
                                        aria-label="Nama barang" maxlength="255">
                                </td>
                                <td>
                                    <input type="text" list="ssi-category-suggestions" x-model="item.row.kategori"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 2)"
                                        aria-label="Kategori" maxlength="255">
                                </td>
                                <td>
                                    <input type="text" list="ssi-unit-suggestions" x-model="item.row.satuan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 3)"
                                        aria-label="Satuan" maxlength="50">
                                </td>
                                <td>
                                    <input type="number" min="0" step="1" class="ssi-num-input"
                                        x-model="item.row.qty" @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 4)" aria-label="Qty">
                                </td>
                                <td>
                                    <input type="number" min="0" step="0.01" class="ssi-num-input"
                                        x-model="item.row.harga_satuan" @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 5)" aria-label="Harga per unit"
                                        placeholder="0">
                                </td>
                                <td>
                                    <input type="number" min="0" step="1" class="ssi-num-input"
                                        x-model="item.row.minimum_stok" @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 6)" aria-label="Minimum stok">
                                </td>
                                <td>
                                    <input type="text" list="ssi-lokasi-suggestions" x-model="item.row.lokasi"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 7)"
                                        aria-label="Lokasi / Rak" maxlength="150">
                                </td>
                                <td>
                                    <input type="text" x-model="item.row.catatan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 8)"
                                        aria-label="Catatan" maxlength="1000">
                                </td>
                                <td class="mbi-result-cell">
                                    <div class="mbi-status-wrap">
                                        <span class="mbi-status" :class="statusBadgeClass(item.row)"
                                            x-text="item.row.status_label"></span>
                                        <button type="button" class="mbi-note-trigger"
                                            x-show="hasRowNotes(item.row)" x-cloak :class="noteTone(item.row)"
                                            :aria-label="`Lihat catatan pemeriksaan baris ${item.index + 1}`"
                                            :aria-expanded="activeNote && activeNote.rowIndex === item.index ? 'true' : 'false'"
                                            @mouseenter="showNote($event, item.row, item.index)"
                                            @focus="showNote($event, item.row, item.index)" @mouseleave="hideNote()"
                                            @blur="hideNote()" @click.stop="toggleNote($event, item.row, item.index)">
                                            <svg aria-hidden="true" width="14" height="14"
                                                viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <circle cx="12" cy="12" r="9" />
                                                <line x1="12" y1="8" x2="12" y2="12" />
                                                <line x1="12" y1="16" x2="12.01" y2="16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <button type="button" class="btn btn-outline btn-sm"
                                        @click="removeRow(item.index)">Hapus</button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="visibleRows().length === 0" x-cloak>
                            <td colspan="12" class="ssi-empty-filter">
                                Tidak ada baris dengan status ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mbi-actions ssi-desktop-actions">
                <button class="btn btn-outline btn-sm" type="button" @click="addRows(1)">+ Tambah baris</button>
                <button class="btn btn-outline btn-sm" type="button" @click="analyze()" :disabled="analyzing"
                    x-text="analyzing ? 'Memeriksa data...' : 'Periksa data'"></button>
            </div>

            <div class="mbi-summary" x-show="summary !== null" x-cloak aria-live="polite">
                <div class="mbi-stat">
                    <span>Total Baris</span>
                    <strong x-text="summary ? (summary.total ?? 0) : 0"></strong>
                </div>
                <div class="mbi-stat">
                    <span>Baru</span>
                    <strong x-text="summary ? (summary.new ?? 0) : 0"></strong>
                </div>
                <div class="mbi-stat">
                    <span>Valid</span>
                    <strong x-text="summary ? (summary.ok ?? 0) : 0"></strong>
                </div>
                <div class="mbi-stat">
                    <span>Sudah Ada</span>
                    <strong x-text="summary ? (summary.registered ?? summary.already_exists ?? 0) : 0"></strong>
                </div>
                <div class="mbi-stat">
                    <span>Perlu Diperbaiki</span>
                    <strong x-text="summary ? (summary.error ?? 0) : 0"></strong>
                </div>
            </div>

            <nav class="mbi-pagination" x-show="totalPages() > 1" x-cloak aria-label="Halaman data tabel">
                <button class="btn btn-outline btn-sm" type="button" @click="prevPage()"
                    :disabled="page <= 1">Sebelumnya</button>
                <span aria-live="polite"
                    x-text="`Halaman ${page} dari ${totalPages()} (${rows.length} baris)`"></span>
                <button class="btn btn-outline btn-sm" type="button" @click="nextPage()"
                    :disabled="page >= totalPages()">Berikutnya</button>
            </nav>
        </section>

        <section class="mbi-card ssi-step-panel ssi-step-confirm"
            :class="{ 'is-mobile-active': mobileStep === 3 }"
            aria-label="Ringkasan sebelum simpan impor stok awal">
            <h2 class="ssi-confirm-title">Ringkasan Impor</h2>
            <p class="ssi-confirm-subtitle">Periksa kembali sebelum menyimpan stok awal ke Gudang Store.</p>

            <dl class="ssi-confirm-meta">
                <div>
                    <dt>Tanggal Acuan</dt>
                    <dd x-text="tanggalAcuan || 'Belum diisi'"></dd>
                </div>
                <div>
                    <dt>Catatan Umum</dt>
                    <dd x-text="catatanUmum || '—'"></dd>
                </div>
            </dl>

            <div class="ssi-confirm-stats">
                <div class="ssi-cstat is-ready">
                    <span>Siap Simpan</span>
                    <strong x-text="readyCount()"></strong>
                </div>
                <div class="ssi-cstat is-pending">
                    <span>Belum Diperiksa</span>
                    <strong x-text="pendingCount()"></strong>
                </div>
                <div class="ssi-cstat is-registered">
                    <span>Sudah Ada</span>
                    <strong x-text="registeredCount()"></strong>
                </div>
                <div class="ssi-cstat is-error">
                    <span>Perlu Diperbaiki</span>
                    <strong x-text="errorCount()"></strong>
                </div>
            </div>

            <div class="ssi-confirm-warning" x-show="!hasFilledRows()" x-cloak>
                Belum ada baris barang yang diisi. Silakan kembali ke Langkah 1 untuk menempel data atau mengunggah file.
            </div>

            <div class="ssi-confirm-warning"
                x-show="hasFilledRows() && (errorCount() > 0 || registeredCount() > 0)" x-cloak>
                <span
                    x-text="`Masih ada ${errorCount() + registeredCount()} baris yang belum siap disimpan. Perbaiki atau hapus baris tersebut dulu.`"></span>
                <button type="button" class="btn btn-outline btn-sm" @click="jumpToIssues()">Tinjau Baris</button>
            </div>

            <div class="ssi-confirm-secondary-actions">
                <button type="button" class="btn btn-outline" @click="goToStep(2)">Kembali Tinjau</button>
                <button type="button" class="btn btn-outline ssi-danger-btn" :disabled="submitting"
                    @click="requestClearGrid()">Kosongkan Data</button>
            </div>
        </section>

        <x-ui.bottom-sheet name="ssi-row-editor" title="Edit Baris Stok Awal">
            <div class="mbi-sheet-body" x-show="activeRow() !== null">
                <div class="ssi-sheet-nav">
                    <button type="button" class="ssi-sheet-nav-btn" :disabled="!hasPrevRow()"
                        aria-label="Baris sebelumnya" @click="openPrevRow()">&lsaquo;</button>
                    <div class="ssi-sheet-nav-info">
                        <span class="mbi-row-num"
                            x-text="activeRowIndex !== null ? `Baris #${activeRowIndex + 1}` : ''"></span>
                        <span class="mbi-status" :class="activeRow() ? statusBadgeClass(activeRow()) : ''"
                            x-text="activeRow() ? activeRow().status_label : ''"></span>
                    </div>
                    <button type="button" class="ssi-sheet-nav-btn" :disabled="!hasNextRow()"
                        aria-label="Baris berikutnya" @click="openNextRow()">&rsaquo;</button>
                </div>

                <template x-if="activeRow() && hasRowNotes(activeRow())">
                    <ul class="mbi-sheet-notes ssi-sheet-notes" :class="noteTone(activeRow())">
                        <template x-for="(noteText, nIdx) in rowNotes(activeRow())" :key="'ssi-sn-' + nIdx">
                            <li x-text="noteText"></li>
                        </template>
                    </ul>
                </template>

                <p class="ssi-sheet-paste-hint">
                    Tip: Anda bisa menempel data banyak baris langsung di kolom mana pun (otomatis mengisi baris
                    berikutnya).
                </p>

                <template x-if="activeRow()">
                    <div class="mbi-row-card-fields">
                        <label class="mbi-field">
                            <span>Kode barang <span class="mbi-required">*</span></span>
                            <input type="text" class="form-control" x-model="activeRow().kode_barang"
                                @input="markRowDirty(activeRowIndex)"
                                @paste="handlePaste($event, activeRowIndex, 0)" maxlength="100"
                                placeholder="Contoh: STR-001">
                        </label>
                        <label class="mbi-field">
                            <span>Nama barang <span class="mbi-required">*</span></span>
                            <input type="text" class="form-control" x-model="activeRow().nama_barang"
                                @input="markRowDirty(activeRowIndex)"
                                @paste="handlePaste($event, activeRowIndex, 1)" maxlength="255"
                                placeholder="Nama lengkap barang">
                        </label>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Kategori <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" list="ssi-category-suggestions"
                                    x-model="activeRow().kategori" @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 2)" maxlength="255"
                                    placeholder="Kategori">
                            </label>
                            <label class="mbi-field">
                                <span>Satuan <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" list="ssi-unit-suggestions"
                                    x-model="activeRow().satuan" @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 3)" maxlength="50"
                                    placeholder="Satuan">
                            </label>
                        </div>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Qty <span class="mbi-required">*</span></span>
                                <input type="number" inputmode="numeric" min="0" step="1"
                                    class="form-control ssi-num-input" x-model="activeRow().qty"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 4)" placeholder="0">
                            </label>
                            <label class="mbi-field">
                                <span>Harga per unit</span>
                                <input type="number" inputmode="decimal" min="0" step="0.01"
                                    class="form-control ssi-num-input" x-model="activeRow().harga_satuan"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 5)" placeholder="0">
                            </label>
                        </div>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Min. Stok</span>
                                <input type="number" inputmode="numeric" min="0" step="1"
                                    class="form-control ssi-num-input" x-model="activeRow().minimum_stok"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 6)" placeholder="0">
                            </label>
                            <label class="mbi-field">
                                <span>Lokasi / Rak</span>
                                <input type="text" class="form-control" list="ssi-lokasi-suggestions"
                                    x-model="activeRow().lokasi" @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 7)" maxlength="150"
                                    placeholder="Contoh: Rak A">
                            </label>
                        </div>
                        <label class="mbi-field">
                            <span>Catatan</span>
                            <input type="text" class="form-control" x-model="activeRow().catatan"
                                @input="markRowDirty(activeRowIndex)"
                                @paste="handlePaste($event, activeRowIndex, 8)" maxlength="1000"
                                placeholder="Opsional">
                        </label>
                    </div>
                </template>

                <div class="ssi-sheet-actions">
                    <button type="button" class="btn btn-primary ssi-full-btn" @click="saveAndNextRow()"
                        x-text="hasNextRow() ? 'Simpan & Lanjut →' : 'Selesai'"></button>
                    <div class="ssi-sheet-subactions">
                        <button type="button" class="btn btn-outline" :disabled="!hasPrevRow()"
                            @click="openPrevRow()">Sebelumnya</button>
                        <button type="button" class="btn btn-outline ssi-danger-btn" @click="removeActiveRow()">
                            Hapus Baris
                        </button>
                    </div>
                </div>
            </div>
        </x-ui.bottom-sheet>

        <x-ui.bottom-sheet name="ssi-quick-paste" title="Tempel Data Massal">
            <div class="ssi-quick-paste-sheet">
                <div class="ssi-col-picker">
                    <span class="ssi-col-picker-label">Mulai tempel dari kolom:</span>
                    <div class="ssi-col-chips" role="radiogroup" aria-label="Pilih kolom awal tempel cepat">
                        <template x-for="opt in pasteStartFieldOptions()" :key="'qps-col-' + opt.field">
                            <button type="button" role="radio" class="ssi-col-chip"
                                :aria-checked="pasteStartCol === opt.index ? 'true' : 'false'"
                                :class="{ 'is-active': pasteStartCol === opt.index }"
                                @click="setPasteStartCol(opt.index)"
                                x-text="opt.label"></button>
                        </template>
                    </div>
                </div>

                <label class="ssi-paste-field">
                    <span class="sr-only">Area tempel cepat</span>
                    <textarea class="ssi-paste-textarea" x-model="quickPasteText"
                        :placeholder="`Tekan lama lalu Tempel banyak baris di sini (mulai kolom ${fieldLabel(pasteStartCol, true)})…`"
                        rows="6"></textarea>
                </label>

                <div class="ssi-paste-target" x-show="hasFilledRows()" x-cloak>
                    <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'append' }">
                        <input type="radio" name="ssi_sheet_paste_target" value="append" x-model="quickPasteTarget">
                        <span>Tambahkan di bawah</span>
                    </label>
                    <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'replace' }">
                        <input type="radio" name="ssi_sheet_paste_target" value="replace" x-model="quickPasteTarget">
                        <span>Ganti mulai baris 1</span>
                    </label>
                </div>

                <p class="ssi-inline-error" x-show="quickPasteError !== ''" x-cloak x-text="quickPasteError"></p>

                <div class="ssi-sheet-actions">
                    <button type="button" class="btn btn-primary ssi-full-btn"
                        :disabled="pastePreviewCount() === 0"
                        @click="applyQuickPaste(true)"
                        x-text="pastePreviewCount() > 0 ? `Terapkan ${pastePreviewCount()} Baris` : 'Terapkan ke Daftar'"></button>
                    <button type="button" class="btn btn-outline ssi-full-btn"
                        @click="closeQuickPasteSheet()">Batal</button>
                </div>
            </div>
        </x-ui.bottom-sheet>

        <x-ui.bottom-sheet name="ssi-confirm-clear" title="Kosongkan semua data?">
            <div class="ssi-confirm-sheet">
                <p>
                    Semua baris yang sudah diisi atau diunggah akan dihapus dari daftar ini.
                    Data stok yang sudah tersimpan di sistem tidak berubah.
                </p>
                <div class="ssi-sheet-actions">
                    <button type="button" class="btn ssi-danger-solid-btn ssi-full-btn"
                        @click="confirmClearGrid()">Ya, Kosongkan</button>
                    <button type="button" class="btn btn-outline ssi-full-btn"
                        @click="$dispatch('close-sheet', 'ssi-confirm-clear')">Batal</button>
                </div>
            </div>
        </x-ui.bottom-sheet>

        <div class="mbi-note-popover" x-show="activeNote !== null" x-cloak :class="activeNote ? activeNote.tone : ''"
            :style="activeNote ? {
                left: `${activeNote.left}px`,
                top: `${activeNote.top}px`,
                width: `${activeNote.width}px`,
                transform: activeNote.openAbove ? 'translateY(-100%)' : 'none',
            } : {}"
            role="tooltip" @click.outside="hideNote(true)">
            <div class="mbi-note-popover-title" x-text="activeNote ? activeNote.label : ''"></div>
            <ul class="mbi-note-popover-list">
                <template x-for="(noteText, nIndex) in (activeNote ? activeNote.notes : [])" :key="nIndex">
                    <li x-text="noteText"></li>
                </template>
            </ul>
        </div>

        <footer class="ssi-mobile-footer" :class="{ 'is-hidden': isTyping }"
            aria-label="Navigasi langkah impor Stok Awal">
            <div class="ssi-mobile-footer-info">
                <template x-if="mobileStep === 1">
                    <span x-text="hasFilledRows() ? `${filledEntries().length} baris di daftar` : 'Pilih cara input'"></span>
                </template>
                <template x-if="mobileStep === 2">
                    <span x-text="`${readyCount()} siap · ${errorCount() + registeredCount()} perlu cek`"></span>
                </template>
                <template x-if="mobileStep === 3">
                    <span x-text="`${readyCount()} barang siap impor`"></span>
                </template>
            </div>

            <div class="ssi-mobile-footer-cta">
                <template x-if="mobileStep === 1">
                    <button type="button" class="btn btn-primary"
                        :disabled="!hasFilledRows() && !uploadingExcel"
                        @click="goToStep(2)">Tinjau Data &rarr;</button>
                </template>
                <template x-if="mobileStep === 2">
                    <button type="button" class="btn btn-primary"
                        :disabled="!hasFilledRows()"
                        @click="goToStep(3)">Lanjut Simpan &rarr;</button>
                </template>
                <template x-if="mobileStep === 3">
                    <button type="button" class="btn btn-primary"
                        :disabled="submitting || uploadingExcel || analyzing || !hasFilledRows()"
                        @click="submitProcess()"
                        x-text="submitting ? 'Menyimpan…' : 'Simpan Stok Awal'"></button>
                </template>
            </div>
        </footer>

        <footer class="mbi-action-footer ssi-desktop-footer" aria-label="Aksi impor Stok Awal Store">
            <button class="btn btn-outline" type="button" :disabled="submitting" @click="requestClearGrid()">Kosongkan
                grid</button>
            <button class="btn btn-primary" type="button" :disabled="submitting || uploadingExcel || analyzing"
                @click="submitProcess()" x-text="submitting ? 'Menyimpan...' : 'Simpan'"></button>
        </footer>
    </div>
</div>
