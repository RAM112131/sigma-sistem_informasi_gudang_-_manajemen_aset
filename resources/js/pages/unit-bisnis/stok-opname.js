export function createStokOpnamePage(config = {}) {
  const initialRows = Array.isArray(config.rows)
    ? config.rows.map((row) => ({
        barang_id: Number(row.barang_id),
        saldoSistem: Number(row.saldo_sistem ?? 0),
        hpp: Number(row.hpp ?? 0),
        rawQty: row.raw_qty ?? '',
        initialRawQty: row.raw_qty ?? '',
        initialStatus: row.status || 'belum',
        catatan: row.catatan ?? '',
        initialCatatan: row.catatan ?? '',
        noteOpen: Boolean((row.catatan ?? '').trim() !== ''),
      }))
    : [];

  const baseMetrics = {
    total: Number(config.metrics?.total ?? 0),
    dihitung: Number(config.metrics?.dihitung ?? 0),
    belum: Number(config.metrics?.belum ?? 0),
    kurang: Number(config.metrics?.kurang ?? 0),
    lebih: Number(config.metrics?.lebih ?? 0),
  };

  return {
    rows: initialRows,
    baseMetrics,
    isEditable: Boolean(config.isEditable),

    parseDecimal(raw) {
      if (raw === null || raw === undefined) {
        return null;
      }

      let value = String(raw).trim().replace(/\s+/g, '');
      if (value === '') {
        return null;
      }

      const lastComma = value.lastIndexOf(',');
      const lastDot = value.lastIndexOf('.');

      if (lastComma !== -1 && lastDot !== -1) {
        if (lastComma > lastDot) {
          value = value.replace(/\./g, '').replace(',', '.');
        } else {
          value = value.replace(/,/g, '');
        }
      } else if (lastComma !== -1) {
        value = value.replace(',', '.');
      }

      if (!/^\d+(\.\d+)?$/.test(value)) {
        return Number.NaN;
      }

      const num = Number(value);
      return Number.isFinite(num) && num >= 0 ? num : Number.NaN;
    },

    formatQty(value) {
      if (value === null || value === undefined || Number.isNaN(value)) {
        return '—';
      }
      return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3,
      }).format(Number(value));
    },

    formatInputQty(value) {
      if (value === null || value === undefined || Number.isNaN(value)) {
        return '';
      }
      return String(Number(Number(value).toFixed(3))).replace('.', ',');
    },

    formatRupiah(value) {
      if (value === null || value === undefined || Number.isNaN(value)) {
        return '';
      }
      const rounded = Math.round(Number(value));
      const sign = rounded < 0 ? '-' : '';
      return `${sign}Rp ${new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
      }).format(Math.abs(rounded))}`;
    },

    canonicalQty(row) {
      const parsed = this.parseDecimal(row.rawQty);
      if (parsed === null) {
        return '';
      }
      if (Number.isNaN(parsed)) {
        return String(row.rawQty).trim();
      }
      return String(Number(parsed.toFixed(3)));
    },

    rowDiff(row) {
      const parsed = this.parseDecimal(row.rawQty);
      if (parsed === null || Number.isNaN(parsed)) {
        return null;
      }
      const diff = Number((parsed - row.saldoSistem).toFixed(4));
      return Math.abs(diff) < 0.0001 ? 0 : diff;
    },

    rowDiffValue(row) {
      const diff = this.rowDiff(row);
      if (diff === null) {
        return null;
      }
      return Number((diff * row.hpp).toFixed(2));
    },

    rowStatus(row) {
      const parsed = this.parseDecimal(row.rawQty);
      if (parsed === null) {
        return 'belum';
      }
      if (Number.isNaN(parsed)) {
        return 'invalid';
      }
      const diff = parsed - row.saldoSistem;
      if (Math.abs(diff) < 0.0001) {
        return 'sesuai';
      }
      return diff < 0 ? 'kurang' : 'lebih';
    },

    rowStatusLabel(row) {
      const status = this.rowStatus(row);
      if (status === 'sesuai') return 'Sesuai';
      if (status === 'kurang') return 'Kurang';
      if (status === 'lebih') return 'Lebih';
      if (status === 'invalid') return 'Cek angka';
      return 'Belum';
    },

    rowStatusClass(row) {
      const status = this.rowStatus(row);
      if (status === 'sesuai') return 'is-ok';
      if (status === 'kurang' || status === 'invalid') return 'is-danger';
      if (status === 'lebih') return 'is-warning';
      return 'is-neutral';
    },

    setMatch(index) {
      if (!this.isEditable || !this.rows[index]) {
        return;
      }
      this.rows[index].rawQty = this.formatInputQty(this.rows[index].saldoSistem);
    },

    toggleNote(index) {
      if (!this.rows[index]) {
        return;
      }
      this.rows[index].noteOpen = !this.rows[index].noteOpen;
    },

    needsReason(row) {
      const diff = this.rowDiff(row);
      return diff !== null && diff !== 0;
    },

    missingReason(row) {
      return this.needsReason(row) && String(row?.catatan ?? '').trim() === '';
    },

    shouldShowNote(row) {
      if (!row) {
        return false;
      }
      return Boolean(
        row.noteOpen || this.needsReason(row) || String(row.catatan ?? '').trim() !== '',
      );
    },

    get liveMetrics() {
      let dihitung = this.baseMetrics.dihitung;
      let belum = this.baseMetrics.belum;
      let kurang = this.baseMetrics.kurang;
      let lebih = this.baseMetrics.lebih;

      for (const row of this.rows) {
        const before = row.initialStatus;
        const after = this.rowStatus(row);
        if (before === after || after === 'invalid') {
          continue;
        }

        if (before === 'belum') {
          belum--;
          dihitung++;
        } else if (before === 'kurang') {
          kurang--;
        } else if (before === 'lebih') {
          lebih--;
        }

        if (after === 'belum') {
          belum++;
          dihitung--;
        } else if (after === 'kurang') {
          kurang++;
        } else if (after === 'lebih') {
          lebih++;
        }
      }

      return {
        total: this.baseMetrics.total,
        dihitung: Math.max(0, dihitung),
        belum: Math.max(0, belum),
        kurang: Math.max(0, kurang),
        lebih: Math.max(0, lebih),
      };
    },

    get hasUnsavedChanges() {
      return this.rows.some(
        (row) => row.rawQty !== row.initialRawQty || row.catatan !== row.initialCatatan,
      );
    },

    get hasInvalidQty() {
      return this.rows.some((row) => this.rowStatus(row) === 'invalid');
    },
  };
}

