@props(['zones', 'cycles', 'record' => null, 'useOld' => false, 'nested' => false])

@php
    $zoneId = $useOld ? old('zone_id', $record?->zone_id) : $record?->zone_id;
    $cycleId = $useOld ? old('cycle_id', $record?->cycle_id) : $record?->cycle_id;
@endphp
<div class="grid gap-3 sm:grid-cols-2">
    <label class="min-w-0 text-sm font-medium">سالن مرتبط
        <select @if($nested) x-bind:name="prefix + '[zone_id]'" x-model="item.zone_id" @else name="zone_id" @endif class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
            <option value="">بدون سالن مشخص</option>
            @foreach ($zones as $zone)<option value="{{ $zone->id }}" @selected((int) $zoneId === $zone->id)>{{ $zone->name }}</option>@endforeach
        </select>
    </label>
    <label class="min-w-0 text-sm font-medium">دوره کشت مرتبط
        <select @if($nested) x-bind:name="prefix + '[cycle_id]'" x-model="item.cycle_id" @else name="cycle_id" @endif class="mt-1 block min-h-11 w-full rounded-lg border-gray-300 text-sm">
            <option value="">بدون دوره مشخص</option>
            @foreach ($cycles as $cycle)<option value="{{ $cycle->id }}" @selected((int) $cycleId === $cycle->id)>{{ $cycle->cycle_code }}</option>@endforeach
        </select>
    </label>
</div>
<label class="block text-sm font-medium">عکس‌ها <span class="font-normal text-gray-600">(اختیاری، تا ۵ عکس در هر بار)</span>
    <input type="file" @if($nested) x-bind:name="prefix + '[photos][]'" @else name="photos[]" @endif accept="image/jpeg,image/png,image/webp" multiple class="mt-1 block w-full min-w-0 text-sm file:ms-2 file:min-h-11 file:rounded-lg file:border-0 file:bg-green-50 file:px-3 file:text-green-800">
</label>
<label class="block text-sm font-medium sm:hidden">گرفتن عکس با دوربین
    <input type="file" @if($nested) x-bind:name="prefix + '[camera_photo]'" @else name="camera_photo" @endif accept="image/jpeg,image/png,image/webp" capture="environment" class="mt-1 block w-full min-w-0 text-sm file:ms-2 file:min-h-11 file:rounded-lg file:border-0 file:bg-green-50 file:px-3 file:text-green-800">
</label>
