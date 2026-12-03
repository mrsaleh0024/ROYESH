export default function dashboardSearch(query) {
    let timer;
    let pending;

    return {
        query,
        interactive: false,
        loading: false,
        failed: false,
        results: [],

        change(value) {
            clearTimeout(timer);
            pending?.abort();
            this.query = value;
            this.interactive = true;
            this.results = [];
            this.failed = false;
            this.loading = Boolean(value.trim());

            if (this.loading) {
                timer = setTimeout(() => this.run(), 250);
            } else if (new URL(location.href).searchParams.has('q')) {
                const url = new URL(location.href);
                url.searchParams.delete('q');
                history.replaceState(history.state, '', url);
            }
        },

        async run() {
            clearTimeout(timer);
            pending?.abort();
            if (!this.query.trim()) {
                return;
            }

            this.interactive = true;
            this.loading = true;
            this.failed = false;
            this.results = [];
            const request = new AbortController();
            pending = request;
            const url = new URL(this.$refs.input.form.action);
            url.searchParams.set('q', this.query.trim());

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    cache: 'no-store',
                    signal: request.signal,
                });
                if (!response.ok) {
                    throw new Error('Search request failed');
                }
                const results = await response.json();
                if (!request.signal.aborted) {
                    this.results = results;
                }
            } catch {
                if (!request.signal.aborted) {
                    this.failed = true;
                }
            } finally {
                if (!request.signal.aborted) {
                    this.loading = false;
                }
            }
        },

        clear() {
            this.change('');
            this.$refs.input.focus();
        },

        destroy() {
            clearTimeout(timer);
            pending?.abort();
        },
    };
}