export function createStokOpnameReviewItem(config = {}) {
  return {
    open: Boolean(config.open),
    url: String(config.url || ''),
    isPending: Boolean(config.isPending),
    loaded: false,
    loading: false,
    error: '',
    search: '',
    scope: config.defaultScope === 'semua' ? 'semua' : 'selisih',
    rows: [],
    meta: {
      current_page: 1,
      last_page: 1,
      total: 0,
      from: 0,
      to: 0,
      per_page: 25,
    },

    init() {
      if (this.open) {
        this.load(1);
      }
    },

    toggle() {
      this.open = !this.open;
      if (this.open && !this.loaded) {
        this.load(1);
      }
    },

    async load(page = 1) {
      if (!this.url) {
        return;
      }
      this.loading = true;
      this.error = '';

      try {
        const params = new URLSearchParams({
          page: String(page),
          per_page: '25',
          scope: this.scope,
        });
        const q = this.search.trim();
        if (q !== '') {
          params.set('q', q);
        }

        const response = await fetch(`${this.url}?${params.toString()}`, {
          headers: { Accept: 'application/json' },
        });
        if (!response.ok) {
          throw new Error('Gagal memuat detail barang opname.');
        }

        const data = await response.json();
        this.rows = Array.isArray(data.rows) ? data.rows : [];
        if (data.meta) {
          this.meta = data.meta;
        }
        this.loaded = true;
      } catch (err) {
        this.error = err instanceof Error ? err.message : 'Gagal memuat data.';
      } finally {
        this.loading = false;
      }
    },

    formatQty(value) {
      if (value === null || value === undefined || Number.isNaN(Number(value))) {
        return '—';
      }
      return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 3,
      }).format(Number(value));
    },
  };
}
