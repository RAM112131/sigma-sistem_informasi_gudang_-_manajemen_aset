const RECIPIENT_LABELS = {
    karyawan: 'Perorangan / Karyawan',
    divisi: 'Divisi / Area Store',
    unit_bisnis: 'Unit Bisnis',
};

function createBlankItem() {
    return {
        id: null,
        query: '',
        code: '',
        name: '',
        kategori: '—',
        satuan: '—',
        stok_tersedia: 0,
        harga_satuan: 0,
        qty: 1,
        divisi_peminta_id: '',
        keterangan_detail: '',
        results: [],
        selected: false,
        loading: false,
        hasSearched: false,
    };
}

export function createStorePengeluaranForm({
    jenisPenerima = 'karyawan',
    pemohon = '',
    unitTujuanId = '',
    divisiPemintaId = '',
    divisiOptions = {},
    unitOptions = {},
    items = [],
    searchUrl = '',
    initialStep = 1,
} = {}) {
    return {
        jenisPenerima,
        pemohon,
        unitTujuanId: String(unitTujuanId || ''),
        divisiPemintaId: String(divisiPemintaId || ''),
        divisiOptions,
        unitOptions,
        recipientOpen: false,
        items: Array.isArray(items) && items.length > 0 ? items : [createBlankItem()],
        searchUrl,
        step: initialStep,
        stepError: '',
        isSubmitting: false,
        clientError: '',
        pickerQuery: '',
        pickerResults: [],
        pickerLoading: false,
        pickerHasSearched: false,
        pickerError: '',

        get recipientKindLabel() {
            return RECIPIENT_LABELS[this.jenisPenerima] || RECIPIENT_LABELS.karyawan;
        },

        get recipientDetailLabel() {
            if (this.jenisPenerima === 'karyawan') {
                return String(this.pemohon || '').trim();
            }
            if (this.jenisPenerima === 'divisi') {
                return this.divisiOptions[String(this.divisiPemintaId || '')] || '';
            }
            return this.unitOptions[String(this.unitTujuanId || '')] || '';
        },

        get hasRecipient() {
            if (this.jenisPenerima === 'karyawan') {
                return String(this.pemohon || '').trim().length > 0;
            }
            if (this.jenisPenerima === 'divisi') {
                return String(this.divisiPemintaId || '').length > 0;
            }
            return String(this.unitTujuanId || '').length > 0;
        },

        get selectedItems() {
            return this.items.filter((item) => item && item.id);
        },

        get selectedIds() {
            return this.selectedItems.map((item) => String(item.id));
        },

        get hasSelectedItem() {
            return this.selectedItems.length > 0;
        },

        get totalJenis() {
            return this.selectedItems.length;
        },

        get totalQty() {
            return this.selectedItems.reduce((sum, item) => sum + (Number(item.qty) || 0), 0);
        },

        get totalNilai() {
            return this.selectedItems.reduce(
                (sum, item) => sum + Math.round((Number(item.qty) || 0) * (Number(item.harga_satuan) || 0)),
                0,
            );
        },

        get canSubmit() {
            return (
                this.hasRecipient &&
                this.selectedItems.length > 0 &&
                this.selectedItems.every(
                    (item) => Number(item.qty) > 0 && Number(item.qty) <= Number(item.stok_tersedia),
                )
            );
        },

        formatNumber(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(Number(value) || 0);
        },

        formatRupiah(value) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(value) || 0));
        },

        toggleRecipientOpen() {
            this.recipientOpen = !this.recipientOpen;
            this.clientError = '';
        },

        selectJenisPenerima(kind) {
            this.jenisPenerima = kind;
            this.clientError = '';
            this.stepError = '';
        },

        validateStepOne() {
            if (this.hasRecipient) {
                this.stepError = '';
                return true;
            }

            if (this.jenisPenerima === 'karyawan') {
                this.stepError = 'Isi nama penerima karyawan terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#pemohon-mobile')?.focus());
            } else if (this.jenisPenerima === 'divisi') {
                this.stepError = 'Pilih divisi / area Store terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#divisi-peminta-id-mobile')?.focus());
            } else {
                this.stepError = 'Pilih unit bisnis tujuan terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#unit-tujuan-id-mobile')?.focus());
            }

            return false;
        },

        goToStep(target) {
            if (target === 2 && !this.validateStepOne()) {
                return;
            }
            this.step = target;
            this.stepError = '';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        },

        nextStep() {
            this.goToStep(2);
        },

        prevStep() {
            this.goToStep(1);
        },

        isItemAlreadyPicked(barangId) {
            return this.selectedIds.includes(String(barangId));
        },

        openPicker() {
            this.pickerError = '';
            this.$dispatch('open-sheet', 'store-pengeluaran-picker');
            this.$nextTick(() => {
                this.$refs.pickerSearchInput?.focus();
            });
        },

        async searchPicker() {
            const q = String(this.pickerQuery || '').trim();
            this.pickerError = '';
            if (q.length < 1) {
                this.pickerResults = [];
                this.pickerHasSearched = false;
                this.pickerLoading = false;
                return;
            }

            this.pickerLoading = true;
            this.pickerHasSearched = true;
            try {
                const res = await fetch(`${this.searchUrl}?q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    throw new Error('Search failed');
                }
                const payload = await res.json();
                this.pickerResults = payload.data || [];
            } catch {
                this.pickerResults = [];
                this.pickerError = 'Gagal memuat daftar barang. Periksa koneksi lalu coba lagi.';
            } finally {
                this.pickerLoading = false;
            }
        },

        pickBarang(barang) {
            const existingIndex = this.items.findIndex(
                (item) => item.id && String(item.id) === String(barang.id),
            );
            if (existingIndex !== -1) {
                this.$dispatch('close-sheet', 'store-pengeluaran-picker');
                this.$nextTick(() => {
                    const card = this.$root.querySelector(`[data-mobile-item-id="${barang.id}"]`);
                    card?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    card?.querySelector('input[type="number"]')?.focus();
                });
                return;
            }

            const blankIndex = this.items.findIndex((item) => !item.id);
            const targetIndex = blankIndex !== -1 ? blankIndex : this.items.push(createBlankItem()) - 1;
            this.selectBarang(targetIndex, barang);
            this.pickerQuery = '';
            this.pickerResults = [];
            this.pickerHasSearched = false;
            this.$dispatch('close-sheet', 'store-pengeluaran-picker');
        },

        addItem() {
            this.items.push(createBlankItem());
        },

        removeItem(index) {
            if (this.items.length > 1) {
                this.items.splice(index, 1);
                return;
            }
            this.resetBarang(index);
        },

        incrementQty(index) {
            const item = this.items[index];
            if (!item || !item.id) return;
            const current = Number(item.qty) || 0;
            const max = Number(item.stok_tersedia) || 0;
            item.qty = Math.min(max, current + 1);
            this.clientError = '';
        },

        decrementQty(index) {
            const item = this.items[index];
            if (!item || !item.id) return;
            const current = Number(item.qty) || 0;
            item.qty = Math.max(1, current - 1);
            this.clientError = '';
        },

        isQtyInvalid(item) {
            if (!item || !item.id) return false;
            const qty = Number(item.qty);
            return Number.isNaN(qty) || qty <= 0 || qty > Number(item.stok_tersedia || 0);
        },

        async searchBarang(index) {
            const item = this.items[index];
            const q = String(item.query || '').trim();
            if (q.length < 1) {
                item.results = [];
                item.hasSearched = false;
                item.loading = false;
                return;
            }
            item.loading = true;
            item.hasSearched = true;
            try {
                const res = await fetch(`${this.searchUrl}?q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) throw new Error('Search failed');
                const payload = await res.json();
                item.results = payload.data || [];
            } catch {
                item.results = [];
            } finally {
                item.loading = false;
            }
        },

        selectBarang(index, barang) {
            const item = this.items[index];
            item.id = barang.id;
            item.code = barang.kode;
            item.name = barang.nama;
            item.kategori = barang.kategori || '—';
            item.satuan = barang.satuan || '—';
            item.stok_tersedia = Number(barang.stok_tersedia || 0);
            item.harga_satuan = Number(barang.harga_satuan || 0);
            item.qty = item.stok_tersedia > 0 ? 1 : 0;
            item.query = barang.nama;
            item.selected = true;
            item.results = [];
            item.hasSearched = false;
            this.clientError = '';
        },

        resetBarang(index) {
            this.items[index] = createBlankItem();
            this.clientError = '';
        },

        escapeHtml(value) {
            const entities = {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;',
            };
            return String(value ?? '').replace(/[&<>"']/g, (ch) => entities[ch] || ch);
        },

        highlight(text, query) {
            const raw = String(text ?? '');
            const term = String(query ?? '').trim();
            if (!term) return this.escapeHtml(raw);
            const escaped = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp(`(${escaped})`, 'gi');
            return raw
                .split(regex)
                .map((part, i) => (i % 2 === 1 ? `<mark>${this.escapeHtml(part)}</mark>` : this.escapeHtml(part)))
                .join('');
        },

        submitForm(event) {
            if (this.isSubmitting) {
                event.preventDefault();
                return;
            }

            this.clientError = '';
            this.stepError = '';

            const isMobile = window.matchMedia('(max-width: 1023px)').matches;

            if (!this.hasRecipient) {
                event.preventDefault();
                this.clientError = 'Lengkapi penerima / tujuan sesuai pilihan yang terbuka.';
                if (isMobile) {
                    this.step = 1;
                    this.validateStepOne();
                } else {
                    this.recipientOpen = true;
                    this.$nextTick(() => {
                        const input = this.$root.querySelector(
                            '#recipient-accordion-panel input:not([disabled]), #recipient-accordion-panel select:not([disabled])',
                        );
                        input?.focus();
                    });
                }
                return;
            }

            if (!this.canSubmit) {
                event.preventDefault();
                this.clientError =
                    'Pilih minimal satu barang dan pastikan qty lebih dari 0 serta tidak melebihi stok tersedia.';
                if (isMobile) {
                    this.step = 2;
                }
                this.$nextTick(() => {
                    const focusTarget = this.$root.querySelector(
                        'input.is-invalid:not([disabled]), select.is-invalid:not([disabled])',
                    );
                    focusTarget?.focus();
                });
                return;
            }

            this.isSubmitting = true;
        },
    };
}
