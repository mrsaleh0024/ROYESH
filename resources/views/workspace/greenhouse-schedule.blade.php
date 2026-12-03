<section id="greenhouse-history" aria-labelledby="greenhouse-history-heading" class="space-y-5 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6">
    <h2 id="greenhouse-history-heading" class="text-lg font-bold">برنامه‌ریزی و سابقه پرونده</h2>
    @if (session('greenhouse_notice'))
        <p role="status" class="rounded-xl bg-green-50 p-3 text-green-900">{{ session('greenhouse_notice') }}</p>
    @endif
    @if (old('kind') && $errors->any())
        <ul role="alert" class="space-y-1 rounded-xl bg-red-50 p-3 text-sm text-red-800">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif
    @foreach (\App\Models\GreenhouseSchedule::KINDS as $kind => $label)
        @continue($kind === 'event' ? !$canRecordVisits : !$canSendSms)
        @php($hasOldInput = old('kind') === $kind)
        <details class="rounded-xl border border-gray-200 p-3" @if ($hasOldInput) open @endif>
            <summary class="cursor-pointer py-1 text-sm font-bold text-green-800">{{ $label }}</summary>
            <form method="POST" action="{{ route('greenhouses.schedule.store', $greenhouse) }}" class="mt-3 grid gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                @if ($kind === 'event')
                    <label class="text-sm font-semibold sm:col-span-2">عنوان رویداد
                        <input name="title" value="{{ $hasOldInput ? old('title') : '' }}" required maxlength="120" class="mt-1 block w-full rounded-xl border-gray-300">
                    </label>
                @else
                    <label class="text-sm font-semibold sm:col-span-2">متن پیامک برای {{ $contact?->full_name ?? 'مالک گلخانه' }}
                        <textarea name="message" rows="3" required maxlength="1000" class="mt-1 block w-full rounded-xl border-gray-300">{{ $hasOldInput ? old('message') : '' }}</textarea>
                    </label>
                @endif
                @if ($kind !== 'sms')
                    <x-jalali-calendar name="schedule_date" label="تاریخ" :minimum="\App\Support\JalaliDate::fromGregorian(now('Asia/Tehran'))" :value="$hasOldInput ? old('schedule_date', '') : ''" />
                    <label class="text-sm font-semibold">ساعت تهران
                        <input name="schedule_time" type="time" dir="ltr" required value="{{ $hasOldInput ? old('schedule_time') : '' }}" class="mt-1 block rounded-xl border-gray-300">
                    </label>
                @endif
                <div class="flex justify-end sm:col-span-2">
                    <button class="workspace-button">{{ $kind === 'sms' ? 'ارسال آزمایشی' : 'ثبت '.$label }}</button>
                </div>
            </form>
        </details>
    @endforeach

    @if ($scheduleHistory->isEmpty() && $workHistory->isEmpty())
        <p class="text-sm text-gray-600">هنوز فعالیتی ثبت نشده است.</p>
    @endif
    @if ($scheduleHistory->isNotEmpty())
        <div>
            <h3 class="font-bold">رویدادها، یادآوری‌ها و پیامک‌ها</h3>
            <ul class="mt-2 divide-y divide-gray-100 text-sm">
                @foreach ($scheduleHistory as $item)
                    @php($time = $item->scheduled_at->copy()->tz('Asia/Tehran'))
                    <li class="flex flex-wrap items-baseline justify-between gap-2 py-3">
                        <span class="min-w-0 break-words font-semibold">{{ $item->title ?? \App\Models\GreenhouseSchedule::KINDS[$item->kind] }}</span>
                        <span class="text-gray-600">{{ \App\Support\JalaliDate::fromGregorian($time) }} · <bdi>{{ $time->format('H:i') }}</bdi> · {{ \App\Models\GreenhouseSchedule::STATUSES[$item->status] }}</span>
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
