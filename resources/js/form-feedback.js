const fieldSelector = 'input:not([type="hidden"]), select, textarea, [data-error-control]';
const errorSelector = '[data-field-error], [data-form-error]';
const linkedErrors = new Map();
let nextId = 0;

function visible(element) {
    return element.getClientRects().length > 0 && (element.checkVisibility?.({ visibilityProperty: true, contentVisibilityAuto: true })
        ?? getComputedStyle(element).visibility !== 'hidden');
}

function reveal(element) {
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)').matches;
    element.focus({ preventScroll: true });
    element.scrollIntoView({ block: 'center', inline: 'nearest', behavior: reducedMotion ? 'instant' : 'smooth' });
}

function fieldName(name) {
    return (name ?? '').replace(/\[([^\]]*)\]/g, (_, index) => index ? '.' + index : '');
}

function matchesName(name, key) {
    const normalized = fieldName(name);
    return normalized !== '' && (normalized === key || key.startsWith(normalized + '.') || normalized.startsWith(key + '.'));
}

function findField(error, scope) {
    const key = error.dataset.fieldError?.replace(/\.\*$/, '');
    if (!key) return null;
    const candidates = [...scope.querySelectorAll(fieldSelector)].filter(field => {
        const model = field.getAttributeNames().find(name => name === 'wire:model' || name.startsWith('wire:model.'));
        return !field.disabled && [field.name, ...(field.dataset.errorControl ?? '').split(' '), model && field.getAttribute(model)]
            .some(name => matchesName(name, key));
    });

    const visibleCandidates = candidates.filter(visible);
    return visibleCandidates.find(field => error.parentElement.contains(field))
        ?? visibleCandidates[0]
        ?? revealCollapsedField(candidates, scope);
}

function revealCollapsedField(candidates, scope) {
    for (const field of candidates) {
        const details = field.closest('details:not([open])');
        if (!details || !scope.contains(details)) continue;
        details.open = true;
        if (visible(field)) return field;
        details.open = false;
    }
    return null;
}

function link(field, error) {
    error.id ||= 'field-error-' + ++nextId;
    const ids = new Set((field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(Boolean));
    ids.add(error.id);
    field.setAttribute('aria-describedby', [...ids].join(' '));
    field.setAttribute('aria-invalid', 'true');
    linkedErrors.set(error, field);
}

function unlink(error, field) {
    const ids = (field.getAttribute('aria-describedby') ?? '').split(/\s+/).filter(id => id && id !== error.id);
    if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
    else field.removeAttribute('aria-describedby');
    linkedErrors.delete(error);
    if (![...linkedErrors.values()].includes(field)) field.removeAttribute('aria-invalid');
}

let scheduled;
export function showFormErrors(root = document, moveFocus = true) {
    for (const [error, field] of linkedErrors) {
        if (!error.isConnected || !field.isConnected) unlink(error, field);
    }

    const errors = [...root.querySelectorAll(errorSelector)].filter(visible);
    let firstField = null;
    for (const error of errors) {
        const scope = error.closest('form, dialog, [data-error-scope], [wire\\:id]') ?? root;
        const field = findField(error, scope);
        if (!field) continue;

        const source = error.closest('[data-error-summary]');
        if (source) {
            const inline = document.createElement('span');
            inline.dataset.fieldError = error.dataset.fieldError;
            inline.textContent = error.textContent.trim();
            const group = field.closest('fieldset');
            const anchor = group && ['radio', 'checkbox'].includes(field.type) ? group : field.closest('[data-field-wrapper]') ?? field;
            anchor.after(inline);
            error.remove();
            if (!source.querySelector(errorSelector)) source.remove();
            link(field, inline);
        } else {
            link(field, error);
        }
        if (!firstField || (field.compareDocumentPosition(firstField) & Node.DOCUMENT_POSITION_FOLLOWING)) firstField = field;
    }
    if (!moveFocus || !errors.length) return;
    cancelAnimationFrame(scheduled);
    scheduled = requestAnimationFrame(() => {
        const target = firstField && visible(firstField) ? firstField : errors.find(visible);
        if (!target) return;
        if (target !== firstField) target.tabIndex = -1;
        reveal(target);
    });
}

function invalidMessage(field) {
    const validity = field.validity;
    if (validity.valueMissing) return field.type === 'checkbox' || field.type === 'radio' || field.tagName === 'SELECT'
        ? 'یک گزینه را انتخاب کنید.' : field.type === 'file' ? 'یک فایل انتخاب کنید.' : 'این فیلد را تکمیل کنید.';
    if (validity.typeMismatch && field.type === 'email') return 'ایمیل را به شکلی مانند name@example.com وارد کنید.';
    if (validity.patternMismatch) return field.title || 'مقدار را مطابق راهنمای همین فیلد وارد کنید.';
    if (validity.tooShort) return `حداقل ${field.minLength} نویسه وارد کنید.`;
    if (validity.tooLong) return `حداکثر ${field.maxLength} نویسه وارد کنید.`;
    if (validity.rangeUnderflow) return `مقداری برابر یا بیشتر از ${field.min} وارد کنید.`;
    if (validity.rangeOverflow) return `مقداری برابر یا کمتر از ${field.max} وارد کنید.`;
    if (validity.badInput || validity.stepMismatch) return 'مقدار معتبر وارد کنید.';
    return 'مقدار این فیلد را بررسی کنید.';
}

let firstInvalid;
document.addEventListener('invalid', event => {
    const field = event.target;
    if (!field.form || (!visible(field) && !revealCollapsedField([field], field.form))) return;
    event.preventDefault();

    setFieldError(field, invalidMessage(field));
    if (firstInvalid) return;
    firstInvalid = field;
    requestAnimationFrame(() => {
        if (firstInvalid?.isConnected && visible(firstInvalid)) reveal(firstInvalid);
        firstInvalid = null;
    });
}, true);

export function setFieldError(field, message, moveFocus = false) {
    if (!field) return;
    let error = [...linkedErrors].find(([item, control]) => control === field && item.hasAttribute('data-client-error'))?.[0];
    if (!error) {
        error = document.createElement('span');
        error.dataset.fieldError = field.dataset.errorControl ?? fieldName(field.name);
        error.dataset.clientError = '';
        error.setAttribute('role', 'alert');
        (field.closest('[data-field-wrapper]') ?? field).after(error);
        link(field, error);
    }
    error.textContent = message;
    if (moveFocus) reveal(field);
}

function clearClientError(event) {
    for (const [error, field] of linkedErrors) {
        if ((field === event.target || field.closest('[data-field-wrapper]')?.contains(event.target)) && error.hasAttribute('data-client-error')) {
            error.remove();
            unlink(error, field);
        }
    }
}

document.addEventListener('input', clearClientError);
document.addEventListener('change', clearClientError);
function scanPage() {
    requestAnimationFrame(() => showFormErrors());
}

document.addEventListener('livewire:navigated', scanPage);
document.addEventListener('livewire:init', () => {
    const beforeMorph = new WeakMap();
    window.Livewire.hook('morph', ({ el }) => {
        beforeMorph.set(el, [...el.querySelectorAll(errorSelector)].map(error => error.textContent.trim()).join('\n'));
    });
    window.Livewire.hook('morphed', ({ el }) => {
        const current = [...el.querySelectorAll(errorSelector)].map(error => error.textContent.trim()).join('\n');
        showFormErrors(el, Boolean(current) && current !== beforeMorph.get(el));
    });
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', scanPage);
} else {
    scanPage();
}
