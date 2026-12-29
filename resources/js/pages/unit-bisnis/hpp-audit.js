export function createHppAuditPage() {
  return {
    selectedHistory: null,
    _onKeydown: null,
    _onBeforeCache: null,

    init() {
      this._onKeydown = (event) => {
        if (event.key === 'Escape' && this.selectedHistory !== null) {
          this.closeDetail();
        }
      };
      this._onBeforeCache = () => {
        this.selectedHistory = null;
      };

      document.addEventListener('keydown', this._onKeydown);
      document.addEventListener('turbo:before-cache', this._onBeforeCache);
    },

    destroy() {
      if (this._onKeydown) {
        document.removeEventListener('keydown', this._onKeydown);
        this._onKeydown = null;
      }
      if (this._onBeforeCache) {
        document.removeEventListener('turbo:before-cache', this._onBeforeCache);
        this._onBeforeCache = null;
      }
    },

    openDetail(payload) {
      if (!payload || typeof payload !== 'object') {
        return;
      }
      this.selectedHistory = payload;
      this.$nextTick(() => {
        const closeBtn = this.$refs.detailCloseBtn;
        if (closeBtn && typeof closeBtn.focus === 'function') {
          closeBtn.focus();
        }
      });
    },

    closeDetail() {
      this.selectedHistory = null;
    },

    formatQty(value) {
      const num = Number(value ?? 0);
      if (!Number.isFinite(num)) {
        return '0';
      }
      return new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 4,
      }).format(num);
    },

    formatMoney(value, decimals = 0) {
      if (value === null || value === undefined || value === '') {
        return '—';
      }
      const num = Number(value);
      if (!Number.isFinite(num)) {
        return '—';
      }
      return `Rp ${new Intl.NumberFormat('id-ID', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals,
      }).format(num)}`;
    },

    hasKoreksi(history) {
      if (!history || !history.koreksi) {
        return false;
      }
      return (
        Math.abs(Number(history.koreksi.qty ?? 0)) > 0.0001 ||
        Math.abs(Number(history.koreksi.nilai ?? 0)) > 0.01 ||
        (Array.isArray(history.koreksi.rincian) && history.koreksi.rincian.length > 0)
      );
    },

    hasOpname(history) {
      return Boolean(history && history.opname && history.opname.fisik !== null);
    },
  };
}
