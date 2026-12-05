@props(['overview'])

@php
    $headings = [
        'reports' => ['آخرین گزارش‌ها', 'clipboard-check', 'گزارشی ثبت نشده است.'],
        'activities' => ['آخرین فعالیت‌ها', 'layers', 'فعالیتی ثبت نشده است.'],
        'events' => ['رویدادهای پیشِ رو', 'clipboard-check', 'پیگیری موعدداری در پیش نیست.'],
        'visits' => ['بازدیدهای پیشِ رو', 'calendar-days', 'بازدیدی در پیش نیست.'],
        'greenhouses' => ['آخرین گلخانه‌های ویرایش‌شده', 'warehouse', 'گلخانه‌ای در دسترس نیست.'],
    ];
    $groups = [
        'schedule' => ['برنامهٔ پیشِ رو', ['visits', 'events']],
        'recent' => ['تازه‌های پنل', ['greenhouses', 'reports', 'activities']],
    ];
    $entryOrder = 1;
@endphp

@foreach ($groups as $group => [$heading, $sections])
    @php
        $visibleSections = array_intersect($sections, array_keys($overview));
    @endphp
    @continue($visibleSections === [])
    <section aria-labelledby="overview-{{ $group }}" class="mt-6 sm:mt-8">
        <h2 id="overview-{{ $group }}" data-dashboard-entry style="--entry-order: {{ $entryOrder++ }}" class="mb-3 text-lg font-bold text-gray-900">{{ $heading }}</h2>
        <div class="grid gap-3 {{ $group === 'schedule' ? 'md:grid-cols-2' : 'md:grid-cols-2 xl:grid-cols-3' }}">
            @foreach ($visibleSections as $section)
                @php
                    [$label, $icon, $empty] = $headings[$section];
                @endphp
                <section aria-labelledby="overview-{{ $section }}" data-dashboard-entry style="--entry-order: {{ $entryOrder++ }}" class="min-w-0 rounded-2xl border border-gray-200 bg-white">
                    <header class="flex items-center gap-2.5 rounded-t-2xl border-b border-green-100 bg-green-50 px-4 py-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white text-green-800"><x-line-icon :name="$icon" /></span>
                        <h3 id="overview-{{ $section }}" class="text-sm font-bold text-gray-900">{{ $label }}</h3>
                    </header>
                    <ul class="divide-y divide-gray-100 text-sm">
                        @forelse ($overview[$section] as $item)
                            @php
                                [$title, $detail, $date, $url] = match ($section) {
                                    'reports' => [$item->greenhouse->name.' · '.$item->number, null, $item->created_at, route('reports.show', [$item->greenhouse_id, $item])],
                                    'activities' => [$item->label(), $item->actor?->name, $item->occurred_at, null],
                                    'events' => $item instanceof \App\Models\GreenhouseSchedule
                                        ? [$item->title, $item->greenhouse->name, $item->scheduled_at->copy()->tz('Asia/Tehran'), route('greenhouses.show', $item->greenhouse_id).'#greenhouse-history']
                                        : [$item->title, $item->greenhouse_name, $item->due_on, route('visits.show', [$item->greenhouse_id, $item->visit_id]).'#action-'.$item->id],
                                    'visits' => [$item->greenhouse->name, \App\Models\Visit::TYPES[$item->type], $item->scheduled_at, route('visits.show', [$item->greenhouse_id, $item])],
                                    'greenhouses' => [$item->name, null, $item->updated_at, route('greenhouses.show', $item)],
                                };
                                $localDate = $section === 'events' ? $date : $date?->copy()->timezone('Asia/Tehran');
                            @endphp
                            <li>
                                @if ($url)<a href="{{ $url }}" class="flex min-h-14 items-center gap-2 rounded-lg px-4 py-2.5 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-green-700">@else<div class="px-4 py-2.5">@endif
                                <div class="min-w-0 flex-1 break-words">
                                    <p class="font-semibold text-gray-900">{{ $title }}</p>
                                    <p class="mt-1 text-xs leading-5 text-gray-600">
                                    @if ($detail) {{ $detail }} · @endif
                                    @if ($localDate)
                                        <time datetime="{{ $section === 'events' ? $localDate->toDateString() : $localDate->toIso8601String() }}">
                                            {{ \App\Support\JalaliDate::fromGregorian($localDate) }}
                                            @if (in_array($section, ['activities', 'visits'])) <bdi>{{ $localDate->format('H:i') }}</bdi> @endif
                                        </time>
                                    @endif
                                    </p>
                                </div>
                                @if ($url)<x-line-icon name="chevron-left" class="!size-4 shrink-0 text-green-800" /></a>@else</div>@endif
                            </li>
                        @empty
                            <li class="px-4 py-5 text-sm text-gray-600">{{ $empty }}</li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>
    </section>
@endforeach
