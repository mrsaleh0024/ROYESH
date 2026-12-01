<x-app-layout>
    <x-slot:title>{{ $greenhouse ? 'دستیار پرونده' : 'دستیار رویش' }}</x-slot:title>
    <div class="mx-auto grid max-w-4xl gap-4 px-4 py-4 sm:px-6 sm:py-6">
        <a href="{{ $greenhouse ? route('greenhouses.show', $greenhouse) : route('dashboard') }}"
            class="inline-flex min-h-11 w-fit items-center gap-2 rounded-xl border border-green-200 bg-white px-3 text-sm font-bold text-green-950 hover:bg-green-50">
            <x-line-icon name="arrow-left" class="shrink-0 rotate-180" />
            {{ $greenhouse ? 'بازگشت به پرونده' : 'بازگشت به گلخانه‌ها' }}
        </a>

        @if ($result || $history)
            <a wire:navigate href="{{ route('greenhouses.show', [$greenhouse, 'assistant' => 'file']) }}" class="inline-flex min-h-11 w-fit items-center gap-2 rounded-xl bg-green-900 px-3 text-sm font-bold text-white">
                <x-line-icon name="sprout" /> بازگشت به گفت‌وگو
            </a>
        @endif

        @if ($result)
            <section class="grid gap-3 rounded-2xl border border-green-200 bg-green-50 p-5" aria-labelledby="assistant-result">
                <h2 id="assistant-result" class="text-lg font-bold">{{ \App\Services\GreenhouseAssistant::MODES[$mode] }}</h2>
                <p class="whitespace-pre-line break-words text-sm leading-8">{{ $result['text'] }}</p>
            </section>
            @if ($result['cards'])
                <section aria-labelledby="assistant-evidence" class="grid gap-3">
                    <h2 id="assistant-evidence" class="text-lg font-bold">شواهد مقایسه</h2>
                    <div class="grid gap-3 md:grid-cols-2">
                        @foreach ($result['cards'] as $card)
                            <article class="grid content-start gap-3 rounded-2xl border border-gray-200 bg-white p-4">
                                <h3 class="font-bold">شاهد {{ $card['number'] }}</h3>
                                @if ($card['facts']['confirmed_experience'])<p class="text-xs font-semibold text-green-900">تجربه تأییدشده</p>@endif
                                @if ($card['reference'])
                                    <a wire:navigate href="{{ $card['reference']['url'] }}" class="min-h-11 w-fit py-2 text-sm font-semibold text-green-900 underline underline-offset-4"><bdi>{{ $card['reference']['code'] }}</bdi> {{ $card['reference']['date'] }}</a>
                                @else
                                    <p class="text-sm text-gray-600">مورد بی‌نام از بانک دانش</p>
                                @endif
                                <dl class="grid gap-2 text-sm">
                                    @foreach (['crop' => 'محصول', 'variety' => 'رقم', 'substrate' => 'بستر', 'structure' => 'سازه', 'season' => 'فصل', 'observations' => 'علائم و شرایط', 'lab_test' => 'آزمایش', 'lab_result' => 'نتیجه آزمایش', 'conclusion' => 'جمع‌بندی ثبت‌شده', 'recommendation' => 'توصیه ثبت‌شده'] as $field => $label)
                                        @if (!empty($card['facts'][$field]))
                                            <div><dt class="inline font-semibold">{{ $label }}</dt><dd class="inline text-gray-700"> · {{ implode('، ', (array) $card['facts'][$field]) }}</dd></div>
                                        @endif
                                    @endforeach
                                </dl>
                                @if ($card['differences'])
                                    <p class="text-sm text-gray-700">تفاوت با پرونده فعلی · {{ implode('، ', $card['differences']) }}</p>
                                @endif
                                @foreach ($card['facts']['actions'] ?? [] as $action)
                                    <div class="grid gap-1 rounded-lg bg-gray-50 p-3 text-sm">
                                        <p class="font-semibold">{{ implode('، ', $action['action']) ?: 'جزئیات اقدام در خلاصه در دسترس نیست' }} · {{ $action['status'] }}</p>
                                        <p>نتیجه ثبت‌شده · {{ implode('، ', $action['result']) ?: 'نامشخص' }}</p>
                                        @if ($action['evaluation_days'] !== null)<p>{{ $action['evaluation_days'] }} روز تا ارزیابی</p>@endif
                                    </div>
                                @endforeach
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif
        @endif

        @if ($history)
            <section class="grid gap-3 rounded-2xl border border-gray-200 bg-white p-4">
                <h2 class="text-lg font-bold">مشکلات باز</h2>
                @forelse ($history['issues'] as $issue)
                    <details class="rounded-xl bg-gray-50 p-3">
                        <summary class="min-h-10 cursor-pointer font-semibold">{{ $issue->title }} · {{ \App\Models\VisitIssue::STATUSES[$issue->status] }}</summary>
                        <p class="whitespace-pre-line break-words text-sm">{{ $issue->description }}</p>
                        @if ($issue->actions->isNotEmpty())
                            <ul class="mt-2 grid gap-1 text-sm">
                                @foreach ($issue->actions as $action)
                                    <li>{{ $action->title }} · {{ \App\Models\VisitAction::STATUSES[$action->status] }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <a wire:navigate class="inline-flex min-h-11 items-center text-sm font-semibold text-green-900 underline" href="{{ route('visits.show', [$greenhouse, $issue->visit_id]) }}">بازدید منبع</a>
                    </details>
                @empty
                    <p class="text-sm text-gray-600">مشکل بازی در بازدیدهای نهایی این پرونده پیدا نشد.</p>
                @endforelse
                {{ $history['issues']->withQueryString()->links() }}
            </section>
            <section class="grid gap-3 rounded-2xl border border-gray-200 bg-white p-4">
                <h2 class="text-lg font-bold">خط زمانی بازدیدها</h2>
                @forelse ($history['visits'] as $visit)
                    <article class="grid gap-1 border-b border-gray-100 pb-3">
                        <a wire:navigate class="w-fit py-2 text-sm font-semibold text-green-900 underline" href="{{ route('visits.show', [$greenhouse, $visit]) }}">{{ $greenhouse->greenhouse_code }} · {{ $visit->visited_at ? \App\Support\JalaliDate::fromGregorian($visit->visited_at) : 'بازدید نهایی' }}</a>
                        <p class="whitespace-pre-line break-words text-sm leading-7">{{ $visit->summary }}</p>
                    </article>
                @empty
                    <p class="text-sm text-gray-600">بازدید نهایی در این پرونده پیدا نشد.</p>
                @endforelse
                {{ $history['visits']->withQueryString()->links() }}
            </section>
            @if ($history['reports'])
                <section class="grid gap-3 rounded-2xl border border-gray-200 bg-white p-4">
                    <h2 class="text-lg font-bold">گزارش‌های نهایی</h2>
                    @forelse ($history['reports'] as $version)
                        <a wire:navigate class="w-fit py-2 text-sm font-semibold text-green-900 underline" href="{{ route('reports.show', [$greenhouse, $version->report, 'version' => $version->number]) }}"><bdi>{{ $version->report->number }}</bdi> · نسخه {{ $version->number }} · {{ \App\Support\JalaliDate::fromGregorian($version->report_date) }}</a>
                    @empty
                        <p class="text-sm text-gray-600">گزارش نهایی در این پرونده پیدا نشد.</p>
                    @endforelse
                    {{ $history['reports']->withQueryString()->links() }}
                </section>
            @endif
        @endif
    </div>
</x-app-layout>
