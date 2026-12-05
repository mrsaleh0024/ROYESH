const calendar = new Intl.DateTimeFormat('en-u-ca-persian', {
    timeZone: 'UTC', year: 'numeric', month: 'numeric', day: 'numeric',
});
const digits = new Intl.NumberFormat('fa-IR', { useGrouping: false });
const months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
    'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
const dayMs = 86400000;

function parts(date) {
    return Object.fromEntries(calendar.formatToParts(date)
        .filter(({ type }) => ['year', 'month', 'day'].includes(type))
        .map(({ type, value }) => [type, Number(value)]));
}

function key({ year, month, day }) {
    return [year, String(month).padStart(2, '0'), String(day).padStart(2, '0')].join('/');
}

function monthStart(year, month) {
    const anchor = Date.UTC(year + 621, month + 1, 25);
    return anchor - (parts(anchor).day - 1) * dayMs;
}

export default (value, today, minimum, maximum) => ({
    value, today, minimum, maximum, year: 0, month: 0, days: [],
    get title() { return months[this.month - 1] + ' ' + digits.format(this.year); },
    get display() {
        if (!this.value) return 'انتخاب تاریخ';
        const [year, month, day] = this.value.split('/').map(Number);
        return [digits.format(day), months[month - 1], digits.format(year)].join(' ');
    },
    open() {
        const date = /^\d{4}\/\d{2}\/\d{2}$/.test(this.value) ? this.value : this.today;
        [this.year, this.month] = date.split('/').map(Number);
        this.draw();
        this.$refs.dialog.showModal();
        this.$nextTick(() => this.$refs.dialog.querySelector('[aria-pressed="true"]:not(:disabled), [data-today]:not(:disabled)')?.focus());
    },
    draw() {
        const start = monthStart(this.year, this.month);
        const offset = (new Date(start).getUTCDay() + 1) % 7;
        const days = Array.from({ length: offset }, (_, index) => ({ id: 'empty-' + index }));
        for (let date = start; ; date += dayMs) {
            const current = parts(date);
            if (current.month !== this.month) break;
            const id = key(current);
            days.push({
                id, label: digits.format(current.day),
                disabled: Boolean((this.minimum && id < this.minimum) || (this.maximum && id > this.maximum)),
            });
        }
        this.days = days;
    },
    changeMonth(delta) {
        const index = this.year * 12 + this.month - 1 + delta;
        this.year = Math.floor(index / 12);
        this.month = index % 12 + 1;
        this.draw();
    },
    choose(value) {
        this.value = value;
        this.$root.querySelector('[data-error-control]').dispatchEvent(new Event('change', { bubbles: true }));
        this.$refs.dialog.close();
    },
});
