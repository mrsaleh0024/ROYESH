<x-app-layout title="دستیار هوش مصنوعی">
    <div class="space-y-4 px-4 pb-20 pt-6 sm:px-6">
        <x-workspace-page-heading title="دستیار هوش مصنوعی" icon="bot">
            <button x-data type="button" @click="$dispatch('assistant-open', { opener: $el })" aria-haspopup="dialog" aria-controls="assistant-dialog"
                class="workspace-button workspace-button--secondary ms-auto">تحلیل سوابق گلخانه‌ها</button>
        </x-workspace-page-heading>
        <div class="grid items-start gap-4 lg:grid-cols-[15rem_minmax(0,1fr)]">
            <aside class="rounded-2xl border border-gray-200 bg-white p-3" aria-label="گفتگوها">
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
            <section class="min-w-0 rounded-2xl border border-gray-200 bg-white p-4 sm:p-6" aria-label="پیام‌ها">
                <details @if($search !== '') open @endif class="mx-auto mb-5 max-w-3xl border-b border-gray-200 pb-4">
                    <summary class="cursor-pointer text-sm font-semibold text-green-900">جست‌وجوی مشتری و گلخانه</summary>
                    <form method="GET" action="{{ $conversation ? route('assistant.conversations.show', $conversation) : route('assistant.general') }}" class="mt-2 flex gap-2">
                        <x-text-input type="search" name="q" maxlength="150" :value="$search" aria-label="نام یا کد مشتری یا گلخانه" placeholder="نام یا کد مشتری یا گلخانه" class="min-w-0 flex-1" />
                        <button class="workspace-button workspace-button--secondary">جست‌وجو</button>
                    </form>
                    @if ($search !== '')
                        <ul class="mt-2 grid gap-1 text-sm">
                            @forelse ($records as $record)
                                <li><a href="{{ $record['url'] }}" class="flex min-h-11 items-center justify-between gap-2 rounded-lg border border-gray-200 px-3 font-semibold text-green-900 hover:bg-green-50">{{ $record['name'] }} <bdi>{{ $record['code'] }}</bdi></a></li>
                            @empty
                                <li class="p-2 text-gray-600">نتیجه‌ای پیدا نشد.</li>
                            @endforelse
                        </ul>
                    @endif
                </details>
                @if ($conversation === null)
                    <p class="py-10 text-center text-sm text-gray-600">یک گفتگوی جدید شروع کنید یا از تاریخچه ادامه دهید.</p>
                @else
                    @include('assistant.conversation-messages')
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
