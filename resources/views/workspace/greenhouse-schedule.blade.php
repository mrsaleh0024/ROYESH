<section data-error-scope id="greenhouse-history" aria-labelledby="greenhouse-history-heading" class="min-w-0 scroll-mt-24 space-y-5 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
    <h2 id="greenhouse-history-heading" class="text-lg font-bold">برنامه‌ریزی پرونده</h2>
    @if ($canSendSms)
        <a class="inline-flex min-h-11 items-center rounded-xl border border-gray-200 px-3 text-sm font-semibold text-green-900 hover:bg-gray-50" href="{{ route('sms.index', ['greenhouse' => $greenhouse->id]) }}">ارسال به مالکان و انتخاب قالب</a>
    @endif
    @if (session('greenhouse_notice'))
        <p role="status" class="rounded-xl bg-green-50 p-3 text-green-900">{{ session('greenhouse_notice') }}</p>
    @endif
    @if (old('kind') && $errors->any())
        <ul data-error-summary role="alert" class="space-y-1 rounded-xl bg-red-50 p-3 text-sm text-red-800">
            @foreach ($errors->getMessages() as $field => $messages)
                @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
            @endforeach
        </ul>
    @endif
    @php
        $availableKinds = array_filter(\App\Models\GreenhouseSchedule::KINDS, fn ($kind) => $kind === 'event' ? $canRecordVisits : $canSendSms, ARRAY_FILTER_USE_KEY);
        $initialKind = array_key_exists(old('kind') ?? '', $availableKinds) ? old('kind') : null;
    @endphp
    @if ($availableKinds)
        <div x-data="{ kind: @js($initialKind) }" class="rounded-xl border border-gray-200">
            <div class="flex flex-wrap gap-1 rounded-xl bg-gray-50 p-1.5">
                @foreach ($availableKinds as $kind => $label)
                    <button type="button" @click="kind = kind === '{{ $kind }}' ? null : '{{ $kind }}'"
                        :aria-expanded="kind === '{{ $kind }}'" aria-controls="compose-{{ $kind }}"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-2 whitespace-nowrap rounded-lg px-2 text-sm font-semibold text-gray-700 hover:bg-white aria-expanded:bg-white aria-expanded:text-green-900 aria-expanded:shadow-sm">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
            @foreach ($availableKinds as $kind => $label)
                @php
                    $hasOldInput = $initialKind === $kind;
                @endphp
                <form id="compose-{{ $kind }}" x-cloak x-show="kind === '{{ $kind }}'" method="POST" action="{{ route('greenhouses.schedule.store', $greenhouse) }}" class="grid gap-4 border-t border-gray-200 p-3 sm:grid-cols-2 sm:p-4">
                    @include('workspace.greenhouse-schedule-fields')
                </form>
            @endforeach
        </div>
    @endif
    @if ($canSeeVisits && $upcomingVisits->isNotEmpty())
        <div>
            <h3 class="text-sm font-bold">بازدیدهای برنامه‌ریزی‌شده</h3>
            <ul class="mt-2 divide-y divide-gray-100 rounded-xl border border-gray-200 px-3">
                @foreach ($upcomingVisits as $visit)
                    @php
                        $visitTime = $visit->scheduled_at->copy()->tz('Asia/Tehran');
                    @endphp
                    <li class="flex flex-wrap items-center justify-between gap-x-3 py-1 text-sm">
                        <a href="{{ route('visits.show', [$greenhouse, $visit]) }}" class="inline-flex min-h-11 items-center gap-2 font-semibold text-green-900 hover:underline">
                            <x-line-icon name="calendar-days" />
                            <bdi>{{ \App\Support\JalaliDate::fromGregorian($visitTime) }} · {{ $visitTime->format('H:i') }}</bdi>
                        </a>
                        @if ($canRecordVisits)
                            <div class="flex flex-wrap items-center gap-x-3">
                                <a href="{{ route('visits.edit', [$greenhouse, $visit]) }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-green-900 hover:underline">ویرایش</a>
                                <form method="POST" action="{{ route('visits.status', [$greenhouse, $visit]) }}" data-confirm="برنامه این بازدید لغو شود؟" data-confirm-action="لغو بازدید" data-confirm-danger>
                                    @csrf
                                    <button name="status" value="cancelled" class="min-h-11 rounded-lg px-2 font-semibold text-red-800 hover:bg-red-50">لغو بازدید</button>
                                </form>
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
    @if (($focusEvent ?? 0) > 0)
        <a href="{{ route('greenhouses.show', $greenhouse) }}#greenhouse-history" class="text-sm font-semibold text-green-800 underline">نمایش همه برنامه‌ها</a>
    @endif
    @if ($scheduleHistory->isEmpty() && $workHistory->isEmpty())
        <p class="text-sm text-gray-600">هنوز فعالیتی ثبت نشده است.</p>
    @endif
    @if ($scheduleHistory->isNotEmpty())
        <div>
            <h3 class="font-bold">رویدادها، یادآوری‌ها و پیامک‌ها</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($scheduleHistory as $item)
                    @php
                        $time = $item->scheduled_at->copy()->tz('Asia/Tehran');
                    @endphp
                    <li class="border-s-2 border-gray-200 py-3 ps-3">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="min-w-0 break-words font-semibold">{{ $item->title ?? \App\Models\GreenhouseSchedule::KINDS[$item->kind] }}</span>
                        <span class="flex flex-wrap items-center gap-2 text-xs text-gray-600"><bdi>{{ \App\Support\JalaliDate::fromGregorian($time) }} · {{ $time->format('H:i') }}</bdi><span class="rounded-md bg-gray-100 px-2 py-1">{{ \App\Models\GreenhouseSchedule::STATUSES[$item->status] }}</span></span>
                        </div>
                        @if ($item->isManageable() && ($item->kind === 'event' ? $canRecordVisits : $canSendSms))
                            @php
                                $kind = $item->kind;
                                $label = \App\Models\GreenhouseSchedule::KINDS[$kind];
                                $editErrors = $errors->getBag('schedule'.$item->id);
                                $hasOldInput = $editErrors->any();
                            @endphp
                            <details data-error-scope class="mt-2 rounded-lg bg-gray-50 px-3" @if ($hasOldInput) open @endif>
                                <summary class="min-h-11 cursor-pointer py-2.5 font-semibold text-green-900">مدیریت {{ $label }}</summary>
                                @if ($hasOldInput)
                                    <ul data-error-summary role="alert" class="mb-3 space-y-1 rounded-xl bg-red-50 p-3 text-red-800">
                                        @foreach ($editErrors->getMessages() as $field => $messages)
                                            @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
                                        @endforeach
                                    </ul>
                                @endif
                                <form method="POST" action="{{ route('greenhouses.schedule.update', [$greenhouse, $item]) }}" class="grid gap-3 sm:grid-cols-2">
                                    @include('workspace.greenhouse-schedule-fields')
                                </form>
                                <form method="POST" action="{{ route('greenhouses.schedule.destroy', [$greenhouse, $item]) }}" data-confirm="این برنامه لغو شود؟" data-confirm-action="لغو برنامه" data-confirm-danger class="pb-2">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-11 rounded-lg px-2 font-semibold text-red-800 hover:bg-red-50">لغو {{ $label }}</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
            {{ $scheduleHistory->links() }}
        </div>
    @endif
    @if ($workHistory->isNotEmpty())
        <div>
            <h3 class="font-bold">بازدیدها و گزارش‌ها</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($workHistory as $activity)
                    <li class="flex flex-wrap justify-between gap-2 py-3">
                        <span>{{ $activity->label() }}</span>
                        <bdi class="text-gray-600">{{ \App\Support\JalaliDate::fromGregorian($activity->occurred_at->copy()->tz('Asia/Tehran')) }}</bdi>
                    </li>
                @endforeach
            </ul>
            {{ $workHistory->links() }}
        </div>
    @endif
</section>
