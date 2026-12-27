@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

@php
    $unitImportConfig = [
        'excelUrl' => route('unit-bisnis.stok.import-excel'),
        'analyzeUrl' => route('unit-bisnis.stok.import-analyze'),
        'processUrl' => route('unit-bisnis.stok.import-process'),
        'afterSaveUrl' => route('unit-bisnis.stok.index', ['tab' => 'stok_saat_ini']),
        'defaultDate' => now()->toDateString(),
        'initialRows' => [],
        'includeHarga' => true,
        'includeLokasi' => false,
    ];
@endphp

<div id="unit-stock-panel-import" x-show="currentTab === 'import_data_awal'" x-cloak>
    <div class="mbi-page usi-page" x-data="unitStockPasteGrid(@js($unitImportConfig))" @keydown.escape.window="hideNote(true)"
        @scroll.window="hideNote()" @focusin="onFieldFocusIn($event)" @focusout="onFieldFocusOut()">

        {{-- Always-mounted file input so mobile & desktop triggers work reliably --}}
        <input class="sr-only" id="unit-stock-excel" name="file" type="file" x-ref="excelInput"
            aria-label="Pilih file Excel"
            accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
            @change="autoSubmitExcel($event)">

        <div class="mbi-alert usi-alert-banner" x-show="errorMessage !== ''" x-cloak role="alert" aria-live="polite">
            <span class="usi-alert-text" x-text="errorMessage"></span>
            <button type="button" class="usi-alert-action" x-show="errorCount() > 0"
                @click="setStatusFilter('fix')">Lihat</button>
        </div>

        <div class="usi-alert-success" x-show="successMessage !== ''" x-cloak role="status" aria-live="polite"
            x-text="successMessage"></div>

        <div class="usi-paste-toast" x-show="pasteFeedback !== ''" x-cloak role="status" aria-live="polite">
            <span x-text="pasteFeedback"></span>
            <button type="button" class="usi-paste-toast-close" aria-label="Tutup pemberitahuan"
                @click="pasteFeedback = ''">&times;</button>
        </div>

        {{-- CARD 1: Upload Excel (.xlsx) + Tanggal Acuan + Catatan --}}
        <section class="mbi-card" aria-label="Pilih cara input Import Stok Awal Unit Bisnis">
            <div class="mbi-methods-grid">
                <div class="mbi-dropzone usi-dropzone" :class="{ 'is-dragging': draggingFile }"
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
                        <h2 id="usi-excel-heading" class="mbi-method-title">Unggah file Excel</h2>
                        <p class="mbi-method-desc usi-desktop-desc">
                            Seret &amp; lepas file di sini, data langsung masuk ke tabel
                        </p>
                        <p class="mbi-method-meta">
                            .xlsx, .xls, .csv &middot; maks. 50 MB &middot;
                            <a class="mbi-template-link" href="{{ route('unit-bisnis.stok.import-template') }}"
                                data-turbo="false">Unduh template .xlsx</a>
                        </p>
                        <p class="mbi-method-file" x-show="loadedFileName !== '' || uploadingExcel" x-cloak>
                            <span class="usi-inline-loading" x-show="uploadingExcel">
                                <span class="usi-spinner" aria-hidden="true"></span>
                                Membaca file Excel…
                            </span>
                            <span x-show="!uploadingExcel && loadedFileName !== ''">
                                File: <strong x-text="loadedFileName"></strong>
                            </span>
                        </p>
                    </div>
                    <div class="mbi-upload-action usi-upload-action">
                        <label class="btn btn-primary mbi-pick-btn usi-pick-label" for="unit-stock-excel"
                            :class="{ 'is-disabled': uploadingExcel }">
                            <span x-show="!uploadingExcel">Pilih file</span>
                            <span x-show="uploadingExcel" x-cloak>Membaca…</span>
                        </label>
                    </div>
                </div>

                <div class="mbi-paste-box usi-paste-info">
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
                        <h2 id="usi-paste-heading" class="mbi-method-title">Tempel dari Excel</h2>
                        <p class="mbi-method-desc">
                            Salin (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">C</kbd>) &rarr; klik sel
                            pertama tabel &rarr; tempel (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">V</kbd>)
                        </p>
                        <p class="mbi-method-meta">
                            Urutan kolom: Kode, Nama, Qty, HPP Awal, Min. Stok, Catatan.
                            HPP Awal wajib diisi jika Qty lebih dari 0. Kategori &amp; Satuan otomatis diambil dari
                            Master (barang baru ditandai Belum Dikategorikan / Belum Ditentukan untuk dilengkapi
                            menyusul di Master Barang).
                        </p>
                    </div>
                </div>
            </div>

            <div class="mbi-unit-bar usi-meta-bar">
                <div class="usi-meta-field usi-meta-date">
                    <label for="usi-tanggal-acuan" class="usi-meta-label">
                        Tanggal Acuan <span class="mbi-required">*</span>
                    </label>
                    <input id="usi-tanggal-acuan" type="date" class="form-control" x-model="tanggalAcuan"
                        required>
                </div>
                <div class="usi-meta-field usi-meta-note">
                    <label for="usi-catatan-umum" class="usi-meta-label">Catatan Umum (opsional)</label>
                    <input id="usi-catatan-umum" type="text" class="form-control" x-model="catatanUmum"
                        maxlength="500"
                        placeholder="Contoh: Stok opname awal {{ $activeUnit?->nama ?? 'Gudang Unit' }}">
                </div>
            </div>
        </section>

        {{-- CARD 2: Column Focus Mode (Mobile: # + 1 full-width column) / Desktop: Full grid --}}
        <section class="mbi-card" aria-labelledby="usi-paste-heading">
            <div class="usi-progress" x-show="analyzing && analyzeTotal > 0" x-cloak aria-live="polite">
                <div class="usi-progress-head">
                    <span x-text="`Memeriksa ${analyzeProgress} / ${analyzeTotal} baris…`"></span>
                    <strong x-text="`${analyzePercent()}%`"></strong>
                </div>
                <div class="usi-progress-track">
                    <div class="usi-progress-fill" :style="{ width: `${analyzePercent()}%` }"></div>
                </div>
            </div>

            <div class="mbi-filter-chips usi-filter-chips" role="tablist" aria-label="Filter status baris">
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

            {{-- Mobile Column Focus Selector Pills --}}
            <div class="usi-col-focus-bar" role="tablist" aria-label="Pilih kolom yang ditampilkan">
                <template x-for="col in mobileFocusColumns()" :key="'umfc-' + col.field">
                    <button type="button" role="tab" class="usi-col-focus-pill"
                        :class="{ 'is-active': mobileFocusCol === col.field }"
                        :aria-selected="mobileFocusCol === col.field ? 'true' : 'false'"
                        @click="setMobileFocusCol(col.field)" x-text="col.label"></button>
                </template>
            </div>

            <p class="usi-grid-hint">
                Pilih kolom di atas &middot; ketik atau tempel langsung ke bawah &middot; ketuk # untuk edit detail.
            </p>

            <div class="mbi-grid-wrap usi-grid-wrap" :data-mobile-col="mobileFocusCol">
                <table class="mbi-grid usi-grid" aria-label="Grid import stok awal Gudang Unit">
                    <colgroup>
                        <col class="usi-col-row">
                        <col class="usi-col-kode">
                        <col class="usi-col-nama">
                        <col class="usi-col-qty">
                        <col class="usi-col-harga">
                        <col class="usi-col-min">
                        <col class="usi-col-cat">
                        <col class="usi-col-status">
                        <col class="usi-col-aksi">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col" class="mbi-col-center usi-sticky-col" data-col="row">#</th>
                            <th scope="col" data-col="kode_barang">Kode barang <span class="mbi-required">*</span>
                            </th>
                            <th scope="col" data-col="nama_barang">Nama barang <span class="mbi-required">*</span>
                            </th>
                            <th scope="col" data-col="qty">Qty <span class="mbi-required">*</span></th>
                            <th scope="col" data-col="harga_satuan">HPP Awal (Rp)</th>
                            <th scope="col" data-col="minimum_stok">Min. Stok</th>
                            <th scope="col" data-col="catatan">Catatan</th>
                            <th scope="col" data-col="status">Status</th>
                            <th scope="col" class="mbi-col-center" data-col="aksi">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="item in visibleRows()" :key="item.index">
                            <tr :class="rowBorderClass(item.row)">
                                <td class="usi-sticky-col" data-col="row">
                                    <button type="button" class="usi-row-num-btn"
                                        :aria-label="`Edit detail baris ${item.index + 1}`"
                                        @click="openRowEditor(item.index)" x-text="item.index + 1"></button>
                                </td>
                                <td data-col="kode_barang">
                                    <input type="text" x-model="item.row.kode_barang"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 0)"
                                        aria-label="Kode barang" maxlength="100" placeholder="Ketik / tempel kode">
                                </td>
                                <td data-col="nama_barang">
                                    <input type="text" x-model="item.row.nama_barang"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 1)"
                                        aria-label="Nama barang" maxlength="255"
                                        placeholder="Ketik / tempel nama barang">
                                </td>
                                <td data-col="qty">
                                    <input type="number" inputmode="numeric" min="0" step="1"
                                        class="usi-num-input" x-model="item.row.qty"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 2)"
                                        aria-label="Qty" placeholder="0">
                                </td>
                                <td data-col="harga_satuan">
                                    <input type="number" inputmode="decimal" min="0" step="1"
                                        class="usi-num-input" x-model="item.row.harga_satuan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 3)"
                                        aria-label="HPP awal" placeholder="Wajib jika qty > 0">
                                </td>
                                <td data-col="minimum_stok">
                                    <input type="number" inputmode="numeric" min="0" step="1"
                                        class="usi-num-input" x-model="item.row.minimum_stok"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 4)"
                                        aria-label="Minimum stok" placeholder="0">
                                </td>
                                <td data-col="catatan">
                                    <input type="text" x-model="item.row.catatan"
                                        @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 5)"
                                        aria-label="Catatan" maxlength="1000" placeholder="Opsional">
                                </td>
                                <td class="mbi-result-cell" data-col="status">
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
                                <td data-col="aksi">
                                    <button type="button" class="btn btn-outline btn-sm"
                                        @click="removeRow(item.index)">Hapus</button>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="visibleRows().length === 0" x-cloak>
                            <td colspan="9" class="usi-empty-filter">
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

        {{-- Optional Row Detail Bottom Sheet (only opens when tapping #) --}}
        <x-ui.bottom-sheet name="ssi-row-editor" title="Edit Baris Stok Awal">
            <div class="mbi-sheet-body" x-show="activeRow() !== null">
                <div class="usi-sheet-nav">
                    <button type="button" class="usi-sheet-nav-btn" :disabled="!hasPrevRow()"
                        aria-label="Baris sebelumnya" @click="openPrevRow()">&lsaquo;</button>
                    <div class="usi-sheet-nav-info">
                        <span class="mbi-row-num"
                            x-text="activeRowIndex !== null ? `Baris #${activeRowIndex + 1}` : ''"></span>
                        <span class="mbi-status" :class="activeRow() ? statusBadgeClass(activeRow()) : ''"
                            x-text="activeRow() ? activeRow().status_label : ''"></span>
                    </div>
                    <button type="button" class="usi-sheet-nav-btn" :disabled="!hasNextRow()"
                        aria-label="Baris berikutnya" @click="openNextRow()">&rsaquo;</button>
                </div>

                <template x-if="activeRow() && hasRowNotes(activeRow())">
                    <ul class="mbi-sheet-notes usi-sheet-notes" :class="noteTone(activeRow())">
                        <template x-for="(noteText, nIdx) in rowNotes(activeRow())" :key="'usi-sn-' + nIdx">
                            <li x-text="noteText"></li>
                        </template>
                    </ul>
                </template>

                <template x-if="activeRow()">
                    <div class="mbi-row-card-fields">
                        <label class="mbi-field">
                            <span>Kode barang <span class="mbi-required">*</span></span>
                            <input type="text" class="form-control" x-model="activeRow().kode_barang"
                                @input="markRowDirty(activeRowIndex)" @paste="handlePaste($event, activeRowIndex, 0)"
                                maxlength="100" placeholder="Contoh: SKH-001">
                        </label>
                        <label class="mbi-field">
                            <span>Nama barang <span class="mbi-required">*</span></span>
                            <input type="text" class="form-control" x-model="activeRow().nama_barang"
                                @input="markRowDirty(activeRowIndex)" @paste="handlePaste($event, activeRowIndex, 1)"
                                maxlength="255" placeholder="Nama lengkap barang">
                        </label>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Qty <span class="mbi-required">*</span></span>
                                <input type="number" inputmode="numeric" min="0" step="1"
                                    class="form-control usi-num-input" x-model="activeRow().qty"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 2)" placeholder="0">
                            </label>
                            <label class="mbi-field">
                                <span>HPP Awal (Rp)</span>
                                <input type="number" inputmode="decimal" min="0" step="1"
                                    class="form-control usi-num-input" x-model="activeRow().harga_satuan"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 3)" placeholder="Wajib jika qty > 0">
                            </label>
                        </div>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Min. Stok</span>
                                <input type="number" inputmode="numeric" min="0" step="1"
                                    class="form-control usi-num-input" x-model="activeRow().minimum_stok"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 4)" placeholder="0">
                            </label>
                            <label class="mbi-field">
                                <span>Catatan</span>
                                <input type="text" class="form-control" x-model="activeRow().catatan"
                                    @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 5)" maxlength="1000"
                                    placeholder="Opsional">
                            </label>
                        </div>
                    </div>
                </template>

                <div class="usi-sheet-actions">
                    <button type="button" class="btn btn-primary usi-full-btn" @click="saveAndNextRow()"
                        x-text="hasNextRow() ? 'Simpan & Lanjut →' : 'Selesai'"></button>
                    <div class="usi-sheet-subactions">
                        <button type="button" class="btn btn-outline" :disabled="!hasPrevRow()"
                            @click="openPrevRow()">Sebelumnya</button>
                        <button type="button" class="btn btn-outline usi-danger-btn" @click="removeActiveRow()">
                            Hapus Baris
                        </button>
                    </div>
                </div>
            </div>
        </x-ui.bottom-sheet>

        {{-- Confirm Clear Grid --}}
        <x-ui.bottom-sheet name="ssi-confirm-clear" title="Kosongkan semua data?">
            <div class="usi-confirm-sheet">
                <p>
                    Semua baris yang sudah diisi atau diunggah akan dihapus dari tabel ini.
                    Data stok yang sudah tersimpan di sistem tidak berubah.
                </p>
                <div class="usi-sheet-actions">
                    <button type="button" class="btn usi-danger-solid-btn usi-full-btn"
                        @click="confirmClearGrid()">Ya, Kosongkan</button>
                    <button type="button" class="btn btn-outline usi-full-btn"
                        @click="$dispatch('close-sheet', 'ssi-confirm-clear')">Batal</button>
                </div>
            </div>
        </x-ui.bottom-sheet>

        {{-- Note Popover / Mobile Sheet --}}
        <div class="mbi-note-backdrop" x-show="activeNote !== null && activeNote.pinned" x-cloak
            @click="hideNote(true)"></div>
        <div class="mbi-note-popover" x-show="activeNote !== null" x-cloak :class="activeNote ? activeNote.tone : ''"
            :style="activeNote ? {
                left: `${activeNote.left}px`,
                top: `${activeNote.top}px`,
                width: `${activeNote.width}px`,
                transform: activeNote.openAbove ? 'translateY(-100%)' : 'none',
            } : {}"
            role="tooltip" @click.outside="hideNote(true)">
            <div class="mbi-note-popover-header">
                <div class="mbi-note-popover-title" x-text="activeNote ? activeNote.label : ''"></div>
                <button type="button" class="mbi-note-close" aria-label="Tutup catatan"
                    @click="hideNote(true)">&times;</button>
            </div>
            <ul class="mbi-note-popover-list">
                <template x-for="(noteText, nIndex) in (activeNote ? activeNote.notes : [])" :key="nIndex">
                    <li x-text="noteText"></li>
                </template>
            </ul>
        </div>

        <footer class="mbi-action-footer usi-action-footer" :class="{ 'is-typing': isTyping }"
            aria-label="Aksi impor Stok Awal Unit Bisnis">
            <button class="btn btn-outline" type="button" :disabled="submitting"
                @click="requestClearGrid()">Kosongkan
                grid</button>
            <button class="btn btn-primary" type="button" :disabled="submitting || uploadingExcel || analyzing"
                @click="submitProcess(false)" x-text="submitting ? 'Menyimpan…' : 'Simpan'"></button>
        </footer>
    </div>
</div>
