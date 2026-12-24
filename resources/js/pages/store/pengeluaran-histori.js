export function createHistoriPengeluaranApp({ docsMap = {}, detailMap = {}, autoPrintNomor = null } = {}) {
    return {
        selectedDoc: null,
        docsMap,
        detailMap,
        noticeError: '',

        init() {
            if (autoPrintNomor) {
                this.$nextTick(() => {
                    setTimeout(() => {
                        this.printSuratJalan(autoPrintNomor);
                    }, 300);
                });
            }
        },

        formatNumber(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(Number(value) || 0);
        },

        formatRupiah(value) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(value) || 0));
        },

        openDetail(nomorKeluar) {
            this.noticeError = '';
            const detail = this.detailMap[nomorKeluar] || null;
            if (!detail) {
                this.noticeError = `Detail dokumen ${nomorKeluar} tidak tersedia.`;
                return;
            }
            this.selectedDoc = detail;
            this.$dispatch('open-sheet', 'store-pengeluaran-detail');
        },

        printSuratJalan(nomorKeluar) {
            this.noticeError = '';
            const doc = this.docsMap[nomorKeluar];
            if (!doc) {
                this.noticeError = `Data dokumen ${nomorKeluar} tidak ditemukan atau belum diposting.`;
                return;
            }
            if (typeof window.printSuratJalanDirect !== 'function') {
                this.noticeError = 'Fungsi cetak surat jalan belum siap. Silakan muat ulang halaman.';
                return;
            }
            window.printSuratJalanDirect(doc);
        },
    };
}
