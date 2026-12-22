export function createStoreDashboard({ defaultTab = 'kritis' } = {}) {
    return {
        activeTab: defaultTab,
        selectedStok: null,
        selectedPengeluaran: null,

        switchTab(tab) {
            this.activeTab = tab;
        },

        isDesktop() {
            return window.matchMedia('(min-width: 1024px)').matches;
        },

        handleResize() {
            if (this.isDesktop()) {
                this.$dispatch('close-sheet', 'store-stok-detail');
                this.$dispatch('close-sheet', 'store-pengeluaran-detail');
            }
        },

        openStokDetail(payload) {
            if (this.isDesktop()) {
                return;
            }
            this.selectedStok = payload;
            this.$dispatch('open-sheet', 'store-stok-detail');
        },

        openPengeluaranDetail(payload) {
            if (this.isDesktop()) {
                return;
            }
            this.selectedPengeluaran = payload;
            this.$dispatch('open-sheet', 'store-pengeluaran-detail');
        },

        stockPercent(item) {
            if (!item) {
                return 0;
            }
            const min = Number(item.minimum_stok || 0);
            const qty = Number(item.stok_aktual || 0);
            if (min <= 0) {
                return 0;
            }
            return Math.min(100, Math.max(4, Math.round((qty / min) * 100)));
        },
    };
}
