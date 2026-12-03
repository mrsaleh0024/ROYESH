<div class="mx-auto grid max-w-3xl gap-4">
    @if(session('assistant_error'))
        <p role="alert" class="rounded-lg border border-red-200 p-3 text-sm text-red-900">{{ session('assistant_error') }}</p>
    @endif
    <x-input-error :messages="$errors->all()" />
    @if ($messagePage?->hasPages())
        {{ $messagePage->links() }}
    @endif
    @forelse ($messages as $message)
        <article id="message-{{ $message->id }}" class="min-w-0 scroll-mt-24 rounded-xl border border-gray-200 p-3 text-sm {{ $message->role === 'user' ? 'bg-green-50 sm:me-10' : 'bg-white sm:ms-10' }}">
            <h2 class="font-bold">{{ $message->role === 'user' ? 'شما' : 'دستیار هوکارو' }}</h2>
            <p class="mt-2 whitespace-pre-wrap break-words">{{ $message->content['text'] ?? '' }}</p>
            @if(isset($message->content['image']))
                <img src="{{ route('assistant.conversations.media', [$conversation, $message->id, 'image']) }}" loading="lazy" alt="تصویر پیوست پیام" class="mt-3 max-h-64 max-w-full rounded-lg object-contain" />
            @endif
            @if(isset($message->content['audio']))
                <audio src="{{ route('assistant.conversations.media', [$conversation, $message->id, 'audio']) }}" controls preload="none" class="mt-3 w-full max-w-xs"></audio>
                @if(isset($message->content['reviewed_transcript']))
                    <p class="mt-2 whitespace-pre-wrap break-words">{{ $message->content['reviewed_transcript'] }}</p>
                @else
                    <form method="POST" action="{{ route('assistant.conversations.review', [$conversation, $message->id]) }}" class="mt-3 grid gap-2">
                        @csrf
                        <x-input-label :for="'transcript-'.$message->id" :value="isset($message->content['transcript']) ? 'متن ویس را بررسی و در صورت نیاز اصلاح کنید' : 'متن ویس دریافت نشد. متن را وارد کنید'" />
                        <textarea id="transcript-{{ $message->id }}" name="transcript" rows="3" maxlength="8000" required class="w-full rounded-lg border-gray-300">{{ $message->content['transcript'] ?? '' }}</textarea>
                        <button class="workspace-button justify-self-end">تأیید متن و ارسال</button>
                    </form>
                @endif
            @endif
            @if($message->role === 'user' && (!isset($message->content['audio']) || !filled($message->content['transcript'] ?? null) || isset($message->content['reviewed_transcript'])) && !$messages->contains(fn ($reply) => $reply->role === 'assistant' && $reply->request_id === $message->request_id))
                <form method="POST" action="{{ route('assistant.conversations.retry', [$conversation, $message->id]) }}" class="mt-2">
                    @csrf
                    <button class="workspace-button workspace-button--secondary">تلاش دوباره</button>
                </form>
            @endif
            @if(isset($message->content['results']))
                <p class="mt-3 font-semibold text-green-900">پیش‌نویس تأیید و ثبت شد.</p>
                @foreach($message->links as $link)
                    <a href="{{ $link['url'] }}" class="mt-2 flex min-h-11 items-center rounded-lg border border-gray-200 px-3 font-semibold text-green-900 hover:bg-green-50">{{ $link['name'] }}</a>
                @endforeach
            @elseif((int) $latestDraft === $message->id && !empty($message->content['draft']))
                @include('assistant.conversation-draft')
            @endif
        </article>
    @empty
        <p class="py-8 text-center text-sm text-gray-600">این گفتگو هنوز پیامی ندارد.</p>
    @endforelse
    <form method="POST" action="{{ route('assistant.conversations.send', $conversation) }}" enctype="multipart/form-data" x-data="assistantRecorder"
        @submit="if (recording || opening) { $event.preventDefault() } else { sending = true }" class="grid gap-3 rounded-2xl border border-gray-200 p-3 sm:p-4">
        @csrf
        <input type="hidden" name="request_id" value="{{ old('request_id', (string) \Illuminate\Support\Str::uuid()) }}" />
        <x-input-label for="assistant-text" value="پیام شما" />
        <textarea id="assistant-text" name="text" maxlength="8000" rows="3" placeholder="مثلاً یک مشتری جدید ثبت کن…" class="w-full rounded-xl border-gray-300">{{ old('text') }}</textarea>
        <div class="grid gap-2 sm:grid-cols-2">
            <label class="grid min-w-0 gap-1 text-sm font-semibold">تصویر <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="w-full text-xs" /></label>
            <label class="grid min-w-0 gap-1 text-sm font-semibold">ویس <input type="file" name="audio" x-ref="audio" accept="audio/*,video/webm" class="w-full text-xs" /></label>
        </div>
        <div class="flex flex-wrap items-center justify-end gap-2">
            <button type="button" x-cloak x-show="supported" :disabled="opening || sending" @click="toggle()" class="workspace-button workspace-button--secondary" x-text="recording ? 'پایان ضبط' : 'ضبط ویس'">ضبط ویس</button>
            <button type="submit" :disabled="recording || opening || sending" class="workspace-button" x-text="sending ? 'در حال پردازش…' : 'ارسال پیام'">ارسال پیام</button>
        </div>
        <p role="status" x-show="notice" x-text="notice" class="text-sm text-gray-700"></p>
        <p class="text-xs text-gray-600">پیوست‌ها در تاریخچهٔ خصوصی می‌مانند و برای پردازش به OpenAI ارسال می‌شوند.</p>
    </form>
</div>
