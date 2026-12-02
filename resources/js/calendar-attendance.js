// Attendance sheet of a calendar event: list, tiles, add / edit / remove, bulk add of IA officers, mark all present.
import '../css/calendar-attendance.css';
import {
    bindModalClose, closeModal, confirmRequest, esc, markInvalid, openModal,
    sendJson, showErrors, showRequestError, toast,
} from './ia-swal';

async function initAttendance() {
    const body = document.getElementById('att-body');

    if (!body || body.dataset.ready) {
        return;
    }

    body.dataset.ready = '1';

    const cfg = JSON.parse(document.getElementById('attendance-config').textContent);
    const modal = document.getElementById('att-modal');
    const form = document.getElementById('att-form');
    const statusLabel = Object.fromEntries(cfg.statuses.map((s) => [s.key, s.label]));

    let state = { rows: [], summary: {}, ias: [], officers: {}, targeted: false };
    let editing = null;

    /* ------------------------------------------------------------ load + render */

    async function load() {
        const result = await sendJson(cfg.dataUrl, 'GET');

        if (!result.ok) {
            showRequestError(result, 'Could not load the attendance list');
            body.innerHTML = '<tr><td colspan="7" class="att-empty">Could not load the list. Refresh the page.</td></tr>';

            return;
        }

        state = result.body;
        renderTiles();
        renderRows();
    }

    function renderTiles() {
        const s = state.summary;
        const tile = (label, value, hint = '') =>
            `<div class="att-tile"><div class="att-tile-label">${label}</div><div class="att-tile-value">${value}</div>${hint ? `<div class="att-tile-hint">${hint}</div>` : ''}</div>`;

        document.getElementById('att-tiles').innerHTML = [
            tile('On the list', s.total, `${s.registered} still to mark`),
            tile('Present', s.present, `${s.rate}% of those marked`),
            tile('Absent', s.absent),
            tile('Male', s.male, 'present'),
            tile('Female', s.female, 'present'),
            tile('IAs represented', s.ias, 'with someone present'),
        ].join('');
    }

    function visibleRows() {
        const q = document.getElementById('att-search').value.trim().toLowerCase();
        const status = document.getElementById('att-status-filter').value;

        return state.rows.filter((r) =>
            (!status || r.status === status) &&
            (!q || [r.name, r.position, r.ia_name, r.organization, r.contact_number].some((v) => (v ?? '').toLowerCase().includes(q))));
    }

    function renderRows() {
        const rows = visibleRows();

        if (rows.length === 0) {
            body.innerHTML = `<tr><td colspan="7" class="att-empty">${state.rows.length ? 'No one matches the filters.' : 'Nobody is on the list yet.' + (cfg.canManage ? ' Use "Add person" or "Add officers of target IAs".' : '')}</td></tr>`;

            return;
        }

        body.innerHTML = rows.map((r) => {
            const status = cfg.canManage
                ? `<select class="ia-input att-status att-status-${r.status}" data-status-id="${r.id}" aria-label="Status of ${esc(r.name)}">${
                    cfg.statuses.map((s) => `<option value="${s.key}" ${s.key === r.status ? 'selected' : ''}>${esc(s.label)}</option>`).join('')}</select>`
                : `<span class="att-badge att-status-${r.status}">${esc(statusLabel[r.status])}</span>`;

            const actions = cfg.canManage
                ? `<div class="ut-actions"><button type="button" class="ut-btn" data-edit="${r.id}">Edit</button><button type="button" class="ut-btn ut-btn-danger" data-remove="${r.id}">Remove</button></div>`
                : '';

            return `<tr>
                <td><div class="att-name">${esc(r.name)}</div>${r.position ? `<div class="att-sub">${esc(r.position)}</div>` : ''}</td>
                <td>${esc(r.ia_name || r.organization || '')}</td>
                <td>${esc(r.sex ?? '')}</td>
                <td>${esc(r.contact_number ?? '')}</td>
                <td>${status}</td>
                <td class="att-sub">${esc(r.remarks ?? '')}</td>
                <td class="att-right">${actions}</td>
            </tr>`;
        }).join('');
    }

    document.getElementById('att-search').addEventListener('input', renderRows);
    document.getElementById('att-status-filter').addEventListener('change', renderRows);

    /* ------------------------------------------------------------ row actions */

    body.addEventListener('change', async (event) => {
        const select = event.target.closest('[data-status-id]');

        if (!select) {
            return;
        }

        const row = state.rows.find((r) => r.id === Number(select.dataset.statusId));
        const result = await sendJson(row.update_url, 'PATCH', { status: select.value });

        if (!result.ok) {
            select.value = row.status;
            showRequestError(result, 'Could not save');

            return;
        }

        await load();
    });

    body.addEventListener('click', async (event) => {
        const edit = event.target.closest('[data-edit]');
        const remove = event.target.closest('[data-remove]');

        if (edit) {
            openForm(state.rows.find((r) => r.id === Number(edit.dataset.edit)));
        }

        if (remove) {
            const row = state.rows.find((r) => r.id === Number(remove.dataset.remove));
            const result = await confirmRequest({
                title: 'Remove from the list?',
                html: `<strong>${esc(row.name)}</strong> will be taken off this attendance list.`,
                confirmText: 'Remove',
                url: row.delete_url,
                method: 'DELETE',
            });

            if (result) {
                toast('success', result.message ?? 'Removed.');
                load();
            }
        }
    });

    /* ------------------------------------------------------------ bulk actions */

    async function confirmPost({ title, text, confirmText, url }) {
        const result = await confirmRequest({ title, html: esc(text), confirmText, url, method: 'POST' });

        if (result) {
            toast('success', result.message ?? 'Done.');
            load();
        }
    }

    document.getElementById('att-officers-btn')?.addEventListener('click', () =>
        confirmPost({
            title: 'Add officers of the target IAs?',
            text: 'Every active officer of the IAs this event is for will be added as "Registered". People already on the list are skipped.',
            confirmText: 'Add officers',
            url: cfg.officersUrl,
        }));

    document.getElementById('att-markall-btn')?.addEventListener('click', () =>
        confirmPost({
            title: 'Mark everyone present?',
            text: 'People who are still "Registered" will be marked present. Anyone already marked absent stays absent.',
            confirmText: 'Mark present',
            url: cfg.markAllUrl,
        }));

    /* ------------------------------------------------------------ add / edit form */

    if (modal) {
        bindModalClose(modal);
        bindForm();
    }

    function fillIaSelect(selected) {
        document.getElementById('att-ia').innerHTML =
            `<option value="">Not from an IA (guest)</option>${state.ias.map((ia) => `<option value="${ia.id}" ${ia.id === selected ? 'selected' : ''}>${esc(ia.name)}</option>`).join('')}`;
    }

    function fillOfficerSelect(iaId, selected) {
        const taken = new Set(state.rows.filter((r) => r.officer_id && r.officer_id !== selected).map((r) => r.officer_id));
        const officers = state.officers[iaId] ?? [];
        const list = [...officers];

        // an officer who is on the list but no longer active still has to show up when editing
        if (selected && !list.some((o) => o.id === selected)) {
            const row = state.rows.find((r) => r.officer_id === selected);

            if (row) list.push({ id: selected, name: row.name, position: row.position, contact_number: row.contact_number });
        }

        document.getElementById('att-officer').innerHTML =
            `<option value="">Someone else (type the name)</option>${list.map((o) =>
                `<option value="${o.id}" data-name="${esc(o.name)}" data-position="${esc(o.position ?? '')}" data-contact="${esc(o.contact_number ?? '')}" ${o.id === selected ? 'selected' : ''} ${taken.has(o.id) ? 'disabled' : ''}>${esc(o.name)}${o.position ? ` (${esc(o.position)})` : ''}${taken.has(o.id) ? ' - already added' : ''}</option>`).join('')}`;

        document.getElementById('att-officer-wrap').hidden = !iaId;
        document.getElementById('att-org-wrap').hidden = Boolean(iaId);
    }

    function openForm(row = null) {
        editing = row;
        form.reset();
        form.querySelectorAll('.ia-invalid').forEach((i) => i.classList.remove('ia-invalid'));

        document.getElementById('att-modal-title').textContent = row ? 'Edit attendee' : 'Add person';
        fillIaSelect(row?.ia_id ?? null);
        fillOfficerSelect(row?.ia_id ?? null, row?.officer_id ?? null);

        if (row) {
            form.elements.name.value = row.name;
            form.elements.position.value = row.position ?? '';
            form.elements.sex.value = row.sex ?? '';
            form.elements.status.value = row.status;
            form.elements.contact_number.value = row.contact_number ?? '';
            form.elements.organization.value = row.organization ?? '';
            form.elements.remarks.value = row.remarks ?? '';
            form.elements.is_senior.checked = row.is_senior;
            form.elements.is_pwd.checked = row.is_pwd;
            form.elements.is_ip.checked = row.is_ip;
            form.elements.ip_tribe.value = row.ip_tribe ?? '';
        } else {
            form.elements.status.value = 'present'; // people added on the day are usually there
        }

        syncTribe();
        openModal(modal);
    }

    function syncTribe() {
        document.getElementById('att-tribe-wrap').hidden = !form.elements.is_ip.checked;
    }

    function bindForm() {
        document.getElementById('att-ip').addEventListener('change', syncTribe);
        document.getElementById('att-add-btn')?.addEventListener('click', () => openForm());

        document.getElementById('att-ia').addEventListener('change', (event) => {
            const iaId = Number(event.target.value) || null;

            fillOfficerSelect(iaId, null);
        });

        document.getElementById('att-officer').addEventListener('change', (event) => {
            const option = event.target.selectedOptions[0];

            if (option?.value) {
                form.elements.name.value = option.dataset.name;
                form.elements.position.value = option.dataset.position;
                form.elements.contact_number.value = option.dataset.contact;
            }
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            const get = (name) => form.elements[name].value.trim();
            const problems = {};

            if (get('name') === '') problems.name = ['Enter the name of the participant.'];

            if (Object.keys(problems).length) {
                markInvalid(form, problems);
                showErrors(problems);

                return;
            }

            const payload = {
                ia_profile_id: get('ia_profile_id') || null,
                ia_officer_id: get('ia_officer_id') || null,
                name: get('name'),
                position: get('position'),
                sex: get('sex'),
                contact_number: get('contact_number'),
                organization: get('organization'),
                status: get('status'),
                remarks: get('remarks'),
                is_senior: form.elements.is_senior.checked,
                is_pwd: form.elements.is_pwd.checked,
                is_ip: form.elements.is_ip.checked,
                ip_tribe: get('ip_tribe'),
            };

            const save = document.getElementById('att-save');
            const label = save.textContent;

            save.disabled = true;
            save.textContent = 'Saving…';

            const result = editing
                ? await sendJson(editing.update_url, 'PATCH', payload)
                : await sendJson(cfg.storeUrl, 'POST', payload);

            save.disabled = false;
            save.textContent = label;

            if (!result.ok) {
                markInvalid(form, result.body.errors);
                showRequestError(result, 'Could not save');

                return;
            }

            closeModal(modal);
            toast('success', result.body.message ?? 'Saved.');
            load();
        });
    }

    load();
}

document.addEventListener('DOMContentLoaded', initAttendance);
document.addEventListener('livewire:navigated', initAttendance);

// also run right away when the script loads after the page is already there (wire:navigate)
if (document.readyState !== 'loading') {
    initAttendance();
}
