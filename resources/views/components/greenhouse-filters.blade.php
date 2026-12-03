@props(['filters', 'options', 'search', 'canViewContact', 'canSeeVisits', 'showCards' => false])

<div x-data="{ province: @js((string) ($filters['province'] ?? '')), county: @js((string) ($filters['county'] ?? '')), city: @js((string) ($filters['city'] ?? '')) }">
    <button type="button" x-on:click="$refs.dialog.showModal()" aria-haspopup="dialog"
            class="inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-xl border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-800 hover:bg-gray-50">
        فیلترها
        @if ($filters !== [])
            <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs text-green-800">{{ count($filters) }} <span class="sr-only">فیلتر فعال</span></span>
        @endif
    </button>

    <dialog x-ref="dialog" aria-labelledby="greenhouse-filter-title" x-on:click.self="$refs.dialog.close()"
            class="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-lg overflow-y-auto rounded-2xl border border-gray-200 bg-white p-0 text-gray-900 shadow-xl backdrop:bg-gray-950/50">
        <div class="p-4 sm:p-6">
            <div class="mb-5 flex items-center justify-between gap-3">
                <h3 id="greenhouse-filter-title" class="text-lg font-bold">فیلتر گلخانه‌ها</h3>
                <button type="button" autofocus x-on:click="$refs.dialog.close()" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-gray-700 hover:bg-gray-100">بستن</button>
            </div>

            <form method="GET" action="{{ route('greenhouses.index') }}" class="space-y-4">
                @if ($showCards)<input type="hidden" name="view" value="cards">@endif
                @if ($search !== '')
                    <input type="hidden" name="q" value="{{ $search }}">
                @endif
                @if ($canViewContact)
                    <x-auth.input label="مشتری" name="customer" value="{{ $filters['customer'] ?? '' }}" maxlength="150" placeholder="نام یا شماره تماس مشتری" />
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium">استان
                        <select name="province" x-model="province" x-on:change="county = ''; city = ''" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه استان‌ها</option>
                            @foreach ($options['province'] as $option)
                                <option value="{{ $option->id }}" @selected(($filters['province'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($options['county']->isNotEmpty())
                        <label class="block text-sm font-medium">شهرستان
                            <select name="county" x-model="county" x-on:change="city = ''" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">همه شهرستان‌ها</option>
                                @foreach ($options['county'] as $option)
                                    <option value="{{ $option['id'] }}" x-bind:disabled="province !== '' && province !== '{{ $option['parent_id'] }}'" @selected(($filters['county'] ?? null) === $option['id'])>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="block text-sm font-medium">شهر
                        <select name="city" x-model="city" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه شهرها</option>
                            @foreach ($options['city'] as $option)
                                <option value="{{ $option->id }}" x-bind:disabled="(province !== '' && province !== '{{ $option->parent_id }}') || (county !== '' && county !== '{{ $option->meta['county_id'] ?? '' }}')" @selected(($filters['city'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">محصول فعال
                        <select name="crop" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه محصولات</option>
                            @foreach ($options['crop'] as $option)
                                <option value="{{ $option->id }}" @selected(($filters['crop'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">وضعیت پرونده
                        <select name="status" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه وضعیت‌ها</option>
                            @foreach (\App\Services\DashboardFilters::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>

                @if ($canSeeVisits)
                <fieldset class="space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-3">
                    <legend class="px-1 text-sm font-semibold text-gray-700">بازدید و مشکل</legend>
                    <label class="flex min-h-9 items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="open_issue" value="1" @checked(isset($filters['open_issue'])) class="rounded border-gray-300"> دارای مشکل باز</label>
                    <div class="grid grid-cols-2 gap-2">
                        <x-jalali-calendar name="visit_from" label="آخرین بازدید، از" :value="$filters['visit_from'] ?? ''" clearable />
                        <x-jalali-calendar name="visit_to" label="آخرین بازدید، تا" :value="$filters['visit_to'] ?? ''" clearable />
                    </div>
                </fieldset>
                @endif

                <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-2 border-t border-gray-200 bg-white py-2">
                    <a href="{{ route('greenhouses.index', array_filter(['q' => $search, 'view' => $showCards ? 'cards' : null])) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800 hover:underline">پاک کردن فیلترها</a>
                    <button type="submit" class="workspace-button">اعمال فیلترها</button>
                </div>
            </form>
        </div>
    </dialog>
</div>
