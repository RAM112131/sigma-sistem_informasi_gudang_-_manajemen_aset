@push('styles')
    @vite('resources/css/pages/master-data/import/_form.css')
@endpush

@php
    $isSuperAdmin = (bool) ($isSuperAdminMasterActor ?? false);
    $assignedNames = is_array($assignedUnitBisnisNames ?? null) ? $assignedUnitBisnisNames : [];
    $selectedUnitIds = old('unit_bisnis_ids', $importPreview['unit_bisnis_ids'] ?? []);
    $selectedUnitIds = array_values(array_map('intval', is_array($selectedUnitIds) ? $selectedUnitIds : []));

    $initialRows = [];
    if (is_string(old('rows_json')) && old('rows_json') !== '') {
        $decodedOld = json_decode((string) old('rows_json'), true);
        if (is_array($decodedOld)) {
            $initialRows = $decodedOld;
        }
    } elseif (is_array($importPreview['rows'] ?? null)) {
        $initialRows = $importPreview['rows'];
    }

    $gridConfig = [
        'excelUrl' => route('master.barang.import.excel'),
        'analyzeUrl' => route('master.barang.import.analyze'),
        'isSuperAdmin' => $isSuperAdmin,
        'previewToken' => (string) ($importPreview['token'] ?? old('preview_token', '')),
        'loadedFileName' => (string) ($importPreview['file_name'] ?? ''),
        'initialUnitIds' => $selectedUnitIds,
        'initialRows' => array_values($initialRows),
        'initialSummary' => $importPreview['summary'] ?? null,
    ];
@endphp

