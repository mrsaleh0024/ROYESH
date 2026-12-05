function formatTime(seconds) {
    const minutes = Math.floor(seconds / 60);
    const remainder = Math.floor(seconds % 60);
    return [minutes, remainder].map((value) => String(value).padStart(2, '0')).join(':');
}

export function assistantAudio() {
    return {
        playing: false,
        failed: false,
        position: 0,
        duration: 0,
        formatTime,
        sync() {
            const media = this.$refs.media;
            this.position = media.currentTime || 0;
            this.duration = Number.isFinite(media.duration) ? media.duration : 0;
        },
        async toggle() {
            const media = this.$refs.media;
            if (!media.paused) {
                media.pause();
                return;
            }
            this.failed = false;
            try {
                await media.play();
            } catch {
                this.failed = true;
            }
        },
    };
}

export function greenhousePicker(query, endpoint) {
    let timer;
    let request;
    return {
        query,
        matches: [],
        status: '',
        init() { this.search(); },
        search() {
            clearTimeout(timer);
            request?.abort();
            this.matches = [];
            this.status = '';
            const term = this.query.trim();
            if (!term) return;
            timer = setTimeout(async () => {
                const current = new AbortController();
                request = current;
                this.status = 'در حال جست‌وجو…';
                try {
                    const response = await fetch(`${endpoint}?q=${encodeURIComponent(term)}`, {
                        signal: current.signal, headers: { Accept: 'application/json' },
                    });
                    if (!response.ok) throw new Error();
                    const matches = await response.json();
                    if (current.signal.aborted) return;
                    this.matches = matches;
                    this.status = matches.length ? '' : 'گلخانه‌ای پیدا نشد.';
                } catch {
                    if (!current.signal.aborted) this.status = 'جست‌وجو انجام نشد. دوباره تلاش کنید.';
                }
            }, 220);
        },
        clear() { this.query = ''; this.search(); },
        destroy() { clearTimeout(timer); request?.abort(); },
    };
}

