@php
    $canRecordVisits = $canSeeVisits && auth()->user()->hasWorkspacePermission(\App\Enums\WorkspacePermission::RecordVisits);
    $cardAction = 'inline-flex min-h-11 min-w-0 items-center justify-center gap-1 rounded-xl border px-1.5 py-1.5 text-center text-xs font-semibold leading-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700 md:gap-2 md:px-4 md:text-sm';
    $cardSecondary = $cardAction.' border-gray-300 text-green-800 hover:bg-green-50';
@endphp
<div class="mt-3 grid grid-cols-1 gap-2 md:mt-4 md:grid-cols-2 md:gap-4 2xl:grid-cols-3">
    @forelse ($records as $record)
        @php($date = $archived ? $record->deleted_at : $record->updated_at)
        <article class="relative isolate min-w-0 rounded-xl border border-gray-200 bg-white px-3 py-2.5 md:rounded-2xl md:p-4 xl:p-5 [&_a:not(.record-link)]:relative [&_a:not(.record-link)]:z-10">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="break-words text-base font-bold text-gray-900 md:text-lg">
                        @if ($archived)
                            {{ $record->name }}
                        @else
                            <a href="{{ route('greenhouses.show', $record) }}" class="record-link inline-flex min-h-11 items-center after:absolute after:inset-0 after:z-[1] after:rounded-xl hover:text-green-800 hover:after:ring-1 hover:after:ring-green-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-green-700 focus-visible:after:ring-2 focus-visible:after:ring-green-800 md:min-h-0 md:after:rounded-2xl">{{ $record->name }}</a>
                        @endif
                    </h3>
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-gray-600 md:mt-2 md:text-sm">
                        <bdi class="font-semibold text-green-800">{{ $record->greenhouse_code }}</bdi>
                        @if ($record->area_m2)<span>{{ number_format((float) $record->area_m2, 0) }} متر مربع</span>@endif
                        @if ($canEdit && !$archived)<span class="md:hidden">· {{ $record->completeness_percent }}٪ تکمیل</span>@endif
                    </p>
                </div>
                <span class="shrink-0 rounded-full px-2 py-1 text-xs font-semibold {{ $archived ? 'bg-gray-100 text-gray-700' : 'bg-green-50 text-green-800' }}">{{ $archived ? 'آرشیوشده' : (\App\Services\DashboardFilters::STATUSES[$record->status] ?? 'نامشخص') }}</span>
            </div>
            <dl class="mt-2 flex flex-wrap gap-x-4 gap-y-2 text-xs md:mt-3 md:grid md:grid-cols-2 md:gap-2 md:text-sm">
                @if ($showOwners)
                    <div class="min-w-0 max-w-full"><dt class="text-gray-600 max-md:inline">مالک</dt><dd class="break-words font-semibold max-md:ms-1 max-md:inline md:mt-1">{{ collect([$record->customer])->filter()->concat($record->additionalOwners)->unique('id')->pluck('full_name')->join('، ') ?: '—' }}</dd></div>
                @endif
                <div class="min-w-0 max-w-full"><dt class="text-gray-600 max-md:inline">موقعیت</dt><dd class="break-words font-semibold max-md:ms-1 max-md:inline md:mt-1">{{ collect([$record->province?->label_fa, $record->city?->label_fa])->filter()->join('، ') ?: '—' }}</dd></div>
                <div><dt class="text-gray-600 max-md:inline">{{ $archived ? 'تاریخ آرشیو' : 'آخرین ویرایش' }}</dt><dd class="font-semibold max-md:ms-1 max-md:inline md:mt-1"><bdi>{{ $date ? \App\Support\JalaliDate::fromGregorian($date->copy()->tz('Asia/Tehran')) : '—' }}</bdi></dd></div>
            </dl>
            @if ($archived)
                <form method="POST" action="{{ route('greenhouses.restore', $record->id) }}" class="mt-4 flex justify-end border-t border-gray-100 pt-3">
                    @csrf
                    <input type="hidden" name="from_archive" value="1">
                    <button class="workspace-button workspace-button--secondary">بازگردانی</button>
                </form>
            @else
                <div @class(['mt-2 grid gap-2 border-t border-gray-100 pt-2 md:mt-4 md:flex md:flex-wrap md:border-0 md:pt-0', 'grid-cols-3' => $canSeeVisits, 'grid-cols-2' => ! $canSeeVisits])>
                    @if ($canSeeVisits)
                        <a href="{{ route($canRecordVisits ? 'visits.create' : 'visits.index', $record) }}" class="{{ $cardAction }} border-transparent bg-green-600 text-white hover:bg-green-700"><x-line-icon name="calendar-days" /><span>{{ $canRecordVisits ? 'ثبت بازدید' : 'بازدیدها' }}</span></a>
                    @endif
                    <a href="{{ route('greenhouses.zones', $record) }}" class="{{ $cardSecondary }}"><x-line-icon name="layers" /><span>{{ $record->zones_count }} بخش</span></a>
                    <a href="{{ route('greenhouses.cultivation', $record) }}" class="{{ $cardSecondary }}"><x-line-icon name="sprout" /><span>کشت‌ها و سوابق</span></a>
                </div>
                <div class="hidden md:block">
                @if ($canEdit)
                    <div class="mt-6 border-t border-gray-200 pt-5"><div class="w-full max-w-sm"><div class="flex justify-between gap-4 text-xs font-semibold text-gray-700"><span>تکمیل پرونده</span><span>{{ $record->completeness_percent }}٪</span></div><progress class="record-progress mt-3 w-full" max="100" value="{{ $record->completeness_percent }}" aria-label="میزان تکمیل پرونده {{ $record->name }}">{{ $record->completeness_percent }}%</progress></div></div>
                @else
                    <p class="mt-5 border-t border-gray-200 pt-4 text-xs leading-6 text-gray-500">دسترسی شما به اطلاعات این گلخانه فقط برای مشاهده است.</p>
                @endif
            <x-zone-overview :greenhouse="$record" :can-edit-zones="$canEdit" mode="owner" />
                </div>
            @endif
        </article>
    @empty
        <div class="col-span-full">
            @if ($archived)
                <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700">گلخانه‌ای در آرشیو نیست.</p>
            @elseif ($search !== '')
                <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700">گلخانه‌ای مطابق جست‌وجو پیدا نشد.</p>
            @elseif ($filters !== [])
                <p class="rounded-2xl border border-gray-200 bg-white p-5 text-sm text-gray-700">گلخانه‌ای با فیلترهای انتخاب‌شده پیدا نشد.</p>
            @else
                <div class="rounded-2xl border border-gray-200 bg-white px-6 py-10"><div class="grid h-11 w-11 place-items-center rounded-xl bg-green-50 text-green-700" aria-hidden="true"><svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M3 11 12 3l9 8v9H3v-9Zm4 0v9m10-9v9M3 14h18" stroke-linecap="round" stroke-linejoin="round"/></svg></div><h3 class="mt-5 text-base font-bold text-gray-900">هنوز پرونده‌ای در دسترس نیست</h3><p class="mt-2 max-w-lg text-sm leading-7 text-gray-600">پس از ارجاع گلخانه، پرونده و سوابق آن اینجا نمایش داده می‌شود.</p></div>
            @endif
        </div>
    @endforelse
</div>
