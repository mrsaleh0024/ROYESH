@props(['notes', 'action', 'editable', 'relatedNotes' => null])

<section id="internal-notes" aria-labelledby="internal-notes-title" class="min-w-0 scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-4 sm:p-5">
    <h2 id="internal-notes-title" class="text-lg font-bold">یادداشت‌های داخلی</h2>
    @if (session('notes_notice'))
        <p role="status" class="mt-2 text-sm font-semibold text-green-900">{{ session('notes_notice') }}</p>
    @endif
    <p class="mt-3 whitespace-pre-wrap break-words text-sm leading-7 text-gray-700">{{ filled($notes) ? $notes : 'یادداشتی ثبت نشده است.' }}</p>
    @if ($editable)
        <details class="mt-2" @if ($errors->notes->any()) open @endif>
            <summary class="min-h-11 cursor-pointer rounded-lg py-2.5 text-sm font-semibold text-green-900 focus-visible:outline focus-visible:outline-green-800">{{ filled($notes) ? 'ویرایش یادداشت' : 'افزودن یادداشت' }}</summary>
            <form method="POST" action="{{ $action }}" class="grid gap-3">
                @csrf
                @method('PATCH')
                <label for="internal-notes-input" class="sr-only">متن یادداشت داخلی</label>
                <textarea id="internal-notes-input" name="notes" rows="4" maxlength="10000" class="w-full rounded-xl border-gray-300">{{ old('notes', $notes) }}</textarea>
                @error('notes', 'notes') <p data-field-error="notes" role="alert" class="text-sm text-red-800">{{ $message }}</p> @enderror
                <button type="submit" class="workspace-button justify-self-end">ذخیره یادداشت</button>
            </form>
        </details>
    @endif
    @if (filled($relatedNotes))
        <h3 class="mt-4 border-t border-gray-200 pt-3 text-sm font-semibold">یادداشت مشتری مرتبط</h3>
        <p class="mt-1 whitespace-pre-wrap break-words text-sm leading-7 text-gray-700">{{ $relatedNotes }}</p>
    @endif
</section>
