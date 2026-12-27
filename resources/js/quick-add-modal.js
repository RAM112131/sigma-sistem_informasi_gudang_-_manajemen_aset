export function createQuickAddModal(config = {}) {
    return {
        openQuickAdd: false,
        openAddKategori: false,
        openAddSatuan: false,


        namaBarang: '',
        kodeBarang: '',
        kategoriId: '',
        kategoriSearch: '',
        kategoriDropdown: false,
        satuanId: '',
        satuanSearch: '',
        satuanDropdown: false,
        minimumStok: 10,
        deskripsiBarang: '',


        newKategoriNama: '',
        newSatuanNama: '',
        newSatuanNamaPanjang: '',
        unitAliases: config.unitAliases || {},


        similarItems: [],
        hasSimilar: false,
        ignoreWarning: false,
        isSearchingSimilar: false,
        similarityCheckTimer: null,
        similarityCheckController: null,
        submitting: false,
        categoryCreating: false,
        satuanCreating: false,
        errorMessage: '',


        kategoris: Array.isArray(config.kategoris) ? config.kategoris : [],
        satuans: Array.isArray(config.satuans) ? config.satuans : [],
        unitBisnisId: config.unitBisnisId ?? null,
        modalScope: config.scope ?? '',
        quickAddUrls: {
            checkSimilarity: '/quick-add/check-similarity',
            barang: '/quick-add/barang',
            kategori: '/quick-add/kategori',
            satuan: '/quick-add/satuan',
            ...(config.urls || {}),
        },
        fallbackCsrfToken: config.csrfToken || '',

        init() {
            this.$watch('namaBarang', (val) => this.checkSimilarity(val));
            this.$watch('newSatuanNama', () => this.updateQuickAddSatuanName());
        },

        destroy() {
            this.cancelSimilarityCheck();
        },

        csrfToken() {
            return document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || this.fallbackCsrfToken;
        },

        async parseJsonResponse(res) {
            const text = await res.text();
            let data = {};
            try {
                data = text ? JSON.parse(text) : {};
            } catch (e) {
                data = { message: `Server mengembalikan respons tidak valid (HTTP ${res.status}).` };
            }
            return { ok: res.ok, status: res.status, data };
        },

        async postJson(url, payload) {
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.csrfToken(),
                },
                body: JSON.stringify(payload),
            });
            return this.parseJsonResponse(res);
        },

        extractErrorMessage(data, fallback) {
            if (data?.errors) {
                return Object.values(data.errors).flat().join(' ');
            }
            return data?.message || fallback;
        },

        updateQuickAddSatuanName() {
            const value = String(this.newSatuanNama ?? '').trim();
            if (!value) {
                this.newSatuanNamaPanjang = '';
                return;
            }

            const normalized = value.toLocaleLowerCase('id-ID');
            const alias = this.unitAliases[normalized];
            this.newSatuanNamaPanjang = alias?.nama_panjang ??
                value.toLocaleLowerCase('id-ID').replace(/(^|\s)\S/g, (character) => character.toLocaleUpperCase('id-ID'));
        },

        resolveSatuanNames(value) {
            const trimmed = String(value ?? '').trim();
            if (!trimmed) {
                return { nama: '', nama_panjang: '' };
            }

            const alias = this.unitAliases[trimmed.toLocaleLowerCase('id-ID')];
            const longName = alias?.nama_panjang ??
                trimmed.toLocaleLowerCase('id-ID').replace(/(^|\s)\S/g, (character) => character.toLocaleUpperCase('id-ID'));

            return { nama: longName, nama_panjang: longName };
        },

        cancelSimilarityCheck() {
            clearTimeout(this.similarityCheckTimer);
            this.similarityCheckTimer = null;
            this.similarityCheckController?.abort();
            this.similarityCheckController = null;
            this.isSearchingSimilar = false;
        },

        checkSimilarity(name) {
            this.cancelSimilarityCheck();
            const normalizedName = String(name || '').trim();
            if (normalizedName.length < 3) {
                this.similarItems = [];
                this.hasSimilar = false;
                return;
            }

            this.similarityCheckTimer = setTimeout(async () => {
                const controller = new AbortController();
                this.similarityCheckController = controller;
                this.isSearchingSimilar = true;

                try {
                    const res = await fetch(
                        `${this.quickAddUrls.checkSimilarity}?nama=${encodeURIComponent(normalizedName)}`,
                        {
                            headers: {
                                'Accept': 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                            },
                            signal: controller.signal,
                        },
                    );
                    const { ok, data } = await this.parseJsonResponse(res);
                    if (ok && this.similarityCheckController === controller) {
                        this.hasSimilar = Boolean(data.has_similar);
                        this.similarItems = data.similar_items || [];
                    }
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        console.error(error);
                    }
                } finally {
                    if (this.similarityCheckController === controller) {
                        this.isSearchingSimilar = false;
                        this.similarityCheckController = null;
                    }
                }
            }, 350);
        },

        showValidationError(message) {
            this.errorMessage = message;
            this.$nextTick(() => {
                if (this.$refs.quickAddBody) {
                    this.$refs.quickAddBody.scrollTop = 0;
                }
            });
        },

        closeQuickAdd(reason = 'cancelled', item = null) {
            if (!this.openQuickAdd) {
                return;
            }
            this.openQuickAdd = false;
            this.openAddKategori = false;
            this.openAddSatuan = false;
            this.resetForm();
            this.$dispatch('quick-add-closed', { reason, item });
        },

        handleEscape() {
            if (this.openAddKategori) {
                this.openAddKategori = false;
                return;
            }
            if (this.openAddSatuan) {
                this.openAddSatuan = false;
                return;
            }
            if (this.openQuickAdd) {
                this.closeQuickAdd('cancelled');
            }
        },

        selectExisting(item) {
            this.$dispatch('item-selected', item);
            this.closeQuickAdd('selected', item);
        },

        filteredKategoris() {
            const query = this.kategoriSearch.trim().toLowerCase();
            if (!query) {
                return this.kategoris.slice(0, 8);
            }
            return this.kategoris.filter((kat) => kat.nama.toLowerCase().includes(query)).slice(0, 8);
        },

        selectKategori(kategori) {
            this.kategoriId = kategori.id_kategori ?? kategori.id;
            this.kategoriSearch = kategori.nama;
        },

        findMatchingKategori(query) {
            const normalized = String(query || '').trim().toLowerCase();
            if (!normalized) {
                return null;
            }
            return this.kategoris.find((kat) => kat.nama.trim().toLowerCase() === normalized) || null;
        },

        openNewKategori() {
            this.newKategoriNama = this.kategoriSearch.trim();
            this.errorMessage = '';
            this.openAddKategori = true;
        },

        async addKategoriFromSearch() {
            const nama = this.kategoriSearch.trim();
            if (!nama || this.categoryCreating) {
                return null;
            }

            const existing = this.findMatchingKategori(nama);
            if (existing) {
                this.selectKategori(existing);
                this.kategoriDropdown = false;
                return existing;
            }

            this.categoryCreating = true;
            this.errorMessage = '';

            try {
                const { ok, data } = await this.postJson(this.quickAddUrls.kategori, { nama });
                if (!ok || !data.success) {
                    this.errorMessage = this.extractErrorMessage(data, 'Kategori gagal ditambahkan.');
                    return null;
                }

                if (!this.kategoris.some((k) => (k.id_kategori ?? k.id) === (data.kategori.id_kategori ?? data.kategori.id))) {
                    this.kategoris.push(data.kategori);
                }
                this.selectKategori(data.kategori);
                this.kategoriDropdown = false;
                return data.kategori;
            } catch (err) {
                this.errorMessage = 'Gagal terhubung ke server saat menambahkan kategori.';
                console.error(err);
                return null;
            } finally {
                this.categoryCreating = false;
            }
        },

        filteredSatuans() {
            const query = this.satuanSearch.trim().toLowerCase();
            if (!query) {
                return this.satuans.slice(0, 8);
            }
            return this.satuans.filter((satuan) =>
                String(satuan.nama ?? '').toLowerCase().includes(query) ||
                String(satuan.nama_panjang ?? '').toLowerCase().includes(query),
            ).slice(0, 8);
        },

        selectSatuan(satuan) {
            this.satuanId = satuan.id_satuan ?? satuan.id;
            this.satuanSearch = satuan.nama;
        },

        findMatchingSatuan(query) {
            const normalized = String(query || '').trim().toLowerCase();
            if (!normalized) {
                return null;
            }
            const resolved = this.resolveSatuanNames(normalized);
            const candidates = [normalized, resolved.nama.toLowerCase(), resolved.nama_panjang.toLowerCase()];
            return this.satuans.find((sat) =>
                candidates.includes(String(sat.nama ?? '').trim().toLowerCase()) ||
                candidates.includes(String(sat.nama_panjang ?? '').trim().toLowerCase()),
            ) || null;
        },

        openNewSatuan() {
            this.newSatuanNama = this.satuanSearch.trim();
            this.updateQuickAddSatuanName();
            this.errorMessage = '';
            this.openAddSatuan = true;
        },

        async addSatuanFromSearch() {
            const nama = this.satuanSearch.trim();
            if (!nama || this.satuanCreating) {
                return null;
            }

            const existing = this.findMatchingSatuan(nama);
            if (existing) {
                this.selectSatuan(existing);
                this.satuanDropdown = false;
                return existing;
            }

            this.satuanCreating = true;
            this.errorMessage = '';
            const names = this.resolveSatuanNames(nama);

            try {
                const { ok, data } = await this.postJson(this.quickAddUrls.satuan, {
                    nama: names.nama,
                    nama_panjang: names.nama_panjang,
                });
                if (!ok || !data.success) {
                    this.errorMessage = this.extractErrorMessage(data, 'Satuan gagal ditambahkan.');
                    return null;
                }

                const createdId = data.satuan?.id_satuan ?? data.satuan?.id;
                if (!this.satuans.some((s) => (s.id_satuan ?? s.id) === createdId)) {
                    this.satuans.push(data.satuan);
                }
                this.selectSatuan(data.satuan);
                this.satuanDropdown = false;
                return data.satuan;
            } catch (err) {
                this.errorMessage = 'Gagal terhubung ke server saat menambahkan satuan.';
                console.error(err);
                return null;
            } finally {
                this.satuanCreating = false;
            }
        },

        async submitBarang() {
            const missingFields = [];
            const trimmedNama = this.namaBarang.trim();
            const trimmedKode = this.kodeBarang.trim();
            const hasKategori = Boolean(this.kategoriId || this.kategoriSearch.trim());
            const hasSatuan = Boolean(this.satuanId || this.satuanSearch.trim());

            if (!trimmedNama) {
                missingFields.push('Nama Barang Master');
            }
            if (!hasKategori) {
                missingFields.push('Kategori');
            }
            if (!hasSatuan) {
                missingFields.push('Satuan Dasar');
            }
            if (missingFields.length > 0) {
                this.showValidationError(`Mohon lengkapi: ${missingFields.join(', ')}.`);
                return;
            }

            if (trimmedNama.length > 255) {
                this.showValidationError('Nama Barang Master maksimal 255 karakter.');
                return;
            }
            if (trimmedKode.length > 50) {
                this.showValidationError('Kode Barang maksimal 50 karakter.');
                return;
            }

            const rawMinStok = this.minimumStok === '' || this.minimumStok === null ? 0 : Number(this.minimumStok);
            if (!Number.isInteger(rawMinStok) || rawMinStok < 0) {
                this.showValidationError('Stok Min Default harus berupa angka bulat minimal 0.');
                return;
            }

            if (this.hasSimilar && !this.ignoreWarning) {
                this.showValidationError('Ditemukan barang dengan nama mirip. Pilih barang yang sudah ada atau centang konfirmasi untuk tetap membuat barang baru.');
                return;
            }

            this.cancelSimilarityCheck();
            this.submitting = true;
            this.errorMessage = '';

            try {
                const categoryPromise = !this.kategoriId && this.kategoriSearch.trim()
                    ? this.addKategoriFromSearch()
                    : Promise.resolve(null);
                const unitPromise = !this.satuanId && this.satuanSearch.trim()
                    ? this.addSatuanFromSearch()
                    : Promise.resolve(null);
                const [createdKat, createdSat] = await Promise.all([categoryPromise, unitPromise]);

                if ((!this.kategoriId && this.kategoriSearch.trim() && !createdKat) ||
                    (!this.satuanId && this.satuanSearch.trim() && !createdSat)) {
                    if (this.errorMessage) {
                        this.showValidationError(this.errorMessage);
                    }
                    this.submitting = false;
                    return;
                }

                if (!this.kategoriId || !this.satuanId) {
                    this.showValidationError('Mohon lengkapi Nama Barang, Kategori, dan Satuan.');
                    this.submitting = false;
                    return;
                }

                const { ok, data } = await this.postJson(this.quickAddUrls.barang, {
                    nama: trimmedNama,
                    kode: trimmedKode || null,
                    kategori_id: this.kategoriId,
                    satuan_id: this.satuanId,
                    minimum_stok: rawMinStok,
                    deskripsi: this.deskripsiBarang,
                    unit_bisnis_id: this.unitBisnisId,
                    scope: this.modalScope || null,
                });

                if (ok && data.success) {
                    this.$dispatch('item-selected', data.barang);
                    this.closeQuickAdd('created', data.barang);
                } else {
                    this.showValidationError(this.extractErrorMessage(data, 'Gagal menambahkan barang.'));
                }
            } catch (err) {
                this.showValidationError('Gagal terhubung ke server. Silakan coba lagi.');
                console.error(err);
            } finally {
                this.submitting = false;
            }
        },

        async submitKategori() {
            if (!this.newKategoriNama.trim() || this.categoryCreating) {
                return;
            }
            this.categoryCreating = true;
            this.errorMessage = '';
            try {
                const { ok, data } = await this.postJson(this.quickAddUrls.kategori, {
                    nama: this.newKategoriNama.trim(),
                });
                if (ok && data.success) {
                    if (!this.kategoris.some((k) => (k.id_kategori ?? k.id) === (data.kategori.id_kategori ?? data.kategori.id))) {
                        this.kategoris.push(data.kategori);
                    }
                    this.selectKategori(data.kategori);
                    this.openAddKategori = false;
                    this.newKategoriNama = '';
                } else {
                    this.errorMessage = this.extractErrorMessage(data, 'Gagal menyimpan kategori.');
                }
            } catch (err) {
                this.errorMessage = 'Gagal terhubung ke server saat menyimpan kategori.';
                console.error(err);
            } finally {
                this.categoryCreating = false;
            }
        },

        async submitSatuan() {
            if (!this.newSatuanNama.trim() || !this.newSatuanNamaPanjang.trim() || this.satuanCreating) {
                return;
            }
            this.satuanCreating = true;
            this.errorMessage = '';
            const names = this.resolveSatuanNames(this.newSatuanNama.trim());
            const namaPanjang = this.newSatuanNamaPanjang.trim();
            try {
                const { ok, data } = await this.postJson(this.quickAddUrls.satuan, {
                    nama: names.nama,
                    nama_panjang: namaPanjang,
                });
                if (ok && data.success) {
                    const createdId = data.satuan.id_satuan ?? data.satuan.id;
                    if (!this.satuans.some((s) => (s.id_satuan ?? s.id) === createdId)) {
                        this.satuans.push(data.satuan);
                    }
                    this.selectSatuan(data.satuan);
                    this.openAddSatuan = false;
                    this.newSatuanNama = '';
                    this.newSatuanNamaPanjang = '';
                } else {
                    this.errorMessage = this.extractErrorMessage(data, 'Gagal menyimpan satuan.');
                }
            } catch (err) {
                this.errorMessage = 'Gagal terhubung ke server saat menyimpan satuan.';
                console.error(err);
            } finally {
                this.satuanCreating = false;
            }
        },

        handleOpen(detail = {}) {
            this.resetForm();
            this.kodeBarang = detail?.kode || '';
            this.namaBarang = detail?.nama || '';
            this.openQuickAdd = true;
        },

        resetForm() {
            this.cancelSimilarityCheck();
            this.namaBarang = '';
            this.kodeBarang = '';
            this.kategoriId = '';
            this.kategoriSearch = '';
            this.kategoriDropdown = false;
            this.satuanId = '';
            this.satuanSearch = '';
            this.satuanDropdown = false;
            this.minimumStok = 10;
            this.deskripsiBarang = '';
            this.similarItems = [];
            this.hasSimilar = false;
            this.ignoreWarning = false;
            this.errorMessage = '';
        },
    };
}

