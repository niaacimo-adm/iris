// Calendar module: month / week / list views (FullCalendar), details popup, create / edit / drag to reschedule.
// FullCalendar is loaded on demand, so the other pages do not pay for it.
import '../css/calendar.css';
import './calendar-attendance';
import { createRangePicker } from './calendar-range';
import {
    bindModalClose, closeModal, confirmRequest, csrf, esc, markInvalid, openModal,
    sendJson, showErrors, showRequestError, toast,
} from './ia-swal';

const pad = (n) => String(n).padStart(2, '0');
const fmtDate = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
const fmtDateTime = (d) => `${fmtDate(d)}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
const addDays = (d, n) => new Date(d.getFullYear(), d.getMonth(), d.getDate() + n, d.getHours(), d.getMinutes());

const svg = (inner) =>
    `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${inner}</svg>`;

// small outline icons for the event pills
const ICONS = {
    event: svg('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>'),
    seminar: svg('<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M12 16v4M8 20h8"/>'),
    note: svg('<path d="M5 3h10l4 4v14H5z"/><path d="M14 3v5h5M8 13h8M8 17h5"/>'),
    training: svg('<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5"/><path d="M16 5.5a3 3 0 0 1 0 5.5M18 15c2 .7 3 2.3 3 5"/>'),
};

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

const fileSize = (bytes) => (bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);

function rangeLabel(event) {
    const dateOpts = { weekday: 'short', month: 'short', day: 'numeric', year: 'numeric' };
    const timeOpts = { hour: 'numeric', minute: '2-digit' };
    const start = event.start;

    if (event.allDay) {
        const last = event.end ? addDays(event.end, -1) : start;

        return fmtDate(last) === fmtDate(start)
            ? start.toLocaleDateString(undefined, dateOpts)
            : `${start.toLocaleDateString(undefined, dateOpts)} to ${last.toLocaleDateString(undefined, dateOpts)}`;
    }

    const end = event.end;

    if (!end) {
        return `${start.toLocaleDateString(undefined, dateOpts)}, ${start.toLocaleTimeString(undefined, timeOpts)}`;
    }

    return fmtDate(start) === fmtDate(end)
        ? `${start.toLocaleDateString(undefined, dateOpts)}, ${start.toLocaleTimeString(undefined, timeOpts)} to ${end.toLocaleTimeString(undefined, timeOpts)}`
        : `${start.toLocaleDateString(undefined, dateOpts)} ${start.toLocaleTimeString(undefined, timeOpts)} to ${end.toLocaleDateString(undefined, dateOpts)} ${end.toLocaleTimeString(undefined, timeOpts)}`;
}

async function initCalendar() {
    const el = document.getElementById('calendar');

    if (!el || el.dataset.ready) {
        return;
    }

    el.dataset.ready = '1';

    const cfg = JSON.parse(document.getElementById('calendar-config').textContent);
    const viewModal = document.getElementById('cal-view-modal');
    const formModal = document.getElementById('cal-form-modal');
    const form = document.getElementById('cal-form');
    const typeColor = Object.fromEntries(cfg.types.map((t) => [t.key, t.color]));

    let calendar = null;
    let viewing = null; // the FullCalendar event shown in the details popup
    let editing = null; // the FullCalendar event being edited (null = new)

    const [{ Calendar }, dayGrid, timeGrid, list, interaction] = await Promise.all([
        import('@fullcalendar/core'),
        import('@fullcalendar/daygrid'),
        import('@fullcalendar/timegrid'),
        import('@fullcalendar/list'),
        import('@fullcalendar/interaction'),
    ]);

    /* ------------------------------------------------------------ filters + feed */

    const selectedTypes = () => [...document.querySelectorAll('[data-cal-type]:checked')].map((c) => c.value);

    async function loadEvents(info, success, failure) {
        const types = selectedTypes();

        if (types.length === 0) {
            success([]);

            return;
        }

        const params = new URLSearchParams({ start: info.startStr, end: info.endStr });
        types.forEach((t) => params.append('types[]', t));

        const status = document.getElementById('cal-status').value;
        const q = document.getElementById('cal-search').value.trim();

        if (status) params.set('status', status);
        if (q) params.set('q', q);

        try {
            const response = await fetch(`${cfg.feedUrl}?${params}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                const body = await response.json().catch(() => ({}));
                const reason =
                    response.status === 403 ? 'You do not have the calendar.view permission.'
                    : response.status === 404 ? 'The calendar feed route was not found. Check the routes were added to routes/web.php.'
                    : response.status === 419 ? 'Your session expired. Refresh the page.'
                    : response.status === 422 ? Object.values(body.errors ?? {}).flat().join(' ') || 'The request was not valid.'
                    : response.status >= 500 ? `Server error. Check storage/logs/laravel.log${body.message ? ` (${body.message})` : ''}. Did the calendar tables get created?`
                    : body.message || 'Unexpected response.';

                console.error('Calendar feed failed', response.status, body);
                failure(new Error(reason));
                toast('error', `Could not load the events (HTTP ${response.status}). ${reason}`);

                return;
            }

            success(await response.json());
        } catch (error) {
            console.error('Calendar feed failed', error);
            failure(error);
            toast('error', 'Could not reach the server. Check your connection and try again.');
        }
    }

    /* ------------------------------------------------------------ toolbar, density, mini calendar */

    const titleEl = document.getElementById('cal-title');
    const miniEl = document.getElementById('cal-mini');
    let miniMonth = new Date();

    miniMonth.setDate(1);

    document.querySelectorAll('[data-cal-view]').forEach((button) =>
        button.addEventListener('click', () => calendar.changeView(button.dataset.calView)));
    document.getElementById('cal-prev').addEventListener('click', () => calendar.prev());
    document.getElementById('cal-next').addEventListener('click', () => calendar.next());
    document.getElementById('cal-today').addEventListener('click', () => calendar.today());

    // Comfort = full pills, Compact = icon chips (handy when a day has many events)
    document.querySelectorAll('[data-cal-density]').forEach((button) =>
        button.addEventListener('click', () => {
            const compact = button.dataset.calDensity === 'compact';

            document.querySelectorAll('[data-cal-density]').forEach((b) => b.classList.toggle('is-active', b === button));
            el.classList.toggle('cal-compact', compact);
            calendar.setOption('dayMaxEvents', compact ? false : 3);
        }));

    function eventDays() {
        const days = new Set();

        calendar?.getEvents().forEach((ev) => {
            const last = ev.allDay && ev.end ? addDays(ev.end, -1) : (ev.end ?? ev.start);

            for (let d = new Date(ev.start.getFullYear(), ev.start.getMonth(), ev.start.getDate()), n = 0; d <= last && n < 62; d = addDays(d, 1), n += 1) {
                days.add(fmtDate(d));
            }
        });

        return days;
    }

    function renderMini() {
        if (!miniEl) {
            return;
        }

        const y = miniMonth.getFullYear();
        const m = miniMonth.getMonth();
        const selected = fmtDate(calendar?.getDate() ?? new Date());
        const today = fmtDate(new Date());
        const withEvents = eventDays();
        const blanks = new Date(y, m, 1).getDay();
        const total = new Date(y, m + 1, 0).getDate();

        let cells = ['S', 'M', 'T', 'W', 'T', 'F', 'S'].map((d) => `<div class="cal-mini-dow">${d}</div>`).join('');
        cells += '<div></div>'.repeat(blanks);

        for (let day = 1; day <= total; day += 1) {
            const key = fmtDate(new Date(y, m, day));
            const cls = ['cal-mini-day', key === today ? 'is-today' : '', key === selected ? 'is-selected' : '', withEvents.has(key) ? 'has-events' : ''].join(' ');

            cells += `<button type="button" class="${cls}" data-mini-date="${key}">${day}</button>`;
        }

        miniEl.innerHTML = `
            <div class="cal-mini-head">
                <button type="button" data-mini-nav="-1" aria-label="Previous month">&lsaquo;</button>
                <span>${MONTHS[m]} ${y}</span>
                <button type="button" data-mini-nav="1" aria-label="Next month">&rsaquo;</button>
            </div>
            <div class="cal-mini-grid">${cells}</div>`;
    }

    miniEl?.addEventListener('click', (event) => {
        const nav = event.target.closest('[data-mini-nav]');
        const day = event.target.closest('[data-mini-date]');

        if (nav) {
            miniMonth = new Date(miniMonth.getFullYear(), miniMonth.getMonth() + Number(nav.dataset.miniNav), 1);
            renderMini();
        } else if (day) {
            const [yy, mm, dd] = day.dataset.miniDate.split('-').map(Number);

            calendar.gotoDate(new Date(yy, mm - 1, dd));
        }
    });

    let searchTimer = null;

    document.querySelectorAll('[data-cal-type]').forEach((box) => box.addEventListener('change', () => calendar.refetchEvents()));
    document.getElementById('cal-status').addEventListener('change', () => calendar.refetchEvents());
    document.getElementById('cal-search').addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => calendar.refetchEvents(), 300);
    });

    /* ------------------------------------------------------------ details popup */

    bindModalClose(viewModal);

    function openView(event) {
        viewing = event;
        const p = event.extendedProps;
        const color = typeColor[p.type] ?? '#16a34a';
        const I = (d) => `<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${d}</svg>`;
        const pin = I('<path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>');
        const bld = I('<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4"/>');
        const mic = I('<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>');
        const ppl = I('<circle cx="9" cy="8" r="3"/><path d="M3 20c0-3 3-5 6-5s6 2 6 5M16 5.5a3 3 0 0 1 0 5.5M18 15c2 .7 3 2.3 3 5"/>');
        const txt = I('<path d="M5 6h14M5 12h14M5 18h9"/>');
        const clip = I('<path d="M21 12l-8.5 8.5a5 5 0 0 1-7-7L14 5a3.5 3.5 0 0 1 5 5l-8.5 8.5a2 2 0 0 1-3-3L15 8"/>');
        const facts = (icon, label, value, tone) => (value ? `<div class="cv-fact"><span class="cv-ic cv-tone-${tone}">${icon}</span><div><div class="cv-label">${label}</div><div class="cv-value">${value}</div></div></div>` : '');

        // length of the event
        const ms = (event.end ?? event.start) - event.start;
        const days = event.allDay ? Math.max(1, Math.round(ms / 86400000)) : 0;
        const hours = Math.round(ms / 360000) / 10;
        const length = event.allDay ? `${days} day${days === 1 ? '' : 's'}` : (ms > 0 ? (hours >= 24 ? `${Math.round(hours / 24 * 10) / 10} days` : `${hours} h`) : '');

        const total = p.attendees_total ?? 0;
        const present = p.attendees_present ?? 0;
        const pct = total ? Math.round((present / total) * 100) : 0;
        const attendance = p.attendance_url && p.type !== 'note'
            ? `<div class="cv-attend">
                    <div class="cv-attend-top"><strong>Attendance</strong><span>${total ? `${present} of ${total} present` : 'No list yet'}</span></div>
                    <div class="cv-bar"><span style="width:${pct}%"></span></div>
                    <a class="cv-attend-link" href="${esc(p.attendance_url)}">Open attendance sheet &rarr;</a>
                </div>`
            : '';

        const participants = [
            p.expected_participants !== null ? `${p.expected_participants} expected` : '',
            p.actual_participants !== null ? `${p.actual_participants} attended` : '',
        ].filter(Boolean).join(' · ');

        const SHOWN = 3;
        const ias = p.ias.length
            ? `<div class="cv-section"><div class="cv-section-title">Target IAs <span>${p.ias.length}</span></div>
                <div class="cv-ias">${p.ias.map((n, i) => `<span class="cv-ia ${i >= SHOWN ? 'is-extra' : ''}" ${i >= SHOWN ? 'hidden' : ''}>${esc(n)}</span>`).join('')}</div>
                ${p.ias.length > SHOWN ? `<button type="button" class="cv-more" data-cv-more>Show ${p.ias.length - SHOWN} more</button>` : ''}</div>`
            : '';

        const files = p.attachments.length
            ? `<div class="cv-section"><div class="cv-section-title">Files <span>${p.attachments.length}</span></div>${p.attachments.map((a) => `<a class="cv-file" href="${esc(a.url)}">${clip}<span>${esc(a.name)}</span><em>${fileSize(a.size)}</em></a>`).join('')}</div>`
            : '';

        viewModal.querySelector('.ia-modal-panel').style.setProperty('--ev-c', color);
        document.getElementById('cal-view-title').textContent = event.title;
        document.getElementById('cal-view-body').innerHTML = `
            <div class="cv-badges">
                <span class="cv-type"><span class="cv-type-ic">${ICONS[p.type] ?? ICONS.event}</span>${esc(p.type_label)}</span>
                <span class="cv-status cv-status-${esc(p.status)}">${esc(p.status_label)}</span>
            </div>

            <div class="cv-when">
                <div class="cv-when-main">${esc(rangeLabel(event))}</div>
                ${length ? `<span class="cv-length">${esc(length)}</span>` : ''}
            </div>

            <div class="cv-facts">
                ${facts(pin, 'Venue', esc(p.venue), 'rose')}
                ${facts(bld, 'Office', esc(p.office), 'blue')}
                ${facts(mic, 'Speaker', esc(p.resource_person), 'amber')}
                ${facts(ppl, 'Participants', esc(participants), 'green')}
            </div>

            ${attendance}
            ${p.description ? `<div class="cv-section"><div class="cv-section-title">Details</div><div class="cv-text">${esc(p.description)}</div></div>` : ''}
            ${ias}
            ${files}`;

        document.getElementById('cal-view-body').querySelector('[data-cv-more]')?.addEventListener('click', (e) => {
            const box = e.currentTarget.closest('.cv-section');
            const open = e.currentTarget.dataset.open === '1';

            box.querySelectorAll('.is-extra').forEach((n) => { n.hidden = open; });
            e.currentTarget.dataset.open = open ? '0' : '1';
            e.currentTarget.textContent = open ? `Show ${p.ias.length - SHOWN} more` : 'Show less';
        });

        openModal(viewModal);
    }

    document.getElementById('cal-view-edit')?.addEventListener('click', () => {
        const event = viewing;

        closeModal(viewModal);
        openForm(event);
    });

    document.getElementById('cal-view-delete')?.addEventListener('click', async () => {
        const event = viewing;

        closeModal(viewModal);

        const result = await confirmRequest({
            title: 'Delete this event?',
            html: `<strong>${esc(event.title)}</strong> will be removed from the calendar.`,
            confirmText: 'Delete event',
            url: event.extendedProps.delete_url,
            method: 'DELETE',
        });

        if (result) {
            toast('success', result.message ?? 'Event deleted.');
            calendar.refetchEvents();
        }
    });

    /* ------------------------------------------------------------ create / edit form */

    const allDayBox = document.getElementById('cal-all-day');
    const startInput = document.getElementById('cal-start');
    const endInput = document.getElementById('cal-end');
    const rangePicker = createRangePicker({ startInput, endInput, allDayBox, root: document.getElementById('cal-range') });

    if (formModal) {
        bindModalClose(formModal);
        bindForm();
    }

    function setDateMode(allDay) {
        const kind = allDay ? 'date' : 'datetime-local';

        [startInput, endInput].forEach((input) => {
            const old = input.value;

            input.type = kind;
            input.value = allDay ? old.slice(0, 10) : (old.length === 10 ? `${old}T08:00` : old);
        });

        rangePicker.refresh();
    }

    // the ticked IAs live in this set, not in the page, so they survive filtering and never leak into the next form
    let selectedIas = new Set();

    function renderIaList() {
        const box = document.getElementById('cal-ia-list');
        const officeId = Number(document.getElementById('cal-office').value);
        const needle = document.getElementById('cal-ia-filter').value.trim().toLowerCase();

        const rows = cfg.iaOptions
            .filter((ia) => ia.office_id === officeId && ia.name.toLowerCase().includes(needle))
            .map((ia) => `<label><input type="checkbox" value="${ia.id}" ${selectedIas.has(ia.id) ? 'checked' : ''}> ${esc(ia.name)}</label>`);

        box.innerHTML = rows.length ? rows.join('') : '<div class="cal-empty">No IAs found for this office.</div>';
        updateIaCount();
    }

    function updateIaCount() {
        const n = selectedIas.size;

        document.getElementById('cal-ia-count').textContent = n ? `${n} IA${n === 1 ? '' : 's'} selected` : 'No IA selected: the event is open to everyone.';
    }

    function openForm(event = null, click = null) {
        editing = event;
        form.reset();
        form.querySelectorAll('.ia-invalid').forEach((i) => i.classList.remove('ia-invalid'));

        const p = event?.extendedProps;

        document.getElementById('cal-form-title').textContent = event ? 'Edit event' : 'New event';

        if (event) {
            form.elements.title.value = event.title;
            form.elements.type.value = p.type;
            form.elements.status.value = p.status;
            form.elements.office_id.value = p.office_id;
            form.elements.venue.value = p.venue ?? '';
            form.elements.resource_person.value = p.resource_person ?? '';
            form.elements.expected_participants.value = p.expected_participants ?? '';
            form.elements.actual_participants.value = p.actual_participants ?? '';
            form.elements.description.value = p.description ?? '';
            allDayBox.checked = event.allDay;
            setDateMode(event.allDay);
            startInput.value = p.form_start;
            endInput.value = p.form_end;
        } else {
            allDayBox.checked = false;
            setDateMode(false);

            // clicked day -> 8:00 to 17:00; clicked time slot in the week view -> that hour
            const base = click?.date ?? new Date();
            const start = click && !click.allDay ? base : new Date(base.getFullYear(), base.getMonth(), base.getDate(), 8, 0);

            startInput.value = fmtDateTime(start);
            endInput.value = fmtDateTime(new Date(start.getFullYear(), start.getMonth(), start.getDate(), click && !click.allDay ? start.getHours() + 1 : 17, 0));
        }

        document.getElementById('cal-ia-filter').value = '';
        selectedIas = new Set(p?.ia_ids ?? []);
        renderIaList();

        // existing files can be ticked for removal
        document.getElementById('cal-existing-files').innerHTML = (p?.attachments ?? [])
            .map((a) => `<label><input type="checkbox" name="remove_attachments[]" value="${a.id}"> Remove <a class="cal-file-link" href="${esc(a.url)}">${esc(a.name)}</a> <span class="cal-hint">${fileSize(a.size)}</span></label>`)
            .join('');

        applyTypeMode(false);
        rangePicker.refresh();
        openModal(formModal);
    }

    // A note / reminder has no venue, speaker or headcount, and is usually an all-day item.
    function applyTypeMode(changedByUser) {
        const isNote = form.elements.type.value === 'note';

        form.querySelectorAll('[data-event-only]').forEach((box) => {
            box.hidden = isNote;
        });

        if (isNote && changedByUser && !allDayBox.checked) {
            allDayBox.checked = true;
            setDateMode(true);
        }
    }

    function bindForm() {
        form.elements.type.addEventListener('change', () => applyTypeMode(true));
        allDayBox.addEventListener('change', () => setDateMode(allDayBox.checked));
        document.getElementById('cal-office').addEventListener('change', () => { selectedIas = new Set(); renderIaList(); });
        document.getElementById('cal-ia-filter').addEventListener('input', () => renderIaList());
        document.getElementById('cal-ia-list').addEventListener('change', (e) => {
            const id = Number(e.target.value);

            if (e.target.checked) selectedIas.add(id); else selectedIas.delete(id);
            updateIaCount();
        });
        document.getElementById('cal-new-btn')?.addEventListener('click', () => openForm());

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            const problems = {};
            const title = form.elements.title.value.trim();

            if (title === '') problems.title = ['Enter the event title.'];
            if (startInput.value === '') problems.starts_at = ['Choose when the event starts.'];
            if (endInput.value !== '' && startInput.value !== '' && endInput.value < startInput.value) {
                problems.ends_at = ['The end cannot be earlier than the start.'];
            }

            if (Object.keys(problems).length) {
                markInvalid(form, problems);
                showErrors(problems);

                return;
            }

            const data = new FormData();

            ['title', 'type', 'status', 'office_id', 'venue', 'resource_person', 'expected_participants', 'actual_participants', 'description', 'starts_at', 'ends_at']
                .forEach((name) => data.append(name, form.elements[name].value));

            data.set('title', title);
            data.append('all_day', allDayBox.checked ? '1' : '0');
            selectedIas.forEach((id) => data.append('ia_ids[]', id));
            document.querySelectorAll('#cal-existing-files input:checked').forEach((c) => data.append('remove_attachments[]', c.value));
            [...document.getElementById('cal-files').files].forEach((f) => data.append('files[]', f));

            const url = editing ? editing.extendedProps.update_url : cfg.storeUrl;

            if (editing) {
                data.append('_method', 'PUT');
            }

            const save = document.getElementById('cal-save');
            const label = save.textContent;

            save.disabled = true;
            save.textContent = 'Saving…';

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: data,
                });
                const body = await response.json().catch(() => ({}));

                if (!response.ok) {
                    markInvalid(form, body.errors);
                    showRequestError({ ok: false, status: response.status, body }, 'Could not save the event');

                    return;
                }

                closeModal(formModal);
                toast('success', body.message ?? 'Event saved.');
                calendar.refetchEvents();
            } catch (error) {
                showRequestError({ ok: false, status: 0, body: { message: 'Could not reach the server. Check your connection and try again.' } }, 'Could not save the event');
            } finally {
                save.disabled = false;
                save.textContent = label;
            }
        });
    }

    /* ------------------------------------------------------------ drag / resize */

    async function reschedule(info) {
        const ev = info.event;

        const payload = ev.allDay
            ? { all_day: true, starts_at: fmtDate(ev.start), ends_at: fmtDate(ev.end ? addDays(ev.end, -1) : ev.start) }
            : { all_day: false, starts_at: fmtDateTime(ev.start), ends_at: ev.end ? fmtDateTime(ev.end) : null };

        const result = await sendJson(ev.extendedProps.dates_url, 'PATCH', payload);

        if (!result.ok) {
            info.revert();
            showRequestError(result, 'Could not reschedule the event');

            return;
        }

        toast('success', result.body.message ?? 'Event rescheduled.');
        calendar.refetchEvents();
    }

    /* ------------------------------------------------------------ the calendar */

    calendar = new Calendar(el, {
        plugins: [dayGrid.default, timeGrid.default, list.default, interaction.default],
        initialView: 'dayGridMonth',
        headerToolbar: false, // our own title, arrows and view switch live in the page
        height: 'auto',
        dayHeaderFormat: { weekday: 'short' },
        eventTimeFormat: { hour: 'numeric', minute: '2-digit', meridiem: 'short' },
        moreLinkContent: (arg) => `+${arg.num} more`,
        eventClassNames: (arg) => ['cal-ev-pill', `cal-type-${arg.event.extendedProps.type}`],
        eventContent: (arg) => {
            if (arg.view.type.startsWith('list')) {
                return undefined; // the list view keeps FullCalendar's own rows
            }

            const p = arg.event.extendedProps;
            const time = !arg.event.allDay && arg.timeText ? `<span class="cal-ev-time">${esc(arg.timeText)}</span>` : '';

            return { html: `<div class="cal-ev"><span class="cal-ev-ic">${ICONS[p.type] ?? ICONS.event}</span><span class="cal-ev-title">${esc(arg.event.title)}</span>${time}</div>` };
        },
        datesSet: (info) => {
            titleEl.textContent = info.view.title;
            el.dataset.view = info.view.type; // CSS squares the month cells only
            document.querySelectorAll('[data-cal-view]').forEach((b) => b.classList.toggle('is-active', b.dataset.calView === info.view.type));

            const current = calendar?.getDate() ?? new Date();

            miniMonth = new Date(current.getFullYear(), current.getMonth(), 1);
            renderMini();
        },
        eventsSet: () => renderMini(),
        navLinks: true,
        nowIndicator: true,
        dayMaxEvents: 3,
        editable: cfg.canManage,
        eventStartEditable: cfg.canManage,
        eventDurationEditable: cfg.canManage,
        events: loadEvents,
        loading: (isLoading) => el.classList.toggle('is-loading', isLoading),
        noEventsContent: 'No events in this period.',
        dateClick: (info) => {
            if (cfg.canManage) {
                openForm(null, info);
            }
        },
        eventClick: (info) => {
            info.jsEvent.preventDefault();
            openView(info.event);
        },
        eventDrop: reschedule,
        eventResize: reschedule,
        eventDidMount: (info) => {
            const p = info.event.extendedProps;

            info.el.title = `${info.event.title}\n${p.type_label} · ${p.status_label}${p.venue ? `\n${p.venue}` : ''}`;
        },
    });

    calendar.render();
}

document.addEventListener('DOMContentLoaded', initCalendar);
document.addEventListener('livewire:navigated', initCalendar); // wire:navigate swaps pages without a reload