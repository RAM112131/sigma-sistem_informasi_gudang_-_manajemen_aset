const STORE_GRID_FIELDS = [
  'kode_barang',
  'nama_barang',
  'qty',
  'harga_satuan',
  'minimum_stok',
  'lokasi',
  'catatan',
];
const UNIT_GRID_FIELDS = [
  'kode_barang',
  'nama_barang',
  'qty',
  'harga_satuan',
  'minimum_stok',
  'catatan',
];
const FIELD_LABELS = {
  kode_barang: 'Kode',
  nama_barang: 'Nama',
  kategori: 'Kategori',
  satuan: 'Satuan',
  qty: 'Qty',
  harga_satuan: 'Harga',
  minimum_stok: 'Min. Stok',
  lokasi: 'Lokasi',
  catatan: 'Catatan',
};
const FIELD_FULL_LABELS = {
  kode_barang: 'Kode barang',
  nama_barang: 'Nama barang',
  kategori: 'Kategori',
  satuan: 'Satuan',
  qty: 'Qty',
  harga_satuan: 'Harga per unit',
  minimum_stok: 'Min. Stok',
  lokasi: 'Lokasi / Rak',
  catatan: 'Catatan',
};
const DEFAULT_BLANK_ROWS = 5;
const PAGE_SIZE = 50;

function parseClipboardMatrix(htmlText = '', rawText = '', allowSingleLine = false) {
  let matrix = [];

  if (htmlText && htmlText.includes('<tr') && htmlText.includes('<td')) {
    const doc = new DOMParser().parseFromString(htmlText, 'text/html');
    const trs = Array.from(doc.querySelectorAll('tr'));
    matrix = trs
      .map((tr) =>
        Array.from(tr.querySelectorAll('td, th')).map((cell) =>
          (cell.textContent || '').replace(/\u00a0/g, ' ').trim(),
        ),
      )
      .filter((cells) => cells.some((v) => v !== ''));
  }

  if (matrix.length === 0) {
    const normalized = String(rawText || '');
    if (normalized.trim() === '') {
      return [];
    }
    const hasStructuredDelimiter =
      normalized.includes('\t') ||
      normalized.includes(';') ||
      normalized.includes('\n') ||
      normalized.includes('\r');
    if (!hasStructuredDelimiter && !allowSingleLine) {
      return [];
    }
    const pastedLines = normalized
      .split(/\r\n|\n|\r/)
      .filter((line) => line.trim() !== '');
    if (pastedLines.length === 0) {
      return [];
    }
    const delimiter = pastedLines.some((line) => line.includes('\t'))
      ? '\t'
      : pastedLines.some((line) => line.includes(';'))
        ? ';'
        : null;
    matrix = pastedLines.map((line) =>
      delimiter ? line.split(delimiter) : [line],
    );
  }

  if (matrix.length > 1 && isHeaderPasteRow(matrix[0])) {
    matrix = matrix.slice(1);
  }

  return matrix;
}

function createBlankRow(rowNumber = 1) {
  return {
    row: rowNumber,
    kode_barang: '',
    nama_barang: '',
    kategori: '',
    satuan: '',
    qty: '',
    harga_satuan: '',
    minimum_stok: '',
    lokasi: '',
    catatan: '',
    status: 'pending',
    status_label: 'Belum diperiksa',
    stok_awal_exists: false,
    issues: [],
    preparation_notes: [],
    warnings: [],
  };
}

function normalizeIncomingRow(row, index) {
  const issues = Array.isArray(row?.issues) ? row.issues : [];
  const prepNotes = Array.isArray(row?.preparation_notes) ? row.preparation_notes : [];
  const stokAwalExists = Boolean(row?.stok_awal_exists);
  const status = String(row?.status || 'pending');
  let defaultLabel = 'Belum diperiksa';
  if (status === 'new') {
    defaultLabel = 'Baru';
  } else if (status === 'ok') {
    defaultLabel = 'Valid';
  } else if (status === 'registered' || (status === 'error' && stokAwalExists)) {
    defaultLabel = 'Sudah ada';
  } else if (status === 'error') {
    defaultLabel = 'Perlu diperbaiki';
  }

  return {
    row: Number(row?.row) || index + 1,
    kode_barang: String(row?.kode_barang ?? ''),
    nama_barang: String(row?.nama_barang ?? ''),
    kategori: String(row?.kategori ?? ''),
    satuan: String(row?.satuan ?? ''),
    qty: row?.qty === null || row?.qty === undefined ? '' : String(row.qty),
    harga_satuan:
      row?.harga_satuan === null || row?.harga_satuan === undefined || Number(row.harga_satuan) === 0
        ? (row?.harga_satuan === 0 || row?.harga_satuan === '0' ? '0' : '')
        : String(row.harga_satuan),
    minimum_stok:
      row?.minimum_stok === null || row?.minimum_stok === undefined
        ? ''
        : String(row.minimum_stok),
    lokasi: String(row?.lokasi ?? ''),
    catatan: String(row?.catatan ?? ''),
    status,
    status_label: String(row?.status_label || defaultLabel),
    stok_awal_exists: stokAwalExists,
    issues,
    preparation_notes: prepNotes,
    warnings: Array.isArray(row?.warnings) ? row.warnings : [],
  };
}

function isHeaderPasteRow(cells) {
  const joined = cells
    .map((cell) => String(cell || '').trim().toLowerCase())
    .join('|');
  return (
    joined.includes('kode') &&
    joined.includes('nama') &&
    (joined.includes('kategori') || joined.includes('satuan') || joined.includes('qty'))
  );
}

export function createUnitStockPasteGrid(config = {}) {
  return createStoreStockPasteGrid({ ...config, includeHarga: true, includeLokasi: false });
}

