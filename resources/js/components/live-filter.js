const DEFAULT_DEBOUNCE_MS = 320;
const DEFAULT_MAX_LENGTH = 255;

export function toSegments(value, query) {
    const text = value == null ? '' : String(value);
    const needle = (query || '').trim();

    if (needle === '') {
        return [{ text, match: false }];
    }

    const characters = Array.from(text);
    const needleCharacters = Array.from(needle);
    const lower = (character) => character.toLowerCase();
    const segments = [];
    let index = 0;

    while (index < characters.length) {
        const matched = needleCharacters.length > 0
            && index + needleCharacters.length <= characters.length
            && needleCharacters.every((character, offset) => lower(characters[index + offset]) === lower(character));

        if (matched) {
            segments.push({
                text: needleCharacters.map((_, offset) => characters[index + offset]).join(''),
                match: true,
            });
            index += needleCharacters.length;
        } else {
            const last = segments[segments.length - 1];
            if (last && !last.match) {
                last.text += characters[index];
            } else {
                segments.push({ text: characters[index], match: false });
            }
            index += 1;
        }
    }

    return segments;
}

export function createLiveFilter() {
    return {
        query: '',
        loading: false,
        errorMessage: '',
        activeFilters: [],
        mobileFilterOpen: false,
        mobileSortOpen: false,
        targetSelector: '',
        syncSelectors: [],
        resetUrl: '',
        searchName: 'search',
        minLength: 0,
        maxLength: DEFAULT_MAX_LENGTH,
        debounceMs: DEFAULT_DEBOUNCE_MS,
        suggestEndpoint: '',
        suggestMinLength: 2,
        suggestOpen: false,
        suggestLoading: false,
        suggestResults: [],
        suggestMessage: '',
        submittingSuggest: false,
        debounceTimer: null,
        suggestTimer: null,
        fetchController: null,
        suggestController: null,

        init() {
            const d = this.$el.dataset;
            this.targetSelector = d.target || '';
            this.syncSelectors = (d.syncTargets || '')
                .split(',')
                .map((s) => s.trim())
                .filter(Boolean);
            this.resetUrl = d.resetUrl || '';
            this.searchName = d.searchName || 'search';

            const parsedMin = Number(d.minLength);
            this.minLength = Number.isFinite(parsedMin) && parsedMin >= 0 ? parsedMin : 0;

            const parsedMax = Number(d.maxLength);
            this.maxLength = Number.isFinite(parsedMax) && parsedMax > 0 ? parsedMax : DEFAULT_MAX_LENGTH;

            const parsedDebounce = Number(d.debounceMs);
            this.debounceMs = Number.isFinite(parsedDebounce) && parsedDebounce >= 0 ? parsedDebounce : DEFAULT_DEBOUNCE_MS;

            this.suggestEndpoint = d.suggestEndpoint || '';
            const parsedSuggestMin = Number(d.suggestMinLength);
            this.suggestMinLength = Number.isFinite(parsedSuggestMin) && parsedSuggestMin > 0 ? parsedSuggestMin : 2;

            const searchInput = this.$refs.searchInput;
            if (searchInput) {
                this.query = searchInput.value || '';
            }

            this.refreshActiveFilters();
            this.bindContainerEvents();
        },

        destroy() {
            clearTimeout(this.debounceTimer);
            clearTimeout(this.suggestTimer);
            this.fetchController?.abort();
            this.suggestController?.abort();
        },

        get hasActiveFilters() {
            return this.query.trim() !== '' || this.activeFilters.length > 0;
        },

        bindContainerEvents() {
            if (!this.targetSelector) {
                return;
            }
            const target = document.querySelector(this.targetSelector);
            if (!target || target.dataset.livePaginationBound === 'true') {
                return;
            }
            target.dataset.livePaginationBound = 'true';
            target.addEventListener('click', (event) => {
                const link = event.target instanceof Element ? event.target.closest('a[href]') : null;
                if (!link) return;
                const isPagination = link.closest('.pagination, [role="navigation"], nav[aria-label*="Pagination" i], nav[aria-label*="Paginasi" i]');
                if (!isPagination) return;
                event.preventDefault();
                this.fetchPage(new URL(link.href, window.location.origin));
            });

            target.addEventListener('submit', (event) => {
                const form = event.target instanceof HTMLFormElement ? event.target : null;
                if (!form || !form.matches('.catalog-pagination-size')) return;
                event.preventDefault();
                this.fetchPage(this.buildUrlFromForm(form));
            });
        },

        refreshActiveFilters() {
            const form = this.$refs.form;
            if (!form) {
                this.activeFilters = [];
                return;
            }

            const chips = [];
            const elements = form.querySelectorAll('select[name], input[type="date"][name]');

            elements.forEach((el) => {
                const name = el.getAttribute('name');
                if (!name || name === this.searchName) return;

                const val = (el.value || '').trim();
                const ignoreDefault = el.dataset.ignoreChipValue ?? '';
                if (val === '' || (ignoreDefault !== '' && val === ignoreDefault)) return;

                let valueLabel = val;
                if (el.tagName === 'SELECT') {
                    const selectedOption = el.options[el.selectedIndex];
                    valueLabel = selectedOption ? selectedOption.text.trim() : val;
                }

                const groupLabel = el.dataset.filterLabel || el.getAttribute('aria-label') || name;
                chips.push({ name, label: groupLabel, value: val, valueLabel });
            });

            this.activeFilters = chips;
        },

        onSearchInput() {
            clearTimeout(this.debounceTimer);
            clearTimeout(this.suggestTimer);
            this.errorMessage = '';

            if (this.submittingSuggest) {
                return;
            }

            const trimmed = this.query.trim();

            if (Array.from(trimmed).length > this.maxLength) {
                this.errorMessage = `Kata kunci pencarian maksimal ${this.maxLength} karakter.`;
                return;
            }

            if (this.suggestEndpoint) {
                if (Array.from(trimmed).length >= this.suggestMinLength) {
                    this.suggestTimer = setTimeout(() => this.fetchSuggestions(trimmed), 220);
                } else {
                    this.suggestOpen = false;
                    this.suggestResults = [];
                }
            }

            if (this.minLength > 0 && trimmed.length > 0 && Array.from(trimmed).length < this.minLength) {
                this.errorMessage = `Masukkan minimal ${this.minLength} karakter untuk mencari.`;
                return;
            }

            this.debounceTimer = setTimeout(() => this.applyFilters({ allowShortSearch: false }), this.debounceMs);
        },

        onFilterChange() {
            this.refreshActiveFilters();
            if (!this.mobileFilterOpen) {
                this.applyFilters({ allowShortSearch: true });
            }
        },

        onSortSelect(value) {
            const form = this.$refs.form;
            if (!form) return;
            const sortControl = form.querySelector('[data-sort-control]');
            if (sortControl) {
                sortControl.value = value;
            }
            this.mobileSortOpen = false;
            this.refreshActiveFilters();
            this.applyFilters({ allowShortSearch: true });
        },

        applyMobileFilters() {
            this.mobileFilterOpen = false;
            this.refreshActiveFilters();
            this.applyFilters({ allowShortSearch: true });
        },

        removeFilter(name) {
            const form = this.$refs.form;
            if (!form) return;

            const control = form.querySelector(`[name="${CSS.escape(name)}"]`);
            if (control) {
                control.value = control.dataset.ignoreChipValue ?? '';
            }
            this.refreshActiveFilters();
            this.applyFilters({ allowShortSearch: true });
        },

        resetAll() {
            const form = this.$refs.form;
            if (!form) return;

            this.query = '';
            if (this.$refs.searchInput) {
                this.$refs.searchInput.value = '';
            }
            this.errorMessage = '';
            this.suggestOpen = false;
            this.suggestResults = [];
            this.mobileFilterOpen = false;
            this.mobileSortOpen = false;

            form.querySelectorAll('select[name], input[type="date"][name]').forEach((el) => {
                el.value = el.dataset.ignoreChipValue ?? '';
            });

            this.refreshActiveFilters();

            if (this.targetSelector && document.querySelector(this.targetSelector)) {
                const targetUrl = this.resetUrl
                    ? new URL(this.resetUrl, window.location.origin)
                    : this.buildUrlFromForm(form);
                this.fetchPage(targetUrl);
            } else if (this.resetUrl) {
                window.location.assign(this.resetUrl);
            }
        },

        validateForm(form, allowShortSearch) {
            const trimmed = this.query.trim();

            if (Array.from(trimmed).length > this.maxLength) {
                return `Kata kunci pencarian maksimal ${this.maxLength} karakter.`;
            }

            if (!allowShortSearch && this.minLength > 0 && trimmed.length > 0 && Array.from(trimmed).length < this.minLength) {
                return `Masukkan minimal ${this.minLength} karakter untuk mencari.`;
            }

            const pairs = [
                ['date_from', 'date_to'],
                ['tgl_awal', 'tgl_akhir'],
            ];

            for (const [startName, endName] of pairs) {
                const startVal = form.querySelector(`[name="${startName}"]`)?.value || '';
                const endVal = form.querySelector(`[name="${endName}"]`)?.value || '';
                if (startVal !== '' && endVal !== '' && endVal < startVal) {
                    return 'Tanggal akhir tidak boleh lebih awal dari tanggal awal.';
                }
            }

            return '';
        },

        buildUrlFromForm(form) {
            const url = new URL(form.getAttribute('action') || window.location.href, window.location.origin);
            url.search = '';

            for (const [key, value] of new FormData(form).entries()) {
                if (typeof value === 'string' && value.trim() !== '') {
                    url.searchParams.set(key, value.trim());
                }
            }

            url.searchParams.delete('page');
            url.searchParams.delete('kategori_page');
            url.searchParams.delete('drawer_page');

            return url;
        },

        applyFilters(options = {}) {
            const form = this.$refs.form;
            if (!form) return;

            const validationError = this.validateForm(form, Boolean(options.allowShortSearch));
            if (validationError) {
                this.errorMessage = validationError;
                return;
            }

            const url = this.buildUrlFromForm(form);

            if (!this.targetSelector || !document.querySelector(this.targetSelector)) {
                form.requestSubmit();
                return;
            }

            this.fetchPage(url);
        },

        async fetchPage(url) {
            this.fetchController?.abort();
            const controller = new AbortController();
            this.fetchController = controller;

            this.loading = true;
            this.errorMessage = '';

            try {
                const response = await fetch(url, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        Accept: 'text/html, application/json',
                    },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (response.status === 422) {
                    const payload = await response.json().catch(() => null);
                    const firstError = payload?.errors ? Object.values(payload.errors).flat()[0] : null;
                    this.errorMessage = firstError || payload?.message || 'Filter pencarian tidak valid.';
                    return;
                }

                if (!response.ok) {
                    throw new Error('Hasil pencarian gagal dimuat. Silakan coba lagi.');
                }

                const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
                const source = doc.querySelector(this.targetSelector);
                const target = document.querySelector(this.targetSelector);

                if (!source || !target) {
                    throw new Error('Kontainer hasil pencarian tidak ditemukan.');
                }

                target.innerHTML = source.innerHTML;
                target.hidden = false;

                for (const selector of this.syncSelectors) {
                    const extraSource = doc.querySelector(selector);
                    const extraTarget = document.querySelector(selector);
                    if (extraSource && extraTarget) {
                        extraTarget.innerHTML = extraSource.innerHTML;
                        if ('value' in extraTarget && 'value' in extraSource) {
                            extraTarget.value = extraSource.value;
                        }
                    }
                }

                window.history.replaceState({}, '', url);

                if (window.Alpine) {
                    window.Alpine.initTree(target);
                }

                this.$el.dispatchEvent(new CustomEvent('live-filter:updated', {
                    bubbles: true,
                    detail: {
                        search: url.searchParams.get(this.searchName) || '',
                        url: url.toString(),
                    },
                }));
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }
                this.errorMessage = error?.message || 'Terjadi kesalahan saat memuat data.';
            } finally {
                if (this.fetchController === controller) {
                    this.loading = false;
                    this.fetchController = null;
                }
            }
        },

        async fetchSuggestions(query) {
            this.suggestController?.abort();
            const controller = new AbortController();
            this.suggestController = controller;
            this.suggestLoading = true;
            this.suggestOpen = true;
            this.suggestMessage = '';

            try {
                const response = await fetch(`${this.suggestEndpoint}?q=${encodeURIComponent(query)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (!response.ok) {
                    const errorPayload = await response.json().catch(() => null);
                    if (response.status === 422 && errorPayload?.message) {
                        this.suggestResults = [];
                        this.suggestMessage = errorPayload.message;
                        return;
                    }
                    throw new Error('Search request failed');
                }

                const payload = await response.json();
                this.suggestResults = Array.isArray(payload.data) ? payload.data : [];
                this.suggestMessage = payload.message || '';
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }
                this.suggestResults = [];
                this.suggestMessage = 'Saran pencarian tidak dapat dimuat.';
            } finally {
                if (this.suggestController === controller) {
                    this.suggestLoading = false;
                }
            }
        },

        segments(value) {
            return toSegments(value, this.query);
        },

        chooseSuggestion(item) {
            this.submittingSuggest = true;
            this.query = item.primary;
            if (this.$refs.searchInput) {
                this.$refs.searchInput.value = item.primary;
            }
            this.suggestOpen = false;
            this.applyFilters({ allowShortSearch: true });
            queueMicrotask(() => {
                this.submittingSuggest = false;
            });
        },
    };
}
