@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

@php
    $importConfig = $importConfig ?? [];
    $importKategoriList = ($kategoriList ?? collect())->pluck('nama')->filter()->unique()->values();
    $importSatuanList = ($satuanList ?? collect())
        ->filter(static fn($satuan): bool => filled($satuan->kode ?? $satuan->nama))
        ->unique(static fn($satuan): string => (string) ($satuan->kode ?: $satuan->nama))
        ->values();
    $importLokasiList = ($lokasiList ?? collect())
        ->where('is_aktif', true)
        ->filter(static fn($lokasi): bool => filled($lokasi->kode ?? $lokasi->nama))
        ->unique(static fn($lokasi): string => (string) ($lokasi->kode ?: $lokasi->nama))
        ->values();
    $importPanelId = $importPanelId ?? 'store-stock-panel-import';
    $importTabId = $importTabId ?? 'store-stock-tab-import';
    $importTemplateRoute = $importTemplateRoute ?? 'store.stok.import-template';
    $importExcelAction = $importExcelAction ?? route('store.stok.import-excel');
    $importFileId = $importFileId ?? 'store-stock-excel';
    $importGridComponent = $importGridComponent ?? 'storeStockPasteGrid';
    $importPrefix = $importPrefix ?? 'ssi';
    $importPageClass = $importPageClass ?? $importPrefix.'-page';
@endphp

