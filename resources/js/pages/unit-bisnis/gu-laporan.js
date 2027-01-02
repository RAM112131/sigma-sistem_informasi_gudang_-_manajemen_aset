export function createGuLaporanPage(config = {}) {
    return {
        loading: false,
        errorMessage: '',
        exportOpen: false,
        selectedRow: null,
        lastUrl: config.initialUrl || window.location.href,

        handleNavClick(event) {
            const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!link || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                return;
            }
            if (!link.matches('.laporan-tab, .gu-laporan-subtab')) {
                return;
            }
            const href = link.getAttribute('href');
            if (!href) {
                return;
            }
            event.preventDefault();
            this.navigate(link.href);
        },

        handleResultClick(event) {
            if (!window.matchMedia('(max-width: 1023px)').matches) {
                return;
            }
            const trigger = event.target instanceof Element
                ? event.target.closest('[data-gu-laporan-detail]')
                : null;
            if (!trigger) {
                return;
            }

            let payload = null;
            try {
                payload = JSON.parse(trigger.dataset.guLaporanDetail || 'null');
            } catch {
                payload = null;
            }
            if (!payload) {
                return;
            }

            event.preventDefault();
            this.selectedRow = payload;
            this.$dispatch('open-sheet', 'gu-laporan-row-detail');
        },

        openExportMenu() {
            if (window.matchMedia('(max-width: 1023px)').matches) {
                this.exportOpen = false;
                this.$dispatch('open-sheet', 'gu-laporan-export-sheet');
                return;
            }
            this.exportOpen = !this.exportOpen;
        },

        handlePeriodChange(event) {
            const input = event.target;
            if (!(input instanceof HTMLInputElement) || !input.form || !input.value) {
                return;
            }
            const url = new URL(input.form.action, window.location.origin);
            const params = new URLSearchParams(new FormData(input.form));
            params.set('period', input.value);
            url.search = params.toString();
            this.navigate(url.toString());
        },

        retry() {
            this.navigate(this.lastUrl || window.location.href);
        },

        navigate(targetUrl) {
            this.lastUrl = targetUrl;
            this.loading = true;
            this.errorMessage = '';
            this.exportOpen = false;

            if (window.Turbo && typeof window.Turbo.visit === 'function') {
                window.Turbo.visit(targetUrl, { action: 'advance' });
                return;
            }

            window.location.assign(targetUrl);
        },
    };
}
