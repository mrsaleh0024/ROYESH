@props(['overview'])

@php
    $headings = [
        'reports' => 'آخرین گزارش‌ها',
        'activities' => 'آخرین فعالیت‌ها',
        'events' => 'رویدادهای پیشِ رو',
        'visits' => 'بازدیدهای پیشِ رو',
        'greenhouses' => 'آخرین گلخانه‌های ویرایش‌شده',
    ];
@endphp

<div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    @foreach ($overview as $section => $items)
        <section aria-labelledby="overview-{{ $section }}" class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4">
            <h2 id="overview-{{ $section }}" class="font-bold text-gray-900">{{ $headings[$section] }}</h2>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @forelse ($items as $item)
                    @php
                        [$title, $detail, $date, $url] = match ($section) {
                            'reports' => [$item->greenhouse->name.' · '.$item->number, null, $item->created_at, route('reports.show', [$item->greenhouse_id, $item])],
                            'activities' => [$item->label(), $item->actor?->name, $item->occurred_at, null],
                            'events' => [$item->title, $item->greenhouse_name, $item->due_on, route('visits.show', [$item->greenhouse_id, $item->visit_id]).'#action-'.$item->id],
                            'visits' => [$item->greenhouse->name, \App\Models\Visit::TYPES[$item->type], $item->scheduled_at, route('visits.show', [$item->greenhouse_id, $item])],
                            'greenhouses' => [$item->name, null, $item->updated_at, route('greenhouses.show', $item)],
                        };
                        $localDate = $section === 'events' ? $date : $date?->copy()->timezone('Asia/Tehran');
                    @endphp
                    <li class="break-words py-2">
                        @if ($url)
                            <a href="{{ $url }}" class="inline-block rounded font-semibold text-green-800 underline underline-offset-4 hover:text-green-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">{{ $title }}</a>
                        @else
                            <p class="font-semibold text-gray-900">{{ $title }}</p>
                        @endif
                        <p class="mt-1 text-gray-600">
                            @if ($detail) {{ $detail }} · @endif
                            @if ($localDate)
                                <time datetime="{{ $section === 'events' ? $localDate->toDateString() : $localDate->toIso8601String() }}">
                                    {{ \App\Support\JalaliDate::fromGregorian($localDate) }}
                                    @if (in_array($section, ['activities', 'visits'])) <bdi>{{ $localDate->format('H:i') }}</bdi> @endif
                                </time>
                            @endif
                        </p>
                    </li>
                @empty
                    <li class="py-2 text-gray-600">موردی برای نمایش وجود ندارد.</li>
                @endforelse
            </ul>
        </section>
    @endforeach
</div>
