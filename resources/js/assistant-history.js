import { confirmAction } from './action-confirmation';
import { setFieldError } from './form-feedback';

export default function assistantHistory(activeConversation) {
    return {
        activeConversation,
        busy: false,
        error: '',
        notice: '',

        get activeConversation() {
            return this.$refs.history.querySelector('[data-assistant-thread][aria-current="page"]');
        },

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
