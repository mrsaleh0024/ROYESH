<x-app-layout>
    @php
        $permissions = \App\Enums\WorkspacePermission::class;
        $date = ($visit->visited_at ?? $visit->scheduled_at)?->copy()->setTimezone('Asia/Tehran');
    @endphp
    <div class="mx-auto w-full min-w-0 space-y-4 px-4 py-6 sm:px-6">
        @include('visits.feedback')
        <a href="{{ route('visits.index', $greenhouse) }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-green-800"><x-line-icon name="chevron-left" /> همه بازدیدها</a>
        <div class="grid items-start gap-4 lg:grid-cols-3">
            <section class="rounded-2xl border border-gray-200 bg-white p-4 sm:p-6 {{ $visit->summary || $visit->recommendation ? 'lg:col-span-2' : 'lg:col-span-3' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h1 class="text-2xl font-bold">{{ $visit->status === 'scheduled' ? 'برنامه بازدید' : 'بازدید '.\App\Models\Visit::TYPES[$visit->type] }}</h1>
                    <span class="rounded-full bg-green-50 px-3 py-1 text-sm text-green-800">{{ \App\Models\Visit::STATUSES[$visit->status] }}</span>
                </div>
                <p class="mt-1 break-words text-sm font-medium text-gray-700">{{ $greenhouse->name }}</p>
                <p class="mt-3 flex flex-wrap items-center gap-x-2 text-sm text-gray-700"><x-line-icon name="calendar-days" class="!size-4 text-green-700" /> @if($date)<bdi>{{ \App\Support\JalaliDate::fromGregorian($date) }} @if ($visit->status === 'scheduled') {{ $date->format('H:i') }} @endif</bdi> · @endif{{ $visit->expert?->name }}</p>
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
                    @if ($visit->status === 'scheduled')
                        <a href="{{ route('dashboard', ['work' => 'visits']) }}#worklist" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm font-semibold text-green-800 hover:bg-green-50">موعدها در میز کار <x-line-icon name="chevron-left" class="!size-4" /></a>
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

        </div>

        @if ($showsFindings)
            @php($entryGroups = $visit->entries->groupBy('kind'))
            <nav aria-label="بخش‌های بازدید" class="grid grid-cols-3 gap-1.5 rounded-xl border border-gray-200 bg-white p-1.5 sm:gap-2">
                @foreach (['observation' => ['مشاهده‌ها', 'leaf', $entryGroups->get('observation')?->count() ?? 0], 'sample' => ['نمونه‌ها', 'database', $entryGroups->get('sample')?->count() ?? 0], 'issues' => ['مشکلات', 'layers', $visit->issues->count()]] as $anchor => [$caption, $icon, $count])
                    <a href="#visit-{{ $anchor }}" class="flex min-h-11 flex-wrap items-center justify-center gap-x-1.5 rounded-lg px-1 py-2 text-xs font-semibold text-green-900 hover:bg-green-50 focus-visible:outline focus-visible:outline-green-700 sm:text-sm">
                        <x-line-icon :name="$icon" class="!size-4" />{{ $caption }}<bdi class="rounded-md bg-green-50 px-1.5 tabular-nums">{{ $count }}</bdi>
                    </a>
                @endforeach
            </nav>
            <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
                @foreach (['observation' => 'مشاهده‌ها', 'sample' => 'نمونه‌ها'] as $kind => $label)
                    <section id="visit-{{ $kind }}" class="scroll-mt-24 space-y-3 rounded-2xl border border-gray-200 bg-white p-3.5 sm:p-6">
                        <h2 class="flex items-center gap-2 font-bold"><x-line-icon :name="$kind === 'sample' ? 'database' : 'leaf'" class="!size-4 text-green-700" />{{ $label }}</h2>
                        @forelse ($entryGroups->get($kind, []) as $entry)
                            <article id="entry-{{ $entry->id }}" class="scroll-mt-24 rounded-xl border border-gray-200 p-3 target:ring-2 target:ring-green-600 sm:p-4">
                                <div class="flex flex-wrap items-baseline justify-between gap-1"><h3 class="min-w-0 break-words font-semibold">{{ $entry->title }}</h3>@if($entry->sample_code)<bdi class="max-w-full break-words rounded bg-gray-100 px-2 py-1 text-xs text-gray-700">{{ $entry->sample_code }}</bdi>@endif</div>
                                @if ($entry->zone_id || $entry->cycle_id)<p class="mt-1 text-xs text-gray-600">{{ $zones->get($entry->zone_id)?->name }} {{ $cycles->get($entry->cycle_id)?->cycle_code }}</p>@endif
                                @if ($entry->description)<p class="mt-2 whitespace-pre-wrap break-words text-sm leading-6">{{ $entry->description }}</p>@endif
                                @if ($kind === 'sample' && isset(\App\Models\VisitEntry::LAB_TESTS[$entry->lab_test], \App\Models\VisitEntry::LAB_RESULTS[$entry->lab_result]))
                                    @can('viewLabResults', $greenhouse)
                                        <p class="mt-2 inline-flex rounded-lg bg-green-50 px-2.5 py-1.5 text-xs font-medium text-green-900">{{ \App\Models\VisitEntry::LAB_TESTS[$entry->lab_test] }} · {{ \App\Models\VisitEntry::LAB_RESULTS[$entry->lab_result] }}</p>
                                    @endcan
                                @endif
                                <x-visit-photos :photos="$entry->photos" :visit="$visit" :greenhouse="$greenhouse" />
                                @if ($canEditEntries)
                                    <x-visit-form-dialog label="ویرایش {{ \App\Models\VisitEntry::KINDS[$kind] }}" :form-key="'entry-'.$entry->id">
                                        <x-visit-entry-form :greenhouse="$greenhouse" :visit="$visit" :entry="$entry" :kind="$kind" :zones="$zones" :cycles="$cycles" />
                                    </x-visit-form-dialog>
                                @endif
                            </article>
                        @empty
                            <p class="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">هنوز {{ \App\Models\VisitEntry::KINDS[$kind] }}‌ای ثبت نشده است.</p>
                        @endforelse
                        @if ($canEditEntries)
                            <x-visit-form-dialog label="افزودن {{ \App\Models\VisitEntry::KINDS[$kind] }}" :form-key="'new-'.$kind">
                                        <x-visit-entry-form :greenhouse="$greenhouse" :visit="$visit" :kind="$kind" :zones="$zones" :cycles="$cycles" />
                                    </x-visit-form-dialog>
                        @endif
                    </section>
                @endforeach
            </div>

            <section id="visit-issues" class="scroll-mt-24 space-y-3 rounded-2xl border border-gray-200 bg-white p-3.5 sm:p-6">
                <h2 class="flex items-center gap-2 font-bold"><x-line-icon name="layers" class="!size-4 text-green-700" />مشکلات و اقدامات</h2>
                <div class="grid min-w-0 items-start gap-3 xl:grid-cols-2">
                @forelse ($visit->issues as $issue)
                    <article id="issue-{{ $issue->id }}" class="scroll-mt-20 space-y-3 rounded-xl border border-gray-200 p-3 target:ring-2 target:ring-green-600 sm:p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="break-words font-semibold">{{ $issue->title }}</h3>
                            <div class="flex items-center gap-2">
                                <span class="rounded-full bg-gray-100 px-2 py-1 text-xs">{{ \App\Models\VisitIssue::STATUSES[$issue->status] }}</span>
                                <button type="button" x-data @click="$dispatch('assistant-panel-open', { url: @js(route('assistant.panel', ['greenhouse' => $greenhouse, 'context' => 'visits:'.$visit->id.':'.$issue->id])) })"
                                    class="assistant-icon-button hover:bg-green-50" aria-label="دستیار برای این مشکل" title="دستیار برای این مشکل"><x-line-icon name="bot" class="!size-4" /></button>
                            </div>
                        </div>
                        @if ($issue->zone_id || $issue->cycle_id)<p class="text-xs text-gray-600">{{ $zones->get($issue->zone_id)?->name }} {{ $cycles->get($issue->cycle_id)?->cycle_code }}</p>@endif
                        <p class="whitespace-pre-wrap break-words text-sm leading-6">{{ $issue->description }}</p>
                        <x-visit-photos :photos="$issue->photos" :visit="$visit" :greenhouse="$greenhouse" />
                        @if ($canManageIssues)
                            <x-visit-form-dialog label="ویرایش مشکل" :form-key="'issue-'.$issue->id">
                                    <x-visit-issue-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :zones="$zones" :cycles="$cycles" />
                                </x-visit-form-dialog>
                        @endif
                        @if ($issue->actions->isNotEmpty())
                        <h4 class="text-xs font-semibold text-gray-700">اقدام‌های این مشکل</h4>
                        <ul class="space-y-2 border-s-2 border-green-700/20 ps-2 sm:ps-3">
                            @foreach ($issue->actions as $action)
                                <li id="action-{{ $action->id }}" class="scroll-mt-20 rounded-lg bg-gray-50 p-3 target:ring-2 target:ring-green-600">
                                    <p class="font-semibold">{{ $action->title }}</p>
                                    <p class="mt-1 text-xs text-gray-700">{{ \App\Models\VisitAction::STATUSES[$action->status] }} · {{ $action->expert?->name }} @if($action->due_on) · مهلت <bdi>{{ \App\Support\JalaliDate::fromGregorian($action->due_on) }}</bdi> @endif</p>
                                    @if($action->description)<p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $action->description }}</p>@endif
                                    @if($action->result)<p class="mt-2 whitespace-pre-wrap break-words text-sm"><strong>نتیجه </strong>{{ $action->result }}</p>@endif
                                    @if($action->outcome)<p class="mt-2 text-sm font-medium text-green-900">{{ \App\Models\VisitAction::OUTCOMES[$action->outcome] }} @if($action->evaluated_on) · <bdi>{{ \App\Support\JalaliDate::fromGregorian($action->evaluated_on) }}</bdi> @endif</p>@endif
                                    @if($action->status === 'completed' && blank($action->result) && ! $action->outcome)<p class="mt-2 text-xs font-medium text-amber-900">نتیجه هنوز ثبت نشده است.</p>@endif
                                    @if ($canManageIssues)
                                        <x-visit-form-dialog label="ویرایش اقدام" :form-key="'action-'.$action->id">
                                    <x-visit-action-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :action="$action" :experts="$experts" />
                                </x-visit-form-dialog>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @endif
                        @if ($canManageIssues)
                            <x-visit-form-dialog label="افزودن اقدام" :form-key="'new-action-'.$issue->id">
                                    <x-visit-action-form :greenhouse="$greenhouse" :visit="$visit" :issue="$issue" :experts="$experts" />
                                </x-visit-form-dialog>
                        @endif
                    </article>
                @empty
                    <p class="text-sm text-gray-600">هنوز مشکلی برای این بازدید ثبت نشده است.</p>
                @endforelse
                </div>
                @if ($canManageIssues)
                    <x-visit-form-dialog label="ثبت مشکل جدید" form-key="new-issue">
                                    <x-visit-issue-form :greenhouse="$greenhouse" :visit="$visit" :zones="$zones" :cycles="$cycles" />
                                </x-visit-form-dialog>
                @endif
            </section>
        @endif
        @if ($revisions->isNotEmpty())
            <section class="rounded-2xl border border-gray-200 bg-white p-4">
                <h2 class="font-semibold">سابقه تغییرات بازدید</h2>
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
            </section>
        @endif
    </div>
</x-app-layout>
