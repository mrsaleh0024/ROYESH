<div class="mx-auto grid max-w-3xl gap-4">
    @if ($messagePage?->hasPages())
        {{ $messagePage->links() }}
    @endif
    @foreach ($messages as $message)
        @php
            $messageText = $message->content['display_text'] ?? $message->content['text'] ?? '';
            $transcript = $message->content['reviewed_transcript'] ?? $message->content['transcript'] ?? '';
            $cancelled = !empty($message->content['cancelled']);
            $hasReply = $message->role === 'user' && $messages->contains(fn ($reply) => $reply->role === 'assistant' && $reply->request_id === $message->request_id);
        @endphp
        <article id="message-{{ $message->id }}" x-data="{ editing: false, copied: '' }" class="min-w-0 max-w-[92%] scroll-mt-8 text-sm leading-7 sm:max-w-[82%] {{ $message->role === 'user' ? 'assistant-message-outgoing me-auto' : 'assistant-message-incoming ms-auto '.(!empty($message->content['draft']) ? 'w-full' : '') }}">
            <div class="assistant-message px-4 py-2">
                <h2 class="{{ $message->role === 'user' ? 'sr-only' : 'flex items-center gap-2 font-semibold text-green-950' }}">
                    @if($message->role === 'assistant') <x-line-icon name="bot" class="!size-4" /> @endif
                    {{ $message->role === 'user' ? 'شما' : 'دستیار هوکارو' }}
                </h2>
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
                    <x-assistant-audio :src="route('assistant.conversations.media', [$conversation, $message->id, 'audio'])" class="mt-3" />
                    @if(isset($message->content['reviewed_transcript']))
                        <p class="mt-2 whitespace-pre-wrap break-words">{{ $message->content['reviewed_transcript'] }}</p>
                    @elseif(!$cancelled && !$unavailableGreenhouse)
                        <form method="POST" action="{{ route('assistant.conversations.review', [$conversation, $message->id]) }}" class="mt-3 grid gap-2">
                            @csrf
                            <input type="hidden" name="context" value="{{ $pageContext }}" />
                            <x-input-label :for="'transcript-'.$message->id" :value="isset($message->content['transcript']) ? 'متن ویس را بررسی و در صورت نیاز اصلاح کنید' : 'متن ویس دریافت نشد. متن را وارد کنید'" />
                            <textarea id="transcript-{{ $message->id }}" name="transcript" rows="3" maxlength="8000" required class="w-full rounded-lg border-gray-300">{{ $message->content['transcript'] ?? '' }}</textarea>
                            <button class="workspace-button justify-self-end">تأیید متن و ارسال</button>
                        </form>
                    @endif
                @endif
                @if((int) session('assistant_error_message') === $message->id && session('assistant_error'))
                    <p role="alert" class="assistant-inline-error mt-2">{{ session('assistant_error') }}</p>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-x-0.5 px-1 text-xs text-gray-700">
                @if(filled($messageText) || filled($transcript))
                    <button type="button" class="assistant-icon-button assistant-compact-action" aria-label="کپی پیام" title="کپی پیام"
                        @click="Promise.resolve().then(() => navigator.clipboard.writeText(@js(implode(chr(10), array_filter([$messageText, $transcript]))))).then(() => copied = 'کپی شد').catch(() => copied = 'کپی انجام نشد')"><x-assistant-icon name="copy" /></button>
                @endif
                @if(!$unavailableGreenhouse && (filled($messageText) || isset($message->content['audio']) || isset($message->content['image'])))
                    <button type="button" class="assistant-icon-button assistant-compact-action" aria-label="ویرایش پیام" title="ویرایش پیام" :aria-expanded="editing"
                        aria-controls="edit-message-{{ $message->id }}" @click="editing = !editing; if (editing) $nextTick(() => $refs.edit.focus())"><x-assistant-icon name="edit" /></button>
                @endif
                @if($message->role === 'user' && !$hasReply && !$cancelled && !$unavailableGreenhouse)
                    @if(!isset($message->content['audio']) || !filled($transcript) || isset($message->content['reviewed_transcript']))
                        <form method="POST" action="{{ route('assistant.conversations.retry', [$conversation, $message->id]) }}">
                            @csrf
                            <input type="hidden" name="context" value="{{ $pageContext }}" />
                            <button class="assistant-icon-button assistant-compact-action" aria-label="تلاش دوباره" title="تلاش دوباره"><x-assistant-icon name="retry" /></button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('assistant.conversations.cancel', $conversation) }}">
                        @csrf
                        <input type="hidden" name="request_id" value="{{ $message->request_id }}" />
                        <button class="assistant-icon-button assistant-compact-action" aria-label="لغو ارسال" title="لغو ارسال"><x-assistant-icon name="stop" /></button>
                    </form>
                @endif
                <span role="status" x-text="copied"></span>
            </div>
            <form id="edit-message-{{ $message->id }}" x-cloak x-show="editing" @keydown.escape="editing = false" method="POST"
                action="{{ route('assistant.conversations.edit', [$conversation, $message->id]) }}" class="mt-2 grid gap-2 rounded-xl border border-gray-200 bg-white p-3">
                @csrf
                <input type="hidden" name="context" value="{{ $pageContext }}" />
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
    @endforeach
    <form method="POST" action="{{ $conversation ? route('assistant.conversations.send', $conversation) : route('assistant.conversations.store') }}" enctype="multipart/form-data"
        x-data="assistantRecorder(@js($conversation ? route('assistant.conversations.cancel', $conversation) : null), @js($unavailableGreenhouse))" @submit.prevent="send($el)"
        class="assistant-composer grid gap-2 rounded-[1.6rem] border border-green-950/15 bg-white p-2 shadow-sm focus-within:border-green-900/50">
        @csrf
        @if(!$conversation)
            <input type="hidden" name="greenhouse_id" value="{{ $greenhouse?->id }}" />
        @endif
        <input type="hidden" name="request_id" value="{{ old('request_id', (string) \Illuminate\Support\Str::uuid()) }}" />
        <input type="hidden" name="context" value="{{ $pageContext }}" />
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
                <x-assistant-audio alpine-src="audio?.url" />
            </div>
        </div>
        <div class="flex min-w-0 flex-row-reverse items-end gap-1">
            <div class="relative shrink-0" @click.outside="attachmentsOpen = false" @keydown.escape.stop="attachmentsOpen = false; $refs.attachments.focus()">
                <button type="button" x-ref="attachments" aria-label="افزودن پیوست" title="افزودن پیوست" aria-controls="assistant-attachment-options"
                    :aria-expanded="attachmentsOpen" :disabled="sending || unavailable" @click="attachmentsOpen = !attachmentsOpen" class="assistant-icon-button rounded-full">
                    <x-assistant-icon name="plus" />
                </button>
                <div id="assistant-attachment-options" x-cloak x-show="attachmentsOpen" class="absolute bottom-full end-0 z-20 mb-2 grid w-44 gap-1 rounded-2xl border border-gray-200 bg-white p-1.5 text-sm shadow-lg">
                    <button type="button" @click="$refs.image.click(); attachmentsOpen = false; $refs.attachments.focus()" class="flex min-h-11 items-center gap-2 rounded-xl px-3 text-start hover:bg-green-50"><x-assistant-icon name="image" />افزودن تصویر</button>
                    <button type="button" @click="$refs.audio.click(); attachmentsOpen = false; $refs.attachments.focus()" :disabled="recording" class="flex min-h-11 items-center gap-2 rounded-xl px-3 text-start hover:bg-green-50"><x-assistant-icon name="audio" />افزودن فایل صوتی</button>
                </div>
                <input type="file" name="image" x-ref="image" @change="attach('image', $el.files[0])" accept="image/jpeg,image/png,image/webp" hidden />
                <input type="file" name="audio" x-ref="audio" @change="attach('audio', $el.files[0])" accept=".mp3,.mp4,.m4a,.wav,.webm" hidden />
            </div>
            <textarea id="assistant-text" aria-label="پیام شما" x-ref="text" name="text" maxlength="8000" rows="1"
                x-init="$nextTick(() => resizeText())" @input="resizeText()" @keydown.enter="enter($event)"
                :readonly="sending" @disabled($unavailableGreenhouse) placeholder="پیام…" class="assistant-composer-text min-w-0 flex-1">{{ old('text') }}</textarea>
            <button type="button" x-cloak x-show="supported && !sending" :disabled="unavailable" @disabled($unavailableGreenhouse)
                    aria-label="برای ضبط ویس دکمه را نگه دارید" title="برای ضبط ویس دکمه را نگه دارید"
                    @pointerdown.prevent="hold($event)" @pointerup="release()" @pointercancel="release(true)" @lostpointercapture="if (held) release(true)"
                    @keydown.space.prevent="if (!$event.repeat) startRecording()" @keyup.space.prevent="release()"
                    @keydown.enter.prevent="if (!$event.repeat) startRecording()" @keyup.enter.prevent="release()"
                    @blur="if (held) release(true)" @contextmenu.prevent :aria-pressed="recording"
                    :class="{ '!bg-red-50 !text-red-900': recording }" class="assistant-icon-button touch-none select-none rounded-full">
                <x-assistant-icon name="mic" />
            </button>
            <button type="submit" :disabled="recording || opening || sending || unavailable" @disabled($unavailableGreenhouse) x-show="!sending" class="assistant-icon-button assistant-send-button" aria-label="ارسال پیام" title="ارسال پیام">
                <x-assistant-icon name="send" />
            </button>
            <button type="button" x-cloak x-show="sending && canCancel" :disabled="cancelling" @click="cancel($el.form)" class="assistant-icon-button assistant-send-button" aria-label="لغو ارسال" title="لغو ارسال">
                <x-assistant-icon name="stop" />
            </button>
        </div>
        <div x-cloak x-show="recording" x-transition.opacity.duration.120ms class="assistant-recording">
            <span class="assistant-recording-dot" aria-hidden="true"></span>
            <bdi x-text="recordingTime" class="font-semibold tabular-nums">00:00</bdi>
            <span class="min-w-0 flex-1 text-start">برای پایان ضبط، دکمه را رها کنید</span>
            <x-assistant-icon name="audio" />
        </div>
        <p role="status" x-cloak x-show="notice && !recording" x-text="notice" :class="{ 'assistant-inline-error': noticeIsError }" class="mx-1 px-2 text-xs leading-6 text-gray-700"></p>
        @if($errors->any() && !session('assistant_draft_error_message'))
            <p role="alert" class="assistant-inline-error">{{ $errors->first() }}</p>
        @endif
    </form>
    <p class="text-center text-xs leading-5 text-gray-600">پیوست‌ها خصوصی‌اند و برای پردازش به OpenAI فرستاده می‌شوند.</p>
</div>
