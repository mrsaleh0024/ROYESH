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
                        [$title, $detail, $date] = match ($section) {
                            'reports' => [$item->greenhouse->name, $item->number, $item->created_at],
                            'activities' => [$item->label(), $item->actor?->name, $item->occurred_at],
                            'events' => [$item->title, $item->greenhouse_name, $item->due_on],
                            'visits' => [$item->greenhouse->name, \App\Models\Visit::TYPES[$item->type], $item->scheduled_at],
                            'greenhouses' => [$item->name, null, $item->updated_at],
                        };
                        $localDate = $section === 'events' ? $date : $date?->copy()->timezone('Asia/Tehran');
                    @endphp
                    <li class="break-words py-2">
                        <p class="font-semibold text-gray-900">{{ $title }}</p>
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
