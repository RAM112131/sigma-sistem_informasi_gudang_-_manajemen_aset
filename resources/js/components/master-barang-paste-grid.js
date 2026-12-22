const GRID_FIELDS = ['kode_barang', 'nama_barang', 'kategori', 'satuan', 'deskripsi'];
const DEFAULT_BLANK_ROWS = 5;
const PAGE_SIZE = 50;

function createBlankRow(line = 1) {
  return {
    line,
    kode_barang: '',
    nama_barang: '',
    kategori: '',
    satuan: '',
    deskripsi: '',
    status: 'pending',
    status_label: 'Belum diperiksa',
    issues: [],
    preparation_notes: [],
  };
}

function normalizeIncomingRow(row, index) {
  return {
    line: Number(row?.line) || index + 1,
    kode_barang: String(row?.kode_barang ?? ''),
    nama_barang: String(row?.nama_barang ?? ''),
    kategori: String(row?.kategori ?? ''),
    satuan: String(row?.satuan ?? ''),
    deskripsi: String(row?.deskripsi ?? ''),
    status: String(row?.status || 'pending'),
    status_label: String(row?.status_label || 'Belum diperiksa'),
    issues: Array.isArray(row?.issues) ? row.issues : [],
    preparation_notes: Array.isArray(row?.preparation_notes)
      ? row.preparation_notes
      : [],
  };
}

function isHeaderPasteRow(cells) {
  const joined = cells.map((cell) => String(cell || '').trim().toLowerCase()).join('|');
  return (
    joined.includes('kode') &&
    joined.includes('nama') &&
    (joined.includes('kategori') || joined.includes('satuan'))
  );
}

