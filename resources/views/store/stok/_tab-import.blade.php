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
                @click="openIssuesScreen('fix')">Perbaiki</button>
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

        <input class="sr-only" id="store-stock-excel" name="file" type="file" x-ref="excelInput"
            aria-label="Pilih file Excel"
            accept=".xlsx,.xls,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,text/csv"
            @change="autoSubmitExcel($event)">

        <div class="ssi-mobile-flow">
            <section class="ssi-mscreen" x-show="mobileScreen === 'input'" x-cloak
                aria-label="Pilih metode impor stok awal">

                <div class="ssi-m-date-card">
                    <div class="ssi-m-date-row">
                        <label for="ssi-m-tanggal" class="ssi-m-date-label">Tanggal Acuan</label>
                        <input id="ssi-m-tanggal" type="date" class="ssi-m-date-input" x-model="tanggalAcuan" required>
                    </div>
                    <button type="button" class="ssi-m-note-toggle"
                        @click="metaExpanded = !metaExpanded"
                        :aria-expanded="metaExpanded ? 'true' : 'false'">
                        <span x-text="catatanUmum ? `Catatan: ${catatanUmum}` : '+ Tambah catatan umum (opsional)'"></span>
                    </button>
                    <input type="text" class="ssi-m-note-input" x-show="metaExpanded" x-cloak
                        x-model="catatanUmum" maxlength="500"
                        placeholder="Contoh: Stok opname awal Tamanhati Store">
                </div>

                <label for="store-stock-excel" class="ssi-choice-card is-primary"
                    :class="{ 'is-disabled': uploadingExcel }">
                    <div class="ssi-choice-icon" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                            <polyline points="17 8 12 3 7 8" />
                            <line x1="12" y1="3" x2="12" y2="15" />
                        </svg>
                    </div>
                    <div class="ssi-choice-body">
                        <strong x-show="!uploadingExcel">Unggah File Excel / CSV</strong>
                        <strong x-show="uploadingExcel" x-cloak class="ssi-inline-loading">
                            <span class="ssi-spinner" aria-hidden="true"></span>
                            Membaca file…
                        </strong>
                        <span>Disarankan untuk ratusan–1.000+ baris</span>
                    </div>
                    <span class="ssi-choice-arrow" aria-hidden="true">&rsaquo;</span>
                </label>

                <div class="ssi-template-row">
                    <span>Format: .xlsx, .xls, .csv (maks. 50 MB)</span>
                    <a href="{{ route('store.stok.import-template') }}" data-turbo="false">Unduh template</a>
                </div>

                <button type="button" class="ssi-choice-card"
                    @click="setMobileScreen('paste')">
                    <div class="ssi-choice-icon is-soft" aria-hidden="true">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                            stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="8" y="2" width="8" height="4" rx="1" />
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        </svg>
                    </div>
                    <div class="ssi-choice-body">
                        <strong>Tempel dari Clipboard</strong>
                        <span>Copy dari Excel/Sheets lalu cek kolom sebelum masuk</span>
                    </div>
                    <span class="ssi-choice-arrow" aria-hidden="true">&rsaquo;</span>
                </button>

                <button type="button" class="ssi-choice-card is-resume" x-show="hasFilledRows()" x-cloak
                    @click="setMobileScreen('summary')">
                    <div class="ssi-choice-body">
                        <strong x-text="`Lanjutkan ${filledEntries().length} baris yang sudah dimuat`"></strong>
                        <span x-text="`${readyCount()} siap · ${errorCount() + registeredCount()} perlu cek`"></span>
                    </div>
                    <span class="ssi-choice-arrow" aria-hidden="true">&rsaquo;</span>
                </button>

                <div class="ssi-m-manual-link-wrap">
                    <button type="button" class="ssi-m-text-link" @click="startManualEntry()">
                        Atau input satu barang manual
                    </button>
                </div>
            </section>

            <section class="ssi-mscreen" x-show="mobileScreen === 'paste'" x-cloak
                aria-label="Tempel data massal dengan pratinjau kolom">

                <div class="ssi-m-subhead">
                    <button type="button" class="ssi-m-back-pill"
                        @click="setMobileScreen(hasFilledRows() ? 'summary' : 'input')">&lsaquo; Kembali</button>
                    <span class="ssi-m-subhead-title">Tempel Massal</span>
                </div>

                <div class="ssi-m-card">
                    <button type="button" class="btn btn-primary ssi-full-btn ssi-clipboard-btn"
                        @click="pasteFromClipboardApi()">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="8" y="2" width="8" height="4" rx="1" />
                            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2" />
                        </svg>
                        <span>Tempel dari Clipboard</span>
                    </button>

                    <p class="ssi-m-paste-hint ssi-center-hint">
                        <span x-show="pastePreviewCount() === 0">Salin baris dari Excel / Google Sheets lalu tekan tombol di atas.</span>
                        <span x-show="pastePreviewCount() > 0" x-cloak class="is-ready"
                            x-text="`${pastePreviewCount()} baris & ${pasteMaxCols()} kolom siap dipetakan`"></span>
                    </p>

                    <div class="ssi-m-manual-paste-fallback">
                        <input type="text" class="ssi-m-paste-trigger-input"
                            @paste.prevent="handleDirectPasteInput($event)"
                            @input="$event.target.value = ''"
                            placeholder="Atau tekan lama di sini → Tempel"
                            aria-label="Tekan lama lalu tempel data dari clipboard">
                        <button type="button" class="ssi-m-clear-mini" x-show="pastePreviewCount() > 0" x-cloak
                            @click="quickPasteText = ''; pasteColumnMap = []">Reset</button>
                    </div>

                    <div class="ssi-paste-target" x-show="hasFilledRows() && pastePreviewCount() > 0" x-cloak>
                        <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'append' }">
                            <input type="radio" name="ssi_mp_target" value="append" x-model="quickPasteTarget">
                            <span>Tambahkan</span>
                        </label>
                        <label class="ssi-radio-pill" :class="{ 'is-active': quickPasteTarget === 'replace' }">
                            <input type="radio" name="ssi_mp_target" value="replace" x-model="quickPasteTarget">
                            <span>Ganti semua</span>
                        </label>
                    </div>
                </div>

                <div class="ssi-m-card ssi-preview-card" x-show="pastePreviewCount() > 0" x-cloak>
                    <div class="ssi-preview-head">
                        <strong>Cocokkan Kolom</strong>
                        <span>Pratinjau 3 baris pertama</span>
                    </div>

                    <div class="ssi-preview-scroll">
                        <table class="ssi-preview-table">
                            <thead>
                                <tr>
                                    <template x-for="colIdx in pasteMaxCols()" :key="'pm-h-' + colIdx">
                                        <th>
                                            <select class="ssi-col-select"
                                                :aria-label="`Pilih tujuan kolom ${colIdx}`"
                                                x-model="pasteColumnMap[colIdx - 1]">
                                                <option value="">— Abaikan —</option>
                                                <template x-for="opt in pasteStartFieldOptions()" :key="'pm-o-' + colIdx + '-' + opt.field">
                                                    <option :value="opt.field" x-text="opt.label"></option>
                                                </template>
                                            </select>
                                        </th>
                                    </template>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(pRow, rIdx) in pastePreviewSampleRows()" :key="'pm-r-' + rIdx">
                                    <tr>
                                        <template x-for="colIdx in pasteMaxCols()" :key="'pm-c-' + rIdx + '-' + colIdx">
                                            <td x-text="pRow[colIdx - 1] ?? '—'"></td>
                                        </template>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <p class="ssi-inline-error" x-show="quickPasteError !== ''" x-cloak x-text="quickPasteError"></p>
                </div>

                <div class="ssi-m-bottom-action">
                    <button type="button" class="btn btn-primary ssi-full-btn"
                        :disabled="pastePreviewCount() === 0"
                        @click="applyMappedPaste(false)"
                        x-text="pastePreviewCount() > 0 ? `Terapkan ${pastePreviewCount()} Baris` : 'Tempel Data Dulu'"></button>
                </div>
            </section>

            <section class="ssi-mscreen" x-show="mobileScreen === 'summary'" x-cloak
                aria-label="Ringkasan hasil pemeriksaan impor">

                <div class="ssi-summary-hero">
                    <div class="ssi-summary-total-row">
                        <div>
                            <span class="ssi-summary-eyebrow">Total Data Dimuat</span>
                            <strong class="ssi-summary-total" x-text="`${filledEntries().length} baris`"></strong>
                        </div>
                        <span class="ssi-summary-check-pill" x-show="analyzing" x-cloak>
                            <span class="ssi-spinner" aria-hidden="true"></span>
                            Memeriksa…
                        </span>
                    </div>

                    <div class="ssi-summary-tiles">
                        <div class="ssi-stile is-ready">
                            <span class="ssi-stile-dot" aria-hidden="true"></span>
                            <strong x-text="readyCount()"></strong>
                            <span>Siap disimpan</span>
                        </div>
                        <div class="ssi-stile is-registered">
                            <span class="ssi-stile-dot" aria-hidden="true"></span>
                            <strong x-text="registeredCount()"></strong>
                            <span>Sudah ada</span>
                        </div>
                        <div class="ssi-stile is-error">
                            <span class="ssi-stile-dot" aria-hidden="true"></span>
                            <strong x-text="errorCount()"></strong>
                            <span>Perlu cek</span>
                        </div>
                    </div>

                    <p class="ssi-summary-meta" x-show="loadedFileName !== ''" x-cloak>
                        Sumber file: <strong x-text="loadedFileName"></strong>
                    </p>
                </div>

                <div class="ssi-summary-actions">
                    <button type="button" class="btn btn-primary ssi-full-btn"
                        x-show="readyCount() > 0"
                        :disabled="submitting || analyzing"
                        @click="submitProcess(errorCount() > 0 || registeredCount() > 0)"
                        x-text="submitting ? 'Menyimpan…' : ((errorCount() > 0 || registeredCount() > 0) ? `Simpan ${readyCount()} Baris Valid` : `Simpan ${readyCount()} Stok Awal`)"></button>

                    <button type="button" class="btn ssi-full-btn"
                        :class="readyCount() > 0 ? 'btn-outline' : 'btn-primary'"
                        x-show="errorCount() > 0 || registeredCount() > 0" x-cloak
                        @click="openIssuesScreen('fix')"
                        x-text="errorCount() > 0 ? `Perbaiki ${errorCount()} Baris Bermasalah` : `Tinjau ${registeredCount()} Baris Sudah Ada`"></button>

                    <button type="button" class="btn btn-outline ssi-full-btn"
                        x-show="errorCount() === 0 && registeredCount() === 0 && hasFilledRows()"
                        @click="openIssuesScreen('all')">
                        Lihat Semua Baris
                    </button>
                </div>

                <div class="ssi-summary-links">
                    <button type="button" @click="setMobileScreen('paste')">+ Tempel Lagi</button>
                    <span aria-hidden="true">&middot;</span>
                    <button type="button" @click="setMobileScreen('input')">Ganti File</button>
                    <span aria-hidden="true">&middot;</span>
                    <button type="button" class="is-danger" @click="requestClearGrid()">Kosongkan</button>
                </div>
            </section>

            <section class="ssi-mscreen" x-show="mobileScreen === 'issues'" x-cloak
                aria-label="Daftar baris yang perlu diperiksa">

                <div class="ssi-m-subhead">
                    <button type="button" class="ssi-m-back-pill"
                        @click="setMobileScreen('summary')">&lsaquo; Ringkasan</button>
                    <span class="ssi-m-subhead-title"
                        x-text="statusFilter === 'fix' ? `Perlu Cek (${errorCount()})` : 'Daftar Baris'"></span>
                </div>

                <div class="ssi-bulk-fix" x-show="hasAnyBulkMissing() && errorCount() > 0" x-cloak>
                    <span class="ssi-bulk-fix-label">Isi cepat kolom yang masih kosong di semua baris:</span>
                    <div class="ssi-bulk-fix-row">
                        <select class="ssi-bulk-select" x-model="bulkFillFieldName" aria-label="Pilih kolom yang mau diisi massal">
                            <option value="kategori" x-text="`Kategori (${missingFieldCounts().kategori})`"></option>
                            <option value="satuan" x-text="`Satuan (${missingFieldCounts().satuan})`"></option>
                            <option value="lokasi" x-text="`Lokasi (${missingFieldCounts().lokasi})`"></option>
                            <option value="minimum_stok">Min. Stok</option>
                        </select>
                        <input type="text" class="ssi-bulk-input" x-model="bulkFillValue"
                            :list="bulkFillFieldName === 'kategori' ? 'ssi-category-suggestions' : (bulkFillFieldName === 'satuan' ? 'ssi-unit-suggestions' : (bulkFillFieldName === 'lokasi' ? 'ssi-lokasi-suggestions' : ''))"
                            placeholder="Nilai…" aria-label="Nilai isi massal">
                        <button type="button" class="btn btn-primary btn-sm"
                            :disabled="String(bulkFillValue || '').trim() === ''"
                            @click="applyBulkFillMissing()">Terapkan</button>
                    </div>
                </div>

                <div class="mbi-filter-chips ssi-filter-chips" role="tablist" aria-label="Filter status baris">
                    <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'fix' }"
                        @click="setStatusFilter('fix')" x-text="`Perlu Cek (${filterCount('fix')})`"></button>
                    <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'registered' }"
                        @click="setStatusFilter('registered')"
                        x-text="`Ada (${filterCount('registered')})`"></button>
                    <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'valid' }"
                        @click="setStatusFilter('valid')" x-text="`Valid (${filterCount('valid')})`"></button>
                    <button type="button" class="mbi-chip" :class="{ 'is-active': statusFilter === 'all' }"
                        @click="setStatusFilter('all')" x-text="`Semua (${filterCount('all')})`"></button>
                </div>

                <div class="ssi-mobile-list" x-show="visibleRows().length > 0">
                    <template x-for="item in visibleRows()" :key="'ssi-mcard-' + item.index">
                        <button type="button" class="ssi-row-card ssi-row-compact"
                            :class="rowBorderClass(item.row)"
                            @click="openRowEditor(item.index)"
                            :aria-label="`Edit baris ${item.index + 1}`">
                            <span class="ssi-row-index" x-text="item.index + 1"></span>
                            <div class="ssi-row-body">
                                <div class="ssi-row-top">
                                    <span class="ssi-row-name"
                                        :class="{ 'is-empty': !String(item.row.nama_barang || '').trim() && !String(item.row.kode_barang || '').trim() }"
                                        x-text="String(item.row.nama_barang || '').trim() || String(item.row.kode_barang || '').trim() || 'Baris kosong — ketuk untuk isi'"></span>
                                    <span class="ssi-status-pill" :class="statusBadgeClass(item.row)"
                                        x-text="item.row.status === 'error' && !item.row.stok_awal_exists ? 'Cek' : item.row.status_label"></span>
                                </div>
                                <div class="ssi-row-sub">
                                    <span
                                        x-text="`${String(item.row.kode_barang || '').trim() || 'Tanpa kode'} · ${item.row.qty !== '' ? item.row.qty : '-'} ${String(item.row.satuan || '').trim()}`.trim()"></span>
                                    <template x-if="String(item.row.lokasi || '').trim() !== ''">
                                        <span x-text="` · ${String(item.row.lokasi).trim()}`"></span>
                                    </template>
                                </div>
                                <span class="ssi-row-err" x-show="hasRowNotes(item.row)" x-cloak
                                    :class="noteTone(item.row)"
                                    x-text="String(rowNotes(item.row)[0] || '').replace(/kode_barang/g, 'Kode barang').replace(/nama_barang/g, 'Nama barang').replace(/minimum_stok/g, 'Min. stok').replace(/harga_satuan/g, 'Harga')"></span>
                            </div>
                            <span class="ssi-row-chevron" aria-hidden="true">&rsaquo;</span>
                        </button>
                    </template>
                </div>

                <div class="mbi-card-empty" x-show="visibleRows().length === 0" x-cloak>
                    Tidak ada baris pada filter ini.
                    <button type="button" class="ssi-link-btn" @click="setStatusFilter('all')">Lihat semua</button>
                </div>

                <nav class="mbi-pagination ssi-m-pagination" x-show="totalPages() > 1" x-cloak
                    aria-label="Halaman daftar baris">
                    <button class="btn btn-outline btn-sm" type="button" @click="prevPage()"
                        :disabled="page <= 1">&lsaquo; Prev</button>
                    <span x-text="`Hal. ${page}/${totalPages()}`"></span>
                    <button class="btn btn-outline btn-sm" type="button" @click="nextPage()"
                        :disabled="page >= totalPages()">Next &rsaquo;</button>
                </nav>
            </section>
        </div>

        <section class="mbi-card ssi-desktop-only-section" aria-label="Pilih cara input Import Stok Awal Store">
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
                        <label class="btn btn-primary mbi-pick-btn" for="store-stock-excel"
                            :class="{ 'is-disabled': uploadingExcel }">Pilih file</label>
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
            </div>

            <div class="mbi-unit-bar ssi-meta-bar">
                <div class="ssi-meta-field ssi-meta-date">
                    <label for="ssi-tanggal-acuan" class="ssi-meta-label">
                        Tanggal Acuan <span class="mbi-required">*</span>
                    </label>
                    <input id="ssi-tanggal-acuan" type="date" class="form-control" x-model="tanggalAcuan" required>
                </div>
                <div class="ssi-meta-field ssi-meta-note">
                    <label for="ssi-catatan-umum" class="ssi-meta-label">Catatan Umum (opsional)</label>
                    <input id="ssi-catatan-umum" type="text" class="form-control" x-model="catatanUmum"
                        maxlength="500" placeholder="Contoh: Stok opname awal Tamanhati Store">
                </div>
            </div>
        </section>

        <section class="mbi-card ssi-desktop-only-section" aria-labelledby="ssi-paste-heading">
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

            <div class="mbi-grid-wrap ssi-grid-wrap">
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
                            <li x-text="String(noteText || '').replace(/kode_barang/g, 'Kode barang').replace(/nama_barang/g, 'Nama barang').replace(/minimum_stok/g, 'Min. stok').replace(/harga_satuan/g, 'Harga')"></li>
                        </template>
                    </ul>
                </template>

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

        <footer class="mbi-action-footer ssi-desktop-footer" aria-label="Aksi impor Stok Awal Store">
            <button class="btn btn-outline" type="button" :disabled="submitting" @click="requestClearGrid()">Kosongkan
                grid</button>
            <button class="btn btn-primary" type="button" :disabled="submitting || uploadingExcel || analyzing"
                @click="submitProcess(false)" x-text="submitting ? 'Menyimpan...' : 'Simpan'"></button>
        </footer>
    </div>
</div>
