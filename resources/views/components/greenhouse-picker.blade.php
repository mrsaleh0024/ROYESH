@props(['id', 'title', 'options', 'destination', 'selected' => null])

<div x-data="{
    hasResults: true,
    normalize(value) {
        return value.toLocaleLowerCase().replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
            .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit))
            .replace(/[يك]/g, letter => letter === 'ي' ? 'ی' : 'ک').replace(/[\s‌‍-]/g, '');
    },
    filter(value) {
        const query = this.normalize(value);
        this.hasResults = false;
        for (const result of this.$refs.results.children) {
            result.hidden = !this.normalize(result.textContent).includes(query);
            this.hasResults ||= !result.hidden;
        }
    },
    open() {
        this.$refs.search.value = '';
        this.filter('');
        this.$refs.picker.showModal();
    }
}">
    <button type="button" class="workspace-button {{ $selected ? 'workspace-button--secondary' : '' }}" @click="open()" aria-haspopup="dialog" aria-controls="{{ $id }}">{{ $slot }}</button>
    <dialog id="{{ $id }}" x-ref="picker" @click.self="$el.close()" aria-labelledby="{{ $id }}-title"
        class="m-auto w-[min(92vw,30rem)] rounded-2xl border border-gray-200 bg-white p-4 text-gray-900 shadow-xl backdrop:bg-gray-900/40 sm:p-5">
        <div class="flex items-center justify-between gap-3">
            <h2 id="{{ $id }}-title" class="font-bold">{{ $title }}</h2>
            <form method="dialog"><button class="workspace-button workspace-button--secondary">بستن</button></form>
        </div>
        <label class="mt-3 block text-sm font-medium">
            نام یا کد گلخانه
            <input x-ref="search" @input="filter($event.target.value)" type="search" autofocus
                placeholder="مثلاً گلخانه بهار"
                class="mt-2 block min-h-11 w-full rounded-xl border-gray-300 focus:border-green-800 focus:ring-green-800">
        </label>
        <ul x-ref="results" class="mt-3 max-h-64 divide-y divide-gray-100 overflow-y-auto">
            @foreach ($options as $option)
                <li>
                    <a @if ($selected?->id === $option->id) aria-current="true" @endif
                        class="flex min-h-11 items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm transition-colors hover:bg-gray-50 focus-visible:outline-green-800 aria-[current=true]:bg-gray-50"
                        href="{{ route($destination, ['greenhouse' => $option->id]) }}">
                        <span class="min-w-0 break-words font-semibold">{{ $option->name }}</span>
                        <bdi class="shrink-0 text-gray-600">{{ $option->greenhouse_code }}</bdi>
                    </a>
                </li>
            @endforeach
        </ul>
        <p x-cloak x-show="!hasResults" role="status" class="px-3 py-3 text-sm text-gray-600">{{ $options->isEmpty() ? 'گلخانه‌ای در دسترس نیست.' : 'گلخانه‌ای مطابق جست‌وجو پیدا نشد.' }}</p>
    </dialog>
</div>
