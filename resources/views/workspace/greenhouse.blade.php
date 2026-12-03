<x-app-layout>
    @php
        $actionClasses = 'inline-flex min-h-11 min-w-0 items-center gap-1.5 rounded-lg border px-2.5 py-2 text-sm font-semibold leading-5 transition-colors motion-reduce:transition-none focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700';
        $secondaryActionClasses = $actionClasses.' border-gray-200 bg-white text-green-900 hover:border-green-700 hover:bg-green-50 active:bg-green-100';
        $showPlanning = $canSeeVisits || $canSendSms || $canSeeReports;
        $canRecordVisits = $canSeeVisits && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::RecordVisits);
        $owners = collect([$contact])->filter()->concat($additionalOwners)->unique('id');
    @endphp
    <div class="mx-auto w-full min-w-0 space-y-4 px-4 py-4 sm:px-6 sm:py-6" dir="rtl">
        <a href="{{ route('greenhouses.index') }}" class="{{ $secondaryActionClasses }}">
            <x-line-icon name="chevron-left" class="shrink-0 rotate-180" />
            بازگشت به گلخانه‌ها
        </a>

        <section aria-labelledby="greenhouse-title" class="overflow-hidden rounded-2xl border border-gray-200 bg-white">
            <header class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 bg-green-50 p-4 sm:px-6">
                <bdi class="col-start-1 justify-self-start inline-block max-w-full break-words rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-green-800">{{ $greenhouse->greenhouse_code }}</bdi>
                <h1 id="greenhouse-title" class="col-start-1 row-start-2 mt-2 break-words text-2xl font-bold leading-tight text-gray-900 sm:text-3xl">{{ $greenhouse->name }}</h1>
                @can('update', $greenhouse)
                    <a class="col-start-2 row-span-2 row-start-1 inline-flex min-h-11 items-center gap-2 rounded-lg px-1 text-sm font-semibold text-green-800 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700" href="{{ route('greenhouses.complete', $greenhouse) }}">
                        <x-line-icon name="clipboard" />ویرایش پرونده
                    </a>
                @endcan
            </header>


            <dl class="grid grid-cols-2 gap-4 px-4 py-4 text-sm sm:grid-cols-3 sm:px-6 xl:grid-cols-5">
                <div>
                    <dt class="text-gray-600">موقعیت</dt>
                    <dd class="mt-1 font-semibold">{{ collect([$greenhouse->province?->label_fa, $greenhouse->city?->label_fa])->filter()->join('، ') ?: 'ثبت نشده' }}</dd>
                </div>
                <div>
                    <dt class="text-gray-600">وضعیت</dt>
                    <dd class="mt-1 font-semibold">{{ \App\Services\DashboardFilters::STATUSES[$greenhouse->status] ?? 'نامشخص' }}</dd>
                </div>
                @if ($owners->isNotEmpty())
                    <div>
                        <dt class="text-gray-600">مالکان</dt>
                        <dd class="mt-1 break-words font-semibold">{{ $owners->pluck('full_name')->join('، ') }}</dd>
                    </div>
                @endif
                <div class="min-w-0">
                    <dt class="text-gray-600">مساحت</dt>
                    <dd class="mt-1 break-words font-semibold text-gray-900">{{ $greenhouse->area_m2 ? $greenhouse->area_m2 . ' متر مربع' : 'ثبت نشده' }}</dd>
                </div>
                <div class="min-w-0">
                    <dt id="greenhouse-completeness-label" class="text-gray-600">تکمیل پرونده</dt>
                    <dd class="mt-1 font-semibold text-gray-900">
                        {{ $greenhouse->completeness_percent ?? 0 }}٪
                        <progress aria-labelledby="greenhouse-completeness-label" class="record-progress mt-2 block w-full max-w-40" value="{{ $greenhouse->completeness_percent ?? 0 }}" max="100"></progress>
                    </dd>
                </div>
            </dl>

            @if ($canSeeReports || $canSeeVisits)
                <dl class="grid gap-4 border-t border-gray-100 px-4 py-4 text-sm sm:grid-cols-2 sm:px-6 xl:grid-cols-3">
                    @if ($canSeeReports)
                        <div>
                            <dt class="font-bold">آخرین گزارش</dt>
                            <dd class="mt-1">
                                @if ($latestReport)
                                    <a class="text-green-800 underline" href="{{ route('reports.show', [$greenhouse, $latestReport]) }}"><bdi>{{ $latestReport->number }}</bdi></a>
                                @else
                                    گزارشی ثبت نشده است.
                                @endif
                            </dd>
                        </div>
                    @endif
                    @if ($canSeeVisits)
                        <div>
                            <dt class="font-bold">آخرین بازدید</dt>
                            <dd class="mt-1">
                                @if ($latestVisit)
                                    <a class="text-green-800 underline" href="{{ route('visits.show', [$greenhouse, $latestVisit]) }}">{{ \App\Support\JalaliDate::fromGregorian($latestVisit->visited_at->copy()->tz('Asia/Tehran')) }}</a>
                                @else
                                    بازدیدی ثبت نشده است.
                                @endif
                            </dd>
                        </div>
                        <div class="sm:col-span-2 xl:col-span-1">
                            <dt class="font-bold">رویدادها و بازدیدهای پیشِ رو</dt>
                            <dd class="mt-1">
                                <ul class="space-y-2">
                                    @foreach ($upcomingVisits as $visit)
                                        <li><a class="text-green-800 underline" href="{{ route('visits.show', [$greenhouse, $visit]) }}">بازدید {{ \App\Support\JalaliDate::fromGregorian($visit->scheduled_at->copy()->tz('Asia/Tehran')) }} · <bdi>{{ $visit->scheduled_at->copy()->tz('Asia/Tehran')->format('H:i') }}</bdi></a></li>
                                    @endforeach
                                    @foreach ($upcomingEvents as $event)
                                        <li class="break-words">{{ $event->title }} · {{ \App\Support\JalaliDate::fromGregorian($event->scheduled_at->copy()->tz('Asia/Tehran')) }} · <bdi>{{ $event->scheduled_at->copy()->tz('Asia/Tehran')->format('H:i') }}</bdi></li>
                                    @endforeach
                                    @foreach ($upcomingActions as $action)
                                        <li><a class="break-words text-green-800 underline" href="{{ route('visits.show', [$greenhouse, $action->visit_id]) }}">{{ $action->title }} · {{ \App\Support\JalaliDate::fromGregorian($action->due_on) }}</a></li>
                                    @endforeach
                                    @if ($upcomingVisits->isEmpty() && $upcomingActions->isEmpty() && $upcomingEvents->isEmpty())
                                        <li>برنامه‌ای ثبت نشده است.</li>
                                    @endif
                                </ul>
                            </dd>
                        </div>
                    @endif
                </dl>
            @endif


            <nav aria-label="بخش‌های پرونده گلخانه" class="grid grid-cols-2 gap-2 border-t border-gray-200 p-4 sm:flex sm:flex-wrap sm:justify-start sm:gap-2 sm:px-6">
                <button type="button" class="{{ $actionClasses }} border-transparent bg-slate-900 text-white hover:bg-slate-800"
                    aria-haspopup="dialog" aria-controls="assistant-dialog" data-assistant-record
                    @click="$dispatch('assistant-open', { opener: $el, endpoint: @js(route('assistant.chat', $greenhouse, false)), name: @js($greenhouse->name), id: @js($greenhouse->id), history: @js($canSeeVisits) })">
                    <x-line-icon name="bot" class="shrink-0" />دستیار پرونده
                </button>
                @if ($canRecordVisits)
                    <a class="{{ $actionClasses }} border-transparent bg-green-600 text-white hover:bg-green-700 active:bg-green-700" href="{{ route('visits.create', $greenhouse) }}">
                        <x-line-icon name="calendar-days" class="shrink-0" />
                        ثبت بازدید
                    </a>
                    <a class="{{ $secondaryActionClasses }}" href="{{ route('visits.create', [$greenhouse, 'mode' => 'scheduled']) }}"><x-line-icon name="calendar-days" />برنامه‌ریزی بازدید</a>
                @endif
                @if ($canSeeReports && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::WriteReports))
                    <a class="{{ $secondaryActionClasses }}" href="{{ route('reports.create', $greenhouse) }}"><x-line-icon name="clipboard" />نوشتن گزارش</a>
                @endif
                @if ($showPlanning)
                    <a class="{{ $secondaryActionClasses }}" href="#greenhouse-history"><x-line-icon name="calendar-days" />مدیریت برنامه‌ها</a>
                @endif
                @if ($canSeeReports)
                    <a class="{{ $secondaryActionClasses }}" href="{{ route('reports.index', $greenhouse) }}"><x-line-icon name="clipboard-check" />گزارش‌ها</a>
                @endif
                @if ($canSeeVisits)
                    <a class="{{ $secondaryActionClasses }}" href="{{ route('visits.index', $greenhouse) }}">
                        <x-line-icon name="clipboard" class="shrink-0" />
                        سوابق بازدید
                    </a>
                @endif
                <a class="{{ $secondaryActionClasses }}" href="{{ route('greenhouses.zones', $greenhouse) }}">
                    <x-line-icon name="layers" class="shrink-0" />
                    بخش‌ها و تجهیزات
                </a>
                <a class="{{ $secondaryActionClasses }}" href="{{ route('greenhouses.cultivation', $greenhouse) }}">
                    <x-line-icon name="sprout" class="shrink-0" />
                    کشت‌ها و سوابق
                </a>
            </nav>
        </section>

        <div @class(['grid items-start gap-4', 'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' => $showPlanning && ($canSeeContact || $notes !== null)])>
            @if ($showPlanning)
                @include('workspace.greenhouse-schedule')
            @endif

            @if ($canSeeContact || $notes !== null)
                <div class="grid min-w-0 gap-4">
                    @if ($canSeeContact)
                        <section id="greenhouse-owners" class="scroll-mt-24 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
                            <h2 class="text-lg font-bold">اطلاعات تماس</h2>
                            <p class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-sm text-gray-700">
                                @if ($greenhouse->contact_mobile)
                                    <a href="tel:{{ $greenhouse->contact_mobile }}" class="font-semibold text-green-800 underline" dir="ltr">{{ $greenhouse->contact_mobile }}</a>
                                @endif
                                @foreach (array_unique(array_filter([$contact?->mobile, $contact?->phone, $contact?->email])) as $contactValue)
                                    @if ($contactValue !== $greenhouse->contact_mobile)
                                        <bdi class="min-w-0 max-w-full break-words">{{ $contactValue }}</bdi>
                                    @endif
                                @endforeach
                            </p>
                            <p class="mt-2 whitespace-pre-wrap break-words text-sm">{{ $greenhouse->address ?: $contact?->address ?: 'نشانی ثبت نشده است.' }}</p>
                            <ul class="mt-4 divide-y divide-gray-100 border-y border-gray-100">
                                @forelse ($owners as $owner)
                                    <li class="flex flex-wrap items-center justify-between gap-x-3 py-2 text-sm">
                                        <div class="min-w-0">
                                            <a href="{{ route('customers.show', $owner) }}" class="inline-flex min-h-11 items-center break-words font-semibold text-green-900 hover:underline">{{ $owner->full_name }}</a>
                                            @if ($owner->id === $contact?->id)
                                                <span class="ms-1 text-xs text-gray-600">مالک اصلی</span>
                                            @elseif (filled($owner->mobile))
                                                <a href="tel:{{ $owner->mobile }}" class="block text-green-800 underline"><bdi>{{ $owner->mobile }}</bdi></a>
                                            @endif
                                        </div>
                                        @can('manageOwners', $greenhouse)
                                            @if ($owner->id !== $contact?->id)
                                                <form method="POST" action="{{ route('greenhouses.owners.destroy', [$greenhouse, $owner]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="min-h-11 rounded-lg px-2 text-xs font-semibold text-red-800 hover:bg-red-50" type="submit" aria-label="برداشتن ارتباط {{ $owner->full_name }}">برداشتن ارتباط</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </li>
                                @empty
                                    <li class="py-3 text-sm text-gray-600">مالکی ثبت نشده است.</li>
                                @endforelse
                            </ul>
                            @can('manageOwners', $greenhouse)
                                @if (session('owner_notice'))
                                    <p role="status" class="mt-3 text-sm text-green-900">{{ session('owner_notice') }}</p>
                                @endif
                                <form method="POST" action="{{ route('greenhouses.owners.store', $greenhouse) }}" class="mt-4">
                                    @csrf
                                    <x-input-label for="owner-code" value="کد مشتری برای افزودن مالک" />
                                    <div class="mt-1 flex flex-wrap gap-2">
                                        <x-text-input id="owner-code" name="customer_code" :value="old('customer_code')" maxlength="20" placeholder="CU-000001" required dir="ltr"
                                            :aria-invalid="$errors->owner->has('customer_code') ? 'true' : 'false'"
                                            :aria-describedby="$errors->owner->has('customer_code') ? 'owner-code-help owner-code-error' : 'owner-code-help'" class="min-w-0 flex-1" />
                                        <button type="submit" class="workspace-button">افزودن مالک</button>
                                    </div>
                                    <p id="owner-code-help" class="mt-2 text-xs text-gray-600">کد را از <a href="{{ route('customers.index') }}" class="font-semibold text-green-800 underline">فهرست مشتریان</a> بردارید.</p>
                                    <x-input-error id="owner-code-error" :messages="$errors->owner->get('customer_code')" class="mt-1" />
                                </form>
                            @endcan
                        </section>
                    @endif

                    @if ($notes !== null)
                        <x-internal-notes :notes="$notes[0]" :related-notes="$notes[1]" :action="route('greenhouses.notes.update', $greenhouse)" :editable="auth()->user()->can('update', $greenhouse)" />
                    @endif
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
