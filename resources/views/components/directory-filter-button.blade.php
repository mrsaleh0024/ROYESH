@props(['dialog', 'filters'])

<button type="button" @click="$refs.filters.showModal()" aria-haspopup="dialog" aria-controls="{{ $dialog }}"
                    class="inline-flex min-h-12 items-center gap-1.5 rounded-xl border border-gray-300 bg-white px-2.5 text-sm font-semibold text-gray-800 hover:bg-green-50 sm:px-3">
                    <x-line-icon name="sliders-horizontal" class="!size-4" /> فیلترها
                    @if($filters) <span class="rounded-full bg-green-50 px-1.5 text-xs text-green-900">{{ count($filters) }}</span> @endif
                </button>
