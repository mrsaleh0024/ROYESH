@if (session('visit_status'))
    <div role="status" x-data="{ visible: true }" x-init="setTimeout(() => visible = false, 3800)" x-show="visible" x-transition.opacity
         class="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-md items-center gap-3 rounded-xl bg-green-800 p-4 text-sm font-semibold text-white shadow-lg">
        <svg class="h-6 w-6 shrink-0" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path class="visit-success-check" pathLength="1" d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        {{ session('visit_status') }}
    </div>
@endif
@if ($errors->any() && !old('_form'))
    <ul data-error-summary role="alert" class="my-4 list-inside list-disc rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800">
        @foreach ($errors->getMessages() as $field => $messages)
            @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
        @endforeach
    </ul>
@endif
