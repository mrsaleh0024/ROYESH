import catalogFilter from './catalog-filter';
import formAccordion from './form-accordion';
import jalaliCalendar from './jalali-calendar';
import assistantChat from './assistant-chat';
import assistantHealth from './assistant-health';
// Livewire 3 ships Alpine and starts it for us, so app.js must NOT start a
// second copy. Instead, register Alpine components/plugins on the instance
// Livewire exposes, inside the `alpine:init` hook.
//
// Plugins follow the same pattern:
// import focus from '@alpinejs/focus';
// document.addEventListener('alpine:init', () => window.Alpine.plugin(focus));

import recordPrompts from './record-prompts';

let activeNavigation = null;
let queuedNavigation = null;
let navigationSwapped = false;
let navigationFallback;

// Livewire applies navigation responses as they arrive. Keep page swaps in
// order so a slower dashboard request cannot overwrite a later destination.
document.addEventListener('livewire:navigate', (event) => {
    if (event.defaultPrevented) return;

    const { url, history } = event.detail;
    if (!activeNavigation) {
        if (url.origin === window.location.origin) activeNavigation = url.href;
        return;
    }

    event.preventDefault();
    clearTimeout(navigationFallback);

    if (history) {
        // The browser has already moved to the requested history entry.
        window.location.reload();
        return;
    }

    queuedNavigation = url.href === activeNavigation ? null : url.href;
    if (queuedNavigation) {
        navigationFallback = setTimeout(() => window.location.assign(queuedNavigation), 4000);
    }
});

document.addEventListener('livewire:navigating', () => {
    navigationSwapped = true;
});

document.addEventListener('livewire:navigated', () => {
    // Livewire also emits this event on the initial page load.
    if (!navigationSwapped) return;

    navigationSwapped = false;
    activeNavigation = null;
    clearTimeout(navigationFallback);

    const destination = queuedNavigation;
    queuedNavigation = null;
    if (destination && destination !== window.location.href) {
        queueMicrotask(() => window.Livewire.navigate(destination));
    }
});

// Keep dashboard searches in the same navigation lifecycle as workspace links.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || !form.matches('form[data-navigate-search]') || !window.Livewire?.navigate) {
        return;
    }

    const url = new URL(form.action);
    url.search = new URLSearchParams(new FormData(form)).toString();
    event.preventDefault();
    window.Livewire.navigate(url.toString());
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('recordPrompts', recordPrompts);
    window.Alpine.data('catalogFilter', catalogFilter);
    window.Alpine.data('formAccordion', formAccordion);
    window.Alpine.data('jalaliCalendar', jalaliCalendar);
    window.Alpine.data('assistantChat', assistantChat);
    window.Alpine.data('assistantHealth', assistantHealth);
    window.Alpine.data('temperatureZone', () => ({
        open: true,
        temp: 22,

        get status() {
            if (this.temp < 18) {
                return { label: 'Too cold — vents closed.', tone: 'cold' };
            }

            if (this.temp > 26) {
                return { label: 'Too warm — open the vents.', tone: 'warm' };
            }

            return { label: 'Optimal range.', tone: 'ok' };
        },

        get badgeClass() {
            return {
                cold: 'bg-sky-400/10 text-sky-300',
                warm: 'bg-amber-400/10 text-amber-300',
                ok: 'bg-emerald-400/10 text-emerald-300',
            }[this.status.tone];
        },
    }));
});
