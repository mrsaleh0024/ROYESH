@php
    $messageText = $message->content['display_text'] ?? $message->content['text'] ?? '';
    $displayVersions = [...($message->content['display_versions'] ?? []), $messageText];
    $transcript = $message->content['reviewed_transcript'] ?? $message->content['transcript'] ?? '';
    $cancelled = !empty($message->content['cancelled']);
    $hasReply = $message->role === 'user' && count($variant) > 1;
@endphp
<article id="message-{{ $message->id }}" x-data="{ editing: false, copied: '', displayVersions: @js($displayVersions), displayIndex: {{ count($displayVersions) - 1 }}, finishEdit() { this.$refs.edit.form.reset(); this.editing = false; this.$nextTick(() => this.$refs.editButton.focus()); } }" class="min-w-0 max-w-[92%] scroll-mt-8 text-sm leading-7 sm:max-w-[82%] {{ $message->role === 'user' ? 'assistant-message-outgoing me-auto' : 'assistant-message-incoming ms-auto '.(!empty($message->content['draft']) ? 'w-full' : '') }}">
    <div class="assistant-message px-4 py-2">
        <h2 class="{{ $message->role === 'user' ? 'sr-only' : 'flex items-center gap-2 font-semibold text-green-950' }}">
            @if($message->role === 'assistant') <x-line-icon name="bot" class="!size-4" /> @endif
            {{ $message->role === 'user' ? 'شما' : 'دستیار هوکارو' }}
        </h2>
        @if($cancelled)
            <p class="mt-1 text-gray-600">ارسال لغو شد.</p>
        @endif
        <p x-show="!editing" class="mt-2 whitespace-pre-wrap break-words" @if(count($displayVersions) > 1) x-text="displayVersions[displayIndex]" @endif>{{ $messageText }}</p>
        @if(isset($message->content['image']))
            <img src="{{ route('assistant.conversations.media', [$conversation, $message->id, 'image']) }}" loading="lazy" alt="تصویر پیوست پیام" class="mt-3 max-h-64 max-w-full rounded-lg object-contain" />
        @endif
        @if(isset($message->content['audio']))
            <x-assistant-audio :src="route('assistant.conversations.media', [$conversation, $message->id, 'audio'])" class="mt-3" />
            @if(isset($message->content['reviewed_transcript']))
                <p x-show="!editing" class="mt-2 whitespace-pre-wrap break-words">{{ $message->content['reviewed_transcript'] }}</p>
            @elseif(!$cancelled && !$unavailableGreenhouse)
                <form method="POST" action="{{ route('assistant.conversations.review', [$conversation, $message->id]) }}" x-show="!editing" class="mt-3 grid gap-2">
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
        <form id="edit-message-{{ $message->id }}" x-cloak x-show="editing" @keydown.escape.stop.prevent="finishEdit()" method="POST"
            action="{{ route('assistant.conversations.edit', [$conversation, $message->id]) }}" class="assistant-inline-editor mt-2 grid gap-2">
            @csrf
            <input type="hidden" name="context" value="{{ $pageContext }}" />
            <input type="hidden" name="request_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}" />
            <x-input-label :for="'edit-text-'.$message->id" :value="$message->role === 'user' ? 'متن اصلاح‌شدهٔ پیام' : 'متن نمایشی این پاسخ'" />
            <textarea id="edit-text-{{ $message->id }}" x-ref="edit" name="text" rows="2" maxlength="8000" class="assistant-edit-textarea">{{ $messageText }}</textarea>
            @if(isset($message->content['audio']))
                <x-input-label :for="'edit-transcript-'.$message->id" value="متن ویس" />
                <textarea id="edit-transcript-{{ $message->id }}" name="transcript" rows="2" maxlength="8000" class="assistant-edit-textarea">{{ $transcript }}</textarea>
            @endif
            <div class="flex justify-end">
                <button type="button" class="assistant-icon-button assistant-message-action" @click="finishEdit()" aria-label="انصراف از ویرایش" title="انصراف از ویرایش"><x-assistant-icon name="close" /></button>
                <button class="assistant-icon-button assistant-message-action assistant-edit-save" aria-label="ذخیرهٔ ویرایش" title="ذخیرهٔ ویرایش"><x-assistant-icon name="check" /></button>
            </div>
        </form>
    </div>
    <div x-show="!editing" class="assistant-message-tools flex w-fit max-w-full flex-wrap items-center text-xs text-gray-700">
        @if(filled($messageText) || filled($transcript))
            <button type="button" class="assistant-icon-button assistant-message-action" aria-label="کپی پیام" title="کپی پیام"
                @click="Promise.resolve().then(() => navigator.clipboard.writeText([displayVersions[displayIndex], @js($transcript)].filter(Boolean).join('\n'))).then(() => copied = 'کپی شد').catch(() => copied = 'کپی انجام نشد')"><x-assistant-icon name="copy" /></button>
        @endif
        @if(!$unavailableGreenhouse && ($message->role === 'user' ? $revisionCounts[$revisionRoots[$message->id]] <= $maxEdits : count($displayVersions) <= $maxEdits) && (filled($messageText) || isset($message->content['audio']) || isset($message->content['image'])))
            <button type="button" class="assistant-icon-button assistant-message-action" aria-label="ویرایش پیام" title="ویرایش پیام" :aria-expanded="editing"
                x-ref="editButton" aria-controls="edit-message-{{ $message->id }}" @click="editing = true; $refs.edit.value = displayVersions[displayIndex]; $nextTick(() => $refs.edit.focus())"><x-assistant-icon name="edit" /></button>
        @endif
        @if($message->role === 'user' && !$hasReply && !$cancelled && !$unavailableGreenhouse)
            @if(!isset($message->content['audio']) || !filled($transcript) || isset($message->content['reviewed_transcript']))
                <form method="POST" action="{{ route('assistant.conversations.retry', [$conversation, $message->id]) }}">
                    @csrf
                    <input type="hidden" name="context" value="{{ $pageContext }}" />
                    <button class="assistant-icon-button assistant-message-action" aria-label="تلاش دوباره" title="تلاش دوباره"><x-assistant-icon name="retry" /></button>
                </form>
            @endif
            <form method="POST" action="{{ route('assistant.conversations.cancel', $conversation) }}">
                @csrf
                <input type="hidden" name="request_id" value="{{ $message->request_id }}" />
                <input type="hidden" name="context" value="{{ $pageContext }}" />
                <button class="assistant-icon-button assistant-message-action" aria-label="لغو ارسال" title="لغو ارسال"><x-assistant-icon name="stop" /></button>
            </form>
        @endif
        @if($message->role === 'user' && $versionCount > 1)
            <div dir="ltr" class="assistant-message-versions inline-flex items-center" aria-label="نسخه‌های پیام">
                @if($versionIndex > 0)
                    <a class="assistant-icon-button assistant-message-action" data-chat-link href="{{ request()->fullUrlWithQuery(['branch' => $turn[$versionIndex - 1][0]->id, 'turn_message' => $turn[$versionIndex - 1][0]->id]) }}#message-{{ $turn[$versionIndex - 1][0]->id }}" aria-label="نسخهٔ قبلی" title="نسخهٔ قبلی"><x-assistant-icon name="previous" /></a>
                @else
                    <button type="button" class="assistant-icon-button assistant-message-action" aria-label="نسخهٔ قبلی" disabled><x-assistant-icon name="previous" /></button>
                @endif
                <bdi class="px-0.5 tabular-nums" aria-live="polite">{{ $versionIndex + 1 }} / {{ $versionCount }}</bdi>
                @if($versionIndex < $versionCount - 1)
                    <a class="assistant-icon-button assistant-message-action" data-chat-link href="{{ request()->fullUrlWithQuery(['branch' => $turn[$versionIndex + 1][0]->id, 'turn_message' => $turn[$versionIndex + 1][0]->id]) }}#message-{{ $turn[$versionIndex + 1][0]->id }}" aria-label="نسخهٔ بعدی" title="نسخهٔ بعدی"><x-assistant-icon name="next" /></a>
                @else
                    <button type="button" class="assistant-icon-button assistant-message-action" aria-label="نسخهٔ بعدی" disabled><x-assistant-icon name="next" /></button>
                @endif
            </div>
        @elseif(count($displayVersions) > 1)
            <div dir="ltr" class="assistant-message-versions inline-flex items-center" aria-label="نسخه‌های پاسخ">
                <button type="button" class="assistant-icon-button assistant-message-action" aria-label="نسخهٔ قبلی" title="نسخهٔ قبلی" :disabled="displayIndex === 0" @click="displayIndex--"><x-assistant-icon name="previous" /></button>
                <bdi class="px-0.5 tabular-nums" aria-live="polite" x-text="(displayIndex + 1) + ' / ' + displayVersions.length">{{ count($displayVersions) }} / {{ count($displayVersions) }}</bdi>
                <button type="button" class="assistant-icon-button assistant-message-action" aria-label="نسخهٔ بعدی" title="نسخهٔ بعدی" :disabled="displayIndex === displayVersions.length - 1" @click="displayIndex++"><x-assistant-icon name="next" /></button>
            </div>
        @endif
        <span role="status" x-text="copied"></span>
    </div>
    @if(isset($message->content['results']))
        <p class="mt-3 font-semibold text-green-900">پیش‌نویس تأیید و ثبت شد.</p>
        @foreach($message->links as $link)
            <a href="{{ $link['url'] }}" target="_top" class="mt-2 flex min-h-11 items-center rounded-lg border border-gray-200 px-3 font-semibold text-green-900 hover:bg-green-50">{{ $link['name'] }}</a>
        @endforeach
    @elseif((int) $latestDraft === $message->id && !empty($message->content['draft']))
        @include('assistant.conversation-draft')
    @endif
</article>
