<section aria-labelledby="visit-items-title" class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
    <h2 id="visit-items-title" class="text-sm font-bold">جزئیات بازدید <span class="font-normal text-gray-600">(اختیاری)</span></h2>
    <template x-for="(item, index) in items" x-bind:key="item.key ?? index">
        <div class="space-y-3 rounded-xl border border-gray-200 p-3" x-data="{ prefix: 'items[' + index + ']' }" x-effect="prefix = 'items[' + index + ']'">
            <div class="flex items-center justify-between gap-2">
                <h3 class="text-sm font-bold" x-text="{ observation: 'مشاهده', sample: 'نمونه', issue: 'مشکل' }[item.kind]"></h3>
                <button type="button" x-on:click="items.splice(index, 1)" class="min-h-11 rounded-lg px-2 text-sm text-red-700 hover:bg-red-50">حذف مورد</button>
            </div>
            <input type="hidden" x-bind:name="prefix + '[kind]'" x-bind:value="item.kind">
            <label class="block text-sm font-medium">عنوان
                <input data-visit-item-title x-bind:name="prefix + '[title]'" x-model="item.title" required maxlength="160" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
            </label>
            <template x-if="item.kind === 'sample'">
                <label class="block text-sm font-medium">کد نمونه
                    <input x-bind:name="prefix + '[sample_code]'" x-model="item.sample_code" required maxlength="80" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
                </label>
            </template>
            <label class="block text-sm font-medium">توضیح
                <textarea x-bind:name="prefix + '[description]'" x-model="item.description" x-bind:required="item.kind !== 'sample'" maxlength="6000" rows="2" class="mt-1 block w-full rounded-lg border-gray-300"></textarea>
            </label>
            <x-visit-item-location :zones="$zones" :cycles="$cycles" nested />
        </div>
    </template>
    <div class="flex flex-wrap gap-2" x-show="items.length < 20">
        @foreach (['observation' => ['مشاهده', 'clipboard'], 'sample' => ['نمونه', 'leaf'], 'issue' => ['مشکل', 'layers']] as $kind => [$label, $icon])
            @continue($kind === 'issue' && ! $canAddIssue)
            <button type="button" x-on:click="items.push({ key: 'new-' + nextItem++, kind: @js($kind), zone_id: '', cycle_id: '' }); $nextTick(() => $el.closest('section').querySelectorAll('[data-visit-item-title]')[items.length - 1]?.focus())"
                class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-green-50 px-3 text-sm font-semibold text-green-800 hover:bg-green-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700">
                <x-line-icon :name="$icon" />افزودن {{ $label }}
            </button>
        @endforeach
    </div>
</section>
