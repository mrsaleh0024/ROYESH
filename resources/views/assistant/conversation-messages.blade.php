<div class="mx-auto grid max-w-3xl gap-4">
    @if(session('assistant_error'))
        <p role="alert" class="rounded-lg border border-red-200 p-3 text-sm text-red-900">{{ session('assistant_error') }}</p>
    @endif
    <x-input-error :messages="$errors->all()" />
    @if ($messagePage?->hasPages())
        {{ $messagePage->links() }}
    @endif
    @forelse ($messages as $message)
        @php
            $messageText = $message->content['display_text'] ?? $message->content['text'] ?? '';
            $transcript = $message->content['reviewed_transcript'] ?? $message->content['transcript'] ?? '';
            $cancelled = !empty($message->content['cancelled']);
            $hasReply = $message->role === 'user' && $messages->contains(fn ($reply) => $reply->role === 'assistant' && $reply->request_id === $message->request_id);
        @endphp
        <article id="message-{{ $message->id }}" x-data="{ editing: false, copied: '' }" class="min-w-0 scroll-mt-24 rounded-xl border border-gray-200 p-3 text-sm {{ $message->role === 'user' ? 'bg-green-50 sm:me-10' : 'bg-white sm:ms-10' }}">
            <h2 class="font-bold">{{ $message->role === 'user' ? 'شما' : 'دستیار هوکارو' }}</h2>
            @if($cancelled)
                <p class="mt-1 text-gray-600">ارسال لغو شد.</p>
            @endif
            @if(isset($message->content['revises'], $message->content['text']))
                <p class="mt-1 text-xs text-gray-600">نسخهٔ ویرایش‌شده</p>
            @endif
            <p class="mt-2 whitespace-pre-wrap break-words">{{ $messageText }}</p>
            @if(isset($message->content['image']))
                <img src="{{ route('assistant.conversations.media', [$conversation, $message->id, 'image']) }}" loading="lazy" alt="تصویر پیوست پیام" class="mt-3 max-h-64 max-w-full rounded-lg object-contain" />
            @endif
            @if(isset($message->content['audio']))
                <audio src="{{ route('assistant.conversations.media', [$conversation, $message->id, 'audio']) }}" controls preload="none" class="mt-3 w-full max-w-xs"></audio>
                @if(isset($message->content['reviewed_transcript']))
                    <p class="mt-2 whitespace-pre-wrap break-words">{{ $message->content['reviewed_transcript'] }}</p>
                @elseif(!$cancelled && !$unavailableGreenhouse)
                    <form method="POST" action="{{ route('assistant.conversations.review', [$conversation, $message->id]) }}" class="mt-3 grid gap-2">
                        @csrf
                        <x-input-label :for="'transcript-'.$message->id" :value="isset($message->content['transcript']) ? 'متن ویس را بررسی و در صورت نیاز اصلاح کنید' : 'متن ویس دریافت نشد. متن را وارد کنید'" />
                        <textarea id="transcript-{{ $message->id }}" name="transcript" rows="3" maxlength="8000" required class="w-full rounded-lg border-gray-300">{{ $message->content['transcript'] ?? '' }}</textarea>
                        <button class="workspace-button justify-self-end">تأیید متن و ارسال</button>
                    </form>
                @endif
            @endif
            <div class="mt-2 flex flex-wrap items-center gap-x-2 text-xs text-gray-700">
                @if(filled($messageText) || filled($transcript))
                    <button type="button" class="min-h-11 rounded-lg px-2 font-semibold hover:bg-gray-100"
                        @click="navigator.clipboard.writeText(@js(implode(chr(10), array_filter([$messageText, $transcript])))).then(() => copied = 'کپی شد').catch(() => copied = 'کپی انجام نشد')">کپی</button>
                @endif
                @if(!$unavailableGreenhouse && (filled($messageText) || isset($message->content['audio']) || isset($message->content['image'])))
                    <button type="button" class="min-h-11 rounded-lg px-2 font-semibold hover:bg-gray-100" :aria-expanded="editing"
                        aria-controls="edit-message-{{ $message->id }}" @click="editing = !editing; if (editing) $nextTick(() => $refs.edit.focus())">ویرایش</button>
                @endif
                @if($message->role === 'user' && !$hasReply && !$cancelled && !$unavailableGreenhouse)
                    @if(!isset($message->content['audio']) || !filled($transcript) || isset($message->content['reviewed_transcript']))
                        <form method="POST" action="{{ route('assistant.conversations.retry', [$conversation, $message->id]) }}">
                            @csrf
                            <button class="min-h-11 rounded-lg px-2 font-semibold text-green-900 hover:bg-green-100">تلاش دوباره</button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('assistant.conversations.cancel', $conversation) }}">
                        @csrf
                        <input type="hidden" name="request_id" value="{{ $message->request_id }}" />
                        <button class="min-h-11 rounded-lg px-2 font-semibold text-red-800 hover:bg-red-50">لغو ارسال</button>
                    </form>
                @endif
                <span role="status" x-text="copied"></span>
            </div>
            <form id="edit-message-{{ $message->id }}" x-cloak x-show="editing" @keydown.escape="editing = false" method="POST"
                action="{{ route('assistant.conversations.edit', [$conversation, $message->id]) }}" class="mt-2 grid gap-2 rounded-xl border border-gray-200 bg-white p-3">
                @csrf
                <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}" />
                <x-input-label :for="'edit-text-'.$message->id" :value="$message->role === 'user' ? 'متن اصلاح‌شدهٔ پیام' : 'متن نمایشی این پاسخ'" />
                <textarea id="edit-text-{{ $message->id }}" x-ref="edit" name="text" rows="3" maxlength="8000" class="w-full rounded-lg border-gray-300">{{ $messageText }}</textarea>
                @if(isset($message->content['audio']))
                    <x-input-label :for="'edit-transcript-'.$message->id" value="متن ویس" />
                    <textarea id="edit-transcript-{{ $message->id }}" name="transcript" rows="2" maxlength="8000" class="w-full rounded-lg border-gray-300">{{ $transcript }}</textarea>
                @endif
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="workspace-button workspace-button--secondary" @click="editing = false">انصراف</button>
                    <button class="workspace-button">{{ $message->role === 'user' ? 'ارسال نسخهٔ اصلاح‌شده' : 'ذخیرهٔ متن نمایشی' }}</button>
                </div>
            </form>
            @if(isset($message->content['results']))
                <p class="mt-3 font-semibold text-green-900">پیش‌نویس تأیید و ثبت شد.</p>
                @foreach($message->links as $link)
                    <a href="{{ $link['url'] }}" target="_top" class="mt-2 flex min-h-11 items-center rounded-lg border border-gray-200 px-3 font-semibold text-green-900 hover:bg-green-50">{{ $link['name'] }}</a>
                @endforeach
            @elseif((int) $latestDraft === $message->id && !empty($message->content['draft']))
                @include('assistant.conversation-draft')
            @endif
        </article>
    @empty
        <p class="py-8 text-center text-sm text-gray-600">این گفتگو هنوز پیامی ندارد.</p>
    @endforelse
    <form method="POST" action="{{ route('assistant.conversations.send', $conversation) }}" enctype="multipart/form-data"
        x-data="assistantRecorder(@js(route('assistant.conversations.cancel', $conversation)), @js($unavailableGreenhouse))" @submit.prevent="send($el)"
        class="grid gap-3 rounded-2xl border border-green-800/20 bg-white p-3 shadow-sm focus-within:border-green-800/60 sm:p-4">
        @csrf
        <input type="hidden" name="request_id" value="{{ old('request_id', (string) \Illuminate\Support\Str::uuid()) }}" />
        <x-input-label for="assistant-text" value="پیام شما" />
        <textarea id="assistant-text" x-ref="text" name="text" maxlength="8000" rows="3" :readonly="sending" @disabled($unavailableGreenhouse) placeholder="پیام خود را بنویسید…" class="w-full rounded-xl border-gray-300">{{ old('text') }}</textarea>
        <div x-cloak x-show="image || audio" class="grid gap-2 sm:grid-cols-2">
            <div x-show="image" class="flex min-w-0 items-center gap-2 rounded-xl border border-gray-200 bg-white p-2">
                <img :src="image?.url" alt="پیش‌نمایش تصویر" class="size-14 shrink-0 rounded-lg object-cover" />
                <span x-text="image?.name" dir="auto" class="min-w-0 flex-1 truncate text-sm"></span>
                <button type="button" @click="remove('image')" :disabled="sending" class="min-h-11 shrink-0 rounded-lg px-2 text-xs font-semibold text-red-800 hover:bg-red-50" aria-label="حذف تصویر پیوست">حذف</button>
            </div>
            <div x-show="audio" class="grid min-w-0 gap-1 rounded-xl border border-gray-200 bg-white p-2">
                <div class="flex items-center gap-2">
                    <span x-text="audio?.name" dir="auto" class="min-w-0 flex-1 truncate text-sm"></span>
                    <button type="button" @click="remove('audio')" :disabled="sending" class="min-h-11 shrink-0 rounded-lg px-2 text-xs font-semibold text-red-800 hover:bg-red-50" aria-label="حذف فایل صوتی پیوست">حذف</button>
                </div>
                <audio :src="audio?.url" controls preload="metadata" class="w-full" aria-label="پیش‌شنیدن فایل صوتی"></audio>
            </div>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap gap-1">
                <label class="workspace-button workspace-button--secondary cursor-pointer focus-within:ring-2 focus-within:ring-green-800">
                    <input type="file" name="image" x-ref="image" @change="attach('image', $el.files[0])" :disabled="sending || unavailable" @disabled($unavailableGreenhouse) accept="image/jpeg,image/png,image/webp" class="sr-only" />
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 16-5-5L5 21"/></svg>
                    <span>تصویر</span>
                </label>
                <label class="workspace-button workspace-button--secondary cursor-pointer focus-within:ring-2 focus-within:ring-green-800">
                    <input type="file" name="audio" x-ref="audio" @change="attach('audio', $el.files[0])" :disabled="recording || sending || unavailable" @disabled($unavailableGreenhouse) accept=".mp3,.mp4,.m4a,.wav,.webm" class="sr-only" />
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><path d="M3 10v4m4-7v10m5-14v18m5-14v10m4-7v4"/></svg>
                    <span>فایل صوتی</span>
                </label>
                <button type="button" x-cloak x-show="supported" :disabled="sending || unavailable" @disabled($unavailableGreenhouse)
                    @pointerdown.prevent="hold($event)" @pointerup="release()" @pointercancel="release(true)" @lostpointercapture="if (held) release(true)"
                    @keydown.space.prevent="if (!$event.repeat) startRecording()" @keyup.space.prevent="release()"
                    @keydown.enter.prevent="if (!$event.repeat) startRecording()" @keyup.enter.prevent="release()"
                    @blur="if (held) release(true)" @contextmenu.prevent :aria-pressed="recording"
                    :class="{ '!border-red-300 !bg-red-50 !text-red-900': recording }" class="workspace-button workspace-button--secondary touch-none select-none">
                    <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true"><rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2m-7 9v3m-3 0h6"/></svg>
                    <span x-text="recording ? 'رها کنید تا متوقف شود' : 'برای ضبط نگه دارید'"></span>
                </button>
            </div>
            <button type="submit" :disabled="recording || opening || sending || unavailable" @disabled($unavailableGreenhouse) x-show="!sending" class="workspace-button ms-auto">
                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19 0-14m-6 6 6-6 6 6"/></svg>
                ارسال پیام
            </button>
            <button type="button" x-cloak x-show="sending" :disabled="cancelling" @click="cancel($el.form)" class="workspace-button workspace-button--secondary ms-auto" x-text="cancelling ? 'در حال لغو…' : 'لغو ارسال'">لغو ارسال</button>
        </div>
        <p role="status" x-show="notice" x-text="notice" class="text-sm text-gray-700"></p>
        <p class="text-xs text-gray-600">پیوست‌ها در تاریخچهٔ خصوصی می‌مانند و برای پردازش به OpenAI ارسال می‌شوند.</p>
    </form>
</div>
