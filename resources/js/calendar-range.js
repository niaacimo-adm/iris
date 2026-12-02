// Date range picker for the event form: one field, one calendar, click the first day then the last day.
// It reads and writes the two existing inputs (#cal-start / #cal-end), so the rest of the form does not change.
import '../css/calendar-range.css';

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const pad = (n) => String(n).padStart(2, '0');
const key = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const day = (y, m, d) => new Date(y, m, d);
const label = (d) => `${d.getDate()} ${SHORT[d.getMonth()]} ${d.getFullYear()}`;
const parse = (v) => (v && /^\d{4}-\d{2}-\d{2}/.test(v) ? day(+v.slice(0, 4), +v.slice(5, 7) - 1, +v.slice(8, 10)) : null);
const timeOf = (v, fallback) => (v && v.length >= 16 ? v.slice(11, 16) : fallback);

function isoWeek(d) {
    const t = new Date(Date.UTC(d.getFullYear(), d.getMonth(), d.getDate()));
    const n = t.getUTCDay() || 7;

    t.setUTCDate(t.getUTCDate() + 4 - n);

    return Math.ceil(((t - new Date(Date.UTC(t.getUTCFullYear(), 0, 1))) / 86400000 + 1) / 7);
}

export function createRangePicker({ startInput, endInput, allDayBox, root }) {
    if (!root) {
        return { refresh() {} };
    }

    const $ = (sel) => root.querySelector(sel);
    const field = $('[data-rp-field]');
    const panel = $('[data-rp-panel]');
    const grid = $('[data-rp-grid]');
    const title = $('[data-rp-title]');
    const count = $('[data-rp-count]');
    const startTime = $('[data-rp-start-time]');
    const endTime = $('[data-rp-end-time]');
    const timeRow = $('[data-rp-times]');
    const apply = $('[data-rp-apply]');
    const hint = $('[data-rp-hint]');

    let from = null;
    let to = null;
    let hover = null;
    let view = new Date();

    const allDay = () => allDayBox.checked;

    /** show what the form currently holds */
    function refresh() {
        const s = parse(startInput.value);
        const e = parse(endInput.value) ?? s;

        $('[data-rp-from]').textContent = s ? label(s) : 'Start date';
        $('[data-rp-to]').textContent = e ? label(e) : 'End date';
        $('[data-rp-to]').classList.toggle('rp-muted', !s || !e);
        $('[data-rp-from]').classList.toggle('rp-muted', !s);

        const st = timeOf(startInput.value, '');
        const et = timeOf(endInput.value, '');

        $('[data-rp-times-text]').textContent = allDay() || !s ? '' : `${st || '08:00'} - ${et || '17:00'}`;
    }

    function open() {
        const s = parse(startInput.value);
        const e = parse(endInput.value) ?? s;

        from = s;
        to = e && s && key(e) !== key(s) ? e : null;
        hover = null;
        view = s ? day(s.getFullYear(), s.getMonth(), 1) : day(new Date().getFullYear(), new Date().getMonth(), 1);
        startTime.value = timeOf(startInput.value, '08:00');
        endTime.value = timeOf(endInput.value, '17:00');
        timeRow.hidden = allDay();
        panel.hidden = false;
        field.setAttribute('aria-expanded', 'true');
        draw();
    }

    function close() {
        panel.hidden = true;
        field.setAttribute('aria-expanded', 'false');
    }

    function range() {
        const a = from;
        const b = to ?? (from && hover && key(hover) !== key(from) ? hover : null);

        if (!a) return [null, null];
        if (!b) return [a, a];

        return a <= b ? [a, b] : [b, a];
    }

    function problem() {
        if (!from) return 'Pick the first day.';

        const [a, b] = range();

        if (!allDay() && key(a) === key(b) && endTime.value && startTime.value && endTime.value < startTime.value) {
            return 'The end time is earlier than the start time.';
        }

        return '';
    }

    function draw() {
        title.textContent = `${MONTHS[view.getMonth()]} ${view.getFullYear()}`;

        const first = day(view.getFullYear(), view.getMonth(), 1);
        const offset = (first.getDay() + 6) % 7; // Monday first
        const [a, b] = range();
        const today = key(new Date());
        let html = '';

        for (let r = 0; r < 6; r += 1) {
            const monday = day(first.getFullYear(), first.getMonth(), 1 - offset + r * 7);

            html += `<div class="rp-week">${isoWeek(day(monday.getFullYear(), monday.getMonth(), monday.getDate() + 3))}</div>`;

            for (let c = 0; c < 7; c += 1) {
                const d = day(monday.getFullYear(), monday.getMonth(), monday.getDate() + c);
                const k = key(d);
                const isA = a && k === key(a);
                const isB = b && k === key(b);
                const mid = a && b && d > a && d < b;
                const cls = [
                    'rp-cell',
                    mid ? 'rp-in' : '',
                    isA && b && key(a) !== key(b) ? 'rp-first' : '',
                    isB && a && key(a) !== key(b) ? 'rp-last' : '',
                ].filter(Boolean).join(' ');
                const dayCls = ['rp-day', d.getMonth() !== view.getMonth() ? 'rp-out' : '', isA || isB ? 'rp-edge' : '', k === today ? 'rp-today' : ''].filter(Boolean).join(' ');

                html += `<div class="${cls}"><button type="button" class="${dayCls}" data-d="${k}">${d.getDate()}</button></div>`;
            }
        }

        grid.innerHTML = html;

        const n = a && b ? Math.round((b - a) / 86400000) + 1 : 0;
        const msg = problem();

        count.textContent = n ? `${n} day${n === 1 ? '' : 's'}` : '';
        hint.textContent = msg;
        apply.disabled = msg !== '';
    }

    field.addEventListener('click', () => (panel.hidden ? open() : close()));

    $('[data-rp-prev]').addEventListener('click', () => { view = day(view.getFullYear(), view.getMonth() - 1, 1); draw(); });
    $('[data-rp-next]').addEventListener('click', () => { view = day(view.getFullYear(), view.getMonth() + 1, 1); draw(); });

    grid.addEventListener('click', (event) => {
        const btn = event.target.closest('[data-d]');

        if (!btn) return;

        const d = parse(btn.dataset.d);

        if (!from || to) {
            from = d;
            to = null;
        } else if (d < from) {
            to = from;
            from = d;
        } else {
            to = d;
        }

        hover = null;
        draw();
    });

    grid.addEventListener('mouseover', (event) => {
        const btn = event.target.closest('[data-d]');

        if (!btn || !from || to) return;

        // redrawing replaces the buttons, which fires mouseover again, so only redraw when the day changed
        if (hover && key(hover) === btn.dataset.d) return;

        hover = parse(btn.dataset.d);
        draw();
    });

    [startTime, endTime].forEach((i) => i.addEventListener('input', draw));
    $('[data-rp-cancel]').addEventListener('click', close);

    apply.addEventListener('click', () => {
        const [a, b] = range();

        if (!a || problem()) return;

        if (allDay()) {
            startInput.value = key(a);
            endInput.value = key(b);
        } else {
            startInput.value = `${key(a)}T${startTime.value || '08:00'}`;
            endInput.value = `${key(b)}T${endTime.value || '17:00'}`;
        }

        close();
        refresh();
    });

    // closing the form modal should not leave the panel open for next time
    allDayBox.addEventListener('change', () => { timeRow.hidden = allDay(); refresh(); if (!panel.hidden) draw(); });

    return {
        refresh() {
            close();
            refresh();
        },
    };
}
