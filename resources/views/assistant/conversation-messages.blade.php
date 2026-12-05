<div class="mx-auto grid max-w-3xl gap-4">
    @if ($messagePage?->hasPages())
        {{ $messagePage->links() }}
    @endif
    @foreach ($messagePage ?? [] as $turn)
        @php
            $versionCount = count($turn);
            $target = request()->integer('turn_message');
            $activeVersion = $versionCount - 1;
            foreach ($turn as $index => $variant) {
                if (in_array($target, array_column($variant, 'id'), true)) {
                    $activeVersion = $index;
                    break;
                }
            }
        @endphp
        <div class="min-w-0" x-data="{ version: {{ $activeVersion }}, switchVersion(index, direction) {
            this.version = index;
            this.$nextTick(() => {
                const active = $el.children[index];
                (active?.querySelector('[data-version-' + direction + ']:not(:disabled)')
                    ?? active?.querySelector('.assistant-message-versions button:not(:disabled)'))?.focus();
            });
        } }">
            @foreach ($turn as $versionIndex => $variant)
                <div class="grid min-w-0 gap-4" data-version="{{ $versionIndex }}" x-show="version === {{ $versionIndex }}" @style(['display: none' => $activeVersion !== $versionIndex])>
                    @foreach ($variant as $message)
                        @include('assistant.conversation-message')
                    @endforeach
                </div>
            @endforeach
        </div>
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
                <button type="button" x-ref="attachments" data-error-control="image audio" aria-label="افزودن پیوست" title="افزودن پیوست" aria-controls="assistant-attachment-options"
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
            <ul data-error-summary role="alert" class="assistant-inline-error">
                @foreach ($errors->getMessages() as $field => $messages)
                    @foreach ($messages as $message)<li data-field-error="{{ $field }}">{{ $message }}</li>@endforeach
                @endforeach
            </ul>
        @endif
    </form>
    <p class="text-center text-xs leading-5 text-gray-600">پیوست‌ها خصوصی‌اند و برای پردازش به OpenAI فرستاده می‌شوند.</p>
</div>
