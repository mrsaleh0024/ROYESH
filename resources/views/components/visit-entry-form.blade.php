@props(['greenhouse', 'visit', 'entry' => null, 'kind', 'zones', 'cycles'])
@php($formKey = $entry ? 'entry-'.$entry->id : 'new-'.$kind)
@php($useOld = old('_form') === $formKey)
<form method="POST" enctype="multipart/form-data" action="{{ $entry ? route('visits.entries.update', [$greenhouse, $visit, $entry]) : route('visits.entries.store', [$greenhouse, $visit]) }}" class="space-y-3">
    @csrf
    @if ($entry) @method('PUT') @endif
    <input type="hidden" name="_form" value="{{ $formKey }}">
    <input type="hidden" name="kind" value="{{ $kind }}">
    <label class="block text-sm font-medium">{{ $kind === 'sample' ? 'نوع نمونه' : 'موضوع مشاهده' }}<input name="title" value="{{ $useOld ? old('title') : $entry?->title }}" required maxlength="160" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300"></label>
    @if ($kind === 'sample')
        <label class="block text-sm font-medium">کد یا برچسب نمونه<input name="sample_code" value="{{ $useOld ? old('sample_code') : $entry?->sample_code }}" required maxlength="80" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300"></label>
        @can('viewLabResults', $greenhouse)
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach (['lab_test' => ['آزمایش', \App\Models\VisitEntry::LAB_TESTS], 'lab_result' => ['نتیجه آزمایش', \App\Models\VisitEntry::LAB_RESULTS]] as $field => [$label, $options])
                    <label class="block text-sm font-medium">{{ $label }}
                        <select name="{{ $field }}" class="mt-1 block min-h-11 w-full rounded-lg border-gray-300">
                            <option value="">ثبت نشده</option>
                            @foreach ($options as $value => $text)
                                <option value="{{ $value }}" @selected(($useOld ? old($field) : $entry?->{$field}) === $value)>{{ $text }}</option>
                            @endforeach
                        </select>
                    </label>
                @endforeach
            </div>
        @endcan
    @endif
    <label class="block text-sm font-medium">توضیح<textarea name="description" maxlength="6000" @required($kind === 'observation') rows="3" class="mt-1 w-full rounded-lg border-gray-300">{{ $useOld ? old('description') : $entry?->description }}</textarea></label>
    <x-visit-item-location :zones="$zones" :cycles="$cycles" :record="$entry" :use-old="$useOld" />
    <button type="submit" class="min-h-11 rounded-xl bg-green-700 px-4 text-sm font-semibold text-white">ذخیره {{ \App\Models\VisitEntry::KINDS[$kind] }}</button>
</form>
