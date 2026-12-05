import { confirmAction } from './action-confirmation';
import { setFieldError, showFormErrors } from './form-feedback';

export default function assistantHistory(activeConversation) {
    const pages = new Map();
    let navigation = 0;
    let cacheVersion = 0;
    const prefetches = new Map();

    function invalidatePages() {
        cacheVersion++;
        pages.clear();
        prefetches.clear();
    }

    function remember(url, page) {
        if (pages.size >= 20) pages.delete(pages.keys().next().value);
        pages.set(url, page);
        return page;
    }

    async function readPage(url) {
        const response = await fetch(url, { cache: 'no-store', headers: { 'X-Assistant-Fragment': '1', 'X-Requested-With': 'XMLHttpRequest' } });
        if (!response.ok) throw new Error('Conversation unavailable');
        return new DOMParser().parseFromString(await response.text(), 'text/html');
    }

    return {
        activeConversation,
        embedded: window.self !== window.top,
        loading: false,
        posting: false,
        chatError: '',

        prefetchChat(event) {
            const link = event.target.closest('[data-chat-link]');
            if (!link || pages.has(link.href) || prefetches.has(link.href) || prefetches.size >= 2 || this.posting
                || this.$root.querySelector('.assistant-composer[aria-busy="true"]')) return;
            const url = link.href;
            const version = cacheVersion;
            const pending = readPage(url).then(page => {
                if (version === cacheVersion) remember(url, page);
                return page;
            }).catch(() => null).finally(() => {
                if (prefetches.get(url) === pending) prefetches.delete(url);
            });
            prefetches.set(url, pending);
        },

        followChatLink(event) {
            const link = event.target.closest('[data-chat-link], [data-history-pagination] a, [data-message-pagination] a');
            if (!link || event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            if (!this.activeConversation && link === this.$refs.newThread) {
                this.$refs.history.close();
                document.getElementById('assistant-text')?.focus();
                return;
            }
            this.loadChat(link.href);
        },

        async loadChat(url, push = true, useCache = true) {
            const current = ++navigation;
            const cached = useCache ? pages.get(url) : null;
            this.loading = !cached;
            this.chatError = '';
            try {
                const page = cached || (useCache && await prefetches.get(url)) || await readPage(url);
                if (current === navigation && !cached) remember(url, page);
                if (current === navigation) this.showChat(page, url, push);
            } catch {
                if (current === navigation) this.chatError = 'گفت‌وگو باز نشد. دوباره تلاش کنید.';
            } finally {
                if (current === navigation) this.loading = false;
            }
        },

        showChat(page, url, push = true) {
            const chat = page.querySelector('.assistant-conversation-body');
            const threadList = page.querySelector('[data-thread-list]');
            if (!chat || !threadList) throw new Error('Conversation missing');

            const replacement = chat.cloneNode(true);
            this.$root.querySelector('.assistant-conversation-body').replaceWith(replacement);
            this.$refs.history.querySelector('[data-thread-list]').replaceWith(threadList.cloneNode(true));
            const pagination = page.querySelector('[data-history-pagination]');
            this.$refs.history.querySelector('[data-history-pagination]').replaceWith(pagination.cloneNode(true));
            const breadcrumbs = page.querySelector('.workspace-breadcrumbs');
            if (breadcrumbs) document.querySelector('.workspace-breadcrumbs')?.replaceWith(breadcrumbs.cloneNode(true));
            this.activeConversation = Boolean(chat.dataset.conversationId);
            const newThread = page.querySelector('[data-chat-new]');
            this.$refs.newThread.href = this.embedded ? newThread.dataset.embeddedHref : newThread.href;
            this.$refs.history.close();
            if (push && url !== location.href) history.pushState(null, '', url);
            this.$nextTick(() => {
                if (replacement.querySelector('[data-field-error], [data-form-error]')) {
                    showFormErrors(replacement);
                    return;
                }
                const anchor = new URL(url).hash.slice(1);
                if (anchor) document.getElementById(anchor)?.scrollIntoView({ block: 'nearest' });
                else if (push) this.$root.scrollIntoView({ block: 'start' });
            });
        },

        reloadChat(turn) {
            invalidatePages();
            const url = new URL(location.href);
            if (turn) {
                url.searchParams.delete('branch');
                url.searchParams.set('turn_message', turn);
                url.hash = 'message-' + turn;
            }
            return this.loadChat(url.href, true, false);
        },

        async applyChatResponse(response) {
            const current = ++navigation;
            this.loading = false;
            invalidatePages();
            this.chatError = '';
            try {
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                if (current === navigation) {
                    const url = new URL(response.url);
                    const target = url.searchParams.get('turn_message');
                    if (target) url.hash = 'message-' + target;
                    this.showChat(page, url.href);
                }
            } catch {
                if (current === navigation) this.chatError = 'نمایش پیام‌ها به‌روز نشد. دوباره گفتگو را باز کنید.';
            }
        },

        async submitChatForm(event) {
            const form = event.target;
            if (event.defaultPrevented || !form.closest('.assistant-conversation-body') || form.method !== 'post') return;
            event.preventDefault();
            if (this.posting) return;

            const button = event.submitter;
            this.posting = true;
            if (button) button.disabled = true;
            form.querySelector('[data-chat-form-error]')?.remove();
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { Accept: 'application/json', 'X-Assistant-Fragment': '1' },
                });
                if (!form.isConnected) {
                    invalidatePages();
                    return;
                }
                if (response.status === 204) {
                    await this.reloadChat(response.headers.get('X-Assistant-Turn'));
                } else if (response.ok) {
                    await this.applyChatResponse(response);
                } else {
                    const errors = response.status === 422 ? (await response.json()).errors ?? {} : {};
                    for (const [name, messages] of Object.entries(errors)) {
                        const field = form.elements.namedItem(name);
                        if (field instanceof HTMLElement && field.type !== 'hidden') {
                            setFieldError(field, messages[0], true);
                            return;
                        }
                    }
                    throw new Error(Object.values(errors).flat()[0] ?? 'عملیات انجام نشد. دوباره تلاش کنید.');
                }
            } catch (error) {
                if (!form.isConnected) return;
                const notice = document.createElement('p');
                notice.dataset.chatFormError = '';
                notice.className = 'assistant-inline-error';
                notice.setAttribute('role', 'alert');
                notice.textContent = error instanceof TypeError ? 'ارتباط برقرار نشد. دوباره تلاش کنید.' : error.message;
                form.append(notice);
            } finally {
                this.posting = false;
                if (button) button.disabled = false;
            }
        },
        busy: false,
        error: '',
        notice: '',

        async mutate(form, apply, prepare = null) {
            if (this.busy) return false;

            this.busy = true;
            this.error = '';
            this.notice = '';

            try {
                const prepared = await prepare?.();
                const response = await fetch(form.action, {
                    method: form.method,
                    body: new FormData(form),
                    headers: { Accept: 'application/json' },
                });

                if (response.status === 422 && form.elements.title) {
                    setFieldError(form.elements.title, 'نام گفت‌وگو باید بین ۱ تا ۱۰۰ نویسه باشد.', true);
                    return false;
                }

                if (!response.ok) {
                    this.error = {
                        401: 'برای ادامه دوباره وارد شوید.',
                        404: 'این گفت‌وگو دیگر در دسترس نیست.',
                        419: 'نشست شما پایان یافته است. دوباره وارد شوید.',
                        422: 'نام گفت‌وگو باید بین ۱ تا ۱۰۰ نویسه باشد.',
                    }[response.status] ?? 'عملیات انجام نشد. دوباره تلاش کنید.';
                    return false;
                }

                invalidatePages();
                apply(await response.json(), prepared);
                return true;
            } catch {
                this.error = 'عملیات کامل نشد. دوباره تلاش کنید.';
                return false;
            } finally {
                this.busy = false;
            }
        },

        renameThread(form) {
            const row = form.closest('[data-assistant-thread]');

            return this.mutate(form, ({ title }) => {
                row.querySelector('[data-thread-title]').textContent = title;
                form.elements.title.value = title;
                this.notice = 'نام گفت‌وگو تغییر کرد.';
            });
        },

        async deleteThread(form) {
            if (this.busy || !await confirmAction('این گفت‌وگو و پیوست‌هایش حذف می‌شوند.', 'حذف گفت‌وگو', true)) return;
            if (this.busy || !form.isConnected) return;

            const row = form.closest('[data-assistant-thread]');
            const deletingActive = row.getAttribute('aria-current') === 'page';
            const draftUrl = this.$refs.newThread.href;

            return this.mutate(form, (_result, replacement) => {
                if (deletingActive) {
                    this.$root.querySelector('.assistant-conversation-body').replaceWith(replacement.draft);
                    if (replacement.breadcrumbs) {
                        document.querySelector('.workspace-breadcrumbs')?.replaceWith(replacement.breadcrumbs);
                    }
                    ++navigation;
                    history.replaceState(null, '', draftUrl);
                    this.activeConversation = false;

                    for (const link of this.$refs.history.querySelectorAll('[data-history-pagination] a')) {
                        const url = new URL(draftUrl);
                        url.searchParams.set('threads_page', new URL(link.href).searchParams.get('threads_page'));
                        link.href = url.href;
                    }
                }

                row.remove();
                this.notice = 'گفت‌وگو حذف شد.';
                this.$refs.newThread.focus();
            }, deletingActive ? async () => {
                const response = await fetch(draftUrl, { cache: 'no-store' });
                if (!response.ok) throw new Error('Draft unavailable');

                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const draft = page.querySelector('.assistant-conversation-body');
                if (!draft) throw new Error('Draft missing');

                return { draft, breadcrumbs: page.querySelector('.workspace-breadcrumbs') };
            } : null);
        },
    };
}
