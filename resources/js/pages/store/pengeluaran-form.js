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
        dropdownOpen: false,
        dropdownRowIndex: null,
        dropdownAnchor: null,
        dropdownStyle: {},
        _dropdownScrollHandler: null,

        init() {
            this._dropdownScrollHandler = () => this.refreshDropdownPosition();
            document.addEventListener('scroll', this._dropdownScrollHandler, true);
        },

        destroy() {
            if (this._dropdownScrollHandler) {
                document.removeEventListener('scroll', this._dropdownScrollHandler, true);
                this._dropdownScrollHandler = null;
            }
        },

        get dropdownItem() {
            if (this.dropdownRowIndex === null) return null;
            return this.items[this.dropdownRowIndex] || null;
        },

        openBarangDropdown(index, event) {
            this.dropdownRowIndex = index;
            const anchor = event instanceof Element ? event : event?.currentTarget;
            if (anchor) {
                this.dropdownAnchor = anchor;
            }
            this.dropdownOpen = true;
            this.$nextTick(() => this.refreshDropdownPosition());
        },

        refreshDropdownPosition() {
            if (!this.dropdownOpen || !this.dropdownAnchor?.isConnected) return;

            const rect = this.dropdownAnchor.getBoundingClientRect();
            const viewportPadding = 8;
            const width = Math.min(Math.max(rect.width, 320), window.innerWidth - viewportPadding * 2);
            const left = Math.max(
                viewportPadding,
                Math.min(rect.left, window.innerWidth - width - viewportPadding),
            );
            const below = window.innerHeight - rect.bottom - viewportPadding;
            const above = rect.top - viewportPadding;
            const openAbove = below < 180 && above > below;
            const maxHeight = Math.max(120, Math.min(260, openAbove ? above : below));

            this.dropdownStyle = {
                position: 'fixed',
                left: `${left}px`,
                width: `${width}px`,
                top: openAbove ? 'auto' : `${rect.bottom + 2}px`,
                bottom: openAbove ? `${window.innerHeight - rect.top + 2}px` : 'auto',
                maxHeight: `${maxHeight}px`,
                zIndex: 100000,
            };
        },

        closeBarangDropdown() {
            this.dropdownOpen = false;
            this.dropdownRowIndex = null;
            this.dropdownAnchor = null;
        },

        handleWindowClick(event) {
            if (!event.target.closest('[data-expense-autocomplete]')) {
                this.closeBarangDropdown();
            }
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

        parseDecimal(value) {
            if (typeof value === 'number') {
                return Number.isFinite(value) ? value : 0;
            }
            const raw = String(value ?? '').replace(/\s+/g, '');
            if (!raw) return 0;
            const normalized = raw.includes(',') && raw.includes('.')
                ? raw.replace(/\./g, '').replace(',', '.')
                : raw.replace(',', '.');
            const parsed = Number(normalized);
            return Number.isFinite(parsed) ? parsed : NaN;
        },

        formatDecimalInput(value) {
            const num = this.parseDecimal(value);
            if (!Number.isFinite(num)) return '';
            const rounded = Math.round(num * 100) / 100;
            return String(rounded).replace('.', ',');
        },

        normalizeQtyForSubmit(value) {
            const num = this.parseDecimal(value);
            return Number.isFinite(num) && num > 0 ? String(Math.round(num * 10000) / 10000) : '';
        },

        get totalQty() {
            return this.selectedItems.reduce((sum, item) => {
                const qty = this.parseDecimal(item.qty);
                return sum + (Number.isFinite(qty) ? qty : 0);
            }, 0);
        },

        get totalNilai() {
            return this.selectedItems.reduce((sum, item) => {
                const qty = this.parseDecimal(item.qty);
                if (!Number.isFinite(qty) || qty <= 0) return sum;
                return sum + Math.round(qty * (Number(item.harga_satuan) || 0));
            }, 0);
        },

        get canSubmit() {
            return (
                this.hasRecipient &&
                this.selectedItems.length > 0 &&
                this.selectedItems.every((item) => {
                    const qty = this.parseDecimal(item.qty);
                    return Number.isFinite(qty) && qty > 0 && qty <= Number(item.stok_tersedia);
                })
            );
        },

        formatNumber(value) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 4 }).format(Number(value) || 0);
        },

        formatRupiah(value) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(value) || 0));
        },

        selectJenisPenerima(kind) {
            this.jenisPenerima = kind;
            this.clientError = '';
            this.stepError = '';

            const targetId = kind === 'karyawan'
                ? 'recipient-detail'
                : (kind === 'divisi' ? 'recipient-divisi' : 'recipient-unit');
            this.$nextTick(() => {
                this.$root.querySelector(`#${targetId}`)?.focus();
            });
        },

        validateStepOne() {
            if (this.hasRecipient) {
                this.stepError = '';
                return true;
            }

            if (this.jenisPenerima === 'karyawan') {
                this.stepError = 'Isi nama penerima karyawan terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#recipient-detail')?.focus());
            } else if (this.jenisPenerima === 'divisi') {
                this.stepError = 'Pilih divisi / area Store terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#recipient-divisi')?.focus());
            } else {
                this.stepError = 'Pilih unit bisnis tujuan terlebih dahulu.';
                this.$nextTick(() => this.$root.querySelector('#recipient-unit')?.focus());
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
            const current = this.parseDecimal(item.qty);
            const safeCurrent = Number.isFinite(current) ? current : 0;
            const max = Number(item.stok_tersedia) || 0;
            item.qty = this.formatDecimalInput(Math.min(max, safeCurrent + 1));
            this.clientError = '';
        },

        decrementQty(index) {
            const item = this.items[index];
            if (!item || !item.id) return;
            const current = this.parseDecimal(item.qty);
            const safeCurrent = Number.isFinite(current) ? current : 0;
            item.qty = this.formatDecimalInput(Math.max(0.01, safeCurrent - 1));
            this.clientError = '';
        },

        isQtyInvalid(item) {
            if (!item || !item.id) return false;
            const qty = this.parseDecimal(item.qty);
            return !Number.isFinite(qty) || qty <= 0 || qty > Number(item.stok_tersedia || 0);
        },

        async searchBarang(index, event) {
            const item = this.items[index];
            if (!item) return;
            const q = String(item.query || '').trim();
            if (event) {
                this.openBarangDropdown(index, event);
            }
            if (q.length < 1) {
                item.results = [];
                item.hasSearched = false;
                item.loading = false;
                return;
            }
            item.loading = true;
            item.hasSearched = true;
            this.openBarangDropdown(index);
            try {
                const res = await fetch(`${this.searchUrl}?q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) throw new Error('Search failed');
                const payload = await res.json();
                item.results = payload.data || [];
                this.$nextTick(() => this.refreshDropdownPosition());
            } catch {
                item.results = [];
            } finally {
                item.loading = false;
            }
        },

        selectBarang(index, barang) {
            const item = this.items[index];
            if (!item) return;
            item.id = barang.id;
            item.code = barang.kode;
            item.name = barang.nama;
            item.kategori = barang.kategori || '—';
            item.satuan = barang.satuan || '—';
            item.stok_tersedia = Number(barang.stok_tersedia || 0);
            item.harga_satuan = Number(barang.harga_satuan || 0);
            item.qty = item.stok_tersedia > 0 ? 1 : 0;
            item.query = `${barang.kode} — ${barang.nama}`;
            item.selected = true;
            item.results = [];
            item.hasSearched = false;
            this.clientError = '';
            this.closeBarangDropdown();
        },

        resetBarang(index) {
            this.items[index] = createBlankItem();
            this.clientError = '';
            if (this.dropdownRowIndex === index) {
                this.closeBarangDropdown();
            }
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
                if (isMobile) {
                    this.step = 1;
                }
                this.validateStepOne();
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
