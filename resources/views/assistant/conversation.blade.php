<x-app-layout title="دستیار هوش مصنوعی">
    <div x-data="{ historyOpen: false }" class="assistant-conversation-page space-y-3 px-3 pb-8 pt-4 sm:px-5">
        <header class="assistant-full-heading flex min-h-12 items-center gap-3">
            <button type="button" class="assistant-icon-button lg:hidden" @click="historyOpen = !historyOpen" :aria-expanded="historyOpen" aria-controls="assistant-history" aria-label="تاریخچه گفتگوها" title="تاریخچه گفتگوها">
                <x-line-icon name="menu" />
            </button>
            <h1 class="font-bold text-green-950">دستیار هوکارو</h1>
        </header>
        <div class="assistant-conversation-grid grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <aside id="assistant-history" :class="{ '!block': historyOpen }" class="assistant-conversation-history hidden rounded-2xl bg-green-950/[.045] p-3 lg:sticky lg:top-4 lg:block" aria-label="گفتگوها">
                <form method="POST" action="{{ route('assistant.conversations.store') }}">
                    @csrf
                    <button type="submit" class="flex min-h-11 w-full items-center gap-2 rounded-lg px-3 text-sm font-bold text-green-950 hover:bg-white">
                        <x-assistant-icon name="edit" /> گفتگوی جدید
                    </button>
                </form>
                <nav class="mt-3 grid gap-1" aria-label="تاریخچه گفتگو">
                    @foreach ($conversations as $thread)
                        @php($preview = trim((string) (json_decode($thread->first_message ?? '{}', true)['text'] ?? '')))
                        <a href="{{ route('assistant.conversations.show', $thread->id) }}" @if($thread->id === $conversation) aria-current="page" @endif
                            class="flex min-h-11 items-center justify-between gap-2 rounded-lg px-2 text-sm text-green-900 hover:bg-green-50 aria-[current=page]:bg-green-50">
                            <span class="min-w-0 truncate" dir="auto">{{ $preview !== '' ? \Illuminate\Support\Str::limit($preview, 55) : 'گفتگو '.$thread->id }}</span>
                            <bdi class="shrink-0 text-xs text-gray-600">{{ \App\Support\JalaliDate::fromGregorian(\Illuminate\Support\Carbon::parse($thread->updated_at)->tz('Asia/Tehran')) }}</bdi>
                        </a>
                    @endforeach
                </nav>
                {{ $conversations->links() }}
            </aside>
            <section class="assistant-conversation-body min-w-0 rounded-2xl bg-white p-3 sm:p-5" aria-label="پیام‌ها">
                <div class="assistant-embedded-actions mx-auto mb-3 max-w-3xl items-center justify-between gap-2">
                    <form method="POST" action="{{ route('assistant.conversations.store') }}">
                        @csrf
                        <input type="hidden" name="greenhouse_id" value="{{ $greenhouse?->id }}" />
                        <input type="hidden" name="context" value="{{ $pageContext }}" />
                        <button class="workspace-button workspace-button--secondary">گفت‌وگوی جدید</button>
                    </form>
                    <a target="_top" href="{{ $conversation ? route('assistant.conversations.show', $conversation) : route('assistant.general') }}"
                        class="inline-flex min-h-11 items-center gap-1 rounded-lg px-2 text-sm font-semibold text-green-900 hover:bg-green-50">
                        تب دستیار <x-line-icon name="arrow-left" class="!size-4" />
                    </a>
                </div>
                @if ($conversation === null)
                    @if($greenhouse)
                        <p class="mx-auto max-w-3xl rounded-xl bg-green-50 p-3 text-sm text-green-900">گفتگو دربارهٔ {{ $greenhouse->name }}</p>
                    @endif
                    <div class="grid min-h-52 place-content-center justify-items-center gap-3 text-center">
                        <span class="grid size-12 place-items-center rounded-2xl bg-green-50 text-green-950"><x-line-icon name="bot" /></span>
                        <h2 class="text-lg font-bold text-green-950">چطور می‌توانم کمک کنم؟</h2>
                        <form method="POST" action="{{ route('assistant.conversations.store') }}">
                            @csrf
                            <input type="hidden" name="greenhouse_id" value="{{ $greenhouse?->id }}" />
                            <input type="hidden" name="context" value="{{ $pageContext }}" />
                            <button class="workspace-button">شروع گفتگو</button>
                        </form>
                    </div>
                @else
                    <div class="mx-auto mb-5 grid max-w-3xl gap-2 border-b border-gray-200 pb-4"
                        x-data="assistantGreenhousePicker(@js($search), @js(route('assistant.conversations.greenhouses', $conversation)))"
                        @keydown.escape="clear()" @click.outside="clear()">
                        <div class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                            <x-input-label for="assistant-greenhouse" value="گلخانهٔ گفتگو" />
                            @if ($greenhouse || $unavailableGreenhouse)
                                @if ($greenhouse)
                                    <a href="{{ route('greenhouses.show', $greenhouse) }}" target="_top" class="inline-flex min-h-11 min-w-0 items-center gap-2 rounded-lg bg-green-50 px-3 text-sm font-semibold text-green-900 hover:bg-green-100">
                                        <span class="truncate">{{ $greenhouse->name }}</span>
                                        <bdi class="shrink-0 text-xs">{{ $greenhouse->greenhouse_code }}</bdi>
                                    </a>
                                @else
                                    <span class="text-sm text-gray-700">گلخانهٔ انتخاب‌شده در دسترس نیست</span>
                                @endif
                                <form method="POST" action="{{ route('assistant.conversations.greenhouse', $conversation) }}">
                                    @csrf
                                    <input type="hidden" name="context" value="{{ $pageContext }}" />
                                    <input type="hidden" name="greenhouse_id" value="" />
                                    <button class="min-h-11 rounded-lg px-2 text-sm text-gray-700 hover:bg-gray-100">قطع اتصال</button>
                                </form>
                            @endif
                        </div>
                        <form method="GET" action="{{ route('assistant.conversations.show', $conversation) }}" class="flex gap-2">
                            @if($pageContext)<input type="hidden" name="context" value="{{ $pageContext }}" />@endif
                            <x-text-input id="assistant-greenhouse" type="search" name="q" maxlength="150" :value="$search"
                                x-model="query" @input="search()" autocomplete="off" aria-controls="assistant-greenhouse-results"
                                :placeholder="$greenhouse ? 'جست‌وجو برای تغییر گلخانه' : 'جست‌وجو با نام یا کد گلخانه'" class="min-w-0 flex-1" />
                            <noscript><button class="workspace-button workspace-button--secondary">جست‌وجو</button></noscript>
                        </form>
                        <div id="assistant-greenhouse-results">
                            <p x-cloak x-show="status" x-text="status" role="status" class="px-2 text-sm text-gray-600"></p>
                            <form method="POST" action="{{ route('assistant.conversations.greenhouse', $conversation) }}">
                                @csrf
                                <input type="hidden" name="context" value="{{ $pageContext }}" />
                                <ul x-cloak x-show="matches.length" class="divide-y divide-gray-100 rounded-xl border border-gray-200 bg-white p-1">
                                    <template x-for="record in matches" :key="record.id">
                                        <li><button name="greenhouse_id" :value="record.id" class="flex min-h-11 w-full items-center gap-2 rounded-lg px-3 text-start text-sm hover:bg-green-50">
                                            <span class="min-w-0 flex-1 break-words font-semibold" x-text="record.name"></span>
                                            <bdi class="shrink-0 text-xs text-gray-600" x-text="record.code"></bdi>
                                            <span class="shrink-0 font-semibold text-green-900">اتصال</span>
                                        </button></li>
                                    </template>
                                </ul>
                                <noscript>
                                    @foreach ($records as $record)
                                        <button name="greenhouse_id" value="{{ $record['id'] }}" class="workspace-button workspace-button--secondary">{{ $record['name'] }} · {{ $record['code'] }}</button>
                                    @endforeach
                                </noscript>
                            </form>
                        </div>
                    </div>
                    @include('assistant.conversation-messages')
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
