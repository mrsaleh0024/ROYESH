@props(['name', 'label', 'value' => '', 'minimum' => null, 'maximum' => null, 'clearable' => false])
@php
    $today = \App\Support\JalaliDate::fromGregorian(now('Asia/Tehran'));
    $normalized = str_replace('-', '/', \App\Support\Mobile::latinDigits((string) $value));
    if (preg_match('/^(\d{4})\/(\d{1,2})\/(\d{1,2})$/', $normalized, $parts) && (int) $parts[2] >= 1 && (int) $parts[2] <= 12) {
        $normalized = sprintf('%04d/%02d/%02d', $parts[1], $parts[2], $parts[3]);
    } else {
        $normalized = '';
    }
@endphp
<div x-data="jalaliCalendar(@js($normalized), @js($today), @js($minimum), @js($maximum))" data-field-wrapper class="min-w-0">
    <span class="block text-sm font-semibold">{{ $label }}</span>
    <input type="hidden" name="{{ $name }}" value="{{ $normalized }}" x-bind:value="value">
    <button type="button" data-error-control="{{ $name }}" x-on:click="open()" aria-haspopup="dialog"
        x-bind:aria-label="@js($label) + '، ' + display"
        class="mt-2 flex min-h-11 w-full items-center gap-2 rounded-xl border border-gray-300 bg-white px-3 text-sm font-semibold text-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700">
        <x-line-icon name="calendar-days" />
        <span x-text="display">{{ $normalized ?: 'انتخاب تاریخ' }}</span>
    </button>
    <dialog x-ref="dialog" aria-label="تقویم شمسی، {{ $label }}" dir="rtl"
        class="m-auto w-[calc(100%-2rem)] max-w-xs rounded-2xl border border-gray-200 bg-white p-3 text-gray-900 shadow-xl backdrop:bg-black/35"
        x-on:click.self="$refs.dialog.close()">
        <div class="flex items-center justify-between gap-2">
            <button type="button" x-on:click="changeMonth(-1)" aria-label="ماه قبل" class="grid size-11 place-items-center rounded-lg text-green-800 hover:bg-green-50"><x-line-icon name="chevron-left" class="rotate-180" /></button>
            <span x-text="title" aria-live="polite" class="text-sm font-bold"></span>
            <button type="button" x-on:click="changeMonth(1)" aria-label="ماه بعد" class="grid size-11 place-items-center rounded-lg text-green-800 hover:bg-green-50"><x-line-icon name="chevron-left" /></button>
        </div>
        <div class="mt-2 grid grid-cols-7 gap-1 text-center">
            @foreach (['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'] as $day)
                <abbr title="{{ $day }}" class="py-1 text-xs text-gray-600 no-underline">{{ mb_substr($day, 0, 1) }}</abbr>
            @endforeach
            <template x-for="day in days" :key="day.id">
                <div>
                    <template x-if="day.label">
                        <button type="button" x-text="day.label" x-on:click="choose(day.id)" x-bind:disabled="day.disabled"
                            x-bind:aria-pressed="day.id === value" x-bind:data-today="day.id === today ? '' : null" x-bind:aria-current="day.id === today ? 'date' : null"
                            class="min-h-10 w-full rounded-lg text-sm hover:bg-green-50 focus-visible:outline focus-visible:outline-green-700 aria-pressed:bg-green-700 aria-pressed:text-white disabled:text-gray-400 disabled:hover:bg-transparent"></button>
                    </template>
                </div>
            </template>
        </div>
        <div class="mt-2 flex justify-between border-t border-gray-200 pt-2">
            <button type="button" x-on:click="$refs.dialog.close()" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-green-800 hover:bg-green-50">بستن</button>
            @if ($clearable)
                <button type="button" x-show="value" x-on:click="choose('')" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-green-800 hover:bg-green-50">پاک کردن</button>
            @endif
        </div>
    </dialog>
</div>
