const standalone = window.matchMedia('(display-mode: standalone)');
const isAppleMobile = /iPhone|iPad|iPod/.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
let installPrompt;
let installed = false;

function syncInstallControls() {
    const manifest = document.querySelector('link[rel="manifest"]');
    const available = manifest && window.isSecureContext && window.self === window.top
        && !standalone.matches && !navigator.standalone && !installed
        && (installPrompt || isAppleMobile);

    document.querySelectorAll('[data-pwa-install]').forEach((control) => {
        control.hidden = !available;
    });
}

window.addEventListener('beforeinstallprompt', (event) => {
    if (isAppleMobile || !document.querySelector('[data-pwa-install]')) return;

    event.preventDefault();
    installPrompt = event;
    syncInstallControls();
});

window.addEventListener('appinstalled', () => {
    installed = true;
    installPrompt = null;
    syncInstallControls();
});

standalone.addEventListener('change', syncInstallControls);
window.addEventListener('pageshow', syncInstallControls);
document.addEventListener('livewire:navigated', syncInstallControls);

document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-pwa-trigger]');
    if (!trigger) return;

    const control = trigger.closest('[data-pwa-install]');
    if (!installPrompt) {
        control.querySelector('dialog').showModal();
        return;
    }

    const status = control.querySelector('[data-pwa-status]');
    status.textContent = '';
    trigger.disabled = true;

    try {
        const { outcome } = await installPrompt.prompt();
        installed ||= outcome === 'accepted';
        if (!installed) status.textContent = 'برای نصب دوباره، از منوی مرورگر استفاده کنید.';
    } catch {
        status.textContent = 'پنجره نصب باز نشد. گزینه نصب را در منوی مرورگر بررسی کنید.';
    } finally {
        trigger.disabled = false;
        installPrompt = null;
        if (!isAppleMobile && !installed) {
            trigger.classList.add('!hidden');
        } else {
            syncInstallControls();
        }
    }
});

const manifest = document.querySelector('link[rel="manifest"]');
if (manifest && window.isSecureContext && window.self === window.top && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register(new URL('service-worker.js', manifest.href)).catch((error) => {
        console.warn('Hookaro service worker registration failed', error);
    });
}

syncInstallControls();
