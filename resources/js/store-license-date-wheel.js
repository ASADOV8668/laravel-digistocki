import Alpine from 'alpinejs';

const months = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور',
    'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
const digits = value => String(value).replace(/[0-9]/g, digit => '۰۱۲۳۴۵۶۷۸۹'[Number(digit)]);
const calendar = new Intl.DateTimeFormat('en-US-u-ca-persian', {
    timeZone: 'UTC', year: 'numeric', month: 'numeric', day: 'numeric',
});
const yearStart = year => {
    for (let day = 18; day <= 23; day++) {
        const date = new Date(Date.UTC(year + 621, 2, day));
        const parts = Object.fromEntries(calendar.formatToParts(date).map(part => [part.type, part.value]));
        if (Number(parts.year) === year && Number(parts.month) === 1 && Number(parts.day) === 1) return +date;
    }
    return null;
};
const yearLengths = new Map();
const daysInMonth = (year, month) => {
    if (month <= 6) return 31;
    if (month <= 11) return 30;
    if (!yearLengths.has(year)) {
        const start = yearStart(year);
        const next = yearStart(year + 1);
        yearLengths.set(year, start !== null && next !== null ? Math.round((next - start) / 86400000) - 336 : 29);
    }
    return yearLengths.get(year);
};
const range = (start, end) => Array.from({ length: Math.max(0, end - start + 1) }, (_, index) => start + index);

Alpine.data('storeLicenseDateWheel', () => ({
    ready: false,
    selection: { year: 0, month: 0, day: 0 },
    committed: { year: 0, month: 0, day: 0 },
    today: { year: 0, month: 0, day: 0 },
    years: [],
    positioning: false,
    columns: [{ key: 'day', label: 'روز' }, { key: 'month', label: 'ماه' }, { key: 'year', label: 'سال' }],
    init() {
        const [year, month, day] = this.$el.dataset.today.split('/').map(Number);
        this.today = { year, month, day };
        const fields = this.$refs.fields.querySelectorAll('select');
        const values = Object.fromEntries([...fields].map(field => [field.name.split('_').at(-1), Number(field.value)]));
        this.committed = { year: values.year || year, month: values.month || month, day: values.day || day };
        this.selection = { ...this.committed };
        this.years = [...this.$refs.fields.querySelector('[name$="_year"]').options]
            .map(option => Number(option.value)).filter(Boolean);
        this.ready = true;
    },
    get displayDate() {
        const { year, month, day } = this.committed;
        return digits(`${day} ${months[month - 1] || ''} ${year}`);
    },
    options(key) {
        const { year, month } = this.selection;
        if (key === 'year') return this.years.map(value => ({ value, label: digits(value) }));
        const minMonth = year === this.today.year ? this.today.month : 1;
        if (key === 'month') return range(minMonth, 12).map(value => ({ value, label: months[value - 1] }));
        const minDay = year === this.today.year && month === this.today.month ? this.today.day : 1;
        return range(minDay, daysInMonth(year, month)).map(value => ({ value, label: digits(value) }));
    },
    normalize() {
        if (this.selection.year < this.today.year) this.selection.year = this.today.year;
        if (this.selection.year === this.today.year) this.selection.month = Math.max(this.today.month, this.selection.month);
        const minDay = this.selection.year === this.today.year && this.selection.month === this.today.month ? this.today.day : 1;
        this.selection.day = Math.min(daysInMonth(this.selection.year, this.selection.month), Math.max(minDay, this.selection.day));
    },
    open() {
        this.selection = { ...this.committed };
        this.normalize();
        this.$refs.dialog.showModal();
        this.position();
    },
    position(except = '') {
        this.positioning = true;
        this.$nextTick(() => {
            this.$refs.dialog.querySelectorAll('[data-column]').forEach(column => {
                const key = column.dataset.column;
                if (key === except) return;
                const index = this.options(key).findIndex(option => option.value === this.selection[key]);
                column.scrollTop = Math.max(0, index) * 40;
            });
            this.positioning = false;
        });
    },
    choose(key, value) {
        this.selection[key] = value;
        this.normalize();
        this.position();
    },
    step(key, amount) {
        const options = this.options(key);
        const index = options.findIndex(option => option.value === this.selection[key]);
        const next = options[Math.max(0, Math.min(options.length - 1, index + amount))];
        if (next) this.choose(key, next.value);
    },
    onScroll(key, column) {
        if (this.positioning || !this.$refs.dialog.open) return;
        const options = this.options(key);
        const option = options[Math.round(column.scrollTop / 40)];
        if (!option || this.selection[key] === option.value) return;
        this.selection[key] = option.value;
        this.normalize();
        if (key !== 'day') this.position(key);
    },
    save() {
        this.normalize();
        this.committed = { ...this.selection };
        for (const key of ['year', 'month', 'day']) {
            const field = this.$refs.fields.querySelector(`[name$="_${key}"]`);
            field.value = String(this.committed[key]);
            field.dispatchEvent(new Event('change', { bubbles: true }));
        }
        this.$refs.dialog.close();
    },
}));
