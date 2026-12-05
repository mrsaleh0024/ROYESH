let pendingConfirmation;

export function confirmAction(message, action, destructive = false) {
    if (pendingConfirmation) return Promise.resolve(false);

    const dialog = document.createElement('dialog');
    dialog.className = 'action-confirmation';
    dialog.dir = 'rtl';
    dialog.setAttribute('aria-labelledby', 'action-confirmation-title');
    dialog.setAttribute('aria-describedby', 'action-confirmation-message');
    dialog.innerHTML = `
        <form method="dialog">
            <h2 id="action-confirmation-title">تأیید عملیات</h2>
            <p id="action-confirmation-message"></p>
            <div class="action-confirmation-buttons">
                <button value="cancel" autofocus>انصراف</button>
                <button value="confirm"></button>
            </div>
        </form>`;
    dialog.querySelector('p').textContent = message;
    const confirm = dialog.querySelector('[value="confirm"]');
    if (action) {
        confirm.textContent = action;
    } else {
        confirm.remove();
        dialog.querySelector('h2').textContent = 'درخواست انجام نشد';
        dialog.querySelector('[value="cancel"]').textContent = 'بستن';
    }
    if (destructive) confirm.dataset.destructive = '';

    const origin = document.activeElement;
    (origin?.closest('dialog[open]') ?? document.body).append(dialog);
    pendingConfirmation = new Promise(resolve => {
        dialog.addEventListener('close', () => {
            const accepted = dialog.returnValue === 'confirm';
            dialog.remove();
            pendingConfirmation = null;
            if (origin?.isConnected && !origin.matches(':disabled')) origin.focus({ preventScroll: true });
            resolve(accepted);
        }, { once: true });
    });
    dialog.showModal();
    return pendingConfirmation;
}

const approvedForms = new WeakSet();

document.addEventListener('submit', async event => {
    const form = event.target;
    if (!form.matches('form[data-confirm]') || approvedForms.has(form) || event.defaultPrevented) return;

    event.preventDefault();
    const submitter = event.submitter;
    if (!await confirmAction(form.dataset.confirm, form.dataset.confirmAction, form.hasAttribute('data-confirm-danger'))) return;
    if (!form.isConnected || (submitter && (submitter.form !== form || submitter.disabled))) return;
    approvedForms.add(form);
    try {
        form.requestSubmit(submitter ?? undefined);
    } finally {
        approvedForms.delete(form);
    }
});

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => fail(async ({ status, preventDefault }) => {
        if (status === 419) {
            preventDefault();
            if (await confirmAction('نشست این صفحه پایان یافته است. صفحه را تازه کنید و دوباره تلاش کنید.', 'تازه‌سازی صفحه')) {
                window.location.reload();
            }
            return;
        }

        const messages = {
            0: 'ارتباط با هوکارو برقرار نشد. اتصال اینترنت را بررسی کنید و دوباره تلاش کنید.',
            403: 'دسترسی لازم برای انجام این کار را ندارید.',
            404: 'این مورد دیگر در دسترس نیست. صفحه را تازه کنید و دوباره تلاش کنید.',
            413: 'حجم فایل‌ها بیشتر از حد مجاز است. فایل کوچک‌تری انتخاب کنید.',
            429: 'درخواست‌های زیادی فرستاده‌اید. کمی صبر کنید و دوباره تلاش کنید.',
        };
        const message = messages[status] ?? (status >= 500 ? 'هوکارو نتوانست درخواست را کامل کند. کمی بعد دوباره تلاش کنید.' : null);
        if (message) {
            preventDefault();
            await confirmAction(message, null);
        }
    }));
});
