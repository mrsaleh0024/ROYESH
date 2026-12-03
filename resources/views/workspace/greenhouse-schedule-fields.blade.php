@csrf
@if (isset($item))
    @method('PATCH')
@else
    <input type="hidden" name="kind" value="{{ $kind }}">
@endif
@if ($kind === 'event')
    <label class="text-sm font-semibold sm:col-span-2">عنوان رویداد
        <input name="title" value="{{ ($hasOldInput ? old('title') : ($item->title ?? '')) }}" required maxlength="120" class="mt-1 block w-full rounded-xl border-gray-300">
    </label>
@else
    <label class="text-sm font-semibold sm:col-span-2">متن پیامک برای {{ $contact?->full_name ?? 'مالک گلخانه' }}
        <textarea name="message" rows="3" required maxlength="1000" class="mt-1 block w-full rounded-xl border-gray-300">{{ ($hasOldInput ? old('message') : ($item->message ?? '')) }}</textarea>
    </label>
@endif
@if ($kind !== 'sms')
    <x-jalali-calendar name="schedule_date" label="تاریخ" :minimum="\App\Support\JalaliDate::fromGregorian(now('Asia/Tehran'))" :value="($hasOldInput ? old('schedule_date') : (isset($time) ? \App\Support\JalaliDate::fromGregorian($time) : ''))" />
    <label class="text-sm font-semibold">ساعت تهران
        <input name="schedule_time" type="time" dir="ltr" required value="{{ ($hasOldInput ? old('schedule_time') : (isset($time) ? $time->format('H:i') : '')) }}" class="mt-2 block min-h-11 w-full rounded-xl border-gray-300">
    </label>
@endif
<div class="flex justify-end sm:col-span-2">
    <button class="workspace-button">{{ isset($item) ? 'ذخیره تغییرات' : ($kind === 'sms' ? 'ارسال آزمایشی' : 'ثبت '.$label) }}</button>
</div>
