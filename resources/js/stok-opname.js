export function createStocktakeRow(initialQuantity, systemQuantity, unitPrice, unit, initialNote, snapshotFresh) {
  return {
    quantity: initialQuantity,
    savedQuantity: initialQuantity,
    systemQuantity,
    unitPrice,
    unit,
    note: initialNote,
    snapshotFresh,
    showNote: false,
    get difference() {
      if (!this.snapshotFresh || this.quantity === '') {
        return null;
      }

      return Math.round((Number(this.quantity) - this.systemQuantity) * 1000) / 1000;
    },
    get status() {
      if (this.difference === null) {
        return 'belum';
      }
      if (this.difference < 0) {
        return 'kurang';
      }
      if (this.difference > 0) {
        return 'lebih';
      }

      return 'sesuai';
    },
    get isSaved() {
      return this.snapshotFresh && this.quantity !== '' && this.quantity === this.savedQuantity;
    },
    get statusBadgeClass() {
      return {
        kurang: 'is-short',
        lebih: 'is-over',
        sesuai: 'is-match',
        belum: 'is-pending',
      }[this.status];
    },
    get statusTextClass() {
      return {
        kurang: 'is-negative',
        lebih: 'is-positive',
        sesuai: 'is-match',
        belum: 'is-muted',
      }[this.status];
    },
    get differenceClass() {
      if (this.difference < 0) {
        return 'is-negative';
      }
      if (this.difference > 0) {
        return 'is-positive';
      }

      return 'is-match';
    },
    formatQuantity(value) {
      return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(value);
    },
    formatMoney(value) {
      const amount = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(Math.abs(value));

      return `${value < 0 ? '-Rp ' : '+Rp '}${amount}`;
    },
  };
}
