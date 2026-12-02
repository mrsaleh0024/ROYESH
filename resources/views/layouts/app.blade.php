<!DOCTYPE html>
<html lang="fa" dir="rtl">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' | ' : '' }}{{ config('app.name', 'Hookaro') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased">
        <div x-data="{ menuOpen: false, collapsed: false, desktop: window.innerWidth >= 1024 }" x-on:resize.window="desktop = window.innerWidth >= 1024; if (desktop) menuOpen = false" :class="{ 'sidebar-is-collapsed': collapsed }" class="workspace-shell min-h-screen">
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
                    <button type="button" @click="$dispatch('assistant-open', { opener: $el })" aria-label="گفت‌وگو با دستیار {{ config('branding.name') }}"
                        aria-haspopup="dialog" aria-controls="assistant-dialog"
                        class="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] left-4 z-30 inline-flex min-h-12 min-w-12 items-center justify-center gap-2 rounded-full border border-green-700/25 bg-white px-3.5 text-sm font-bold text-green-800 shadow-md hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-green-700 sm:left-6">
                        <x-line-icon name="bot" class="!size-[22px] shrink-0" />
                        <span class="hidden sm:inline">دستیار {{ config('branding.name') }}</span>
                    </button>
                    <dialog id="assistant-dialog" aria-labelledby="assistant-dialog-title"
                        @click.self="$el.close()" @keydown.escape.stop.prevent="$el.close()"
                        class="assistant-dialog">
                        <x-assistant-chat />
                    </dialog>
                </div>
            @endif
        </div>
    </body>
</html>
