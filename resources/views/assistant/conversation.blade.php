<x-app-layout title="دستیار هوش مصنوعی">
    <div x-data="assistantHistory(@js($conversation !== null))" class="assistant-conversation-page space-y-3 px-3 pb-8 pt-4 sm:px-5">
        <header class="assistant-full-heading flex min-h-12 items-center gap-3">
            <button type="button" class="assistant-icon-button bg-green-950/[.055]" @click="$refs.history.showModal()" aria-haspopup="dialog" aria-controls="assistant-history" aria-label="تاریخچه گفتگوها" title="تاریخچه گفتگوها">
                <x-assistant-icon name="history" />
            </button>
            <h1 class="font-bold text-green-950">دستیار هوکارو</h1>
        </header>
        <div class="assistant-conversation-grid">
            <dialog id="assistant-history" x-ref="history" @click.self="$el.close()" aria-labelledby="assistant-history-title" class="assistant-history-drawer">
              <div class="min-h-full space-y-4 p-4">
                <header class="flex items-center justify-between gap-3 border-b border-green-950/10 pb-2">
                    <div class="flex items-center gap-2 font-bold text-green-950"><x-line-icon name="bot" /> <h2 id="assistant-history-title">تاریخچهٔ هوکارو</h2></div>
                    <button type="button" autofocus @click="$refs.history.close()" class="assistant-icon-button" title="بستن تاریخچه" aria-label="بستن تاریخچه"><x-assistant-icon name="close" /></button>
                </header>
                <a x-ref="newThread" href="{{ route('assistant.general') }}" data-embedded-href="{{ route('assistant.panel', array_filter(['greenhouse' => $greenhouse?->id, 'context' => $pageContext, 'new' => 1])) }}" x-init="if (window.self !== window.top) $el.href = $el.dataset.embeddedHref" @click="if (!activeConversation) { $event.preventDefault(); $refs.history.close() }" class="flex min-h-11 w-full items-center justify-center gap-2 rounded-xl border border-green-950/15 bg-white px-3 text-sm font-bold text-green-950 hover:bg-green-50">
                    <x-assistant-icon name="plus" /> گفتگوی جدید
                </a>
                <p x-cloak x-show="notice" x-text="notice" role="status" class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-950"></p>
                <p x-cloak x-show="error" x-text="error" role="alert" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800"></p>
                <nav class="mt-3 grid gap-1" aria-label="تاریخچه گفتگو">
                    @foreach ($conversations as $thread)
                        @php
                            $preview = trim((string) (json_decode($thread->first_message ?? '{}', true)['text'] ?? ''));
                        @endphp
                        <div x-data="{ renaming: false }" data-assistant-thread class="rounded-xl border border-transparent hover:border-green-950/10 aria-[current=page]:bg-green-50" @if($thread->id === $conversation) aria-current="page" @endif>
                            <div class="flex min-w-0 items-center gap-0.5 px-1">
                                <a href="{{ route('assistant.conversations.show', $thread->id) }}" class="grid min-w-0 flex-1 gap-0.5 rounded-lg px-2 py-2 text-sm text-green-950 focus-visible:outline">
                                    <span data-thread-title class="truncate" dir="auto">{{ $thread->title ?? ($preview !== '' ? \Illuminate\Support\Str::limit($preview, 55) : 'گفتگو '.$thread->id) }}</span>
                                    <bdi class="justify-self-start text-xs text-gray-600">{{ \App\Support\JalaliDate::fromGregorian(\Illuminate\Support\Carbon::parse($thread->updated_at)->tz('Asia/Tehran')) }}</bdi>
                                </a>
                                <button type="button" class="assistant-icon-button assistant-compact-action" data-rename-thread :disabled="busy" aria-label="تغییر نام گفتگو" title="تغییر نام گفتگو" :aria-expanded="renaming" @click="renaming = !renaming; if (renaming) $nextTick(() => $refs.title.focus())"><x-assistant-icon name="edit" /></button>
                                <form method="POST" action="{{ route('assistant.conversations.destroy', $thread->id) }}" @submit.prevent="deleteThread($el)">
                                    @csrf
                                    @method('DELETE')
                                    <button class="assistant-icon-button assistant-compact-action hover:!bg-red-50 hover:!text-red-800" :disabled="busy" aria-label="حذف گفتگو" title="حذف گفتگو"><x-assistant-icon name="trash" /></button>
                                </form>
                            </div>
                            <form x-cloak x-show="renaming" x-transition.opacity.duration.120ms @keydown.escape.stop="renaming = false" @submit.prevent="if (await renameThread($el)) { renaming = false; $el.closest('[data-assistant-thread]').querySelector('[data-rename-thread]').focus() }" method="POST" action="{{ route('assistant.conversations.rename', $thread->id) }}" class="flex items-center gap-1 px-2 pb-2">
                                @csrf
                                @method('PATCH')
                                <input x-ref="title" name="title" aria-label="نام گفتگو" value="{{ $thread->title ?? \Illuminate\Support\Str::limit($preview, 95) }}" required maxlength="100" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm" />
                                <button :disabled="busy" class="workspace-button workspace-button--secondary">ذخیره</button>
                            </form>
                        </div>
                    @endforeach
                </nav>
                <div data-history-pagination>{{ $conversations->links() }}</div>
              </div>
            </dialog>
            <section class="assistant-conversation-body min-w-0 rounded-2xl bg-white p-3 sm:p-5" aria-label="پیام‌ها">
                <div class="assistant-embedded-actions mx-auto mb-3 max-w-3xl items-center justify-between gap-2">
                    <button type="button" class="assistant-icon-button" @click="$refs.history.showModal()" aria-haspopup="dialog" aria-controls="assistant-history" aria-label="تاریخچه گفتگوها" title="تاریخچه گفتگوها"><x-assistant-icon name="history" /></button>
                    <a href="{{ route('assistant.panel', array_filter(['greenhouse' => $greenhouse?->id, 'context' => $pageContext, 'new' => 1])) }}" @if(!$conversation) @click.prevent="$nextTick(() => document.getElementById('assistant-text')?.focus())" @endif class="workspace-button workspace-button--secondary">
                        <x-assistant-icon name="plus" /> گفت‌وگوی جدید
                    </a>
                    <a target="_top" href="{{ $conversation ? route('assistant.conversations.show', $conversation) : route('assistant.general') }}"
                        class="inline-flex min-h-11 items-center gap-1 rounded-lg px-2 text-sm font-semibold text-green-900 hover:bg-green-50">
                        تب دستیار <x-line-icon name="arrow-left" class="!size-4" />
                    </a>
                </div>
                @if($pageScope)
                    <p class="mx-auto mb-3 flex max-w-3xl items-center gap-2 rounded-lg bg-green-50 px-3 py-2 text-sm text-green-950">
                        <x-line-icon name="layers" class="!size-4" />
                        <span>{{ $pageScope['label'] }}{{ isset($pageScope['record']['number']) ? ' · '.$pageScope['record']['number'] : (isset($pageScope['record']['name']) ? ' · '.$pageScope['record']['name'] : '') }}</span>
                    </p>
                @endif
                @if(session('assistant_history_notice'))
                    <p role="status" class="mx-auto mb-3 max-w-3xl rounded-lg bg-green-50 px-3 py-2 text-sm text-green-900">{{ session('assistant_history_notice') }}</p>
                @endif
                @if ($conversation === null)
                    <div class="grid min-h-52 place-content-center justify-items-center gap-3 text-center">
                        <span class="grid size-12 place-items-center rounded-2xl bg-green-50 text-green-950"><x-line-icon name="bot" /></span>
                        <h2 class="text-lg font-bold text-green-950">چطور می‌توانم کمک کنم؟</h2>
                    </div>
                @endif
                @php
                    $chatUrl = $conversation ? route('assistant.conversations.show', $conversation) : (request()->routeIs('assistant.panel') ? route('assistant.panel', ['new' => 1]) : route('assistant.general'));
                    $searchUrl = $conversation ? route('assistant.conversations.greenhouses', $conversation) : route('assistant.conversations.draft-greenhouses');
                    $assignUrl = $conversation ? route('assistant.conversations.greenhouse', $conversation) : $chatUrl;
                @endphp
                @unless(isset($pageScope['record']) && in_array($pageScope['page'], ['reports', 'visits'], true))
                <div class="mx-auto mb-5 grid max-w-3xl gap-2 border-b border-gray-200 pb-4"
                    x-data="assistantGreenhousePicker(@js($search), @js($searchUrl))"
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
                            <form method="{{ $conversation ? 'POST' : 'GET' }}" action="{{ $assignUrl }}">
                                @if($conversation) @csrf @elseif(request()->routeIs('assistant.panel')) <input type="hidden" name="new" value="1" /> @endif
                                <input type="hidden" name="context" value="{{ $pageContext }}" />
                                <input type="hidden" name="greenhouse_id" value="" />
                                <button class="min-h-11 rounded-lg px-2 text-sm text-gray-700 hover:bg-gray-100">قطع اتصال</button>
                            </form>
                        @endif
                    </div>
                    <form method="GET" action="{{ $chatUrl }}" class="flex gap-2">
                        @if(!$conversation && request()->routeIs('assistant.panel')) <input type="hidden" name="new" value="1" /> @endif
                        @if(!$conversation && $greenhouse) <input type="hidden" name="greenhouse_id" value="{{ $greenhouse->id }}" /> @endif
                        @if($pageContext)<input type="hidden" name="context" value="{{ $pageContext }}" />@endif
                        <x-text-input id="assistant-greenhouse" type="search" name="q" maxlength="150" :value="$search"
                            x-model="query" @input="search()" autocomplete="off" aria-controls="assistant-greenhouse-results"
                            :placeholder="$greenhouse ? 'جست‌وجو برای تغییر گلخانه' : 'جست‌وجو با نام یا کد گلخانه'" class="min-w-0 flex-1" />
                        <noscript><button class="workspace-button workspace-button--secondary">جست‌وجو</button></noscript>
                    </form>
                    <div id="assistant-greenhouse-results">
                        <p x-cloak x-show="status" x-text="status" role="status" class="px-2 text-sm text-gray-600"></p>
                        <form method="{{ $conversation ? 'POST' : 'GET' }}" action="{{ $assignUrl }}">
                            @if($conversation) @csrf @elseif(request()->routeIs('assistant.panel')) <input type="hidden" name="new" value="1" /> @endif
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
                @endunless
                @include('assistant.conversation-messages')
            </section>
        </div>
    </div>
</x-app-layout>
