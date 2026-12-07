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

    {{-- OPSI 1: Unggah File Excel (Laravel Excel) --}}
    <section class="mbi-card" aria-labelledby="excel-heading">
        <div class="mbi-section-heading">
            <div>
                <h2 id="excel-heading">Unggah file Excel</h2>
                <p class="mbi-muted">
                    Opsi 1: Pilih file <code>.xlsx</code> sesuai template resmi — data otomatis dibaca via Laravel Excel
                    dan masuk ke tabel di bawah.
                </p>
            </div>
            <a class="btn btn-outline" href="{{ route('master.barang.import.template') }}" data-turbo="false">
                Unduh template .xlsx
            </a>
        </div>

        <form method="POST" action="{{ route('master.barang.import.excel') }}" enctype="multipart/form-data"
            data-turbo="false">
            @csrf
            <template x-for="ubId in selectedUnitIds" :key="'upload-ub-' + ubId">
                <input type="hidden" name="unit_bisnis_ids[]" :value="ubId">
            </template>
            <div class="mbi-actions">
                <input class="mbi-file" id="master-barang-excel" name="file" type="file" required
                    aria-label="Pilih file .xlsx"
                    accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                    @change="autoSubmitExcel($event)">
                <span class="mbi-muted" x-show="uploadingExcel" x-cloak style="margin: 0;">Membaca file Excel…</span>
            </div>
            <p class="mbi-muted" x-show="loadedFileName !== ''" x-cloak>
                Menampilkan hasil dari file: <strong x-text="loadedFileName"></strong> (input file otomatis
                direset browser setelah unggah).
            </p>
        </form>
    </section>

    {{-- OPSI 2: Tempel dari Excel / Edit Langsung di Tabel --}}
    <section class="mbi-card" aria-labelledby="paste-heading">
        <div class="mbi-section-heading mbi-section-heading-wrap">
            <div>
                <h2 id="paste-heading">Tempel dari Excel</h2>
                <p class="mbi-muted">
                    Opsi 2: Tempel langsung baris dari Excel (Ctrl+V) ke sel tabel atau ketik manual, lalu klik Simpan.
                </p>
            </div>

            @if ($isSuperAdmin && $unitBisnisList->isNotEmpty())
                <div class="mbi-unit-inline" aria-label="Akses Unit Bisnis">
                    <span class="mbi-unit-inline-label">Akses Unit Bisnis <span class="mbi-required">*</span>:</span>
                    @foreach ($unitBisnisList as $ub)
                        <label class="mbi-unit-inline-option">
                            <input type="checkbox" value="{{ $ub->id }}" x-model="selectedUnitIds">
                            <span>{{ $ub->nama }}</span>
                        </label>
                    @endforeach
                </div>
            @elseif (!$isSuperAdmin && $assignedNames !== [])
                <p class="mbi-muted">
                    Unit Bisnis otomatis: <strong>{{ implode(', ', $assignedNames) }}</strong>
                </p>
            @endif
        </div>

        <div class="mbi-grid-wrap mbi-grid-wrap-spaced">
            <table class="mbi-grid" aria-label="Grid tempel Master Barang">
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
                        <th scope="col" class="mbi-col-center">Baris</th>
                        <th scope="col">Kode barang <span class="mbi-required">*</span></th>
                        <th scope="col">Nama barang <span class="mbi-required">*</span></th>
                        <th scope="col">Kategori <span class="mbi-required">*</span></th>
                        <th scope="col">Satuan <span class="mbi-required">*</span></th>
                        <th scope="col">Status</th>
                        <th scope="col" class="mbi-col-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="item in visibleRows()" :key="item.index">
                        <tr>
                            <td x-text="item.index + 1"></td>
                            <td>
                                <input type="text" x-model="item.row.kode_barang" @input="markRowDirty(item.index)"
                                    @paste="handlePaste($event, item.index, 0)" aria-label="Kode barang"
                                    maxlength="100">
                            </td>
                            <td>
                                <input type="text" x-model="item.row.nama_barang" @input="markRowDirty(item.index)"
                                    @paste="handlePaste($event, item.index, 1)" aria-label="Nama barang"
                                    maxlength="500">
                            </td>
                            <td>
                                <input type="text" list="mbi-category-suggestions" x-model="item.row.kategori"
                                    @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 2)"
                                    aria-label="Kategori" maxlength="200">
                            </td>
                            <td>
                                <input type="text" list="mbi-unit-suggestions" x-model="item.row.satuan"
                                    @input="markRowDirty(item.index)" @paste="handlePaste($event, item.index, 3)"
                                    aria-label="Satuan" maxlength="200">
                            </td>
                            <td class="mbi-result-cell">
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
                            <td>
                                <button type="button" class="btn btn-outline btn-sm"
                                    @click="removeRow(item.index)">Hapus</button>
                            </td>
                        </tr>
                    </template>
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