export function createMasterBarangPasteGrid(config = {}) {
  return {
    excelUrl: config.excelUrl || '',
    analyzeUrl: config.analyzeUrl || '',
    isSuperAdmin: Boolean(config.isSuperAdmin),
    previewToken: config.previewToken || '',
    loadedFileName: config.loadedFileName || '',
    selectedUnitIds: Array.isArray(config.initialUnitIds)
      ? config.initialUnitIds.map((id) => String(id))
      : [],
    rows: [],
    summary: config.initialSummary || null,
    statusFilter: 'all',
    page: 1,
    pageSize: PAGE_SIZE,
    analyzing: false,
    uploadingExcel: false,
    draggingFile: false,
    errorMessage: '',
    activeNote: null,
    activeRowIndex: null,
    bulkPasteText: '',
    bulkPasteError: '',
    debounceTimer: null,
    abortController: null,

    init() {
      const incoming = Array.isArray(config.initialRows) ? config.initialRows : [];
      if (incoming.length > 0) {
        this.rows = incoming.map((row, index) => normalizeIncomingRow(row, index));
      } else {
        this.rows = Array.from({ length: DEFAULT_BLANK_ROWS }, (_, index) =>
          createBlankRow(index + 1),
        );
      }

      this.$watch('selectedUnitIds', () => {
        if (this.nonBlankRows().length > 0) {
          this.scheduleAnalyze(150);
        }
      });
    },

    destroy() {
      if (this.debounceTimer) {
        clearTimeout(this.debounceTimer);
        this.debounceTimer = null;
      }
      if (this.abortController) {
        this.abortController.abort();
        this.abortController = null;
      }
    },

    hasContent(row) {
      return (
        String(row.kode_barang || '').trim() !== '' ||
        String(row.nama_barang || '').trim() !== '' ||
        String(row.kategori || '').trim() !== '' ||
        String(row.satuan || '').trim() !== '' ||
        String(row.deskripsi || '').trim() !== ''
      );
    },

    rowNotes(row) {
      if (!row) {
        return [];
      }
      return [
        ...(Array.isArray(row.issues) ? row.issues : []),
        ...(Array.isArray(row.preparation_notes) ? row.preparation_notes : []),
      ];
    },

    hasRowNotes(row) {
      return this.rowNotes(row).length > 0;
    },

    noteTone(row) {
      if (Array.isArray(row?.issues) && row.issues.length > 0) {
        return 'is-error';
      }
      if (row?.status === 'registered') {
        return 'is-warn';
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
      const left = Math.max(12, Math.min(rect.right - popoverWidth, viewportWidth - popoverWidth - 12));
      const openAbove = rect.bottom + 150 > window.innerHeight && rect.top > 150;

      this.activeNote = {
        rowIndex,
        pinned: Boolean(pinned) || window.innerWidth < 768,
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
        result.push({
          line: index + 1,
          kode_barang: String(row.kode_barang || '').trim(),
          nama_barang: String(row.nama_barang || '').trim(),
          kategori: String(row.kategori || '').trim(),
          satuan: String(row.satuan || '').trim(),
          deskripsi: String(row.deskripsi || '').trim(),
        });
      });
      return result;
    },

    filterCount(group) {
      if (group === 'all') {
        return this.rows.length;
      }
      if (group === 'valid') {
        return this.rows.filter((row) => row.status === 'new' || row.status === 'reused').length;
      }
      if (group === 'registered') {
        return this.rows.filter((row) => row.status === 'registered').length;
      }
      if (group === 'fix') {
        return this.rows.filter((row) => ['duplicate', 'conflict', 'invalid'].includes(row.status)).length;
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
      if (this.statusFilter === 'all') {
        return mapped;
      }
      if (this.statusFilter === 'valid') {
        return mapped.filter(({ row }) => row.status === 'new' || row.status === 'reused');
      }
      if (this.statusFilter === 'registered') {
        return mapped.filter(({ row }) => row.status === 'registered');
      }
      if (this.statusFilter === 'fix') {
        return mapped.filter(({ row }) => ['duplicate', 'conflict', 'invalid'].includes(row.status));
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
        row.line = idx + 1;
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
      this.previewToken = '';
      this.loadedFileName = '';
      this.page = 1;
      this.errorMessage = '';

      if (this.$refs.excelInput) {
        this.$refs.excelInput.value = '';
      }

      const url = new URL(window.location.href);
      if (url.searchParams.has('import_token')) {
        url.searchParams.delete('import_token');
        window.history.replaceState({}, '', url.toString());
      }
    },

    markRowDirty(index) {
      const row = this.rows[index];
      if (!row) {
        return;
      }
      this.hideNote(true);
      row.status = 'pending';
      row.status_label = this.hasContent(row) ? 'Belum diperiksa' : 'Belum diperiksa';
      row.issues = [];
      row.preparation_notes = [];
      this.errorMessage = '';
      this.scheduleAnalyze(650);
    },

    applyPastedText(rawText, rowIndex = 0, colIndex = 0) {
      let pastedLines = String(rawText || '').split(/\r\n|\n|\r/);
      while (pastedLines.length > 0 && pastedLines[pastedLines.length - 1].trim() === '') {
        pastedLines.pop();
      }
      pastedLines = pastedLines.filter((line) => line.trim() !== '');
      if (pastedLines.length === 0) {
        return 0;
      }

      const delimiter = pastedLines.some((line) => line.includes('\t'))
        ? '\t'
        : pastedLines.some((line) => line.includes(';'))
          ? ';'
          : '\t';

      let matrix = pastedLines.map((line) => line.split(delimiter));
      if (matrix.length > 1 && isHeaderPasteRow(matrix[0])) {
        matrix = matrix.slice(1);
      }

      matrix.forEach((cells, offset) => {
        const targetIndex = rowIndex + offset;
        while (this.rows.length <= targetIndex) {
          this.rows.push(createBlankRow(this.rows.length + 1));
        }

        const targetRow = this.rows[targetIndex];
        cells.forEach((cellValue, cellOffset) => {
          const field = GRID_FIELDS[colIndex + cellOffset];
          if (field) {
            targetRow[field] = String(cellValue || '').trim();
          }
        });
        targetRow.status = 'pending';
        targetRow.status_label = 'Belum diperiksa';
        targetRow.issues = [];
        targetRow.preparation_notes = [];
      });

      this.page = Math.floor(rowIndex / this.pageSize) + 1;
      this.errorMessage = '';
      this.analyze();
      return matrix.length;
    },

    handlePaste(event, rowIndex, colIndex) {
      const rawText = event.clipboardData?.getData('text/plain') || '';
      if (!rawText.includes('\t') && !rawText.includes('\n') && !rawText.includes('\r')) {
        return;
      }

      event.preventDefault();
      this.applyPastedText(rawText, rowIndex, colIndex);
    },

    handleSheetPaste(event, colIndex) {
      const rawText = event.clipboardData?.getData('text/plain') || '';
      if (!rawText.includes('\t') && !rawText.includes('\n') && !rawText.includes('\r')) {
        return;
      }
      if (this.activeRowIndex === null) {
        return;
      }

      event.preventDefault();
      const targetIndex = this.activeRowIndex;
      this.closeRowEditor();
      this.applyPastedText(rawText, targetIndex, colIndex);
    },

    handleInlineBulkPaste(event) {
      const rawText = event.clipboardData?.getData('text/plain') || '';
      if (rawText.trim() === '') {
        return;
      }

      event.preventDefault();
      let startIndex = 0;
      const lastFilled = this.rows.reduce(
        (acc, row, idx) => (this.hasContent(row) ? idx : acc),
        -1,
      );
      if (lastFilled >= 0) {
        startIndex = lastFilled + 1;
      }

      const added = this.applyPastedText(rawText, startIndex, 0);
      if (added === 0) {
        this.bulkPasteError = 'Tidak ada baris valid yang dapat dibaca.';
        return;
      }

      this.bulkPasteText = '';
      this.bulkPasteError = '';
      if (event.target) {
        event.target.value = '';
      }
    },

    bulkPasteLineCount() {
      return String(this.bulkPasteText || '')
        .split(/\r\n|\n|\r/)
        .filter((line) => line.trim() !== '').length;
    },

    openBulkPaste() {
      this.bulkPasteError = '';
      this.$dispatch('open-sheet', 'mbi-bulk-paste');
      this.$nextTick(() => {
        this.$refs.bulkPasteInput?.focus();
      });
    },

    closeBulkPaste() {
      this.$dispatch('close-sheet', 'mbi-bulk-paste');
      this.bulkPasteError = '';
    },

    applyBulkPaste() {
      const text = String(this.bulkPasteText || '').trim();
      if (text === '') {
        this.bulkPasteError = 'Tempel data dari Excel / Google Sheets terlebih dahulu.';
        return;
      }

      let startIndex = 0;
      const lastFilled = this.rows.reduce(
        (acc, row, idx) => (this.hasContent(row) ? idx : acc),
        -1,
      );
      if (lastFilled >= 0) {
        startIndex = lastFilled + 1;
      }

      const added = this.applyPastedText(text, startIndex, 0);
      if (added === 0) {
        this.bulkPasteError = 'Tidak ada baris valid yang dapat dibaca.';
        return;
      }

      this.bulkPasteText = '';
      this.bulkPasteError = '';
      this.closeBulkPaste();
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
          row.issues = [];
          row.preparation_notes = [];
          return;
        }
        rowIndexes.push(index);
        payload.push({
          line: index + 1,
          kode_barang: String(row.kode_barang || '').trim(),
          nama_barang: String(row.nama_barang || '').trim(),
          kategori: String(row.kategori || '').trim(),
          satuan: String(row.satuan || '').trim(),
          deskripsi: String(row.deskripsi || '').trim(),
        });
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

      try {
        const csrfToken =
          document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const response = await fetch(this.analyzeUrl, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
          },
          body: JSON.stringify({ rows: payload, unit_bisnis_ids: this.selectedUnitIds }),
          signal: this.abortController.signal,
        });

        if (!response.ok) {
          this.errorMessage = 'Gagal memeriksa data. Periksa kembali isian atau coba lagi.';
          return;
        }

        const data = await response.json();
        const analyzedRows = Array.isArray(data.rows) ? data.rows : [];
        rowIndexes.forEach((gridIndex, resultOffset) => {
          const result = analyzedRows[resultOffset];
          const targetRow = this.rows[gridIndex];
          if (result && targetRow) {
            targetRow.status = String(result.status || 'pending');
            targetRow.status_label = String(result.status_label || 'Belum diperiksa');
            targetRow.issues = Array.isArray(result.issues) ? result.issues : [];
            targetRow.preparation_notes = Array.isArray(result.preparation_notes)
              ? result.preparation_notes
              : [];
          }
        });

        this.summary = data.summary || null;
      } catch (error) {
        if (error?.name !== 'AbortError') {
          this.errorMessage = 'Gagal terhubung ke server saat memeriksa data.';
        }
      } finally {
        this.analyzing = false;
      }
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

      if (!String(file.name || '').toLowerCase().endsWith('.xlsx')) {
        this.errorMessage = 'File harus berformat Excel .xlsx sesuai template resmi.';
        if (input) {
          input.value = '';
        }
        return;
      }

      if (!this.excelUrl) {
        input?.form?.submit();
        return;
      }

      this.errorMessage = '';
      this.uploadingExcel = true;

      try {
        const csrfToken =
          document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const formData = new FormData();
        formData.append('file', file);
        this.selectedUnitIds.forEach((id) => {
          formData.append('unit_bisnis_ids[]', id);
        });

        const response = await fetch(this.excelUrl, {
          method: 'POST',
          headers: {
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken,
            'X-Import-Preview': '1',
          },
          body: formData,
        });

        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
          const firstFieldError = data?.errors
            ? Object.values(data.errors).flat()[0]
            : null;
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
        this.previewToken = data.token || '';
        this.loadedFileName = data.file_name || file.name;
        this.page = 1;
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

    openRowEditor(index) {
      if (index < 0 || index >= this.rows.length) {
        return;
      }
      this.activeRowIndex = index;
      this.$dispatch('open-sheet', 'mbi-row-editor');
    },

    closeRowEditor() {
      this.$dispatch('close-sheet', 'mbi-row-editor');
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

    submitConfirm(event) {
      const filled = this.nonBlankRows();
      if (filled.length === 0) {
        event.preventDefault();
        this.errorMessage = 'Isi atau tempel minimal satu baris barang pada tabel sebelum menyimpan.';
        return;
      }

      const notReadyRows = this.rows.filter(
        (row) => this.hasContent(row) && !['new', 'reused', 'pending'].includes(row.status),
      );
      if (notReadyRows.length > 0) {
        event.preventDefault();
        this.errorMessage = `Masih ada ${notReadyRows.length} baris yang belum siap disimpan (duplikat, barang sudah ada, bentrok, atau belum lengkap). Perbaiki atau hapus baris tersebut terlebih dahulu.`;
        return;
      }

      if (this.isSuperAdmin && this.selectedUnitIds.length === 0) {
        event.preventDefault();
        this.errorMessage = 'Super Admin wajib memilih minimal satu Unit Bisnis sebelum menyimpan.';
        return;
      }

      if (this.$refs.rowsJsonInput) {
        this.$refs.rowsJsonInput.value = JSON.stringify(filled);
      }
    },
  };
}
