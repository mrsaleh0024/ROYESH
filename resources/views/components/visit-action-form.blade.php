@props(['greenhouse', 'visit', 'issue', 'action' => null, 'experts'])
@php($formKey = $action ? 'action-'.$action->id : 'new-action-'.$issue->id)
@php($useOld = old('_form') === $formKey)
<form method="POST" action="{{ $action ? route('visits.actions.update', [$greenhouse, $visit, $issue, $action]) : route('visits.actions.store', [$greenhouse, $visit, $issue]) }}" class="space-y-3">
    @csrf
    @if ($action) @method('PUT') @endif
    <input type="hidden" name="_form" value="{{ $formKey }}">
    <label class="block text-sm font-medium">عنوان اقدام
        <input name="title" required maxlength="160" value="{{ $useOld ? old('title') : $action?->title }}" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
    </label>
    <div class="grid gap-3 sm:grid-cols-3">
        <label class="block text-sm font-medium">مسئول اقدام
            <select name="expert_id" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                @php($responsible = (int) ($useOld ? old('expert_id') : ($action?->expert_id ?? auth()->id())))
                @if ($action && ! $experts->contains('id', $action->expert_id))
                    <option value="{{ $action->expert_id }}" @selected($responsible === $action->expert_id)>{{ $action->expert?->name }}</option>
                @endif
                @foreach ($experts as $expert)<option value="{{ $expert->id }}" @selected($responsible === $expert->id)>{{ $expert->name }}</option>@endforeach
            </select>
        </label>
        <x-jalali-calendar name="due_on" label="مهلت اقدام" :value="$useOld ? old('due_on') : ($action?->due_on ? \App\Support\JalaliDate::fromGregorian($action->due_on) : '')" clearable />
        <label class="block text-sm font-medium">وضعیت اقدام
            <select name="status" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
                @foreach (\App\Models\VisitAction::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($useOld ? old('status') : ($action?->status ?? 'pending')) === $value)>{{ $label }}</option>@endforeach
            </select>
        </label>
    </div>
    <label class="block text-sm font-medium">شرح اقدام<textarea name="description" rows="2" maxlength="6000" class="mt-1 w-full rounded-lg border-gray-300">{{ $useOld ? old('description') : $action?->description }}</textarea></label>
    <div class="grid gap-3 sm:grid-cols-3">
        <x-jalali-calendar name="performed_on" label="تاریخ اجرا" :value="$useOld ? old('performed_on') : ($action?->performed_on ? \App\Support\JalaliDate::fromGregorian($action->performed_on) : '')" clearable />
        <x-jalali-calendar name="evaluated_on" label="تاریخ ارزیابی نتیجه" :value="$useOld ? old('evaluated_on') : ($action?->evaluated_on ? \App\Support\JalaliDate::fromGregorian($action->evaluated_on) : '')" clearable />
        <label class="grid gap-1 text-sm font-medium">نتیجه ارزیابی
            <select name="outcome" class="min-h-11 rounded-lg border-gray-300 text-sm">
                <option value="">ثبت نشده</option>
                @foreach (\App\Models\VisitAction::OUTCOMES as $value => $label)
                    <option value="{{ $value }}" @selected(($useOld ? old('outcome') : $action?->outcome) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
    </div>
    <label class="block text-sm font-medium">نتیجه <span class="font-normal text-gray-600">(برای اقدام انجام‌شده ضروری است)</span><textarea name="result" rows="2" maxlength="6000" class="mt-1 w-full rounded-lg border-gray-300">{{ $useOld ? old('result') : $action?->result }}</textarea></label>
    <button type="submit" class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white">ذخیره اقدام</button>
</form>
