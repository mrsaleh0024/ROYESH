<x-app-layout>
    @php
        $permissions = \App\Enums\WorkspacePermission::class;
        $date = ($visit->visited_at ?? $visit->scheduled_at)?->copy()->setTimezone('Asia/Tehran');
    @endphp
    <div class="mx-auto max-w-4xl space-y-4 px-4 py-6 sm:px-6">
        @include('visits.feedback')
        <a href="{{ route('visits.index', $greenhouse) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-800">همه بازدیدهای {{ $greenhouse->name }}</a>
        <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-2xl font-bold">{{ $visit->status === 'scheduled' ? 'برنامه بازدید' : 'بازدید '.\App\Models\Visit::TYPES[$visit->type] }}</h1>
                <span class="rounded-full bg-green-50 px-3 py-1 text-sm text-green-800">{{ \App\Models\Visit::STATUSES[$visit->status] }}</span>
            </div>
            <p class="mt-2 text-sm text-gray-700">{{ $visit->expert?->name }} @if($date) · <bdi>{{ \App\Support\JalaliDate::fromGregorian($date) }}</bdi> @endif</p>
            @if ($visit->schedule_note)<p class="mt-3 whitespace-pre-wrap break-words text-sm">{{ $visit->schedule_note }}</p>@endif
            @if ($visit->urgency_reason)<p class="mt-3 whitespace-pre-wrap break-words text-sm"><strong>علت فوریت </strong>{{ $visit->urgency_reason }}</p>@endif
            @if ($visit->followUpIssue)
                <p class="mt-3 text-sm"><strong>پیگیری مشکل </strong>
                    <a class="font-semibold text-green-800 underline" href="{{ route('visits.show', [$greenhouse, $visit->followUpIssue->visit_id]) }}#issue-{{ $visit->followUpIssue->id }}">{{ $visit->followUpIssue->title }}</a>
                    @if($visit->followUpAction) · {{ $visit->followUpAction->title }} @endif
                </p>
            @endif
            @if ($visit->zones->isNotEmpty() || $visit->cycles->isNotEmpty())
                <p class="mt-3 text-sm text-gray-700">{{ $visit->zones->pluck('name')->join('، ') }} {{ $visit->cycles->pluck('cycle_code')->join('، ') }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($visit->status === 'completed' && auth()->user()->hasWorkspacePermission($permissions::WriteReports))
                    <a href="{{ route('reports.create', ['greenhouse' => $greenhouse, 'visit' => $visit->id]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-300 px-4 text-sm font-semibold text-green-800 hover:bg-green-50"><x-line-icon name="clipboard-check" />ساخت گزارش</a>
                @endif
                @if ($canEdit)
                    <a href="{{ route('visits.edit', [$greenhouse, $visit]) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-300 px-4 text-sm font-semibold text-green-800 hover:bg-green-50"><x-line-icon name="clipboard" />{{ $visit->status === 'scheduled' ? 'ویرایش برنامه' : ($visit->status === 'draft' ? 'تکمیل ثبت بازدید' : 'ویرایش بازدید') }}</a>
                @endif
                @if ($visit->status === 'draft' && auth()->user()->hasWorkspacePermission($permissions::FinalizeVisits))
                    <form method="POST" action="{{ route('visits.status', [$greenhouse, $visit]) }}">@csrf
                        <button name="status" value="completed" class="min-h-11 rounded-lg bg-green-700 px-4 text-sm font-semibold text-white">نهایی‌سازی بازدید</button>
                    </form>
                @elseif ($visit->status === 'scheduled' && $canEdit)
                    <a href="{{ route('visits.edit', [$greenhouse, $visit, 'mode' => 'completed']) }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-green-600 px-4 text-sm font-semibold text-white hover:bg-green-700"><x-line-icon name="calendar-days" />ثبت انجام بازدید</a>
                    <form method="POST" action="{{ route('visits.status', [$greenhouse, $visit]) }}" class="flex flex-wrap gap-2">@csrf
                        <button name="status" value="cancelled" class="min-h-11 rounded-lg px-4 text-sm font-semibold text-red-700">لغو برنامه</button>
                    </form>
                @endif
                @if ($visit->status === 'draft' && $canEdit)
                    <form method="POST" action="{{ route('visits.status', [$greenhouse, $visit]) }}">@csrf
                        <button name="status" value="cancelled" class="min-h-11 rounded-lg px-4 text-sm font-semibold text-red-700">لغو پیش‌نویس</button>
                    </form>
                @endif
            </div>
        </section>

        @if ($visit->summary || $visit->recommendation)
            <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                <h2 class="font-bold">تحلیل بازدید</h2>
                @if ($visit->summary)<p class="whitespace-pre-wrap break-words text-sm leading-7"><strong>جمع‌بندی کارشناسی </strong>{{ $visit->summary }}</p>@endif
                @if ($visit->recommendation)<p class="whitespace-pre-wrap break-words text-sm leading-7"><strong>پیشنهاد بعدی </strong>{{ $visit->recommendation }}</p>@endif
            </section>
        @endif

        @if ($showsFindings)
            @foreach (['observation' => 'مشاهده‌ها', 'sample' => 'نمونه‌ها'] as $kind => $label)
                <section class="space-y-3 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                    <h2 class="font-bold">{{ $label }}</h2>
                    @forelse ($visit->entries->where('kind', $kind) as $entry)
                        <article id="entry-{{ $entry->id }}" class="border-t border-gray-100 pt-3">
                            <h3 class="font-semibold break-words">{{ $entry->title }} @if($entry->sample_code)<bdi class="text-sm font-normal">{{ $entry->sample_code }}</bdi>@endif</h3>
                            <p class="mt-1 text-xs text-gray-600">{{ $zones->get($entry->zone_id)?->name }} {{ $cycles->get($entry->cycle_id)?->cycle_code }}</p>
                            <p class="mt-1 whitespace-pre-wrap break-words text-sm leading-6">{{ $entry->description }}</p>
                            @if ($kind === 'sample' && isset(\App\Models\VisitEntry::LAB_TESTS[$entry->lab_test], \App\Models\VisitEntry::LAB_RESULTS[$entry->lab_result]))
                                @can('viewLabResults', $greenhouse)
                                    <p class="mt-1 text-sm">{{ \App\Models\VisitEntry::LAB_TESTS[$entry->lab_test] }} · {{ \App\Models\VisitEntry::LAB_RESULTS[$entry->lab_result] }}</p>
                                @endcan
                            @endif
                            <x-visit-photos :photos="$entry->photos" :visit="$visit" :greenhouse="$greenhouse" />
                            @if ($canEditEntries)
                                <details class="mt-2" @if(old('_form') === 'entry-'.$entry->id) open @endif>
                                    <summary class="min-h-11 cursor-pointer py-2 text-sm font-semibold text-green-800">ویرایش {{ \App\Models\VisitEntry::KINDS[$kind] }}</summary>
                                    <x-visit-entry-form :greenhouse="$greenhouse" :visit="$visit" :entry="$entry" :kind="$kind" :zones="$zones" :cycles="$cycles" />
                                </details>
                            @endif
                        </article>
                    @empty
                        <p class="text-sm text-gray-600">هنوز موردی ثبت نشده است.</p>
                    @endforelse
                    @if ($canEditEntries)
                        <details @if(old('_form') === 'new-'.$kind) open @endif>
                            <summary class="min-h-11 cursor-pointer rounded-lg bg-green-50 px-3 py-2 text-sm font-semibold text-green-800">افزودن {{ \App\Models\VisitEntry::KINDS[$kind] }}</summary>
                            <div class="mt-3"><x-visit-entry-form :greenhouse="$greenhouse" :visit="$visit" :kind="$kind" :zones="$zones" :cycles="$cycles" /></div>
                        </details>
                    @endif
                </section>
            @endforeach

            <section class="space-y-4 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                <h2 class="font-bold">مشکلات و اقدامات</h2>
                @forelse ($visit->issues as $issue)
                    <article id="issue-{{ $issue->id }}" class="scroll-mt-20 space-y-3 rounded-xl border border-gray-200 p-3 target:ring-2 target:ring-green-600 sm:p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="break-words font-semibold">{{ $issue->title }}</h3>
                            <span class="rounded-full bg-gray-100 px-2 py-1 text-xs">{{ \App\Models\VisitIssue::STATUSES[$issue->status] }}</span>
                        </div>
                        <p class="text-xs text-gray-600">{{ $zones->get($issue->zone_id)?->name }} {{ $cycles->get($issue->cycle_id)?->cycle_code }}</p>
                        <p class="whitespace-pre-wrap break-words text-sm leading-6">{{ $issue->description }}</p>
                        <x-visit-photos :photos="$issue->photos" :visit="$visit" :greenhouse="$greenhouse" />
                        @if ($canManageIssues)
                            <details @if(old('_form') === 'issue-'.$issue->id) open @endif>
                                <summary class="min-h-11 cursor-pointer py-2 text-sm font-semibold text-green-800">ویرایش مشکل</summary>
                                <x-visit-issue-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :zones="$zones" :cycles="$cycles" />
                            </details>
                        @endif
                        <ul class="space-y-2">
                            @foreach ($issue->actions as $action)
                                <li id="action-{{ $action->id }}" class="scroll-mt-20 rounded-lg bg-gray-50 p-3 target:ring-2 target:ring-green-600">
                                    <p class="font-semibold">{{ $action->title }}</p>
                                    <p class="mt-1 text-xs text-gray-700">{{ \App\Models\VisitAction::STATUSES[$action->status] }} · {{ $action->expert?->name }} @if($action->due_on) · مهلت <bdi>{{ \App\Support\JalaliDate::fromGregorian($action->due_on) }}</bdi> @endif</p>
                                    @if($action->description)<p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $action->description }}</p>@endif
                                    @if($action->result)<p class="mt-2 whitespace-pre-wrap break-words text-sm"><strong>نتیجه </strong>{{ $action->result }}</p>@endif
                                    @if ($canManageIssues)
                                        <details @if(old('_form') === 'action-'.$action->id) open @endif>
                                            <summary class="min-h-11 cursor-pointer py-2 text-sm font-semibold text-green-800">ویرایش اقدام</summary>
                                            <x-visit-action-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :action="$action" :experts="$experts" />
                                        </details>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($canManageIssues)
                            <details @if(old('_form') === 'new-action-'.$issue->id) open @endif>
                                <summary class="min-h-11 cursor-pointer rounded-lg bg-green-50 px-3 py-2 text-sm font-semibold text-green-800">افزودن اقدام برای این مشکل</summary>
                                <div class="mt-3"><x-visit-action-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :experts="$experts" /></div>
                            </details>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600">هنوز مشکلی برای این بازدید ثبت نشده است.</p>
                @endforelse
                @if ($canManageIssues)
                    <details @if(old('_form') === 'new-issue') open @endif>
                        <summary class="min-h-11 cursor-pointer rounded-lg bg-green-50 px-3 py-2 text-sm font-semibold text-green-800">ثبت مشکل جدید</summary>
                        <div class="mt-3"><x-visit-issue-form :greenhouse="$greenhouse" :visit="$visit" :zones="$zones" :cycles="$cycles" /></div>
                    </details>
                @endif
            </section>
        @endif
        @if ($revisions->isNotEmpty())
            <details class="rounded-2xl border border-gray-200 bg-white p-4" @if($revisions->currentPage() > 1) open @endif>
                <summary class="min-h-9 cursor-pointer font-semibold">سابقه تغییرات بازدید</summary>
                <ul class="mt-2 divide-y divide-gray-200">
                    @foreach ($revisions as $revision)
                        <li class="flex flex-wrap justify-between gap-2 py-2 text-sm text-gray-700">
                            <span>{{ match ($revision->event) {
                                'visit_created' => 'ثبت بازدید', 'visit_updated' => 'ویرایش بازدید', 'visit_completed' => 'نهایی‌سازی',
                                'visit_cancelled' => 'لغو برنامه', 'visit_draft' => 'شروع ثبت بازدید',
                                'issue_created', 'issue_updated' => 'تغییر مشکل',
                                'action_created', 'action_updated' => 'تغییر اقدام',
                                'sample_created', 'sample_updated' => 'تغییر نمونه',
                                default => 'تغییر مشاهده',
                            } }} · {{ $revision->name }}</span>
                            @php($changedAt = \Illuminate\Support\Carbon::parse($revision->created_at, 'UTC')->setTimezone('Asia/Tehran'))
                            <bdi>{{ \App\Support\JalaliDate::fromGregorian($changedAt) }} {{ $changedAt->format('H:i') }}</bdi>
                        </li>
                    @endforeach
                </ul>
                {{ $revisions->links() }}
            </details>
        @endif
    </div>
</x-app-layout>