<div class="mbi-page" id="master-barang-import" x-data="masterBarangPasteGrid(@js($gridConfig))" @keydown.escape.window="hideNote(true)"
    @scroll.window="hideNote()">
    <div class="mbi-alert" x-show="errorMessage !== ''" x-cloak role="alert" aria-live="polite" x-text="errorMessage">
    </div>

    @if (request()->filled('import_token') && $importPreview === null)
        <div class="mbi-alert" aria-hidden="false" role="alert">
            Sesi pratinjau file Excel sudah berakhir atau tidak ditemukan. Silakan unggah ulang file Excel Anda.
        </div>
    @endif

    <datalist id="mbi-category-suggestions">
        @foreach ($categorySuggestions as $categorySuggestion)
            <option value="{{ $categorySuggestion }}"></option>
        @endforeach
    </datalist>
    <datalist id="mbi-unit-suggestions">
        @foreach ($unitSuggestions as $unitSuggestion)
            <option value="{{ $unitSuggestion }}"></option>
        @endforeach
    </datalist>


    <section class="mbi-card" aria-label="Pilih cara input Master Barang">
        <div class="mbi-methods-grid">
            <div class="mbi-dropzone" :class="{ 'is-dragging': draggingFile }" @dragover.prevent="draggingFile = true"
                @dragleave.prevent="draggingFile = false" @drop.prevent="handleDrop($event)">
                <div class="mbi-method-icon" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                        stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="17 8 12 3 7 8" />
                        <line x1="12" y1="3" x2="12" y2="15" />
                    </svg>
                </div>
                <div class="mbi-method-body">
                    <h2 id="excel-heading" class="mbi-method-title">Unggah file Excel</h2>
                    <p class="mbi-method-desc">
                        Seret &amp; lepas file di sini, data langsung masuk ke tabel
                    </p>
                    <p class="mbi-method-meta">
                        .xlsx &middot; maks. 50 MB &middot;
                        <a class="mbi-template-link" href="{{ route('master.barang.import.template') }}"
                            data-turbo="false">Unduh template .xlsx</a>
                    </p>
                    <p class="mbi-method-file" x-show="loadedFileName !== '' || uploadingExcel" x-cloak>
                        <span x-show="uploadingExcel">Membaca file Excel…</span>
                        <span x-show="!uploadingExcel && loadedFileName !== ''">
                            File: <strong x-text="loadedFileName"></strong>
                        </span>
                    </p>
                </div>
                <form class="mbi-upload-action" method="POST" action="{{ route('master.barang.import.excel') }}"
                    enctype="multipart/form-data" data-turbo="false">
                    @csrf
                    <template x-for="ubId in selectedUnitIds" :key="'upload-ub-' + ubId">
                        <input type="hidden" name="unit_bisnis_ids[]" :value="ubId">
                    </template>
                    <input class="sr-only" id="master-barang-excel" name="file" type="file" x-ref="excelInput"
                        aria-label="Pilih file .xlsx"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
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
                    <h2 id="paste-heading" class="mbi-method-title">Tempel dari Excel</h2>
                    <p class="mbi-method-desc">
                        Salin (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">C</kbd>) &rarr; klik sel pertama
                        tabel &rarr; tempel (<kbd class="mbi-kbd">Ctrl</kbd>+<kbd class="mbi-kbd">V</kbd>)
                    </p>
                    <p class="mbi-method-meta">Urutan kolom: Kode, Nama, Kategori, Satuan.</p>
                </div>
            </div>
        </div>

        @if (($isSuperAdmin && $unitBisnisList->isNotEmpty()) || (!$isSuperAdmin && $assignedNames !== []))
            <div class="mbi-unit-bar">
                @if ($isSuperAdmin && $unitBisnisList->isNotEmpty())
                    <div class="mbi-unit-inline" aria-label="Akses Unit Bisnis">
                        <span class="mbi-unit-inline-label">Akses unit bisnis <span
                                class="mbi-required">*</span></span>
                        @foreach ($unitBisnisList as $ub)
                            <label class="mbi-unit-inline-option">
                                <input type="checkbox" value="{{ $ub->id }}" x-model="selectedUnitIds">
                                <span>{{ $ub->nama }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('unit_bisnis_ids')
                        <p class="mbi-alert" role="alert" style="margin: 8px 0 0;">{{ $message }}</p>
                    @enderror
                @elseif (!$isSuperAdmin && $assignedNames !== [])
                    <p class="mbi-muted" style="margin: 0;">
                        Unit Bisnis otomatis: <strong>{{ implode(', ', $assignedNames) }}</strong>
                    </p>
                @endif
            </div>
        @endif
    </section>


    <section class="mbi-card" aria-labelledby="paste-heading">
        <div class="mbi-filter-chips" role="tablist" aria-label="Filter status baris">
            <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'all' }"
                @click="setStatusFilter('all')" x-text="`Semua (${filterCount('all')})`"></button>
            <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'valid' }"
                @click="setStatusFilter('valid')" x-text="`Valid (${filterCount('valid')})`"></button>
            <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'registered' }"
                @click="setStatusFilter('registered')" x-text="`Sudah Ada (${filterCount('registered')})`"></button>
            <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'fix' }"
                @click="setStatusFilter('fix')" x-text="`Perlu Diperbaiki (${filterCount('fix')})`"></button>
        </div>

        {{-- Mobile Column Focus Selector Pills (same UX as Store Stock Import) --}}
        <div class="mbi-col-focus-bar" role="tablist" aria-label="Pilih kolom yang ditampilkan">
            <template x-for="col in mobileFocusColumns()" :key="'mbi-mfc-' + col.field">
                <button type="button" role="tab" class="mbi-col-focus-pill"
                    :class="{ 'is-active': mobileFocusCol === col.field }"
                    :aria-selected="mobileFocusCol === col.field ? 'true' : 'false'"
                    @click="setMobileFocusCol(col.field)" x-text="col.label"></button>
            </template>
        </div>

        <p class="mbi-grid-hint">
            Pilih kolom di atas &middot; ketik atau tempel langsung ke bawah &middot; ketuk # untuk edit detail.
        </p>

        <div class="mbi-grid-wrap mbi-focus-grid-wrap" :data-mobile-col="mobileFocusCol" style="margin-top: 0;">
            <table class="mbi-grid mbi-focus-grid" aria-label="Grid tempel Master Barang">
                <colgroup>
                    <col class="col-row">
                    <col class="col-kode">
                    <col class="col-nama">
                    <col class="col-kat">
                    <col class="col-sat">
                    <col class="col-status">
                    <col class="col-aksi">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col" class="mbi-col-center" data-col="row">#</th>
                        <th scope="col" data-col="kode_barang">Kode barang <span class="mbi-required">*</span>
                        </th>
                        <th scope="col" data-col="nama_barang">Nama barang <span class="mbi-required">*</span>
                        </th>
                        <th scope="col" data-col="kategori">Kategori <span class="mbi-required">*</span></th>
                        <th scope="col" data-col="satuan">Satuan <span class="mbi-required">*</span></th>
                        <th scope="col" data-col="status">Status</th>
                        <th scope="col" class="mbi-col-center" data-col="aksi">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="item in visibleRows()" :key="item.index">
                        <tr>
                            <td data-col="row">
                                <button type="button" class="mbi-row-num-btn"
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
                                    aria-label="Nama barang" maxlength="500"
                                    placeholder="Ketik / tempel nama barang">
                            </td>
                            <td data-col="kategori">
                                <input type="text" list="mbi-category-suggestions" x-model="item.row.kategori"
                                    @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 2)"
                                    aria-label="Kategori" maxlength="200" placeholder="Kategori">
                            </td>
                            <td data-col="satuan">
                                <input type="text" list="mbi-unit-suggestions" x-model="item.row.satuan"
                                    @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 3)"
                                    aria-label="Satuan" maxlength="200" placeholder="Satuan">
                            </td>
                            <td class="mbi-result-cell" data-col="status">
                                <div class="mbi-status-wrap">
                                    <span class="mbi-status" :class="`mbi-status-${item.row.status}`"
                                        x-text="item.row.status_label"></span>
                                    <button type="button" class="mbi-note-trigger" x-show="hasRowNotes(item.row)"
                                        x-cloak :class="noteTone(item.row)"
                                        :aria-label="`Lihat catatan pemeriksaan baris ${item.index + 1}`"
                                        :aria-expanded="activeNote && activeNote.rowIndex === item.index ? 'true' : 'false'"
                                        @mouseenter="showNote($event, item.row, item.index)"
                                        @focus="showNote($event, item.row, item.index)" @mouseleave="hideNote()"
                                        @blur="hideNote()" @click.stop="toggleNote($event, item.row, item.index)">
                                        <svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24"
                                            fill="none" stroke="currentColor" stroke-width="2.2"
                                            stroke-linecap="round" stroke-linejoin="round">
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
                        <td colspan="7" style="text-align: center; padding: 20px; color: #5b6b79;">
                            Tidak ada baris dengan status ini.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <x-ui.bottom-sheet name="mbi-row-editor" title="Edit Baris Impor">
            <div class="mbi-sheet-body" x-show="activeRow() !== null">
                <div class="mbi-sheet-nav">
                    <button type="button" class="mbi-sheet-nav-btn" :disabled="!hasPrevRow()"
                        aria-label="Baris sebelumnya" @click="openPrevRow()">&lsaquo;</button>
                    <div class="mbi-sheet-nav-info">
                        <span class="mbi-row-num"
                            x-text="activeRowIndex !== null ? `Baris #${activeRowIndex + 1}` : ''"></span>
                        <span class="mbi-status" :class="activeRow() ? `mbi-status-${activeRow().status}` : ''"
                            x-text="activeRow() ? activeRow().status_label : ''"></span>
                    </div>
                    <button type="button" class="mbi-sheet-nav-btn" :disabled="!hasNextRow()"
                        aria-label="Baris berikutnya" @click="openNextRow()">&rsaquo;</button>
                </div>

                <template x-if="activeRow() && hasRowNotes(activeRow())">
                    <ul class="mbi-sheet-notes" :class="noteTone(activeRow())">
                        <template x-for="(noteText, nIdx) in rowNotes(activeRow())" :key="'sn-' + nIdx">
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
                                maxlength="100" placeholder="Contoh: BRG-001">
                        </label>
                        <label class="mbi-field">
                            <span>Nama barang <span class="mbi-required">*</span></span>
                            <input type="text" class="form-control" x-model="activeRow().nama_barang"
                                @input="markRowDirty(activeRowIndex)" @paste="handlePaste($event, activeRowIndex, 1)"
                                maxlength="500" placeholder="Nama lengkap barang">
                        </label>
                        <div class="mbi-field-row">
                            <label class="mbi-field">
                                <span>Kategori <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" list="mbi-category-suggestions"
                                    x-model="activeRow().kategori" @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 2)" maxlength="200"
                                    placeholder="Kategori">
                            </label>
                            <label class="mbi-field">
                                <span>Satuan <span class="mbi-required">*</span></span>
                                <input type="text" class="form-control" list="mbi-unit-suggestions"
                                    x-model="activeRow().satuan" @input="markRowDirty(activeRowIndex)"
                                    @paste="handlePaste($event, activeRowIndex, 3)" maxlength="200"
                                    placeholder="Satuan">
                            </label>
                        </div>
                    </div>
                </template>

                <div class="mbi-sheet-actions">
                    <button type="button" class="btn btn-primary" @click="saveAndNextRow()"
                        x-text="hasNextRow() ? 'Simpan & Lanjut →' : 'Selesai'"></button>
                    <button type="button" class="btn btn-outline mbi-row-remove" @click="removeActiveRow()">
                        Hapus Baris
                    </button>
                </div>
            </div>
        </x-ui.bottom-sheet>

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
                <span>Master Baru</span>
                <strong x-text="summary ? (summary.new ?? 0) : 0"></strong>
            </div>
            <div class="mbi-stat">
                <span>Pakai Ulang</span>
                <strong x-text="summary ? (summary.reused ?? 0) : 0"></strong>
            </div>
            <div class="mbi-stat">
                <span>Barang Sudah Ada</span>
                <strong x-text="summary ? (summary.registered ?? 0) : 0"></strong>
            </div>
            <div class="mbi-stat">
                <span>Bermasalah</span>
                <strong
                    x-text="summary ? ((summary.duplicate ?? 0) + (summary.conflict ?? 0) + (summary.invalid ?? 0)) : 0"></strong>
            </div>
        </div>

        <nav class="mbi-pagination" x-show="totalPages() > 1" x-cloak aria-label="Halaman data tabel">
            <button class="btn btn-outline btn-sm" type="button" @click="prevPage()"
                :disabled="page <= 1">Sebelumnya</button>
            <span aria-live="polite" x-text="`Halaman ${page} dari ${totalPages()} (${rows.length} baris)`"></span>
            <button class="btn btn-outline btn-sm" type="button" @click="nextPage()"
                :disabled="page >= totalPages()">Berikutnya</button>
        </nav>
    </section>

    <div class="mbi-note-backdrop" x-show="activeNote !== null" x-cloak @click="hideNote(true)"></div>
    <div class="mbi-note-popover" x-show="activeNote !== null" x-cloak :class="activeNote ? activeNote.tone : ''"
        :style="activeNote ? {
            left: `${activeNote.left}px`,
            top: `${activeNote.top}px`,
            width: `${activeNote.width}px`,
            transform: activeNote.openAbove ? 'translateY(-100%)' : 'none',
        } : {}"
        role="dialog" aria-label="Catatan pemeriksaan baris" @click.outside="hideNote(true)">
        <div class="mbi-note-popover-header">
            <div class="mbi-note-popover-title"
                x-text="activeNote ? `Baris #${activeNote.rowIndex + 1} · ${activeNote.label}` : ''"></div>
            <button type="button" class="mbi-note-close" aria-label="Tutup catatan"
                @click="hideNote(true)">&times;</button>
        </div>
        <ul class="mbi-note-popover-list">
            <template x-for="(noteText, nIndex) in (activeNote ? activeNote.notes : [])" :key="nIndex">
                <li x-text="noteText"></li>
            </template>
        </ul>
    </div>

    <form method="POST" action="{{ route('master.barang.import.confirm') }}" data-turbo="false"
        @submit="submitConfirm($event)">
        @csrf
        <input type="hidden" name="preview_token" :value="previewToken">
        <input type="hidden" name="rows_json" x-ref="rowsJsonInput">
        <template x-for="ubId in selectedUnitIds" :key="'confirm-ub-' + ubId">
            <input type="hidden" name="unit_bisnis_ids[]" :value="ubId">
        </template>
        <footer class="mbi-action-footer" aria-label="Aksi impor Master Barang">
            <button class="btn btn-outline" type="button" @click="clearGrid()">Kosongkan grid</button>
            <button class="btn btn-primary" type="submit">Simpan</button>
        </footer>
    </form>
</div>
