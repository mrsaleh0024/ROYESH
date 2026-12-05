import './pwa-install';
import { confirmAction } from './action-confirmation';
import { setFieldError, showFormErrors } from './form-feedback';
import catalogFilter from './catalog-filter';
import dashboardSearch from './dashboard-search';
import formAccordion from './form-accordion';
import jalaliCalendar from './jalali-calendar';
import assistantChat from './assistant-chat';
import assistantHistory from './assistant-history';
import assistantHealth from './assistant-health';
import assistantRecorder, { assistantAudio, greenhousePicker } from './assistant-recorder';
// Livewire 3 ships Alpine and starts it for us, so app.js must NOT start a
// second copy. Instead, register Alpine components/plugins on the instance
// Livewire exposes, inside the `alpine:init` hook.
//
// Plugins follow the same pattern:
// import focus from '@alpinejs/focus';
// document.addEventListener('alpine:init', () => window.Alpine.plugin(focus));

import recordPrompts from './record-prompts';

document.addEventListener('alpine:init', () => {
    window.Alpine.magic('focusErrors', () => showFormErrors);
    window.Alpine.magic('fieldError', () => (field, message) => setFieldError(field, message, true));
    window.Alpine.magic('confirmAction', () => confirmAction);
    window.Alpine.data('recordPrompts', recordPrompts);
    window.Alpine.data('catalogFilter', catalogFilter);
    window.Alpine.data('dashboardSearch', dashboardSearch);
    window.Alpine.data('formAccordion', formAccordion);
    window.Alpine.data('jalaliCalendar', jalaliCalendar);
    window.Alpine.data('assistantChat', assistantChat);
    window.Alpine.data('assistantHistory', assistantHistory);
    window.Alpine.data('assistantHealth', assistantHealth);
    window.Alpine.data('assistantRecorder', assistantRecorder);
    window.Alpine.data('assistantAudio', assistantAudio);
    window.Alpine.data('assistantGreenhousePicker', greenhousePicker);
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