export function createStoreStockPasteGrid(config = {}) {
  const includeHarga = config.includeHarga !== undefined ? Boolean(config.includeHarga) : true;
  const includeLokasi = config.includeLokasi !== undefined ? Boolean(config.includeLokasi) : true;
  const gridFields = includeLokasi
    ? (includeHarga ? STORE_GRID_FIELDS : STORE_GRID_FIELDS.filter((f) => f !== 'harga_satuan'))
    : (includeHarga ? UNIT_GRID_FIELDS : UNIT_GRID_FIELDS.filter((f) => f !== 'harga_satuan'));

  return {
    includeHarga,
    includeLokasi,
    gridFields,
    excelUrl: config.excelUrl || '',
    analyzeUrl: config.analyzeUrl || '',
    processUrl: config.processUrl || '',
    afterSaveUrl: config.afterSaveUrl || '',
    tanggalAcuan: config.defaultDate || '',
    catatanUmum: '',
    loadedFileName: '',
    rows: [],
    summary: null,
    statusFilter: 'all',
    page: 1,
    pageSize: PAGE_SIZE,
    analyzing: false,
    uploadingExcel: false,
    submitting: false,
    draggingFile: false,
    errorMessage: '',
    successMessage: '',
    activeNote: null,
    activeRowIndex: null,
    card1Mode: 'upload',
    mobileFocusCol: 'kode_barang',
    mobileStep: 1,
    mobileScreen: 'input',
    mobileInputMode: 'paste',
    metaExpanded: false,
    pasteStartCol: 0,
    quickPasteText: '',
    quickPasteTarget: 'replace',
    quickPasteError: '',
    pasteColumnMap: [],
    pasteHasHeader: false,
    pasteFeedback: '',
    bulkFillFieldName: 'kategori',
    bulkFillValue: '',
    analyzeProgress: 0,
    analyzeTotal: 0,
    isTyping: false,
    pasteFeedbackTimer: null,
    debounceTimer: null,
    abortController: null,

    init() {
      const incoming = Array.isArray(config.initialRows) ? config.initialRows : [];
      if (incoming.length > 0) {
        this.rows = incoming.map((row, index) => normalizeIncomingRow(row, index));
        if (this.hasFilledRows()) {
          this.mobileStep = 2;
          this.mobileScreen = 'summary';
        }
      } else {
        this.rows = Array.from({ length: DEFAULT_BLANK_ROWS }, (_, index) =>
          createBlankRow(index + 1),
        );
      }
      this.$watch('quickPasteText', () => {
        this.syncPasteColumnMap();
      });
    },

    destroy() {
      if (this.debounceTimer) {
        clearTimeout(this.debounceTimer);
        this.debounceTimer = null;
      }
      if (this.pasteFeedbackTimer) {
        clearTimeout(this.pasteFeedbackTimer);
        this.pasteFeedbackTimer = null;
      }
      if (this.abortController) {
        this.abortController.abort();
        this.abortController = null;
      }
    },

    mobileFocusColumns() {
      const cols = this.gridFields.map((field, index) => ({
        field,
        label: this.fieldDisplayLabel(field),
        index,
      }));
      cols.push({ field: 'status', label: 'Status', index: -1 });
      return cols;
    },

    setMobileFocusCol(field) {
      this.mobileFocusCol = String(field || 'kode_barang');
    },

    fieldLabel(colIndex, full = false) {
      const field = this.gridFields[colIndex] || '';
      return this.fieldDisplayLabel(field, full);
    },

    fieldDisplayLabel(field, full = false) {
      if (this.includeHarga && field === 'harga_satuan') {
        return full ? 'HPP awal per unit' : 'HPP Awal';
      }

      return (full ? FIELD_FULL_LABELS : FIELD_LABELS)[field] || field;
    },

    pasteStartFieldOptions() {
      return this.gridFields.map((field, index) => ({
        index,
        field,
        label: this.fieldDisplayLabel(field),
        fullLabel: this.fieldDisplayLabel(field, true),
      }));
    },

    pasteMatrix() {
      const raw = parseClipboardMatrix('', this.quickPasteText, true);
      if (this.pasteHasHeader && raw.length > 0) {
        return raw.slice(1);
      }
      return raw;
    },

    pastePreviewCount() {
      return this.pasteMatrix().length;
    },

    pasteMaxCols() {
      const matrix = this.pasteMatrix();
      let max = 0;
      for (let i = 0; i < Math.min(matrix.length, 20); i += 1) {
        if (matrix[i].length > max) {
          max = matrix[i].length;
        }
      }
      return max;
    },

    pastePreviewSampleRows() {
      return this.pasteMatrix().slice(0, 5);
    },

    filledCount() {
      return this.rows.filter((row) => this.hasContent(row)).length;
    },

    analyzePercent() {
      if (this.analyzeTotal <= 0) {
        return 0;
      }
      return Math.min(100, Math.round((this.analyzeProgress / this.analyzeTotal) * 100));
    },

    openInlinePaste() {
      this.card1Mode = 'paste';
      this.quickPasteError = '';
      this.quickPasteTarget = this.hasFilledRows() ? 'append' : 'replace';
      this.$nextTick(() => {
        const el = this.$refs.topImportCard || this.$el;
        if (el && typeof el.scrollIntoView === 'function') {
          const prefersReduced =
            typeof window !== 'undefined' &&
            window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
          el.scrollIntoView({
            behavior: prefersReduced ? 'auto' : 'smooth',
            block: 'start',
          });
        }
      });
    },

    syncPasteColumnMap() {
      const colCount = this.pasteMaxCols();
      if (colCount === 0) {
        this.pasteColumnMap = [];
        return;
      }
      const start = Math.min(Math.max(0, Number(this.pasteStartCol) || 0), this.gridFields.length - 1);
      const nextMap = [];
      for (let i = 0; i < colCount; i += 1) {
        const defaultField = this.gridFields[start + i] || '';
        nextMap.push(this.pasteColumnMap[i] !== undefined ? this.pasteColumnMap[i] : defaultField);
      }
      this.pasteColumnMap = nextMap;
    },

    setMobileScreen(screen) {
      const allowed = ['input', 'paste', 'summary', 'issues'];
      this.mobileScreen = allowed.includes(screen) ? screen : 'input';
      if (this.mobileScreen === 'input') {
        this.mobileStep = 1;
      } else if (this.mobileScreen === 'summary') {
        this.mobileStep = 3;
      } else if (this.mobileScreen === 'issues') {
        this.mobileStep = 2;
      }
      this.hideNote(true);
      this.$nextTick(() => {
        const el = this.$el;
        if (el && typeof el.scrollIntoView === 'function') {
          const prefersReduced =
            typeof window !== 'undefined' &&
            window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
          el.scrollIntoView({
            behavior: prefersReduced ? 'auto' : 'smooth',
            block: 'start',
          });
        }
      });
    },

    openIssuesScreen(filter = 'fix') {
      if (filter === 'fix' && this.errorCount() === 0 && this.registeredCount() > 0) {
        this.statusFilter = 'registered';
      } else if (filter === 'fix' && this.errorCount() === 0) {
        this.statusFilter = 'all';
      } else {
        this.statusFilter = filter;
      }
      this.page = 1;
      this.setMobileScreen('issues');
    },

    missingFieldCounts() {
      const counts = { lokasi: 0, kode_barang: 0, qty: 0 };
      this.rows.forEach((row) => {
        if (!this.hasContent(row)) {
          return;
        }
        if (this.includeLokasi && String(row.lokasi || '').trim() === '') counts.lokasi += 1;
        if (String(row.kode_barang || '').trim() === '') counts.kode_barang += 1;
        if (String(row.qty ?? '').trim() === '') counts.qty += 1;
      });
      return counts;
    },

    hasAnyBulkMissing() {
      const c = this.missingFieldCounts();
      return this.includeLokasi && c.lokasi > 0;
    },

    applyBulkFillMissing() {
      const field = this.bulkFillFieldName;
      const val = String(this.bulkFillValue || '').trim();
      if (!val || !['kategori', 'satuan', 'lokasi', 'minimum_stok'].includes(field)) {
        return;
      }
      let updated = 0;
      this.rows.forEach((row) => {
        if (!this.hasContent(row)) {
          return;
        }
        if (String(row[field] ?? '').trim() === '') {
          row[field] = val;
          row.status = 'pending';
          row.status_label = 'Belum diperiksa';
          row.issues = [];
          updated += 1;
        }
      });
      if (updated > 0) {
        this.bulkFillValue = '';
        this.showPasteFeedback(`${updated} baris kosong diisi ${FIELD_FULL_LABELS[field] || field}: "${val}".`);
        this.analyze();
      }
    },

    async pasteFromClipboardApi() {
      this.quickPasteError = '';
      if (!navigator.clipboard || typeof navigator.clipboard.readText !== 'function') {
        this.quickPasteError = 'Browser tidak mengizinkan akses clipboard otomatis. Tekan lama kotak tempel di bawah lalu pilih Tempel.';
        return;
      }
      try {
        const text = await navigator.clipboard.readText();
        if (!text || text.trim() === '') {
          this.quickPasteError = 'Clipboard masih kosong. Salin data dari Excel/Sheets dulu.';
          return;
        }
        this.quickPasteText = text;
        this.syncPasteColumnMap();
      } catch {
        this.quickPasteError = 'Izin clipboard ditolak. Tekan lama kotak tempel di bawah lalu pilih Tempel.';
      }
    },

    handleDirectPasteInput(event) {
      const clipboard = event.clipboardData;
      const rawText = clipboard?.getData('text/plain') || '';
      const htmlText = clipboard?.getData('text/html') || '';
      const matrix = parseClipboardMatrix(htmlText, rawText, true);
      if (matrix.length === 0) {
        this.quickPasteError = 'Data tempel kosong. Salin baris dari Excel/Sheets terlebih dahulu.';
        return;
      }
      this.quickPasteError = '';
      this.quickPasteText = matrix.map((row) => row.join('\t')).join('\n');
      this.syncPasteColumnMap();
    },

    applyMappedPaste(fromSheet = false) {
      this.quickPasteError = '';
      const matrix = this.pasteMatrix();
      if (matrix.length === 0) {
        this.quickPasteError = 'Tempel minimal 1 baris data terlebih dahulu.';
        return;
      }

      const activeMap =
        this.pasteColumnMap.length > 0
          ? this.pasteColumnMap
          : Array.from(
              { length: this.pasteMaxCols() },
              (_, i) => this.gridFields[this.pasteStartCol + i] || '',
            );

      const hasAnyMappedField = activeMap.some((f) => f && this.gridFields.includes(f));
      if (!hasAnyMappedField) {
        this.quickPasteError = 'Pilih minimal 1 kolom tujuan (bukan "Abaikan").';
        return;
      }

      let startRowIndex = 0;
      if (this.quickPasteTarget === 'append') {
        let lastFilled = -1;
        this.rows.forEach((row, index) => {
          if (this.hasContent(row)) {
            lastFilled = index;
          }
        });
        startRowIndex = lastFilled + 1;
      } else {
        this.rows = [];
      }

      matrix.forEach((cells, offset) => {
        const targetIndex = startRowIndex + offset;
        while (this.rows.length <= targetIndex) {
          this.rows.push(createBlankRow(this.rows.length + 1));
        }
        const targetRow = this.rows[targetIndex];
        cells.forEach((cellValue, colIdx) => {
          const field = activeMap[colIdx];
          if (field && this.gridFields.includes(field)) {
            targetRow[field] = String(cellValue || '').trim();
          }
        });
        targetRow.status = 'pending';
        targetRow.status_label = 'Belum diperiksa';
        targetRow.stok_awal_exists = false;
        targetRow.issues = [];
        targetRow.preparation_notes = [];
        targetRow.warnings = [];
      });

      this.rows.forEach((row, idx) => {
        row.row = idx + 1;
      });
      this.page = 1;
      this.quickPasteText = '';
      this.pasteColumnMap = [];
      this.statusFilter = 'all';
      this.errorMessage = '';
      this.successMessage = '';

      if (fromSheet) {
        this.closeQuickPasteSheet();
      }

      this.card1Mode = 'upload';
      this.pasteHasHeader = false;
      this.showPasteFeedback(`${matrix.length} baris berhasil dimuat. Memeriksa data…`);
      this.mobileStep = 3;
      this.mobileScreen = 'summary';
      this.analyze();
    },

    filledEntries() {
      const result = [];
      this.rows.forEach((row, index) => {
        if (this.hasContent(row)) {
          result.push({ row, index });
        }
      });
      return result;
    },

    hasFilledRows() {
      return this.rows.some((row) => this.hasContent(row));
    },

    readyCount() {
      return this.rows.filter(
        (row) => this.hasContent(row) && ['ok', 'new'].includes(row.status),
      ).length;
    },

    errorCount() {
      return this.rows.filter(
        (row) => this.hasContent(row) && row.status === 'error' && !row.stok_awal_exists,
      ).length;
    },

    registeredCount() {
      return this.rows.filter(
        (row) => this.hasContent(row) && (row.status === 'registered' || row.stok_awal_exists),
      ).length;
    },

    pendingCount() {
      return this.rows.filter(
        (row) => this.hasContent(row) && row.status === 'pending',
      ).length;
    },

    rowBorderClass(row) {
      if (!row || !this.hasContent(row)) {
        return 'is-empty';
      }
      if (row.status === 'ok' || row.status === 'new') {
        return 'is-valid';
      }
      if (row.status === 'registered' || row.stok_awal_exists) {
        return 'is-registered';
      }
      if (row.status === 'error') {
        return 'is-error';
      }
      return 'is-pending';
    },

    showPasteFeedback(message) {
      this.pasteFeedback = String(message || '').trim();
      if (this.pasteFeedbackTimer) {
        clearTimeout(this.pasteFeedbackTimer);
      }
      if (this.pasteFeedback !== '') {
        this.pasteFeedbackTimer = setTimeout(() => {
          this.pasteFeedback = '';
          this.pasteFeedbackTimer = null;
        }, 4500);
      }
    },

    onFieldFocusIn(event) {
      const tag = event?.target?.tagName;
      if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT') {
        this.isTyping = true;
      }
    },

    onFieldFocusOut() {
      setTimeout(() => {
        const activeTag = document.activeElement?.tagName;
        this.isTyping = activeTag === 'INPUT' || activeTag === 'TEXTAREA' || activeTag === 'SELECT';
      }, 60);
    },

    goToStep(step) {
      const nextStep = Math.min(3, Math.max(1, Number(step) || 1));
      this.mobileStep = nextStep;
      this.hideNote(true);
      this.$nextTick(() => {
        const el = this.$el;
        if (el && typeof el.scrollIntoView === 'function') {
          const prefersReduced =
            typeof window !== 'undefined' &&
            window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
          el.scrollIntoView({
            behavior: prefersReduced ? 'auto' : 'smooth',
            block: 'start',
          });
        }
      });
    },

    setMobileInputMode(mode) {
      this.mobileInputMode = mode === 'paste' ? 'paste' : 'upload';
      this.quickPasteError = '';
      if (this.mobileInputMode === 'paste' && this.hasFilledRows()) {
        this.quickPasteTarget = 'append';
      }
    },

    setPasteStartCol(colIndex) {
      const idx = Number(colIndex);
      if (idx >= 0 && idx < this.gridFields.length) {
        this.pasteStartCol = idx;
      }
    },

    startManualEntry() {
      if (this.rows.length === 0) {
        this.rows.push(createBlankRow(1));
      }
      this.statusFilter = 'all';
      this.page = 1;
      this.mobileStep = 2;
      const firstEmpty = this.rows.findIndex((row) => !this.hasContent(row));
      this.openRowEditor(firstEmpty >= 0 ? firstEmpty : 0);
    },

    jumpToIssues() {
      if (this.errorCount() > 0) {
        this.statusFilter = 'fix';
      } else if (this.registeredCount() > 0) {
        this.statusFilter = 'registered';
      } else {
        this.statusFilter = 'all';
      }
      this.page = 1;
      this.goToStep(2);
    },

    openQuickPasteSheet() {
      this.quickPasteError = '';
      this.quickPasteTarget = this.hasFilledRows() ? 'append' : 'replace';
      this.$dispatch('open-sheet', 'ssi-quick-paste');
    },

    closeQuickPasteSheet() {
      this.$dispatch('close-sheet', 'ssi-quick-paste');
    },

    requestClearGrid() {
      if (!this.hasFilledRows() && this.loadedFileName === '') {
        this.clearGrid();
        return;
      }
      this.$dispatch('open-sheet', 'ssi-confirm-clear');
    },

    confirmClearGrid() {
      this.$dispatch('close-sheet', 'ssi-confirm-clear');
      this.clearGrid();
    },

    hasContent(row) {
      return this.gridFields.some((field) => String(row?.[field] ?? '').trim() !== '');
    },

    rowNotes(row) {
      if (!row) {
        return [];
      }
      const combined = [
        ...(Array.isArray(row.issues) ? row.issues : []),
        ...(Array.isArray(row.preparation_notes) ? row.preparation_notes : []),
        ...(Array.isArray(row.warnings) ? row.warnings : []),
      ];
      return [...new Set(combined.map((item) => String(item || '').trim()).filter(Boolean))];
    },

    hasRowNotes(row) {
      return this.rowNotes(row).length > 0;
    },

    statusBadgeClass(row) {
      if (row?.status === 'new') {
        return 'mbi-status-new';
      }
      if (row?.status === 'ok') {
        return 'mbi-status-reused';
      }
      if (row?.status === 'registered' || row?.stok_awal_exists) {
        return 'mbi-status-registered';
      }
      if (row?.status === 'error') {
        return 'mbi-status-invalid';
      }
      return 'mbi-status-pending';
    },

    noteTone(row) {
      if (row?.status === 'registered' || row?.stok_awal_exists) {
        return 'is-warn';
      }
      if (row?.status === 'error') {
        return 'is-error';
      }
      return 'is-info';
    },

    showNote(event, row, rowIndex, pinned = false) {
      const notes = this.rowNotes(row);
      if (notes.length === 0) {
        return;
      }
      const trigger = event.currentTarget;
      const rect = trigger.getBoundingClientRect();
      const viewportWidth = window.innerWidth;
      const popoverWidth = Math.min(300, viewportWidth - 24);
      const left = Math.max(
        12,
        Math.min(rect.right - popoverWidth, viewportWidth - popoverWidth - 12),
      );
      const openAbove = rect.bottom + 150 > window.innerHeight && rect.top > 150;

      this.activeNote = {
        rowIndex,
        pinned: Boolean(pinned),
        left,
        top: openAbove ? rect.top - 8 : rect.bottom + 8,
        openAbove,
        width: popoverWidth,
        label: row.status_label || 'Catatan',
        tone: this.noteTone(row),
        notes,
      };
    },

    toggleNote(event, row, rowIndex) {
      if (this.activeNote?.pinned && this.activeNote?.rowIndex === rowIndex) {
        this.activeNote = null;
        return;
      }
      this.showNote(event, row, rowIndex, true);
    },

    hideNote(force = false) {
      if (!this.activeNote) {
        return;
      }
      if (force || !this.activeNote.pinned) {
        this.activeNote = null;
      }
    },

    nonBlankRows() {
      const result = [];
      this.rows.forEach((row, index) => {
        if (!this.hasContent(row)) {
          return;
        }
        const item = {
          row: index + 1,
          kode_barang: String(row.kode_barang || '').trim(),
          nama_barang: String(row.nama_barang || '').trim(),
          qty: String(row.qty ?? '').trim(),
          minimum_stok: String(row.minimum_stok ?? '').trim(),
          catatan: String(row.catatan || '').trim(),
        };
        if (String(row.kategori || '').trim() !== '') {
          item.kategori = String(row.kategori || '').trim();
        }
        if (String(row.satuan || '').trim() !== '') {
          item.satuan = String(row.satuan || '').trim();
        }
        if (this.includeHarga) {
          item.harga_satuan = String(row.harga_satuan ?? '').trim();
        }
        if (this.includeLokasi) {
          item.lokasi = String(row.lokasi || '').trim();
        }
        result.push(item);
      });
      return result;
    },

    filterCount(group) {
      if (group === 'all') {
        return this.rows.length;
      }
      if (group === 'valid') {
        return this.rows.filter((row) => ['ok', 'new'].includes(row.status)).length;
      }
      if (group === 'registered') {
        return this.rows.filter((row) => row.status === 'registered' || row.stok_awal_exists).length;
      }
      if (group === 'fix') {
        return this.rows.filter((row) => row.status === 'error' && !row.stok_awal_exists).length;
      }
      return 0;
    },

    setStatusFilter(filter) {
      this.statusFilter = filter;
      this.page = 1;
      this.hideNote(true);
    },

    filteredEntries() {
      const mapped = this.rows.map((row, index) => ({ row, index }));
      if (this.statusFilter === 'valid') {
        return mapped.filter(({ row }) => ['ok', 'new'].includes(row.status));
      }
      if (this.statusFilter === 'registered') {
        return mapped.filter(({ row }) => row.status === 'registered' || row.stok_awal_exists);
      }
      if (this.statusFilter === 'fix') {
        return mapped.filter(({ row }) => row.status === 'error' && !row.stok_awal_exists);
      }
      return mapped;
    },

    totalPages() {
      return Math.max(1, Math.ceil(this.filteredEntries().length / this.pageSize));
    },

    visibleRows() {
      const start = (this.page - 1) * this.pageSize;
      return this.filteredEntries().slice(start, start + this.pageSize);
    },

    prevPage() {
      this.hideNote(true);
      if (this.page > 1) {
        this.page -= 1;
      }
    },

    nextPage() {
      this.hideNote(true);
      if (this.page < this.totalPages()) {
        this.page += 1;
      }
    },

    addRows(count = 1) {
      for (let i = 0; i < count; i += 1) {
        this.rows.push(createBlankRow(this.rows.length + 1));
      }
      this.page = this.totalPages();
    },

    removeRow(globalIndex) {
      this.hideNote(true);
      this.rows.splice(globalIndex, 1);
      if (this.rows.length === 0) {
        this.rows.push(createBlankRow(1));
      }
      this.rows.forEach((row, idx) => {
        row.row = idx + 1;
      });
      this.page = Math.min(this.page, this.totalPages());
      if (this.statusFilter !== 'all' && this.filteredEntries().length === 0) {
        this.statusFilter = 'all';
      }
      if (this.nonBlankRows().length === 0) {
        this.summary = null;
        this.errorMessage = '';
      } else {
        this.scheduleAnalyze(150);
      }
    },

    clearGrid() {
      this.hideNote(true);
      this.rows = Array.from({ length: DEFAULT_BLANK_ROWS }, (_, index) =>
        createBlankRow(index + 1),
      );
      this.summary = null;
      this.statusFilter = 'all';
      this.loadedFileName = '';
      this.page = 1;
      this.errorMessage = '';
      this.successMessage = '';
      this.quickPasteText = '';
      this.quickPasteError = '';
      this.pasteColumnMap = [];
      this.pasteFeedback = '';
      this.mobileStep = 1;
      this.mobileScreen = 'input';

      if (this.$refs.excelInput) {
        this.$refs.excelInput.value = '';
      }
    },

    markRowDirty(index) {
      const row = this.rows[index];
      if (!row) {
        return;
      }
      this.hideNote(true);
      row.status = 'pending';
      row.status_label = 'Belum diperiksa';
      row.stok_awal_exists = false;
      row.issues = [];
      row.preparation_notes = [];
      row.warnings = [];
      this.errorMessage = '';
      this.successMessage = '';
      this.scheduleAnalyze(650);
    },

    applyMatrixToRows(matrix, startRowIndex, startColIndex) {
      matrix.forEach((cells, offset) => {
        const targetIndex = startRowIndex + offset;
        while (this.rows.length <= targetIndex) {
          this.rows.push(createBlankRow(this.rows.length + 1));
        }

        const targetRow = this.rows[targetIndex];
        cells.forEach((cellValue, cellOffset) => {
          const field = this.gridFields[startColIndex + cellOffset];
          if (field) {
            targetRow[field] = String(cellValue || '').trim();
          }
        });
        targetRow.status = 'pending';
        targetRow.status_label = 'Belum diperiksa';
        targetRow.stok_awal_exists = false;
        targetRow.issues = [];
        targetRow.preparation_notes = [];
        targetRow.warnings = [];
      });

      this.rows.forEach((row, idx) => {
        row.row = idx + 1;
      });
      this.page = Math.floor(startRowIndex / this.pageSize) + 1;
      this.errorMessage = '';
      this.successMessage = '';
    },

    applyQuickPaste(fromSheet = false) {
      this.quickPasteError = '';
      const matrix = parseClipboardMatrix('', this.quickPasteText, true);
      if (matrix.length === 0) {
        this.quickPasteError = 'Tempel minimal 1 baris data terlebih dahulu.';
        return;
      }

      let startRowIndex = 0;
      if (this.quickPasteTarget === 'append') {
        let lastFilled = -1;
        this.rows.forEach((row, index) => {
          if (this.hasContent(row)) {
            lastFilled = index;
          }
        });
        startRowIndex = lastFilled + 1;
      } else {
        this.rows = [];
      }

      const colIndex = Math.min(Math.max(0, Number(this.pasteStartCol) || 0), this.gridFields.length - 1);
      this.applyMatrixToRows(matrix, startRowIndex, colIndex);
      this.quickPasteText = '';
      this.statusFilter = 'all';

      if (fromSheet) {
        this.closeQuickPasteSheet();
      }

      this.showPasteFeedback(
        `${matrix.length} baris berhasil ditempel mulai dari kolom ${this.fieldLabel(colIndex, true)}.`,
      );
      this.mobileStep = 2;
      this.analyze();
    },

    handlePaste(event, rowIndex, colIndex) {
      const clipboard = event.clipboardData;
      const htmlText = clipboard?.getData('text/html') || '';
      const rawText = clipboard?.getData('text/plain') || '';
      const matrix = parseClipboardMatrix(htmlText, rawText, false);

      if (matrix.length === 0) {
        return;
      }

      event.preventDefault();
      this.applyMatrixToRows(matrix, rowIndex, colIndex);
      if (matrix.length > 1 && this.activeRowIndex !== null) {
        this.closeRowEditor();
      }
      this.showPasteFeedback(
        `${matrix.length} baris berhasil ditempel mulai dari kolom ${this.fieldLabel(colIndex, true)}.`,
      );
      this.analyze();
    },

    scheduleAnalyze(delayMs = 500) {
      if (this.debounceTimer) {
        clearTimeout(this.debounceTimer);
      }
      this.debounceTimer = setTimeout(() => {
        this.analyze();
      }, delayMs);
    },

    async analyze() {
      const payload = [];
      const rowIndexes = [];

      this.rows.forEach((row, index) => {
        if (!this.hasContent(row)) {
          row.status = 'pending';
          row.status_label = 'Belum diperiksa';
          row.stok_awal_exists = false;
          row.issues = [];
          row.preparation_notes = [];
          row.warnings = [];
          return;
        }
        rowIndexes.push(index);
        const rowItem = {
          row: index + 1,
          kode_barang: String(row.kode_barang || '').trim(),
          nama_barang: String(row.nama_barang || '').trim(),
          qty: String(row.qty ?? '').trim(),
          minimum_stok: String(row.minimum_stok ?? '').trim(),
          catatan: String(row.catatan || '').trim(),
        };
        if (String(row.kategori || '').trim() !== '') {
          rowItem.kategori = String(row.kategori || '').trim();
        }
        if (String(row.satuan || '').trim() !== '') {
          rowItem.satuan = String(row.satuan || '').trim();
        }
        if (this.includeHarga) {
          rowItem.harga_satuan = String(row.harga_satuan ?? '').trim();
        }
        if (this.includeLokasi) {
          rowItem.lokasi = String(row.lokasi || '').trim();
        }
        payload.push(rowItem);
      });

      if (payload.length === 0) {
        this.summary = null;
        return;
      }

      if (!this.analyzeUrl) {
        return;
      }

      if (this.abortController) {
        this.abortController.abort();
      }
      this.abortController = new AbortController();
      this.analyzing = true;
      this.analyzeTotal = payload.length;
      this.analyzeProgress = 0;

      const CHUNK_SIZE = 250;
      const aggregate = { total: 0, new: 0, ok: 0, registered: 0, already_exists: 0, error: 0 };

      try {
        const csrfToken =
          document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        for (let offset = 0; offset < payload.length; offset += CHUNK_SIZE) {
          const chunkPayload = payload.slice(offset, offset + CHUNK_SIZE);
          const chunkIndexes = rowIndexes.slice(offset, offset + CHUNK_SIZE);

          const response = await fetch(this.analyzeUrl, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              Accept: 'application/json',
              'X-CSRF-TOKEN': csrfToken,
            },
            body: JSON.stringify({ rows: chunkPayload }),
            signal: this.abortController.signal,
          });

          if (!response.ok) {
            this.errorMessage = 'Gagal memeriksa data. Periksa kembali isian atau coba lagi.';
            return;
          }

          const data = await response.json();
          this.applyAnalyzedRows(chunkIndexes, Array.isArray(data.rows) ? data.rows : []);

          if (data.summary) {
            aggregate.total += Number(data.summary.total ?? chunkPayload.length);
            aggregate.new += Number(data.summary.new ?? 0);
            aggregate.ok += Number(data.summary.ok ?? 0);
            aggregate.registered += Number(data.summary.registered ?? data.summary.already_exists ?? 0);
            aggregate.already_exists += Number(data.summary.already_exists ?? data.summary.registered ?? 0);
            aggregate.error += Number(data.summary.error ?? 0);
          }

          this.analyzeProgress = Math.min(payload.length, offset + chunkPayload.length);
        }

        this.summary = aggregate;
      } catch (error) {
        if (error?.name !== 'AbortError') {
          this.errorMessage = 'Gagal terhubung ke server saat memeriksa data.';
        }
      } finally {
        this.analyzing = false;
        this.analyzeProgress = 0;
        this.analyzeTotal = 0;
      }
    },

    applyAnalyzedRows(rowIndexes, analyzedRows) {
      rowIndexes.forEach((gridIndex, resultOffset) => {
        const result = analyzedRows[resultOffset];
        const targetRow = this.rows[gridIndex];
        if (result && targetRow) {
          targetRow.status = String(result.status || 'pending');
          targetRow.stok_awal_exists = Boolean(result.stok_awal_exists);
          targetRow.status_label = String(
            result.status_label ||
              (targetRow.status === 'ok'
                ? 'Valid'
                : targetRow.stok_awal_exists
                  ? 'Sudah ada'
                  : 'Perlu diperbaiki'),
          );
          targetRow.issues = Array.isArray(result.issues) ? result.issues : [];
          targetRow.preparation_notes = Array.isArray(result.preparation_notes)
            ? result.preparation_notes
            : [];
          targetRow.warnings = Array.isArray(result.warnings) ? result.warnings : [];
          targetRow.needs_master_completion = Boolean(result.needs_master_completion);
          if (result.kategori !== undefined && String(targetRow.kategori || '').trim() === '') {
            targetRow.kategori = String(result.kategori || '');
          }
          if (result.satuan !== undefined && String(targetRow.satuan || '').trim() === '') {
            targetRow.satuan = String(result.satuan || '');
          }
        }
      });
    },

    handleDrop(event) {
      this.draggingFile = false;
      const files = event.dataTransfer?.files;
      if (!files || files.length === 0) {
        return;
      }

      if (this.$refs.excelInput && typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        this.$refs.excelInput.files = dt.files;
      }

      this.processExcelFile(files[0], this.$refs.excelInput || null);
    },

    async autoSubmitExcel(event) {
      const input = event.target;
      if (!input || !input.files || input.files.length === 0) {
        return;
      }

      await this.processExcelFile(input.files[0], input);
    },

    async processExcelFile(file, input = null) {
      if (!file) {
        return;
      }

      const lowerName = String(file.name || '').toLowerCase();
      if (!['.xlsx', '.xls', '.csv'].some((ext) => lowerName.endsWith(ext))) {
        this.errorMessage = 'File harus berformat .xlsx, .xls, atau .csv sesuai template resmi.';
        if (input) {
          input.value = '';
        }
        return;
      }

      this.errorMessage = '';
      this.successMessage = '';
      this.uploadingExcel = true;

      try {
        const csrfToken =
          document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const formData = new FormData();
        formData.append('file', file);

        const response = await fetch(this.excelUrl, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: formData,
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
          const firstFieldError = data?.errors ? Object.values(data.errors).flat()[0] : null;
          this.errorMessage =
            firstFieldError ||
            data?.message ||
            'File Excel tidak sesuai template atau gagal dibaca.';
          if (input) {
            input.value = '';
          }
          return;
        }

        const incomingRows = Array.isArray(data.rows) ? data.rows : [];
        this.rows =
          incomingRows.length > 0
            ? incomingRows.map((row, index) => normalizeIncomingRow(row, index))
            : Array.from({ length: DEFAULT_BLANK_ROWS }, (_, index) =>
                createBlankRow(index + 1),
              );
        this.summary = data.summary || null;
        this.loadedFileName = data.file_name || file.name;
        this.statusFilter = 'all';
        this.page = 1;
        if (incomingRows.length > 0) {
          this.showPasteFeedback(`${incomingRows.length} baris dimuat dari ${this.loadedFileName}.`);
          this.mobileStep = 3;
          this.mobileScreen = 'summary';
        }
      } catch {
        this.errorMessage = 'Gagal terhubung ke server saat membaca file Excel.';
        if (input) {
          input.value = '';
        }
      } finally {
        this.uploadingExcel = false;
      }
    },

    activeRow() {
      if (this.activeRowIndex === null || this.activeRowIndex < 0 || this.activeRowIndex >= this.rows.length) {
        return null;
      }
      return this.rows[this.activeRowIndex];
    },

    activeFilteredPosition() {
      if (this.activeRowIndex === null) {
        return -1;
      }
      return this.filteredEntries().findIndex((entry) => entry.index === this.activeRowIndex);
    },

    hasPrevRow() {
      return this.activeFilteredPosition() > 0;
    },

    hasNextRow() {
      const pos = this.activeFilteredPosition();
      const total = this.filteredEntries().length;
      return pos >= 0 && pos < total - 1;
    },

    openPrevRow() {
      const entries = this.filteredEntries();
      const pos = this.activeFilteredPosition();
      if (pos > 0) {
        this.activeRowIndex = entries[pos - 1].index;
      }
    },

    openNextRow() {
      const entries = this.filteredEntries();
      const pos = this.activeFilteredPosition();
      if (pos >= 0 && pos < entries.length - 1) {
        this.activeRowIndex = entries[pos + 1].index;
      }
    },

    saveAndNextRow() {
      if (this.hasNextRow()) {
        this.openNextRow();
        return;
      }
      this.closeRowEditor();
    },

    openRowEditor(index) {
      if (index < 0 || index >= this.rows.length) {
        return;
      }
      this.activeRowIndex = index;
      this.$dispatch('open-sheet', 'ssi-row-editor');
    },

    closeRowEditor() {
      this.$dispatch('close-sheet', 'ssi-row-editor');
      this.activeRowIndex = null;
    },

    removeActiveRow() {
      if (this.activeRowIndex === null) {
        return;
      }
      const idx = this.activeRowIndex;
      this.closeRowEditor();
      this.removeRow(idx);
    },

    async submitProcess(onlyValid = false) {
      this.errorMessage = '';
      this.successMessage = '';

      if (!this.tanggalAcuan) {
        this.errorMessage = 'Tanggal acuan wajib diisi sebelum menyimpan.';
        return;
      }

      const filled = this.nonBlankRows();
      if (filled.length === 0) {
        this.errorMessage = 'Isi atau tempel minimal satu baris barang pada tabel sebelum menyimpan.';
        return;
      }

      const hasPendingRows = this.rows.some(
        (row) => this.hasContent(row) && row.status === 'pending',
      );
      if (hasPendingRows) {
        await this.analyze();
      }

      let rowsToSave = filled;
      if (onlyValid) {
        const validIndexSet = new Set();
        this.rows.forEach((row, index) => {
          if (this.hasContent(row) && ['ok', 'new'].includes(row.status)) {
            validIndexSet.add(index + 1);
          }
        });
        rowsToSave = filled.filter((row) => validIndexSet.has(row.row));
        if (rowsToSave.length === 0) {
          this.errorMessage = 'Belum ada baris valid yang siap disimpan.';
          return;
        }
      } else {
        const notReadyRows = this.rows.filter(
          (row) => this.hasContent(row) && !['ok', 'new'].includes(row.status),
        );
        if (notReadyRows.length > 0) {
          this.errorMessage = `Masih ada ${notReadyRows.length} baris yang belum siap disimpan (Sudah Ada atau Perlu Diperbaiki). Perbaiki atau hapus baris tersebut terlebih dahulu.`;
          return;
        }
      }

      const normalizedRows = rowsToSave.map((row) => {
        const mapped = {
          row: row.row,
          kode_barang: row.kode_barang,
          nama_barang: row.nama_barang,
          qty: Number(row.qty),
          minimum_stok: row.minimum_stok === '' ? null : Number(row.minimum_stok),
          catatan: row.catatan === '' ? null : row.catatan,
        };
        if (row.kategori) {
          mapped.kategori = row.kategori;
        }
        if (row.satuan) {
          mapped.satuan = row.satuan;
        }
        if (this.includeHarga) {
          mapped.harga_satuan = row.harga_satuan === '' ? null : Number(row.harga_satuan);
        }
        if (this.includeLokasi) {
          mapped.lokasi = row.lokasi === '' ? null : row.lokasi;
        }
        return mapped;
      });

      this.submitting = true;
      try {
        const csrfToken =
          document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const response = await fetch(this.processUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({
            tanggal_acuan: this.tanggalAcuan,
            catatan_umum: this.catatanUmum || null,
            rows: normalizedRows,
          }),
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
          if (Array.isArray(data.rows)) {
            const rowIndexes = [];
            this.rows.forEach((row, index) => {
              if (this.hasContent(row)) {
                rowIndexes.push(index);
              }
            });
            this.applyAnalyzedRows(rowIndexes, data.rows);
            this.summary = data.summary || this.summary;
          }
          const firstFieldError = data?.errors ? Object.values(data.errors).flat()[0] : null;
          this.errorMessage =
            firstFieldError || data?.message || 'Gagal menyimpan data import stok awal Store.';
          return;
        }

        const successCount = Number(data?.success_count ?? normalizedRows.length);
        const createdCount = Number(data?.created_count ?? 0);
        this.successMessage =
          `Berhasil mengimpor ${successCount} stok awal barang Store` +
          (createdCount > 0 ? ` (${createdCount} barang baru dibuat otomatis)` : '') +
          '.';

        if (this.afterSaveUrl) {
          window.setTimeout(() => {
            window.location.assign(this.afterSaveUrl);
          }, 800);
        }
      } catch {
        this.errorMessage = 'Gagal terhubung ke server saat menyimpan stok awal Store.';
      } finally {
        this.submitting = false;
      }
    },
  };
}
