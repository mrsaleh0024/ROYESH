@props(['label', 'formKey' => null])

<div x-data x-init="if (@js($formKey !== null && old('_form') === $formKey)) $nextTick(() => { $refs.dialog.showModal(); $focusErrors($refs.dialog) })">
    <button type="button" @click="$refs.dialog.showModal()" aria-haspopup="dialog" class="workspace-button workspace-button--secondary">{{ $label }}</button>
    <dialog x-ref="dialog" @click.self="$el.close()" aria-label="{{ $label }}" class="m-auto max-h-[85dvh] w-[calc(100%-1.5rem)] max-w-2xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-0 shadow-xl backdrop:bg-gray-950/40">
        <div class="space-y-3 p-4 sm:p-6">
            <header class="flex items-center justify-between gap-2 border-b border-gray-100 pb-2">
                <h3 class="font-bold">{{ $label }}</h3>
                <button type="button" @click="$refs.dialog.close()" class="assistant-icon-button hover:bg-gray-100" aria-label="بستن"><x-line-icon name="x" class="!size-4" /></button>
            </header>
            @if($formKey !== null && old('_form') === $formKey && $errors->any())
                <ul data-error-summary role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-900">
                    @foreach ($errors->getMessages() as $field => $messages)
                        @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
                    @endforeach
                </ul>
            @endif
            {{ $slot }}
        </div>
    </dialog>
</div>
