@props(['work'])

@php
    $sections = [
        'issues' => ['label' => 'مشکلات باز', 'icon' => 'layers', 'heading' => 'مشکلات در جریان', 'empty' => 'مشکل بازی در این نما وجود ندارد.'],
        'visits' => ['label' => 'موعد بازدید', 'icon' => 'calendar-days', 'heading' => 'بازدیدهای برنامه‌ریزی‌شده', 'empty' => 'هنوز موعد بازدیدی در انتظار انجام نیست.'],
        'actions' => ['label' => 'نتیجه ثبت‌نشده', 'icon' => 'clipboard-check', 'heading' => 'اقدام‌های انجام‌شده در انتظار نتیجه', 'empty' => 'اقدام انجام‌شده‌ای در انتظار ثبت نتیجه نیست.'],
    ];
    $persian = fn ($value) => str_replace(range(0, 9), mb_str_split('۰۱۲۳۴۵۶۷۸۹'), (string) $value);
    $section = $work['section'];
    $focus = 'focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700';
@endphp

<section id="worklist" aria-labelledby="worklist-title" class="mt-6 scroll-mt-24 xl:grid xl:grid-cols-[minmax(15rem,1fr)_minmax(0,3fr)] overflow-hidden rounded-[1.5rem] border border-green-700/15 bg-white sm:mt-8">
    <div class="border-b border-gray-200 xl:border-b-0 xl:border-e xl:bg-gray-50 px-3.5 pb-3.5 pt-4 sm:px-5 sm:pt-5">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
            <h2 id="worklist-title" class="text-lg font-bold text-gray-900 sm:text-xl">میز کار بازدیدها</h2>
            <a href="{{ route('greenhouses.index') }}" class="inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-xs font-semibold text-green-800 hover:bg-green-50 {{ $focus }}">
                گلخانه‌ها <x-line-icon name="chevron-left" class="!size-4" />
            </a>
        </div>
        <nav aria-label="فهرست‌های میز کار" class="grid grid-cols-3 gap-1.5 sm:gap-2 xl:grid-cols-1">
            @foreach ($sections as $key => $item)
                <a href="{{ route('dashboard', ['work' => $key] + $work['params']) }}#worklist"
                    @if ($key === $section) aria-current="true" @endif
                    @class([
                        'grid min-w-0 content-start gap-1.5 rounded-xl border px-2 py-2.5 sm:px-3 sm:py-3 xl:flex xl:flex-row-reverse xl:items-center xl:justify-between',
                        'border-green-800 bg-green-800 text-white' => $key === $section,
                        'border-gray-200 bg-white text-gray-700 hover:border-green-800 hover:bg-green-50/50' => $key !== $section,
                        $focus,
                    ])>
                    <span class="flex items-center justify-between gap-1 xl:gap-2">
                        <x-line-icon :name="$item['icon']" class="!size-4 sm:!size-5" />
                        <bdi class="text-lg font-bold leading-none tabular-nums sm:text-2xl">{{ $persian(number_format($work['counts'][$key], thousands_separator: '٬')) }}</bdi>
                    </span>
                    <span class="text-[11px] font-semibold leading-5 sm:text-sm">{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>
    </div>

    <div class="min-w-0 px-3.5 pb-3 pt-3 sm:px-5 sm:pb-4">
        @if ($work['experts']->count() > 1)
            <form action="{{ route('dashboard') }}#worklist" method="GET" class="mb-3 grid grid-cols-[minmax(0,1fr)_auto] items-end gap-x-2 gap-y-1 rounded-xl border border-gray-200 bg-gray-50 p-2.5 sm:grid-cols-[auto_minmax(9rem,20rem)_auto] sm:items-center sm:justify-start sm:gap-3">
                @foreach (['work' => $section] + $work['recordParams'] + ($work['withoutAction'] ? ['work_without_action' => '1'] : []) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label for="work-expert" class="col-span-2 sm:col-span-1 flex items-center gap-1.5 text-xs font-semibold text-gray-800"><x-line-icon name="users" class="!size-4 text-green-900" />کارشناس مسئول</label>
                <select id="work-expert" name="work_expert" class="min-h-11 min-w-0 w-full rounded-lg border-gray-300 bg-white ps-2 text-base focus:border-green-800 focus:ring-green-800 sm:text-sm">
                    <option value="">همه کارشناسان</option>
                    @foreach ($work['experts'] as $expert)
                        <option value="{{ $expert->id }}" @selected($work['expert']?->id === $expert->id)>{{ $expert->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="min-h-11 rounded-lg border border-gray-300 bg-white px-2.5 text-xs font-semibold text-green-900 hover:border-green-800 hover:bg-green-50 sm:px-4 sm:text-sm {{ $focus }}">اعمال فیلتر</button>
            </form>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-x-2">
            <h3 class="py-2 text-sm font-bold text-gray-900">{{ $sections[$section]['heading'] }}</h3>
            @if ($section === 'issues' && $work['counts']['issues'] > 0)
                <a href="{{ route('dashboard', ['work' => 'issues'] + $work['params'] + ($work['withoutAction'] ? [] : ['work_without_action' => '1'])) }}#worklist"
                    @class(['inline-flex min-h-11 items-center rounded-lg px-2 text-xs font-semibold text-green-800 hover:underline', 'bg-green-50' => $work['withoutAction'], $focus])>
                    {{ $work['withoutAction'] ? 'نمایش همه مشکلات' : 'فقط بدون اقدام' }}
                </a>
            @endif
        </div>

        @if ($work['items']->isEmpty())
            <p class="rounded-xl border border-dashed border-gray-300 px-4 py-6 text-center text-sm leading-6 text-gray-700">{{ $work['withoutAction'] ? 'همه مشکلات باز این نما دست‌کم یک اقدام دارند.' : $sections[$section]['empty'] }}</p>
        @else
            <ul class="divide-y divide-gray-200 border-t border-gray-200">
                @foreach ($work['items'] as $item)
                    <li>
                        <a href="{{ $item['url'] }}" class="grid min-h-14 grid-cols-[minmax(0,1fr)_auto] items-center gap-2 rounded-lg px-1.5 py-2.5 hover:bg-green-50 {{ $focus }}">
                            <div class="min-w-0">
                                <p class="break-words text-sm font-bold leading-6 text-gray-900">{{ $item['title'] }}</p>
                                <p class="flex flex-wrap items-center gap-x-1.5 text-xs leading-5 text-gray-700">
                                    @if ($section !== 'visits') <span class="break-words">{{ $item['greenhouse'] }}</span> @endif
                                    @if ($section === 'issues' && $item['days_open'] !== null)
                                        <span aria-hidden="true">·</span>
                                        <span title="{{ $persian($item['date']) }}">{{ $item['days_open'] === 0 ? 'ثبت امروز' : $persian($item['days_open']).' روز باز' }}</span>
                                    @elseif ($item['date'])
                                        @if ($section !== 'visits') <span aria-hidden="true">·</span> @endif
                                        <bdi>{{ $persian($item['date']) }}</bdi>
                                    @endif
                                </p>
                                @if ($item['detail'])
                                    <p class="break-words text-xs leading-5 text-gray-600">{{ $item['detail'] }}</p>
                                @endif
                            </div>
                            <div class="flex items-center gap-1.5 sm:gap-2.5">
                                <span @class([
                                    'rounded-lg px-1.5 py-1 text-[11px] font-semibold leading-4 sm:px-2',
                                    'bg-amber-100 text-amber-950' => $item['status'] === 'عقب‌افتاده',
                                    'bg-green-50 text-green-800' => $item['status'] !== 'عقب‌افتاده',
                                ])>{{ $item['status'] }}</span>
                                <x-line-icon name="chevron-left" class="!size-4 text-green-800" />
                                @if ($section === 'visits' && $work['canRecord']) <span class="sr-only">ثبت انجام بازدید</span> @endif
                            </div>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($work['items']->hasPages())
            <nav aria-label="صفحه‌بندی میز کار" class="mt-2 flex flex-wrap gap-2 border-t border-gray-200 pt-2 text-xs font-semibold text-green-800">
                @if ($work['items']->previousPageUrl())
                    <a href="{{ $work['items']->previousPageUrl() }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-200 px-3 hover:bg-green-50 {{ $focus }}">موارد قبلی</a>
                @endif
                @if ($work['items']->nextPageUrl())
                    <a href="{{ $work['items']->nextPageUrl() }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-200 px-3 hover:bg-green-50 {{ $focus }}">موارد بعدی</a>
                @endif
            </nav>
        @endif
    </div>
</section>