<div id="{{ $importPanelId }}" role="tabpanel" aria-labelledby="{{ $importTabId }}"
    x-show="currentTab === 'import_data_awal'" x-cloak>
    <div class="mbi-page {{ $importPageClass }}" x-data="{{ $importGridComponent }}(@js($importConfig))" @keydown.escape.window="hideNote(true)"
        @scroll.window="hideNote()">
        <div class="mbi-alert" x-show="errorMessage !== ''" x-cloak role="alert" aria-live="polite"
            x-text="errorMessage"></div>

        <div class="{{ $importPrefix }}-alert-success" x-show="successMessage !== ''" x-cloak role="status" aria-live="polite"
            x-text="successMessage"></div>

        <datalist id="{{ $importPrefix }}-category-suggestions">
            @foreach ($importKategoriList as $kategoriOption)
                <option value="{{ $kategoriOption }}"></option>
            @endforeach
        </datalist>
        <datalist id="{{ $importPrefix }}-unit-suggestions">
            @foreach ($importSatuanList as $satuanOption)
                <option value="{{ $satuanOption->kode ?: $satuanOption->nama }}">
                    {{ $satuanOption->kode ? "{$satuanOption->kode} — {$satuanOption->nama}" : $satuanOption->nama }}
                </option>
            @endforeach
        </datalist>
        <datalist id="{{ $importPrefix }}-lokasi-suggestions">
            @foreach ($importLokasiList as $lokasiOption)
                <option value="{{ $lokasiOption->kode ?: $lokasiOption->nama }}">
                    {{ $lokasiOption->kode ? "{$lokasiOption->kode} — {$lokasiOption->nama}" : $lokasiOption->nama }}
                </option>
            @endforeach
        </datalist>

        {{-- KARTU GABUNGAN: Unggah File Excel + Tempel dari Excel + Metadata Stok Awal --}}
        <section class="mbi-card" aria-label="Pilih cara input import stok awal">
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
                        <h2 id="{{ $importPrefix }}-excel-heading" class="mbi-method-title">Unggah file Excel</h2>
                        <p class="mbi-method-desc">
                            Seret &amp; lepas file di sini, data langsung masuk ke tabel
                        </p>
                        <p class="mbi-method-meta">
                            .xlsx, .xls, .csv &middot; maks. 50 MB &middot;
                            <a class="mbi-template-link" href="{{ route($importTemplateRoute) }}"
                                data-turbo="false">Unduh template .xlsx</a>
                        </p>
                        <p class="mbi-method-file" x-show="loadedFileName !== '' || uploadingExcel" x-cloak>
                            <span x-show="uploadingExcel">Membaca file Excel…</span>
                            <span x-show="!uploadingExcel && loadedFileName !== ''">
                                File: <strong x-text="loadedFileName"></strong>
                            </span>
                        </p>
                    </div>
                    <form class="mbi-upload-action" method="POST" action="{{ $importExcelAction }}"
                        enctype="multipart/form-data" data-turbo="false">
                        @csrf
                        <input class="sr-only" id="{{ $importFileId }}" name="file" type="file" x-ref="excelInput"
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
                        <h2 id="{{ $importPrefix }}-paste-heading" class="mbi-method-title">Tempel dari Excel</h2>
                        <p class="mbi-method-desc">
                            Salin (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">C</kbd>) &rarr; klik sel
                            pertama
                            tabel &rarr; tempel (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">V</kbd>)
                        </p>
                        <p class="mbi-method-meta">
                            Urutan kolom: Kode, Nama, Kategori, Satuan, Qty, Min. Stok, Lokasi, Catatan.
                        </p>
                    </div>
                </div>
            </div>

            <div class="mbi-unit-bar {{ $importPrefix }}-meta-bar">
                <div class="{{ $importPrefix }}-meta-field {{ $importPrefix }}-meta-date">
                    <label for="{{ $importPrefix }}-tanggal-acuan" class="{{ $importPrefix }}-meta-label">
                        Tanggal Acuan <span class="mbi-required">*</span>
                    </label>
                    <input id="{{ $importPrefix }}-tanggal-acuan" type="date" class="form-input" x-model="tanggalAcuan" required>
                </div>
                <div class="{{ $importPrefix }}-meta-field {{ $importPrefix }}-meta-note">
                    <label for="{{ $importPrefix }}-catatan-umum" class="{{ $importPrefix }}-meta-label">Catatan Umum (opsional)</label>
                    <input id="{{ $importPrefix }}-catatan-umum" type="text" class="form-input" x-model="catatanUmum"
                        maxlength="500" placeholder="Contoh: Stok opname awal Tamanhati Store">
                </div>
            </div>
        </section>

        {{-- TABEL DATA --}}
        <section class="mbi-card" aria-labelledby="{{ $importPrefix }}-paste-heading">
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

            <div class="mbi-grid-wrap {{ $importPrefix }}-grid-wrap">
                <table class="mbi-grid {{ $importPrefix }}-grid" aria-label="Grid import stok awal">
                    <colgroup>
                        <col class="{{ $importPrefix }}-col-row">
                        <col class="{{ $importPrefix }}-col-kode">
                        <col class="{{ $importPrefix }}-col-nama">
                        <col class="{{ $importPrefix }}-col-kat">
                        <col class="{{ $importPrefix }}-col-sat">
                        <col class="{{ $importPrefix }}-col-qty">
                        <col class="{{ $importPrefix }}-col-min">
                        <col class="{{ $importPrefix }}-col-lok">
                        <col class="{{ $importPrefix }}-col-cat">
                        <col class="{{ $importPrefix }}-col-status">
                        <col class="{{ $importPrefix }}-col-aksi">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mbi-col-center">Baris</th>
                            <th scope="col">Kode barang <span class="mbi-required">*</span></th>
                            <th scope="col">Nama barang <span class="mbi-required">*</span></th>
                            <th scope="col">Kategori <span class="mbi-required">*</span></th>
                            <th scope="col">Satuan <span class="mbi-required">*</span></th>
                            <th scope="col">Qty <span class="mbi-required">*</span></th>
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
                                    <input type="text" list="{{ $importPrefix }}-category-suggestions" x-model="item.row.kategori"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 2)"
                                        aria-label="Kategori" maxlength="255">
                                </td>
                                <td>
                                    <input type="text" list="{{ $importPrefix }}-unit-suggestions" x-model="item.row.satuan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 3)"
                                        aria-label="Satuan" maxlength="50">
                                </td>
                                <td>
                                    <input type="number" min="0" step="1" class="{{ $importPrefix }}-num-input"
                                        x-model="item.row.qty" @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 4)" aria-label="Qty">
                                </td>
                                <td>
                                    <input type="number" min="0" step="1" class="{{ $importPrefix }}-num-input"
                                        x-model="item.row.minimum_stok" @input="markRowDirty(item.index)"
                                        @paste="handlePaste($event, item.index, 5)" aria-label="Minimum stok">
                                </td>
                                <td>
                                    <input type="text" list="{{ $importPrefix }}-lokasi-suggestions" x-model="item.row.lokasi"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 6)"
                                        aria-label="Lokasi / Rak" maxlength="150">
                                </td>
                                <td>
                                    <input type="text" x-model="item.row.catatan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 7)"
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
                            <td colspan="11" class="{{ $importPrefix }}-empty-filter">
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
