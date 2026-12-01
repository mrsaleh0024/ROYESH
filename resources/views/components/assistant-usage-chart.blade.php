@props(['points', 'title', 'fields', 'total' => null])

@php
    $number = fn ($value) => str_replace(range(0, 9), mb_str_split('۰۱۲۳۴۵۶۷۸۹'), number_format($value, thousands_separator: '٬'));
    $values = fn ($point) => array_sum(array_intersect_key($point, $fields));
    $peak = max(1, $points->max($values));
    $step = 10 ** floor(log10(max(1, $peak / 3)));
    $step *= ceil($peak / (3 * $step));
    $ceiling = 3 * $step;
    $points = $points->values();
    $width = max(0, $points->count() * 29);
    $active = $points->count() - 1;
@endphp

<figure class="min-w-0 rounded-2xl border border-gray-200 p-3.5 sm:p-5" x-data="{ active: {{ $active }} }">
    <figcaption class="text-base font-bold text-gray-900">{{ $title }}</figcaption>
    <div class="mt-3 grid rounded-xl border border-gray-200 bg-gray-50 px-3 py-2">
        @foreach ($points as $index => $point)
            <div class="col-start-1 row-start-1 flex min-w-0 flex-wrap items-baseline gap-x-3 gap-y-1 text-xs leading-5 text-gray-700" x-show="active === {{ $index }}" @if($index !== $active) style="display: none" @endif>
                <bdi class="font-bold text-green-950">{{ str_replace(range(0, 9), mb_str_split('۰۱۲۳۴۵۶۷۸۹'), $point['label']) }}</bdi>
                @if ($total)<span class="font-semibold text-gray-900">کل <bdi>{{ $number($point[$total]) }}</bdi></span>@endif
                @foreach ($fields as $field => [$label, $color])
                    <span>{{ $label }} <bdi class="font-semibold tabular-nums text-gray-900">{{ $number($point[$field]) }}</bdi></span>
                @endforeach
            </div>
        @endforeach
    </div>

    <div class="mt-4 grid grid-cols-[auto_minmax(0,1fr)] gap-2">
        <div class="flex h-32 flex-col justify-between text-[10px] leading-none tabular-nums text-gray-600" aria-hidden="true">
            @foreach ([3, 2, 1, 0] as $tick)<bdi>{{ $number($tick * $step) }}</bdi>@endforeach
        </div>
        <div class="min-w-0 overflow-x-auto pb-2">
            <div style="min-width: {{ $width }}px">
                <div class="relative h-32 border-b border-gray-300">
                    <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                        @for ($line = 0; $line < 3; $line++)<span class="border-t border-gray-200"></span>@endfor
                        <span></span>
                    </div>
                    <div class="relative flex h-full items-end gap-0.5">
                        @foreach ($points as $index => $point)
                            <button type="button" class="flex h-full min-w-0 flex-1 flex-col items-center justify-end rounded-t-md px-0.5 hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-inset focus-visible:outline-green-700 aria-pressed:bg-green-50"
                                x-on:mouseenter="active = {{ $index }}" x-on:focus="active = {{ $index }}" x-on:click="active = {{ $index }}"
                                x-bind:aria-pressed="active === {{ $index }}"
                                aria-label="{{ $point['label'] }}، {{ collect($fields)->map(fn ($field, $key) => $field[0].' '.$number($point[$key]))->join('، ') }}">
                                @foreach (array_reverse($fields, preserve_keys: true) as $field => [$label, $color])
                                    @if ($point[$field] > 0)<span aria-hidden="true" class="w-full max-w-7 first:rounded-t-sm {{ $color }}" style="height: {{ 100 * $point[$field] / $ceiling }}%"></span>@endif
                                @endforeach
                                @if ($values($point) === 0)<span aria-hidden="true" class="h-0.5 w-full max-w-7 bg-gray-200"></span>@endif
                            </button>
                        @endforeach
                    </div>
                </div>
                <div class="mt-1.5 flex justify-between gap-1 text-[10px] text-gray-600" aria-hidden="true"><bdi>{{ $points->first()['label'] }}</bdi><bdi>{{ $points->last()['label'] }}</bdi></div>
            </div>
        </div>
    </div>
    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1.5 text-xs text-gray-700">
        @foreach ($fields as [$label, $color])<span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full {{ $color }}"></span>{{ $label }}</span>@endforeach
    </div>
</figure>
