const MIN_QUERY_LENGTH = 3;
const DEBOUNCE_MS = 250;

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

export function createLiveSearch() {
    return {
        query: '',
        results: [],
        message: '',
        open: false,
        loading: false,
        submitting: false,
        endpoint: '',
        minLength: MIN_QUERY_LENGTH,
        timer: null,
        controller: null,

        init() {
            this.endpoint = this.$el.dataset.searchEndpoint || '';
            const parsedMinLength = Number(this.$el.dataset.minLength);
            this.minLength = Number.isFinite(parsedMinLength) && parsedMinLength > 0
                ? parsedMinLength
                : MIN_QUERY_LENGTH;
            this.$watch('query', (value) => this.schedule(value));
        },

        destroy() {
            clearTimeout(this.timer);
            if (this.controller) {
                this.controller.abort();
            }
        },

        schedule(value) {
            clearTimeout(this.timer);
            if (this.controller) {
                this.controller.abort();
            }

            if (this.submitting) {
                return;
            }

            const query = (value || '').trim();
            this.results = [];
            this.message = '';

            if (Array.from(query).length < this.minLength) {
                this.open = false;
                return;
            }

            this.timer = setTimeout(() => this.fetchResults(query), DEBOUNCE_MS);
        },

        async fetchResults(query) {
            this.loading = true;
            this.open = true;
            this.controller = new AbortController();

            try {
                const response = await fetch(`${this.endpoint}?q=${encodeURIComponent(query)}`, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: this.controller.signal,
                });

                if (!response.ok) {
                    const errorPayload = await response.json().catch(() => null);
                    if (response.status === 422 && errorPayload?.message) {
                        this.results = [];
                        this.message = errorPayload.message;
                        return;
                    }
                    throw new Error('Search request failed');
                }

                const payload = await response.json();
                this.results = Array.isArray(payload.data) ? payload.data : [];
                this.message = payload.message || '';
            } catch (error) {
                if (error && error.name === 'AbortError') {
                    return;
                }

                this.results = [];
                this.message = 'Pencarian tidak dapat diselesaikan. Silakan coba lagi.';
            } finally {
                this.loading = false;
            }
        },

        segments(value) {
            return toSegments(value, this.query);
        },

        choose(item) {
            this.submitting = true;
            this.query = item.primary;
            this.open = false;
            this.$refs.form.requestSubmit();
        },
    };
}

