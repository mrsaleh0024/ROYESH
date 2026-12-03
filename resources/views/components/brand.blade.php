@php($brandName = config('branding.name') ?: config('app.name', 'Hookaro'))
<span {{ $attributes->class(['inline-flex items-center gap-2']) }}>
    @if (config('branding.logo'))
        <img src="{{ asset(config('branding.logo')) }}" alt="" width="100" height="35" class="shrink-0 object-contain">
    @endif
    <span>{{ $brandName }}</span>
</span>
