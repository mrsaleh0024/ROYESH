@props(['filters', 'options', 'search', 'canViewContact', 'canSeeVisits'])

<div class="shrink-0" x-init="if (@js($errors->hasAny(['visit_from', 'visit_to']))) $nextTick(() => { $refs.filters.showModal(); $focusErrors($refs.filters) })" x-data="{ province: @js((string) ($filters['province'] ?? '')), county: @js((string) ($filters['county'] ?? '')), city: @js((string) ($filters['city'] ?? '')) }">
    <x-directory-filter-button dialog="greenhouse-filters" :filters="$filters" />

    <dialog id="greenhouse-filters" x-ref="filters" aria-labelledby="greenhouse-filter-title" x-on:click.self="$refs.filters.close()"
            class="m-auto max-h-[calc(100dvh-1.5rem)] w-[calc(100%-1.5rem)] max-w-xl overflow-y-auto rounded-2xl border border-gray-200 bg-white p-0 text-gray-900 shadow-xl backdrop:bg-gray-950/50">
        <div class="px-3 pt-2 sm:px-6 sm:pt-4">
            <div class="mb-2 flex items-center justify-between gap-3 sm:mb-4">
                <h3 id="greenhouse-filter-title" class="text-lg font-bold">فیلتر گلخانه‌ها</h3>
                <button type="button" autofocus x-on:click="$refs.filters.close()" class="min-h-11 rounded-lg px-3 text-sm font-semibold text-gray-700 hover:bg-gray-100">بستن</button>
            </div>

            <form method="GET" action="{{ route('greenhouses.index') }}" class="space-y-3">
                @if ($search !== '')
                    <input type="hidden" name="q" value="{{ $search }}">
                @endif
                <div class="grid grid-cols-2 gap-x-2 gap-y-2.5 sm:gap-3 [&_label]:min-w-0 [&_select]:min-w-0 [&_select]:text-base sm:[&_select]:text-sm">
                    <label class="block text-sm font-medium">استان
                        <select name="province" x-model="province" x-on:change="county = ''; city = ''" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه</option>
                            @foreach ($options['province'] as $option)
                                <option value="{{ $option->id }}" @selected(($filters['province'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($options['county']->isNotEmpty())
                        <label class="block text-sm font-medium">شهرستان
                            <select name="county" x-model="county" x-on:change="city = ''" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                                <option value="">همه</option>
                                @foreach ($options['county'] as $option)
                                    <option value="{{ $option['id'] }}" x-bind:disabled="province !== '' && province !== '{{ $option['parent_id'] }}'" @selected(($filters['county'] ?? null) === $option['id'])>{{ $option['label'] }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <label class="block text-sm font-medium">شهر
                        <select name="city" x-model="city" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه</option>
                            @foreach ($options['city'] as $option)
                                <option value="{{ $option->id }}" x-bind:disabled="(province !== '' && province !== '{{ $option->parent_id }}') || (county !== '' && county !== '{{ $option->meta['county_id'] ?? '' }}')" @selected(($filters['city'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">محصول فعال
                        <select name="crop" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه</option>
                            @foreach ($options['crop'] as $option)
                                <option value="{{ $option->id }}" @selected(($filters['crop'] ?? null) === $option->id)>{{ $option->label_fa }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-sm font-medium">وضعیت پرونده
                        <select name="status" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                            <option value="">همه</option>
                            @foreach (\App\Services\DashboardFilters::STATUSES as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    @if ($canViewContact)
                        <label class="block text-sm font-medium">مشتری
                            <input name="customer" value="{{ $filters['customer'] ?? '' }}" maxlength="150" placeholder="نام یا تلفن" class="mt-1 block min-h-11 w-full min-w-0 rounded-lg border-gray-300 text-base sm:text-sm">
                        </label>
                    @endif
                </div>

                @if ($canSeeVisits)
                <fieldset class="min-w-0 space-y-2 rounded-lg border border-gray-200 bg-gray-50 p-2 sm:p-3">
                    <legend class="px-1 text-sm font-semibold text-gray-700">بازدید و مشکل</legend>
                    <label class="flex min-h-9 items-center gap-2 text-sm text-gray-700"><input type="checkbox" name="open_issue" value="1" @checked(isset($filters['open_issue'])) class="rounded border-gray-300"> دارای مشکل باز</label>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <x-jalali-calendar name="visit_from" label="آخرین بازدید، از" :value="old('visit_from', $filters['visit_from'] ?? '')" clearable />
                            @error('visit_from')<p data-field-error="visit_from" role="alert">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <x-jalali-calendar name="visit_to" label="آخرین بازدید، تا" :value="old('visit_to', $filters['visit_to'] ?? '')" clearable />
                            @error('visit_to')<p data-field-error="visit_to" role="alert">{{ $message }}</p>@enderror
                        </div>
                    </div>
                </fieldset>
                @endif

                <div class="sticky bottom-0 flex flex-wrap items-center justify-end gap-2 border-t border-gray-200 bg-white py-2">
                    <a href="{{ route('greenhouses.index', array_filter(['q' => $search])) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800 hover:underline">پاک کردن فیلترها</a>
                    <button type="submit" class="workspace-button">اعمال فیلترها</button>
                </div>
            </form>
        </div>
    </dialog>
</div>
