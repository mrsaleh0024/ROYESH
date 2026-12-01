export default function assistantChat() {
    return {
        messages: [],
        draft: '',
        busy: false,
        error: '',
        request: null,
        storageKey: '',
        endpoint: '',
        contextName: '',
        canSeeHistory: false,

        openChat(context = {}) {
            const endpoint = context.endpoint || this.$root.dataset.chatEndpoint;
            const storageKey = this.$root.dataset.storageKey + ':' + (context.id || 'general');
            if (this.storageKey !== storageKey) {
                this.destroy();
                this.request = null;
                this.busy = false;
                this.error = '';
                this.draft = '';
                this.storageKey = storageKey;
                this.endpoint = endpoint;
                this.contextName = context.name || '';
                this.canSeeHistory = Boolean(context.history);
                try {
                    const saved = JSON.parse(sessionStorage.getItem(this.storageKey) ?? '[]');
                    this.messages = Array.isArray(saved) ? saved : [];
                } catch {
                    this.messages = [];
                }
            }
            const dialog = this.$root.closest('dialog');
            if (!dialog.open) {
                const opener = context.opener || document.activeElement;
                opener?.focus();
                dialog.addEventListener('close', () => opener?.focus(), { once: true });
                dialog.showModal();
            }
            this.scrollToLatest();
        },

        closeChat() {
            this.$root.closest('dialog').close();
        },

        submitOnEnter(event) {
            if (event.shiftKey || event.altKey || event.ctrlKey || event.metaKey || event.isComposing
                || event.keyCode === 229 || matchMedia('(pointer: coarse)').matches) return;

            event.preventDefault();
            this.send();
        },

        destroy() {
            this.request?.abort();
        },

        persist() {
            try {
                sessionStorage.setItem(this.storageKey, JSON.stringify(this.messages));
            } catch {
                this.error = 'فضای ذخیره مرورگر در دسترس نیست. گفت‌وگو در همین صفحه قابل مشاهده است.';
            }
        },

        newChat() {
            this.request?.abort();
            this.request = null;
            this.messages = [];
            this.draft = '';
            this.error = '';
            this.busy = false;
            try {
                sessionStorage.removeItem(this.storageKey);
            } catch {
                // The visible conversation has already been cleared.
            }
            this.$nextTick(() => this.$refs.composer.focus());
        },

        async send(question = this.draft, mode = null) {
            const message = question.trim();
            if (!message || this.busy) return;

            const request = new AbortController();
            this.request = request;
            this.busy = true;
            this.error = '';
            this.draft = message;
            this.scrollToLatest();

            try {
                const response = await fetch(this.endpoint, {
                    method: 'POST',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    signal: request.signal,
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({
                        mode,
                        question: message,
                        previous_mode: this.messages.at(-1)?.result.mode ?? null,
                        previous_questions: this.messages.slice(-3).map(turn => turn.question),
                    }),
                });
                if (!response.ok) {
                    this.error = {
                        401: 'نشست شما پایان یافته است. دوباره وارد شوید.',
                        403: 'دسترسی به این پرونده یا تاریخچه آن را ندارید.',
                        419: 'نشست شما پایان یافته است. صفحه را تازه‌سازی کنید.',
                        422: 'پرسش را کوتاه‌تر کنید و دوباره بفرستید.',
                        429: 'درخواست‌های زیادی ارسال شده است. کمی بعد دوباره تلاش کنید.',
                    }[response.status] ?? 'پاسخ دریافت نشد. لطفاً دوباره تلاش کنید.';
                    return;
                }
                const result = await response.json();
                if (request.signal.aborted) return;

                this.messages.push({ question: message, result });
                this.draft = '';
                this.persist();
                this.scrollToLatest(true);
            } catch {
                if (!request.signal.aborted) this.error = 'ارتباط قطع شد. دوباره تلاش کنید.';
            } finally {
                if (this.request === request) {
                    this.request = null;
                    this.busy = false;
                }
            }
        },

        scrollToLatest(focus = false) {
            this.$nextTick(() => {
                const latest = Array.from(this.$refs.thread.querySelectorAll('[data-chat-turn]')).at(-1);
                const thread = this.$refs.thread;
                if (!latest) return;

                thread.scrollTop += latest.getBoundingClientRect().top - thread.getBoundingClientRect().top;
                if (focus) latest.focus({ preventScroll: true });
            });
        },

        showEvidence(turn, number) {
            const card = this.$refs.thread.querySelector('[data-evidence="' + turn + '-' + number + '"]');
            if (!card) return;

            card.open = true;
            card.querySelector('summary').focus({ preventScroll: true });
            card.scrollIntoView({ block: 'nearest' });
        },

        relatedFiles(cards) {
            return Array.from(new Map(cards.filter(card => card.reference).map(({ reference }) => [reference.file_url, reference])).values());
        },

        localUrl(value) {
            if (!value) return null;
            try {
                const url = new URL(value, location.href);
                return url.origin === location.origin ? url.href : null;
            } catch {
                return null;
            }
        },
    };
}
