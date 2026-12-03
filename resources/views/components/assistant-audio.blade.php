@props(['src' => null, 'alpineSrc' => null])

<div {{ $attributes->class('assistant-audio') }} dir="ltr" x-data="assistantAudio">
    <audio hidden x-ref="media" data-source="{{ $src }}" x-bind:src="{{ $alpineSrc ?? '$el.dataset.source' }}"
        preload="{{ $alpineSrc ? 'metadata' : 'none' }}"
        @play="playing = true" @pause="playing = false" @ended="playing = false"
        @durationchange="sync()" @timeupdate="sync()" @emptied="sync()" x-on:error="failed = true"></audio>
    <button type="button" class="assistant-audio-play" @click="toggle()" :aria-label="playing ? 'مکث صدا' : 'پخش صدا'" aria-label="پخش صدا">
        <span x-show="!playing"><x-assistant-icon name="play" class="!size-4" /></span>
        <span x-cloak x-show="playing"><x-assistant-icon name="pause" class="!size-4" /></span>
    </button>
    <input type="range" min="0" :max="duration || 1" step="0.1" :value="position" :disabled="!duration"
        @input="$refs.media.currentTime = Number($el.value)" aria-label="موقعیت پخش صدا" />
    <bdi class="text-xs tabular-nums" x-text="formatTime(playing || position ? position : duration)">00:00</bdi>
    <p x-cloak x-show="failed" class="col-span-full text-end text-xs text-red-800" role="status">پخش فایل صوتی انجام نشد.</p>
</div>
