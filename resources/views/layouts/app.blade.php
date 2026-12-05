<!DOCTYPE html>
<html lang="fa" dir="rtl">
    <head>
        <meta charset="utf-8">
        <x-favicon />
        <x-pwa-head />
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' | ' : '' }}{{ config('app.name', 'Hookaro') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @unless (request()->routeIs('assistant.panel'))
            <script type="speculationrules">
                {
                    "prefetch": [{
                        "where": {
                            "and": [
                                { "href_matches": "/*" },
                                { "selector_matches": "a[data-prefetch-page]:not([aria-current]):not([target]):not([download])" }
                            ]
                        },
                        "eagerness": "moderate"
                    }]
                }
            </script>
        @endunless
    </head>
    <body class="font-sans antialiased">
        @if(request()->routeIs('assistant.general', 'assistant.panel', 'assistant.conversations.*'))
            <script>if (window.self !== window.top) document.documentElement.classList.add('assistant-embedded')</script>
        @endif
        <div x-data="{ menuOpen: false, collapsed: false, desktop: window.innerWidth >= 1024 }" x-on:resize.window="desktop = window.innerWidth >= 1024; if (desktop) menuOpen = false" :class="{ 'sidebar-is-collapsed': collapsed }" class="workspace-shell min-h-screen">
            <livewire:layout.navigation />

            <main id="main-content" class="workspace-main" @if (request()->routeIs('dashboard')) data-dashboard-page @endif>
                <x-workspace-breadcrumbs />

                @isset($header)
                    <header class="bg-white px-4 py-6 shadow sm:px-6 lg:px-8">
                        {{ $header }}
                    </header>
                @endisset

                {{ $slot }}
            </main>
            @if (auth()->user()?->canUseWorkspace() && !request()->routeIs('assistant.general', 'assistant.panel', 'assistant.conversations.*', 'assistant.show'))
                @php
                    $routeGreenhouse = request()->route('greenhouse');
                    $contextId = $routeGreenhouse instanceof \App\Models\Greenhouse ? $routeGreenhouse->id : null;
                    $panelContext = array_filter(['greenhouse' => $contextId, 'context' => app(\App\Services\AssistantPageContext::class)->forRoute(request())]);
                @endphp
                <div x-data @assistant-panel-open.window="if (!$refs.panel.open) { $refs.frame.src = $event.detail?.url || $refs.frame.dataset.src; $refs.panel.showModal() }"
                    class="assistant-launchers"
                    x-init="$nextTick(() => { const context = new URLSearchParams(location.search).get('assistant'); if (context === 'open') $dispatch('assistant-panel-open'); if (context === 'file') document.querySelector('[data-assistant-record]')?.click() })">
                    <button type="button" @click="$dispatch('assistant-panel-open')" aria-haspopup="dialog" aria-controls="assistant-panel-dialog" aria-label="گفت‌وگو با دستیار {{ config('branding.name') }}"
                        class="fixed bottom-[max(1rem,env(safe-area-inset-bottom))] left-4 z-30 inline-flex min-h-12 min-w-12 items-center justify-center gap-2 rounded-full border border-green-700/25 bg-white px-3.5 text-sm font-bold text-green-800 shadow-md hover:bg-green-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-green-700 sm:left-6">
                        <x-line-icon name="bot" class="!size-[22px] shrink-0" />
                        <span class="hidden sm:inline">دستیار {{ config('branding.name') }}</span>
                    </button>
                    <dialog id="assistant-panel-dialog" x-ref="panel" aria-labelledby="assistant-panel-title"
                        @close="if ($refs.frame) $refs.frame.removeAttribute('src')" @click.self="$el.close()" class="assistant-dialog">
                        <div class="flex h-[min(44rem,88dvh)] min-w-0 flex-col bg-white">
                            <header class="flex items-center gap-2 border-b border-gray-200 px-3 py-2">
                                <x-line-icon name="bot" class="!size-5 shrink-0 text-green-900" />
                                <h2 id="assistant-panel-title" class="flex-1 text-sm font-bold">دستیار هوکارو</h2>
                                <button type="button" aria-label="بستن دستیار" @click="$refs.panel.close()" class="grid size-11 place-items-center rounded-lg hover:bg-gray-100"><x-line-icon name="x" class="!size-4" /></button>
                            </header>
                            <iframe x-ref="frame" data-src="{{ route('assistant.panel', $panelContext) }}"
                                allow="microphone 'self'" title="گفتگو با دستیار هوکارو" class="min-h-0 w-full flex-1 border-0"></iframe>
                        </div>
                    </dialog>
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
