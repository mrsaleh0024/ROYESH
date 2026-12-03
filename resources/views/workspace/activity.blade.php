<x-app-layout>
    <section dir="rtl" class="mx-auto w-full min-w-0 px-4 py-6 sm:px-6" aria-labelledby="activity-heading">
        <h1 id="activity-heading" class="mb-5 text-2xl font-bold">سابقه فعالیت‌ها</h1>
        <ul class="space-y-3">
            @forelse ($activities as $activity)
                <li class="rounded-xl border border-gray-200 bg-white p-4">
                    <strong>{{ match ($activity->event) {
                        'permissions_changed' => 'تغییر دسترسی کارشناس',
                        'expert_suspended' => 'مسدود کردن حساب کارشناس',
                        'expert_reactivated' => 'رفع مسدودی حساب کارشناس',
                        'expert_deleted' => 'حذف حساب کارشناس',
                        'greenhouse_assigned' => 'ارجاع گلخانه',
                        'greenhouse_unassigned' => 'لغو ارجاع گلخانه',
                        'record_viewed' => 'مشاهده پرونده',
                        'invitation_created' => 'ساخت لینک دعوت',
                        'invitation_revoked' => 'لغو لینک دعوت',
                        'invitation_opened' => 'باز شدن لینک دعوت',
                        'invitation_accepted' => 'پذیرش دعوت',
                        'report_draft_saved' => 'ذخیره پیش‌نویس گزارش',
                        'report_revision_started' => 'ساخت نسخه اصلاحی گزارش',
                        'report_viewed' => 'مشاهده گزارش',
                        'report_finalized' => 'نهایی‌سازی گزارش',
                        'report_link_issued' => 'صدور لینک گزارش',
                        'report_link_revoked' => 'لغو لینک گزارش',
                        'report_link_opened' => 'باز شدن لینک گزارش',
                        'report_attachment_downloaded' => 'دریافت فایل گزارش',
                        'report_sms_sent' => 'ارسال پیامک گزارش',
                        'report_sms_logged' => 'ثبت پیامک آزمایشی گزارش',
                        'visit_created' => 'ثبت بازدید',
                        'visit_updated' => 'ویرایش بازدید',
                        'visit_completed' => 'نهایی‌سازی بازدید',
                        'visit_cancelled' => 'لغو برنامه بازدید',
                        'issue_created', 'issue_updated' => 'ثبت یا تغییر مشکل بازدید',
                        'action_created', 'action_updated' => 'ثبت یا تغییر اقدام مشکل',
                        'observation_created', 'observation_updated' => 'ثبت یا تغییر مشاهده',
                        'sample_created', 'sample_updated' => 'ثبت یا تغییر نمونه',
                        'created' => 'ثبت اطلاعات',
                        'updated' => 'ویرایش پرونده',
                        'deleted' => 'بایگانی',
                        'restored' => 'بازیابی',
                        default => 'ثبت فعالیت پرونده',
                    } }}</strong>
                    <p class="mt-2 text-sm text-gray-700">{{ $activity->actor?->name ?? 'بدون حساب واردشده' }} · {{ \App\Support\JalaliDate::fromGregorian($activity->occurred_at?->toDateString()) }} <bdi>{{ $activity->occurred_at?->format('H:i') }}</bdi></p>
                    <p class="mt-1 text-sm text-gray-600">
                        @if ($activity->greenhouse_id)
                            پرونده <bdi>{{ $greenhouses[$activity->greenhouse_id] ?? $activity->greenhouse_id }}</bdi>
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
