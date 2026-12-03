<x-app-layout title="دستیار هوش مصنوعی">
    <div class="assistant-conversation-page space-y-4 px-4 pb-20 pt-6 sm:px-6">
        <div class="assistant-full-heading"><x-workspace-page-heading title="دستیار هوش مصنوعی" icon="bot">
            <button x-data type="button" @click="$dispatch('assistant-open', { opener: $el })" aria-haspopup="dialog" aria-controls="assistant-dialog"
                class="workspace-button workspace-button--secondary ms-auto">تحلیل سوابق گلخانه‌ها</button>
        </x-workspace-page-heading></div>
        <div class="assistant-conversation-grid grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <aside class="assistant-conversation-history rounded-2xl border border-gray-200 bg-white p-3" aria-label="گفتگوها">
                <form method="POST" action="{{ route('assistant.conversations.store') }}">
                    @csrf
                    <button type="submit" class="workspace-button w-full">گفتگوی جدید</button>
                </form>
                <nav class="mt-3 grid gap-1" aria-label="تاریخچه گفتگو">
                    @foreach ($conversations as $thread)
                        <a href="{{ route('assistant.conversations.show', $thread->id) }}" @if($thread->id === $conversation) aria-current="page" @endif
                            class="flex min-h-11 items-center justify-between gap-2 rounded-lg px-2 text-sm text-green-900 hover:bg-green-50 aria-[current=page]:bg-green-50">
                            <span>گفتگو {{ $thread->id }}</span>
                            <bdi class="text-xs text-gray-600">{{ \App\Support\JalaliDate::fromGregorian(\Illuminate\Support\Carbon::parse($thread->updated_at)->tz('Asia/Tehran')) }}</bdi>
                        </a>
                    @endforeach
                </nav>
                {{ $conversations->links() }}
            </aside>
            <section class="assistant-conversation-body min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-label="پیام‌ها">
                <div class="assistant-embedded-actions mx-auto mb-3 max-w-3xl items-center justify-between gap-2">
                    <form method="POST" action="{{ route('assistant.conversations.store') }}">
                        @csrf
                        <input type="hidden" name="greenhouse_id" value="{{ $greenhouse?->id }}" />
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
                    <p class="py-10 text-center text-sm text-gray-600">یک گفتگوی جدید شروع کنید یا از تاریخچه ادامه دهید.</p>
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
                                    <input type="hidden" name="greenhouse_id" value="" />
                                    <button class="min-h-11 rounded-lg px-2 text-sm text-gray-700 hover:bg-gray-100">قطع اتصال</button>
                                </form>
                            @endif
                        </div>
                        <form method="GET" action="{{ route('assistant.conversations.show', $conversation) }}" class="flex gap-2">
                            <x-text-input id="assistant-greenhouse" type="search" name="q" maxlength="150" :value="$search"
                                x-model="query" @input="search()" autocomplete="off" aria-controls="assistant-greenhouse-results"
                                :placeholder="$greenhouse ? 'جست‌وجو برای تغییر گلخانه' : 'جست‌وجو با نام یا کد گلخانه'" class="min-w-0 flex-1" />
                            <noscript><button class="workspace-button workspace-button--secondary">جست‌وجو</button></noscript>
                        </form>
                        <div id="assistant-greenhouse-results">
                            <p x-cloak x-show="status" x-text="status" role="status" class="px-2 text-sm text-gray-600"></p>
                            <form method="POST" action="{{ route('assistant.conversations.greenhouse', $conversation) }}">
                                @csrf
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
