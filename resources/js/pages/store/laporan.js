export function createStoreLaporanPage({
    periode = '',
    laporanAktif = 'persediaan',
    tanggalAktif = null,
    hanyaPerluRestock = false,
    daftarLaporan = [],
    urls = {},
    defaultPeriode = '',
    defaultDay = 1,
} = {}) {
    return {
        periode,
        laporanAktif,
        tanggalAktif,
        jumlahHariAktif: 31,
        jumlahDataAktif: 0,
        hanyaPerluRestock,
        daftarLaporan,
        sedangMemuat: true,
        htmlReview: '',
        pesanError: '',
        nomorPermintaanPreview: 0,
        previewSearch: '',
        previewPage: 1,
        previewPageSize: 8,
        selectedRow: null,
        exportOpen: false,
        exportProses: false,
        exportPesan: '',
        exportGagal: false,
        permintaanController: null,
        urls,

        init() {
            this.muatReview(this.laporanAktif, this.tanggalAktif);
        },

        tanggalDefault() {
            return this.periode === defaultPeriode ? Number(defaultDay) : 1;
        },

        namaLaporan(jenis) {
            const laporan = this.daftarLaporan.find((item) => item.jenis === jenis);
            return laporan ? `Laporan ${laporan.nama} Store` : 'Laporan Store';
        },

        async toggleLaporan(jenis) {
            if (this.laporanAktif === jenis) {
                return;
            }

            this.laporanAktif = jenis;
            this.tanggalAktif = null;
            this.previewSearch = '';
            if (jenis !== 'persediaan') {
                this.hanyaPerluRestock = false;
            }
            this.muatReview(jenis);
        },

        async muatReview(jenis, tanggal = null) {
            const nomorPermintaan = ++this.nomorPermintaanPreview;
            this.permintaanController?.abort();
            this.permintaanController = new AbortController();
            this.sedangMemuat = true;
            this.pesanError = '';
            this.previewSearch = '';
            this.previewPage = 1;

            const url = new URL(this.urls[jenis], window.location.origin);
            url.searchParams.set('periode', this.periode);
            const tanggalReview = Number(tanggal ?? this.tanggalAktif ?? this.tanggalDefault());
            url.searchParams.set('tanggal', tanggalReview);
            if (jenis === 'persediaan' && this.hanyaPerluRestock) {
                url.searchParams.set('hanya_perlu_restock', '1');
            }

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: this.permintaanController.signal,
                });
                if (!response.ok) {
                    throw new Error(`Pratinjau laporan gagal dimuat (HTTP ${response.status}).`);
                }

                const html = await response.text();
                if (nomorPermintaan !== this.nomorPermintaanPreview || this.laporanAktif !== jenis) {
                    return;
                }
                if (!html.includes('data-laporan-preview')) {
                    throw new Error('Respons pratinjau tidak sesuai. Muat ulang halaman dan coba lagi.');
                }

                this.htmlReview = html;
                this.tanggalAktif = tanggalReview;
                this.sinkronQueryString();
                this.$nextTick(() => {
                    const previewEl = this.$refs.previewContent?.querySelector('[data-laporan-preview]');
                    if (previewEl) {
                        this.jumlahHariAktif = Number(previewEl.dataset.jumlahHari || 31);
                        this.jumlahDataAktif = Number(previewEl.dataset.jumlahData || 0);
                    }
                    this.gulirTabTanggalAktif();
                });
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                if (nomorPermintaan === this.nomorPermintaanPreview && this.laporanAktif === jenis) {
                    this.pesanError = error.message || 'Pratinjau laporan gagal dimuat. Silakan coba lagi.';
                }
            } finally {
                if (nomorPermintaan === this.nomorPermintaanPreview) {
                    this.sedangMemuat = false;
                    this.permintaanController = null;
                }
            }
        },

        gulirTabTanggalAktif() {
            const active = this.$refs.previewContent?.querySelector('.laporan-sheet-tab.is-active');
            const nav = active?.closest('.laporan-sheet-tabs');
            if (active && nav) {
                nav.scrollLeft = Math.max(0, active.offsetLeft - nav.clientWidth / 2 + active.offsetWidth / 2);
            }
        },

        geserTanggal(delta) {
            const current = Number(this.tanggalAktif ?? this.tanggalDefault());
            const next = Math.max(1, Math.min(this.jumlahHariAktif || 31, current + delta));
            if (next !== current) {
                this.muatReview(this.laporanAktif, next);
            }
        },

        ubahPeriode() {
            this.tanggalAktif = null;
            this.previewSearch = '';
            this.muatReview(this.laporanAktif);
        },

        ubahFilterRestock() {
            if (this.laporanAktif === 'persediaan') {
                this.muatReview(this.laporanAktif, this.tanggalAktif);
            }
        },

        sinkronQueryString() {
            const params = new URLSearchParams(window.location.search);
            params.set('periode', this.periode);
            params.set('jenis', this.laporanAktif);
            if (this.tanggalAktif) {
                params.set('tanggal', String(this.tanggalAktif));
            } else {
                params.delete('tanggal');
            }
            if (this.hanyaPerluRestock && this.laporanAktif === 'persediaan') {
                params.set('hanya_perlu_restock', '1');
            } else {
                params.delete('hanya_perlu_restock');
            }
            window.history.replaceState({}, '', `${window.location.pathname}?${params.toString()}`);
        },

        navigasiReview(event) {
            const target = event.target instanceof Element ? event.target : null;
            const tableScrollButton = target?.closest('[data-table-scroll]');
            if (tableScrollButton) {
                event.preventDefault();
                event.stopPropagation();
                const scrollContainer = tableScrollButton
                    .closest('.laporan-desktop-table')
                    ?.querySelector('.laporan-table-scroll');
                const direction = tableScrollButton.dataset.tableScroll === 'left' ? -1 : 1;
                scrollContainer?.scrollBy({
                    left: direction * Math.max(260, scrollContainer.clientWidth * 0.7),
                    behavior: 'smooth',
                });
                return;
            }

            const prevBtn = target?.closest('[data-review-prev]');
            if (prevBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.geserTanggal(-1);
                return;
            }

            const nextBtn = target?.closest('[data-review-next]');
            if (nextBtn) {
                event.preventDefault();
                event.stopPropagation();
                this.geserTanggal(1);
                return;
            }

            const detailBtn = target?.closest('[data-laporan-detail]');
            if (detailBtn) {
                event.preventDefault();
                event.stopPropagation();
                if (!window.matchMedia('(max-width: 1023px)').matches) {
                    return;
                }
                try {
                    const payload = JSON.parse(detailBtn.dataset.laporanDetail || 'null');
                    if (payload) {
                        this.openRowDetail(payload);
                    }
                } catch {
                    this.selectedRow = null;
                }
                return;
            }

            const tab = target?.closest('[data-review-tanggal]');
            if (!tab) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            this.muatReview(this.laporanAktif, Number(tab.dataset.reviewTanggal));
        },

        cardMatches(searchText = '') {
            const q = String(this.previewSearch || '').trim().toLocaleLowerCase();
            if (q === '') {
                return true;
            }
            return String(searchText || '').toLocaleLowerCase().includes(q);
        },

        previewCardCount() {
            return this.$refs.previewContent?.querySelectorAll('[data-preview-search-text]').length || 0;
        },

        previewPageCount() {
            return Math.max(1, Math.ceil(this.previewCardCount() / this.previewPageSize));
        },

        previewPageStart() {
            return Math.min((this.previewPage - 1) * this.previewPageSize + 1, this.previewCardCount());
        },

        previewPageEnd() {
            return Math.min(this.previewPage * this.previewPageSize, this.previewCardCount());
        },

        previewCardVisible(searchText = '', index = 0) {
            if (!this.cardMatches(searchText)) {
                return false;
            }

            if (String(this.previewSearch || '').trim() !== '') {
                return true;
            }

            const first = (this.previewPage - 1) * this.previewPageSize;

            return index >= first && index < first + this.previewPageSize;
        },

        changePreviewPage(delta) {
            const next = this.previewPage + delta;
            this.previewPage = Math.max(1, Math.min(this.previewPageCount(), next));
            this.$nextTick(() => this.$refs.previewContent?.querySelector('.laporan-mobile-list')?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            }));
        },

        visibleCardCount() {
            const cards = this.$refs.previewContent?.querySelectorAll('[data-preview-search-text]');
            if (!cards || cards.length === 0) {
                return 0;
            }
            let count = 0;
            cards.forEach((card) => {
                if (this.cardMatches(card.dataset.previewSearchText)) {
                    count++;
                }
            });
            return count;
        },

        resetPreviewSearch() {
            this.previewSearch = '';
            this.previewPage = 1;
        },

        openRowDetail(payload) {
            this.selectedRow = payload;
            this.$dispatch('open-sheet', 'laporan-row-detail');
        },

        openExportMenu() {
            if (this.exportProses) {
                return;
            }
            if (window.matchMedia('(max-width: 1023px)').matches) {
                this.$dispatch('open-sheet', 'laporan-export-sheet');
                return;
            }
            this.exportOpen = !this.exportOpen;
        },

        async exportLaporan(jenis) {
            if (this.exportProses) {
                return;
            }

            const jenisTarget = jenis === 'semua' ? 'semua' : jenis || this.laporanAktif;
            let url;
            let filename;
            if (jenisTarget === 'semua') {
                url = new URL(
                    this.urls.exportSemua.replace('__PERIODE__', encodeURIComponent(this.periode)),
                    window.location.origin,
                );
                url.searchParams.set('periode', this.periode);
                if (this.hanyaPerluRestock) {
                    url.searchParams.set('hanya_perlu_restock', '1');
                }
                filename = `laporan-store-${this.periode}.xlsx`;
            } else {
                url = new URL(
                    this.urls.exportJenis
                        .replace('__JENIS__', encodeURIComponent(jenisTarget))
                        .replace('__PERIODE__', encodeURIComponent(this.periode)),
                    window.location.origin,
                );
                url.searchParams.set('periode', this.periode);
                if (jenisTarget === 'persediaan' && this.hanyaPerluRestock) {
                    url.searchParams.set('hanya_perlu_restock', '1');
                }
                filename = `laporan-${jenisTarget}-${this.periode}.xlsx`;
            }

            this.exportOpen = false;
            this.$dispatch('close-sheet', 'laporan-export-sheet');
            this.exportProses = true;
            this.exportPesan = '';
            this.exportGagal = false;

            try {
                if (!window.showSaveFilePicker) {
                    const link = document.createElement('a');
                    link.href = url.toString();
                    link.download = filename;
                    document.body.append(link);
                    link.click();
                    link.remove();
                    this.exportPesan = 'Unduhan laporan dimulai.';
                    return;
                }

                const handle = await window.showSaveFilePicker({
                    suggestedName: filename,
                    types: [
                        {
                            description: 'Excel Workbook',
                            accept: {
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': ['.xlsx'],
                            },
                        },
                    ],
                });
                const response = await fetch(url.toString(), { credentials: 'same-origin' });
                if (!response.ok || !response.headers.get('content-type')?.includes('spreadsheetml')) {
                    throw new Error(`File Excel gagal disiapkan (HTTP ${response.status}). Silakan coba lagi.`);
                }

                const writable = await handle.createWritable();
                await writable.write(await response.blob());
                await writable.close();
                this.exportPesan = 'File laporan berhasil disimpan.';
            } catch (error) {
                if (error.name !== 'AbortError') {
                    this.exportGagal = true;
                    this.exportPesan = error.message || 'File laporan gagal disimpan. Silakan coba lagi.';
                }
            } finally {
                this.exportProses = false;
            }
        },
    };
}
