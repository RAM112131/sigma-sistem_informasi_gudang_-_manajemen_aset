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
        @scroll.window="hideNote()">
        <div class="mbi-alert" x-show="errorMessage !== ''" x-cloak role="alert" aria-live="polite"
            x-text="errorMessage"></div>

        <div class="ssi-alert-success" x-show="successMessage !== ''" x-cloak role="status" aria-live="polite"
            x-text="successMessage"></div>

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


        <section class="mbi-card" aria-label="Pilih cara input Import Stok Awal Store">
            <div class="mbi-methods-grid">
                <div class="mbi-dropzone" :class="{ 'is-dragging': draggingFile }"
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
                            <a class="mbi-template-link" href="{{ route('store.stok.import-template') }}"
                                data-turbo="false">Unduh template .xlsx</a>
                        </p>
                        <p class="mbi-method-file" x-show="loadedFileName !== '' || uploadingExcel" x-cloak>
                            <span x-show="uploadingExcel">Membaca file Excel…</span>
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
                            @click="$refs.excelInput.click()">Pilih file</button>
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
                            pertama
                            tabel &rarr; tempel (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">V</kbd>)
                        </p>
                        <p class="mbi-method-meta">
                            Urutan kolom: Kode, Nama, Kategori, Satuan, Qty, Harga per unit, Min. Stok, Lokasi, Catatan.
                        </p>
                    </div>
                </div>
            </div>

            <div class="mbi-unit-bar ssi-meta-bar">
                <div class="ssi-meta-field ssi-meta-date">
                    <label for="ssi-tanggal-acuan" class="ssi-meta-label">
                        Tanggal Acuan <span class="mbi-required">*</span>
                    </label>
                    <input id="ssi-tanggal-acuan" type="date" class="form-control" x-model="tanggalAcuan"
                        required>
                </div>
                <div class="ssi-meta-field ssi-meta-note">
                    <label for="ssi-catatan-umum" class="ssi-meta-label">Catatan Umum (opsional)</label>
                    <input id="ssi-catatan-umum" type="text" class="form-control" x-model="catatanUmum"
                        maxlength="500" placeholder="Contoh: Stok opname awal Tamanhati Store">
                </div>
            </div>
        </section>


        <section class="mbi-card" aria-labelledby="ssi-paste-heading">
            <div class="mbi-filter-chips" role="tablist" aria-label="Filter status baris">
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

            <div class="mbi-card-editor" aria-label="Daftar baris Import Stok Awal untuk mobile">
                <div class="mbi-inline-paste">
                    <label class="sr-only" for="ssi-inline-paste-input">Tempel data dari Excel di sini</label>
                    <textarea id="ssi-inline-paste-input" rows="2" class="form-control mbi-inline-paste-input"
                        x-model="bulkPasteText" autocapitalize="off" autocorrect="off" spellcheck="false"
                        @paste="handleInlineBulkPaste($event)"
                        placeholder="Tempel langsung dari Excel di sini (Kode, Nama, Kategori, Satuan, Qty, Harga, Min, Lokasi, Catatan)…"></textarea>
                    <button type="button" class="btn btn-primary btn-sm mbi-inline-paste-apply"
                        x-show="bulkPasteLineCount() > 0" x-cloak @click="applyBulkPaste()"
                        x-text="`Masukkan ${bulkPasteLineCount()} baris`"></button>
                    <p class="mbi-alert mbi-inline-paste-error" x-show="bulkPasteError !== ''" x-cloak role="alert"
                        x-text="bulkPasteError"></p>
                </div>
                <div class="mbi-compact-list">
                    <template x-for="item in visibleRows()" :key="'ssi-mcard-' + item.index">
                        <button type="button" class="mbi-row-item" :class="{ 'is-error': hasRowNotes(item.row) }"
                            @click="openRowEditor(item.index)" :aria-label="`Edit baris ${item.index + 1}`">
                            <div class="mbi-row-item-main">
                                <div class="mbi-row-item-title-line">
                                    <span class="mbi-row-num" x-text="`#${item.index + 1}`"></span>
                                    <strong class="mbi-row-item-title"
                                        :class="{ 'is-empty': !String(item.row.nama_barang || '').trim() }"
                                        x-text="String(item.row.nama_barang || '').trim() || '(Belum diisi)'"></strong>
                                </div>
                                <span class="mbi-row-item-meta">
                                    <span x-text="String(item.row.kode_barang || '').trim() || 'Tanpa kode'"></span>
                                    <span aria-hidden="true">&middot;</span>
                                    <span x-text="item.row.qty !== '' ? `Qty ${item.row.qty}` : 'Qty -'"></span>
                                    <span aria-hidden="true">&middot;</span>
                                    <span x-text="String(item.row.lokasi || '').trim() || 'Tanpa rak'"></span>
                                </span>
                            </div>
                            <div class="mbi-row-item-side">
                                <span class="mbi-status" :class="statusBadgeClass(item.row)"
                                    x-text="item.row.status_label"></span>
                            </div>
                            <span class="mbi-row-item-chevron" aria-hidden="true">&rsaquo;</span>
                        </button>
                    </template>
                </div>
                <div class="mbi-card-empty" x-show="visibleRows().length === 0" x-cloak>
                    Tidak ada baris dengan status ini.
                </div>
            </div>

            <x-ui.bottom-sheet name="ssi-row-editor" title="Edit Baris Stok Awal">
                <div class="mbi-sheet-body" x-show="activeRow() !== null">
                    <div class="mbi-sheet-head">
                        <span class="mbi-row-num"
                            x-text="activeRowIndex !== null ? `Baris #${activeRowIndex + 1}` : ''"></span>
                        <span class="mbi-status" :class="activeRow() ? statusBadgeClass(activeRow()) : ''"
                            x-text="activeRow() ? activeRow().status_label : ''"></span>
                    </div>

                    <template x-if="activeRow() && hasRowNotes(activeRow())">
                        <ul class="mbi-sheet-notes" :class="noteTone(activeRow())">
                            <template x-for="(noteText, nIdx) in rowNotes(activeRow())" :key="'ssi-sn-' + nIdx">
                                <li x-text="noteText"></li>
                            </template>
                        </ul>
                    </template>

                    <template x-if="activeRow()">
                        <div class="mbi-row-card-fields">
                            <label class="mbi-field">
                                <span>Kode barang <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" x-model="activeRow().kode_barang"
                                    @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 0)"
                                    maxlength="100" placeholder="Contoh: STR-001">
                            </label>
                            <label class="mbi-field">
                                <span>Nama barang <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" x-model="activeRow().nama_barang"
                                    @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 1)"
                                    maxlength="255" placeholder="Nama lengkap barang">
                            </label>
                            <div class="mbi-field-row">
                                <label class="mbi-field">
                                    <span>Kategori <span class="mbi-required">*</span></span>
                                    <input type="text" class="form-control" list="ssi-category-suggestions"
                                        x-model="activeRow().kategori" @input="markRowDirty(activeRowIndex)"
                                        @paste="handleSheetPaste($event, 2)" maxlength="255" placeholder="Kategori">
                                </label>
                                <label class="mbi-field">
                                    <span>Satuan <span class="mbi-required">*</span></span>
                                    <input type="text" class="form-control" list="ssi-unit-suggestions"
                                        x-model="activeRow().satuan" @input="markRowDirty(activeRowIndex)"
                                        @paste="handleSheetPaste($event, 3)" maxlength="50" placeholder="Satuan">
                                </label>
                            </div>
                            <div class="mbi-field-row">
                                <label class="mbi-field">
                                    <span>Qty <span class="mbi-required">*</span></span>
                                    <input type="number" min="0" step="1"
                                        class="form-control ssi-num-input" x-model="activeRow().qty"
                                        @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 4)"
                                        placeholder="0">
                                </label>
                                <label class="mbi-field">
                                    <span>Harga per unit</span>
                                    <input type="number" min="0" step="0.01"
                                        class="form-control ssi-num-input" x-model="activeRow().harga_satuan"
                                        @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 5)"
                                        placeholder="0">
                                </label>
                            </div>
                            <div class="mbi-field-row">
                                <label class="mbi-field">
                                    <span>Min. Stok</span>
                                    <input type="number" min="0" step="1"
                                        class="form-control ssi-num-input" x-model="activeRow().minimum_stok"
                                        @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 6)"
                                        placeholder="0">
                                </label>
                                <label class="mbi-field">
                                    <span>Lokasi / Rak</span>
                                    <input type="text" class="form-control" list="ssi-lokasi-suggestions"
                                        x-model="activeRow().lokasi" @input="markRowDirty(activeRowIndex)"
                                        @paste="handleSheetPaste($event, 7)" maxlength="150"
                                        placeholder="Contoh: Rak A">
                                </label>
                            </div>
                            <label class="mbi-field">
                                <span>Catatan</span>
                                <input type="text" class="form-control" x-model="activeRow().catatan"
                                    @input="markRowDirty(activeRowIndex)" @paste="handleSheetPaste($event, 8)"
                                    maxlength="1000" placeholder="Opsional">
                            </label>
                        </div>
                    </template>

                    <div class="mbi-sheet-actions">
                        <button type="button" class="btn btn-primary" @click="closeRowEditor()">Selesai</button>
                        <button type="button" class="btn btn-outline mbi-row-remove" @click="removeActiveRow()">
                            Hapus Baris
                        </button>
                    </div>
                </div>
            </x-ui.bottom-sheet>

            <x-ui.bottom-sheet name="ssi-bulk-paste" title="Tempel Banyak Baris">
                <div class="mbi-sheet-body">
                    <p class="mbi-bulk-hint">
                        Salin baris dari Excel / Google Sheets (atau pisahkan dengan <strong>Tab</strong> /
                        <strong>titik koma ;</strong>), lalu tempel di kotak bawah. Baris judul dilewati otomatis.
                    </p>
                    <p class="mbi-bulk-cols">
                        Urutan kolom: <strong>Kode, Nama, Kategori, Satuan, Qty, Harga per unit, Min. Stok, Lokasi,
                            Catatan</strong>
                    </p>
                    <label class="mbi-field">
                        <span class="sr-only">Data yang ditempel</span>
                        <textarea x-ref="bulkPasteInput" class="form-control mbi-bulk-textarea" x-model="bulkPasteText" autocapitalize="off"
                            autocorrect="off" spellcheck="false"
                            placeholder="STR-001&#9;Air Mineral&#9;Minuman&#9;Dus&#9;10&#9;45000&#9;5&#9;Rak A&#9;Stok awal"></textarea>
                    </label>
                    <p class="mbi-bulk-count" x-show="bulkPasteLineCount() > 0" x-cloak
                        x-text="`${bulkPasteLineCount()} baris terdeteksi`"></p>
                    <p class="mbi-alert" x-show="bulkPasteError !== ''" x-cloak role="alert"
                        x-text="bulkPasteError" style="margin: 0;"></p>
                    <div class="mbi-sheet-actions">
                        <button type="button" class="btn btn-primary" @click="applyBulkPaste()">
                            Masukkan ke Daftar
                        </button>
                        <button type="button" class="btn btn-outline" @click="closeBulkPaste()">Batal</button>
                    </div>
                </div>
            </x-ui.bottom-sheet>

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

            <div class="mbi-actions">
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

        <footer class="mbi-action-footer" aria-label="Aksi impor Stok Awal Store">
            <button class="btn btn-outline" type="button" :disabled="submitting" @click="clearGrid()">Kosongkan
                grid</button>
            <button class="btn btn-primary" type="button" :disabled="submitting || uploadingExcel || analyzing"
                @click="submitProcess()" x-text="submitting ? 'Menyimpan...' : 'Simpan'"></button>
        </footer>
    </div>
</div>