export default (cancelEndpoint, unavailable) => ({
    supported: Boolean(navigator.mediaDevices?.getUserMedia && window.MediaRecorder && window.DataTransfer),
    recording: false,
    recordingTime: '00:00',
    canCancel: Boolean(cancelEndpoint),
    opening: false,
    sending: false,
    cancelling: false,
    unavailable,
    image: null,
    audio: null,
    notice: '',
    noticeIsError: false,
    attachmentsOpen: false,
    resizeText() {
        const input = this.$refs.text;
        input.style.height = '0';
        input.style.height = input.value ? `${input.scrollHeight}px` : '';
    },
    enter(event) {
        if (event.shiftKey || event.isComposing || event.keyCode === 229) return;
        event.preventDefault();
        if (!event.repeat) event.currentTarget.form.requestSubmit();
    },
    attach(kind, file) {
        this.remove(kind, false);
        if (!file) return;
        const limit = kind === 'image' ? 5 : 20;
        if (!file.size || file.size > limit * 1024 * 1024) {
            this.remove(kind);
            this.noticeIsError = true;
            this.notice = kind === 'image' ? 'تصویر باید بین ۱ بایت و ۵ مگابایت باشد.' : 'فایل صوتی باید بین ۱ بایت و ۲۰ مگابایت باشد.';
            return;
        }
        this.notice = '';
        this.noticeIsError = false;
        this[kind] = { name: file.name, url: URL.createObjectURL(file) };
    },
    remove(kind, clearInput = true) {
        if (this[kind]) URL.revokeObjectURL(this[kind].url);
        this[kind] = null;
        if (clearInput) this.$refs[kind].value = '';
    },
    async send(form) {
        if (this.sending || this.recording || this.opening || this.unavailable) return;
        if (!this.$refs.text.value.trim() && !this.image && !this.audio) {
            this.noticeIsError = true;
            this.notice = 'متن بنویسید یا یک فایل پیوست کنید.';
            this.$refs.text.focus();
            return;
        }
        const data = new FormData(form);
        const request = new AbortController();
        this.sendRequest = request;
        this.sending = true;
        this.attachmentsOpen = false;
        this.noticeIsError = false;
        this.notice = 'در حال ارسال و پردازش پیام…';
        try {
            const response = await fetch(form.action, { method: 'POST', body: data, signal: request.signal, headers: { Accept: 'application/json', 'X-Assistant-Fragment': '1' } });
            if (response.status === 422) {
                this.noticeIsError = true;
                this.notice = Object.values((await response.json()).errors ?? {}).flat()[0] ?? 'پیام یا پیوست را بررسی کنید.';
                this.sending = false;
                return;
            }
            if (!response.ok) throw new Error();
            if (!this.cancelling && !request.signal.aborted) this.$dispatch('assistant-response', response);
        } catch {
            if (!request.signal.aborted && !this.cancelling) {
                this.noticeIsError = true;
                this.notice = 'ارسال انجام نشد. دوباره تلاش کنید.';
                this.sending = false;
            }
        }
    },
    async cancel(form) {
        this.cancelling = true;
        const { request_id, _token, parent_message_id } = form.elements;
        const body = new URLSearchParams({ request_id: request_id.value, _token: _token.value });
        if (parent_message_id.value) body.set('parent_message_id', parent_message_id.value);
        try {
            const response = await fetch(cancelEndpoint, { method: 'POST', body, headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error();
            this.sendRequest?.abort();
            this.$dispatch('assistant-reload', response.headers.get('X-Assistant-Turn'));
        } catch {
            this.noticeIsError = true;
            this.notice = 'لغو ارسال انجام نشد. دوباره تلاش کنید.';
            this.cancelling = false;
        }
    },
    hold(event) {
        if (event.button !== 0 || this.opening || this.recording || this.sending || this.unavailable) return;
        event.currentTarget.setPointerCapture(event.pointerId);
        this.startRecording();
    },
    release(discard = false) {
        this.held = false;
        this.stopRecording?.(discard);
    },
    async startRecording() {
        if (this.opening || this.recording || this.sending || this.unavailable) return;

        this.held = true;
        this.opening = true;
        this.notice = '';
        this.noticeIsError = false;
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            if (!this.held) {
                stream.getTracks().forEach((track) => track.stop());
                this.notice = 'میکروفون آماده است. برای ضبط، دکمه را نگه دارید.';
                return;
            }
            const type = ['audio/webm', 'audio/mp4'].find((format) => MediaRecorder.isTypeSupported(format));
            if (!type) {
                throw new Error('Unsupported recording format');
            }
            const recorder = new MediaRecorder(stream, { mimeType: type });
            let discarded = false;
            const chunks = [];
            recorder.addEventListener('dataavailable', (event) => {
                if (event.data.size) chunks.push(event.data);
            });
            recorder.addEventListener('stop', () => {
                stream.getTracks().forEach((track) => track.stop());
                clearInterval(clock);
                this.recording = false;
                if (discarded) {
                    this.notice = 'ضبط لغو شد.';
                    return;
                }
                const file = new File(chunks, type.endsWith('mp4') ? 'voice.m4a' : 'voice.webm', { type });
                if (file.size && file.size <= 20 * 1024 * 1024) {
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    this.$refs.audio.files = transfer.files;
                    this.attach('audio', file);
                    this.notice = 'ویس به پیام پیوست شد.';
                } else {
                    this.noticeIsError = true;
                    this.notice = 'فایل ضبط‌شده خالی است یا از ۲۰ مگابایت بیشتر است.';
                }
            }, { once: true });
            recorder.start();
            const started = performance.now();
            this.recordingTime = '00:00';
            const clock = setInterval(() => {
                this.recordingTime = formatTime((performance.now() - started) / 1000);
            }, 250);
            const timer = setTimeout(() => this.stopRecording?.(), 180000);
            this.stopRecording = (discard = false) => {
                discarded ||= discard;
                clearTimeout(timer);
                if (recorder.state !== 'inactive') recorder.stop();
            };
            this.recording = true;
            this.notice = 'در حال ضبط…';
        } catch {
            stream?.getTracks().forEach((track) => track.stop());
            this.noticeIsError = true;
            this.notice = 'ضبط صدا در دسترس نیست. می‌توانید فایل صوتی پیوست کنید.';
        } finally {
            this.opening = false;
        }
    },
    destroy() {
        this.release(true);
        this.sendRequest?.abort();
        for (const item of [this.image, this.audio]) {
            if (item) URL.revokeObjectURL(item.url);
        }
    },
});
