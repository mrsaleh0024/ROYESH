<!DOCTYPE html>
<html lang="fa" dir="rtl">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' | ' : '' }}{{ config('app.name', 'GreenhouseHub') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div x-data="{ menuOpen: false, collapsed: false, desktop: window.innerWidth >= 1024 }" x-on:resize.window="desktop = window.innerWidth >= 1024; if (desktop) menuOpen = false" x-on:livewire:navigating.window="menuOpen = false" :class="{ 'sidebar-is-collapsed': collapsed }" class="workspace-shell min-h-screen">
            <livewire:layout.navigation />

            @isset($header)
                <header class="bg-white shadow">
                    <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main id="main-content" class="workspace-main">
                {{ $slot }}
            </main>
            @if (auth()->user()?->canUseWorkspace())
                <div x-data
                    x-init="$nextTick(() => { const context = new URLSearchParams(location.search).get('assistant'); if (context === 'open') $dispatch('assistant-open', {}); if (context === 'file') document.querySelector('[data-assistant-record]')?.click() })">
                    <button type="button" @click="$dispatch('assistant-open', { opener: $el })" aria-label="گفت‌وگو با دستیار رویش"
                        aria-haspopup="dialog" aria-controls="assistant-dialog"
                        class="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] left-4 z-30 inline-flex min-h-12 min-w-12 items-center justify-center gap-2 rounded-full bg-slate-900 px-3.5 text-sm font-bold text-white shadow-lg hover:bg-slate-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-slate-900 sm:left-6">
                        <img src="{{ asset('icons/sprout.svg') }}" alt="" width="22" height="22" class="size-[22px] shrink-0 brightness-0 invert">
                        <span class="hidden sm:inline">دستیار رویش</span>
                    </button>
                    <dialog id="assistant-dialog" aria-labelledby="rooyesh-dialog-title"
                        @click.self="$el.close()" @keydown.escape.stop.prevent="$el.close()"
                        class="assistant-dialog">
                        <x-assistant-chat />
                    </dialog>
                </div>
            @endif
        </div>
    </body>
</html>
