export default () => ({
    supported: Boolean(navigator.mediaDevices?.getUserMedia && window.MediaRecorder && window.DataTransfer),
    recording: false,
    opening: false,
    sending: false,
    notice: '',
    async toggle() {
        if (this.recording) {
            this.stopRecording?.();
            return;
        }

        this.opening = true;
        this.notice = '';
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: true });
            const type = ['audio/webm', 'audio/mp4'].find((format) => MediaRecorder.isTypeSupported(format));
            if (!type) {
                throw new Error('Unsupported recording format');
            }
            const recorder = new MediaRecorder(stream, { mimeType: type });
            const chunks = [];
            recorder.addEventListener('dataavailable', (event) => {
                if (event.data.size) chunks.push(event.data);
            });
            recorder.addEventListener('stop', () => {
                stream.getTracks().forEach((track) => track.stop());
                this.recording = false;
                const file = new File(chunks, type.endsWith('mp4') ? 'voice.m4a' : 'voice.webm', { type });
                if (file.size && file.size <= 20 * 1024 * 1024) {
                    const transfer = new DataTransfer();
                    transfer.items.add(file);
                    this.$refs.audio.files = transfer.files;
                    this.notice = 'ویس به پیام پیوست شد.';
                } else {
                    this.notice = 'فایل ضبط‌شده خالی است یا از ۲۰ مگابایت بیشتر است.';
                }
            }, { once: true });
            const timer = setTimeout(() => this.stopRecording?.(), 180000);
            this.stopRecording = () => {
                clearTimeout(timer);
                if (recorder.state !== 'inactive') recorder.stop();
            };
            recorder.start();
            this.recording = true;
            this.notice = 'در حال ضبط…';
        } catch {
            stream?.getTracks().forEach((track) => track.stop());
            this.notice = 'ضبط صدا در دسترس نیست. می‌توانید فایل صوتی پیوست کنید.';
        } finally {
            this.opening = false;
        }
    },
    destroy() {
        this.stopRecording?.();
    },
});
