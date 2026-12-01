export default function assistantHealth() {
    return {
        recovered: false,
        latestRecovery: undefined,
        timer: null,
        endpoint: '',

        init() {
            this.endpoint = this.$root.dataset.healthUrl;
            this.check();
            this.timer = window.setInterval(() => this.check(), 60_000);
        },

        destroy() {
            window.clearInterval(this.timer);
        },

        async check() {
            if (document.hidden && this.latestRecovery !== undefined) return;

            try {
                const response = await fetch(this.endpoint, { headers: { Accept: 'application/json' }, cache: 'no-store' });
                if (!response.ok) return;

                const result = await response.json();
                if (this.latestRecovery !== undefined && result.latest_recovery
                    && (!this.latestRecovery || result.latest_recovery > this.latestRecovery)) {
                    this.recovered = true;
                }
                this.latestRecovery = result.latest_recovery;
            } catch {
                // A temporarily unreachable panel can check again on the next interval.
            }
        },
    };
}
