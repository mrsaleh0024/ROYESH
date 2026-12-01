<x-app-layout>
    <div class="mx-auto max-w-4xl space-y-5 px-4 py-6 sm:px-6">
        <header class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <a wire:navigate href="{{ route('greenhouses.show', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">{{ $greenhouse->name }}</a>
                <h1 class="text-2xl font-bold text-gray-900">بازدیدهای گلخانه</h1>
            </div>
            @if (auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::RecordVisits))
                <div class="flex flex-wrap items-center gap-2">
                    <a wire:navigate href="{{ route('visits.create', $greenhouse) }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-green-600 px-4 text-sm font-semibold text-white hover:bg-green-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700"><x-line-icon name="clipboard" />ثبت بازدید</a>
                    <a wire:navigate href="{{ route('visits.create', ['greenhouse' => $greenhouse, 'mode' => 'scheduled']) }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-gray-300 bg-white px-4 text-sm font-semibold text-green-800 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700"><x-line-icon name="calendar-days" />برنامه‌ریزی</a>
                </div>
            @endif
        </header>

        @forelse ($visits as $visit)
            <a wire:navigate href="{{ route('visits.show', [$greenhouse, $visit]) }}" class="flex min-h-20 items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white p-4 hover:border-green-700">
                <div class="min-w-0">
                    <h2 class="font-semibold">{{ $visit->status === 'scheduled' ? 'برنامه بازدید' : \App\Models\Visit::TYPES[$visit->type] }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ $visit->expert?->name }}
                        @if ($date = $visit->visited_at ?? $visit->scheduled_at)
                            · <bdi>{{ \App\Support\JalaliDate::fromGregorian($date->copy()->setTimezone('Asia/Tehran')) }}</bdi>
                        @endif
                        @if ($visit->issues_count) · {{ $visit->issues_count }} مشکل @endif
                    </p>
                </div>
                <span class="rounded-full bg-green-50 px-3 py-1 text-xs font-semibold text-green-800">{{ \App\Models\Visit::STATUSES[$visit->status] }}</span>
            </a>
        @empty
            <p class="rounded-xl border border-gray-200 bg-white p-5 text-sm text-gray-700">هنوز بازدیدی برای این گلخانه ثبت نشده است.</p>
        @endforelse

        {{ $visits->links() }}
        @if ($openIssues->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                <h2 class="font-bold">مشکلات باز و در حال پیگیری</h2>
                <ul class="mt-3 divide-y divide-gray-200">
                    @foreach ($openIssues as $issue)
                        <li><a href="{{ route('visits.show', [$greenhouse, $issue->visit_id]) }}#issue-{{ $issue->id }}" class="flex min-h-11 flex-wrap items-center justify-between gap-2 py-2 text-sm text-green-800"><span>{{ $issue->title }}</span><span>{{ \App\Models\VisitIssue::STATUSES[$issue->status] }} · {{ $issue->actions_count }} اقدام</span></a></li>
                    @endforeach
                </ul>
                {{ $openIssues->links() }}
            </section>
        @endif
    </div>
</x-app-layout>
