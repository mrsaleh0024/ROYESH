@props(['name'])
<svg {{ $attributes->class('size-5 shrink-0') }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($name)
        @case('plus') <path d="M12 5v14M5 12h14"/> @break
        @case('send') <path d="M12 19V5m-6 6 6-6 6 6"/> @break
        @case('trash') <path d="M4 7h16M9 7V4h6v3m3 0-1 13H7L6 7m4 4v5m4-5v5"/> @break
        @case('play') <path d="m8 5 12 7-12 7z" fill="currentColor"/> @break
        @case('pause') <path d="M9 5v14m6-14v14" stroke-width="3"/> @break
        @case('stop') <rect x="7" y="7" width="10" height="10" rx="2" fill="currentColor"/> @break
        @case('copy') <rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 4H6a2 2 0 0 0-2 2v10"/> @break
        @case('edit') <path d="m14 6 4 4M4 20l4-1 12-12a2.8 2.8 0 0 0-4-4L4 15z"/> @break
        @case('retry') <path d="M4 11a8 8 0 1 1 2 6m-2-12v6h6"/> @break
        @case('mic') <rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2m-7 9v3m-3 0h6"/> @break
        @case('image') <rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 16-5-5L5 21"/> @break
        @case('audio') <path d="M3 10v4m4-7v10m5-14v18m5-14v10m4-7v4"/> @break
        @case('check') <path d="m5 12 4 4L19 6"/> @break
        @case('previous') <path d="m14 6-6 6 6 6"/> @break
        @case('next') <path d="m10 6 6 6-6 6"/> @break
        @case('close') <path d="m6 6 12 12M18 6 6 18"/> @break
        @case('history') <rect x="3" y="4" width="18" height="16" rx="3"/><path d="M9 4v16m4-11h4m-4 4h4"/> @break
        @case('search') <circle cx="10.5" cy="10.5" r="5.5"/><path d="m15 15 4.5 4.5"/> @break
        @case('phone') <path d="M6 3h3l1.5 5-2 1.8a14 14 0 0 0 5.7 5.7l1.8-2L21 15v3a2.8 2.8 0 0 1-3.3 2.8A18 18 0 0 1 3.2 6.3 2.8 2.8 0 0 1 6 3Z"/> @break
    @endswitch
</svg>
