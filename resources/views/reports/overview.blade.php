<x-app-layout title="گزارش‌ها">
    <div class="space-y-5 px-4 pb-20 pt-6 sm:px-6 lg:px-8">
        @php($selectedGreenhouse = $greenhouseOptions->find($filters['greenhouse'] ?? null))
        <x-workspace-page-heading title="گزارش‌ها" icon="clipboard-check" :count="$reports->total().' گزارش'" />
        <div class="flex flex-wrap items-center justify-start gap-2 empty:hidden">
            @if (auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::WriteReports))
                <div x-data="{ query: '' }">
                    <button type="button" class="workspace-button" @click="query = ''; $refs.picker.showModal()"><span aria-hidden="true" class="text-lg leading-none">+</span> گزارش جدید</button>
                    <dialog x-ref="picker" @click.self="$el.close()" aria-labelledby="report-picker-title" class="m-auto w-[min(92vw,30rem)] rounded-2xl border border-gray-200 bg-white p-4 text-gray-900 shadow-xl backdrop:bg-gray-900/40 sm:p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h2 id="report-picker-title" class="font-bold">انتخاب گلخانه برای گزارش</h2>
                            <form method="dialog"><button class="workspace-button workspace-button--secondary">بستن</button></form>
                        </div>
                        <label class="mt-3 block text-sm font-medium">نام یا کد گلخانه
                            <input x-model="query" type="search" autofocus class="mt-1 block w-full rounded-xl border-gray-300 focus:border-green-800 focus:ring-green-800">
                        </label>
                        <ul class="mt-3 max-h-64 divide-y divide-gray-100 overflow-y-auto">
                            @forelse ($greenhouseOptions->whereNull('deleted_at') as $option)
                                <li x-show="$el.textContent.trim().toLowerCase().includes(query.trim().toLowerCase())">
                                    <a class="flex min-h-11 items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm hover:bg-green-50 focus-visible:outline-green-800" href="{{ route('reports.create', $option) }}">
                                        <span class="font-semibold">{{ $option->name }}</span>
                                        <bdi class="text-gray-500">{{ $option->greenhouse_code }}</bdi>
                                    </a>
                                </li>
                            @empty
                                <li class="px-3 py-2 text-sm text-gray-600">گلخانه فعالی در دسترس نیست.</li>
                            @endforelse
                        </ul>
                    </dialog>
                </div>
            @endif
            @if ($selectedGreenhouse)
                <a href="{{ route('reports.index', $selectedGreenhouse) }}" class="workspace-button workspace-button--secondary">گزارش‌های این گلخانه <x-line-icon name="chevron-left" class="!size-4" /></a>
            @endif
        </div>

        <div class="flex max-w-lg items-center gap-2">
            <x-directory-search :action="route('reports.overview')" id="report-search" label="جست‌وجوی گزارش‌ها"
                placeholder="شماره گزارش یا نام گلخانه" :search="$search" :filters="$filters" />
            <div x-data class="shrink-0">
                <x-directory-filter-button dialog="report-filters" :filters="$filters" />
                <dialog id="report-filters" x-ref="filters" @click.self="$el.close()" aria-labelledby="report-filters-title"
                    class="m-auto max-h-[85dvh] w-[calc(100%-1.5rem)] max-w-md rounded-2xl border border-gray-200 bg-white p-4 shadow-xl backdrop:bg-gray-950/40 sm:p-5">
                    <header class="mb-3 flex items-center justify-between">
                        <h2 id="report-filters-title" class="font-bold">فیلتر گزارش‌ها</h2>
                        <button type="button" @click="$refs.filters.close()" aria-label="بستن فیلترها" class="assistant-icon-button"><x-assistant-icon name="close" /></button>
                    </header>
                    <form method="GET" action="{{ route('reports.overview') }}" class="space-y-4">
                        <input type="hidden" name="q" value="{{ $search }}" />
                        <div class="grid grid-cols-2 gap-2.5">
                            <label class="min-w-0 text-sm font-semibold">گلخانه
                                <select name="greenhouse" class="mt-2 block min-h-11 w-full rounded-xl border-gray-300 text-base sm:text-sm">
                                    <option value="">همه گلخانه‌ها</option>
                                    @foreach ($greenhouseOptions as $option)
                                        <option value="{{ $option->id }}" @selected(($filters['greenhouse'] ?? null) === $option->id)>{{ $option->name }} · {{ $option->greenhouse_code }}</option>
                                    @endforeach
                                </select>
                            </label>
                            @if ($canFilterCustomer)
                                <label class="min-w-0 text-sm font-semibold">مشتری یا مالک
                                    <select name="customer" class="mt-2 block min-h-11 w-full rounded-xl border-gray-300 text-base sm:text-sm">
                                        <option value="">همه مشتریان</option>
                                        @foreach ($customerOptions as $option)
                                            <option value="{{ $option->id }}" @selected(($filters['customer'] ?? null) === $option->id)>{{ $option->full_name }} · {{ $option->customer_code }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <x-jalali-calendar name="report_date" label="تاریخ گزارش" :value="$filters['report_date'] ?? ''" clearable />
                        </div>
                        <div class="flex flex-wrap items-center justify-start gap-3">
                            <a href="{{ route('reports.overview', array_filter(['q' => $search])) }}" class="inline-flex min-h-11 items-center text-sm text-green-900 hover:underline">پاک کردن فیلترها</a>
                            <button class="workspace-button" type="submit">اعمال فیلترها</button>
                        </div>
                    </form>
                </dialog>
            </div>
        </div>

        @if ($dateError)
            <p role="alert" class="text-sm text-red-700">{{ $dateError }}</p>
        @endif
        @if ($filters || $search !== '')
            @php($labels = ['greenhouse' => $selectedGreenhouse?->name ?? 'گلخانه', 'customer' => $customerOptions->find($filters['customer'] ?? null)?->full_name ?? 'مشتری', 'report_date' => $filters['report_date'] ?? ''])
            <div class="flex flex-wrap items-center gap-2">
                @foreach ($filters as $key => $value)
                    <a href="{{ route('reports.overview', array_diff_key($filters, [$key => true]) + array_filter(['q' => $search])) }}" aria-label="حذف فیلتر {{ $labels[$key] }}"
                        class="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-green-950/[.06] px-2.5 text-xs font-semibold text-green-950 transition-colors hover:bg-green-950/10">
                        <bdi>{{ $labels[$key] }}</bdi><x-line-icon name="x" class="!size-3" />
                    </a>
                @endforeach
                <a href="{{ route('reports.overview') }}" class="inline-flex min-h-9 items-center px-1 text-xs font-medium text-green-900 underline">پاک کردن همه</a>
            </div>
        @endif

        <ul class="divide-y divide-gray-100 rounded-2xl border border-gray-200 bg-white">
            @forelse ($reports as $report)
                <li class="flex items-center gap-1 pe-2 sm:gap-3 sm:pe-4">
                    <a href="{{ route('reports.show', [$report->greenhouse_id, $report]) }}" class="group flex min-h-16 min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-3 transition-colors hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-green-800 sm:px-5">
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-green-950/[.06] text-green-900"><x-line-icon name="clipboard-check" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block break-words text-sm font-bold text-gray-900">{{ $report->greenhouse->name }}</span>
                            <bdi class="text-xs text-gray-600">{{ $report->number }}</bdi>
                        </span>
                        <span class="shrink-0 text-end text-xs text-gray-600">
                            <span class="block font-medium text-green-900">{{ $report->latestVersion?->finalized_at ? 'نهایی' : 'پیش‌نویس' }}</span>
                            @if ($report->latestVersion)
                                <bdi class="tabular-nums">{{ \App\Support\JalaliDate::fromGregorian($report->latestVersion->report_date) }}</bdi>
                            @endif
                        </span>
                        <x-line-icon name="chevron-left" class="!size-4 shrink-0 text-gray-400 transition-colors group-hover:text-green-900" />
                    </a>
                    @if ($report->latestVersion && !$report->latestVersion->finalized_at && !$report->greenhouse->trashed() && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::WriteReports))
                        <a href="{{ route('reports.edit', [$report->greenhouse_id, $report]) }}" aria-label="ویرایش پیش‌نویس {{ $report->number }}" class="inline-flex min-h-11 shrink-0 items-center rounded-lg px-2 text-xs font-semibold text-green-900 transition-colors hover:bg-green-50 sm:px-3">ویرایش</a>
                    @endif
                </li>
            @empty
                <li class="px-5 py-12 text-center text-sm text-gray-600">{{ $filters || $search !== '' ? 'گزارشی مطابق جست‌وجو و فیلترها یافت نشد.' : 'هنوز گزارشی در دسترس نیست.' }}</li>
            @endforelse
        </ul>
        {{ $reports->links() }}
    </div>
</x-app-layout>
