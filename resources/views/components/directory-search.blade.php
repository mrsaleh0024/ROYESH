@props(['action', 'id', 'label', 'placeholder', 'search', 'filters'])

<form method="GET" action="{{ $action }}" role="search" class="relative min-w-0 flex-1">
                @foreach($filters as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
                <input id="{{ $id }}" name="q" type="search" maxlength="150" value="{{ $search }}" placeholder="{{ $placeholder }}"
                    class="block min-h-12 w-full rounded-xl border-gray-300 pe-14 text-base focus:border-green-800 focus:ring-green-800 sm:text-sm" />
                <button type="submit" aria-label="جست‌وجو" title="جست‌وجو" class="absolute inset-y-0.5 end-0.5 grid w-11 place-items-center rounded-lg bg-green-950/[.06] text-green-900 hover:bg-green-100 focus-visible:outline focus-visible:outline-green-800">
                    <x-assistant-icon name="search" />
                </button>
            </form>
