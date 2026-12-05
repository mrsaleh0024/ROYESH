<x-app-layout>
    <section dir="rtl" class="mx-auto w-full min-w-0 px-4 py-6 sm:px-6" aria-labelledby="activity-heading">
        <h1 id="activity-heading" class="mb-5 text-2xl font-bold">سابقه فعالیت‌ها</h1>
        <nav aria-label="فیلتر سابقه فعالیت‌ها" class="mb-4 flex flex-wrap gap-2">
            @foreach (['' => ['همهٔ فعالیت‌ها']] + $groups as $key => [$label])
                <a href="{{ route('admin.activity', $key === '' ? [] : ['group' => $key]) }}"
                    @if (($group ?? '') === $key) aria-current="page" @endif
                    class="inline-flex min-h-11 items-center rounded-xl border border-gray-200 bg-white px-3 text-sm font-semibold text-green-900 hover:bg-gray-50 aria-[current=page]:bg-green-900 aria-[current=page]:text-white">{{ $label }}</a>
            @endforeach
        </nav>
        <ul class="space-y-3">
            @forelse ($activities as $activity)
                <li class="rounded-xl border border-gray-200 bg-white p-4">
                    @php
                        $time = $activity->occurred_at?->copy()->tz('Asia/Tehran');
                        $outcome = match ($activity->event) {
                            'greenhouse_sms_requested' => 'درخواست ثبت شد',
                            'greenhouse_reminder_scheduled' => 'در انتظار اجرا',
                            'greenhouse_sms_simulated', 'report_sms_logged' => 'ثبت آزمایشی در لاگ',
                            'greenhouse_sms_failed', 'report_sms_failed' => 'ناموفق',
                            'greenhouse_sms_cancelled' => 'لغوشده',
                            'report_sms_sent' => 'ارسال‌شده',
                            default => 'ثبت‌شده',
                        };
                    @endphp
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <strong>{{ $activity->label() }}</strong>
                        <span class="rounded-lg bg-gray-50 px-2 py-1 text-xs text-green-900">{{ $outcome }}</span>
                    </div>
                    <p class="mt-2 text-sm text-gray-700">{{ $activity->actor?->name ?? 'بدون حساب واردشده' }} · {{ $time ? \App\Support\JalaliDate::fromGregorian($time) : 'زمان ثبت نشده' }} <bdi>{{ $time?->format('H:i') }}</bdi></p>
                    <p class="mt-1 text-sm text-gray-600">
                        @if ($activity->greenhouse_id)
                            پرونده <bdi>{{ $greenhouses[$activity->greenhouse_id] ?? $activity->greenhouse_id }}</bdi>
                        @endif
                        @if ($activity->subject_type === \App\Models\Customer::class)
                            مشتری {{ $customers[$activity->customer_id] ?? $activity->subject_id }}
                        @endif
                        @if (in_array($activity->event, ['greenhouse_assigned', 'greenhouse_unassigned'], true))
                            · کارشناس {{ $experts[(int) $activity->description] ?? $activity->description }}
                        @elseif ($activity->subject_type === \App\Models\User::class)
                            کارشناس {{ $experts[$activity->subject_id] ?? $activity->subject_id }}
                        @endif
                    </p>
                    @if ($activity->event === 'permissions_changed')
                        @php($legacy = json_decode($activity->description ?? '', true) ?? [])
                        @php($diff = $activity->redactedChanges()['workspace_permissions'] ?? ['old' => $legacy['before'] ?? [], 'new' => $legacy['after'] ?? []])
                        @foreach (['old' => 'قبل', 'new' => 'بعد'] as $key => $label)
                            <p class="mt-1 text-sm text-gray-700">{{ $label }} — {{ collect($diff[$key] ?? [])->map(fn ($value) => \App\Enums\WorkspacePermission::tryFrom($value)?->label())->filter()->join('، ') ?: 'فقط گلخانه‌های ارجاع‌شده' }}</p>
                        @endforeach
                    @endif
                </li>
            @empty
                <li class="rounded-xl border border-gray-200 bg-white p-4 text-gray-700">هنوز فعالیتی ثبت نشده است.</li>
            @endforelse
        </ul>
        <div class="mt-4">{{ $activities->links() }}</div>
    </section>
</x-app-layout>
