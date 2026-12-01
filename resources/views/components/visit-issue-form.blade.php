@props(['greenhouse', 'visit', 'issue' => null, 'zones', 'cycles'])
@php($formKey = $issue ? 'issue-'.$issue->id : 'new-issue')
@php($useOld = old('_form') === $formKey)

<form method="POST" enctype="multipart/form-data" action="{{ $issue ? route('visits.issues.update', [$greenhouse, $visit, $issue]) : route('visits.issues.store', [$greenhouse, $visit]) }}" class="space-y-3">
    @csrf
    @if ($issue) @method('PUT') @endif
    <input type="hidden" name="_form" value="{{ $formKey }}">
    <label class="block text-sm font-medium">عنوان مشکل<input name="title" value="{{ $useOld ? old('title') : $issue?->title }}" required maxlength="160" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300"></label>
    <label class="block text-sm font-medium">شرح مشکل<textarea name="description" required maxlength="6000" rows="3" class="mt-1 w-full rounded-lg border-gray-300">{{ $useOld ? old('description') : $issue?->description }}</textarea></label>
    <label class="block text-sm font-medium">وضعیت مشکل
        <select name="status" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
            @foreach (\App\Models\VisitIssue::STATUSES as $value => $label)<option value="{{ $value }}" @selected(($useOld ? old('status') : ($issue?->status ?? 'open')) === $value)>{{ $label }}</option>@endforeach
        </select>
    </label>
    <x-visit-item-location :zones="$zones" :cycles="$cycles" :record="$issue" :use-old="$useOld" />
    <button type="submit" class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white">ذخیره مشکل</button>
</form>
