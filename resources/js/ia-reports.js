// Excel report downloads (Reports page forms + "Export to Excel" on the LIPA page).
// The file is fetched in the background so we can tell the user whether it worked:
//   - while it is being built  -> a "Preparing" popup
//   - when it arrives          -> the download starts and a success popup shows the file name
//   - when it fails            -> an error popup with the reason from the server
import { swal } from './ia-swal';

let busy = false;

function fileNameFrom(response, fallback) {
    const header = response.headers.get('Content-Disposition') ?? '';
    const match = /filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(header);

    return decodeURIComponent(match?.[1] ?? match?.[2] ?? fallback);
}

async function errorMessage(response) {
    let body = null;

    try {
        body = await response.json();
    } catch (e) {
        // not JSON (e.g. an HTML error page)
    }

    if (body?.errors) {
        return Object.values(body.errors).flat().join('\n');
    }

    if (body?.message && response.status !== 500) {
        return body.message;
    }

    if (response.status === 403) {
        return 'You do not have permission to export this report.';
    }

    if (response.status === 404) {
        return 'That IA could not be found, or it belongs to another office.';
    }

    if (response.status === 419) {
        return 'Your session expired. Reload the page and sign in again.';
    }

    return 'Something went wrong while building the report. Please try again, or contact the administrator if it keeps happening.';
}

async function download(url, label) {
    if (busy) {
        return;
    }

    busy = true;

    swal({
        title: `Preparing ${label}…`,
        text: 'Please wait while the Excel file is being built. This can take a few seconds.',
        showConfirmButton: false,
        allowOutsideClick: false,
        allowEscapeKey: false,
    });

    try {
        const response = await fetch(url, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            swal({ icon: 'error', title: `${label} failed`, text: await errorMessage(response) });

            return;
        }

        const blob = await response.blob();
        const name = fileNameFrom(response, 'report.xlsx');
        const link = document.createElement('a');

        link.href = URL.createObjectURL(blob);
        link.download = name;
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(link.href), 10000);

        swal({ icon: 'success', title: `${label} downloaded`, text: name, timer: 3500, timerProgressBar: true });
    } catch (e) {
        swal({
            icon: 'error',
            title: `${label} failed`,
            text: 'Could not reach the server. Check your connection and try again.',
        });
    } finally {
        busy = false;
    }
}

function bind() {
    if (window.__iaReportsBound) {
        return;
    }

    window.__iaReportsBound = true;

    // Reports page: both forms are plain GET forms.
    document.addEventListener('submit', (event) => {
        const form = event.target.closest?.('[data-report-form]');

        if (!form) {
            return;
        }

        event.preventDefault();

        const params = new URLSearchParams(new FormData(form));

        // Don't send empty optional filters.
        [...params.keys()].forEach((key) => {
            if (params.get(key) === '') {
                params.delete(key);
            }
        });

        if (form.dataset.reportForm === 'LIPA report' && !params.get('ia_profile_id')) {
            swal({ icon: 'info', title: 'Choose an IA', text: 'Select the Irrigators\' Association whose LIPA report you want.' });

            return;
        }

        download(`${form.action}?${params}`, form.dataset.reportForm);
    });

    // LIPA page: the report is for one crop year and season, taken from the page's filters.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-report-export]');

        if (!button) {
            return;
        }

        const year = document.getElementById('lipa-filter-year')?.value ?? '';
        const season = document.getElementById('lipa-filter-season')?.value ?? '';
        const sector = document.getElementById('lipa-filter-sector')?.value ?? '';

        if (!year || !season) {
            swal({
                icon: 'info',
                title: 'Choose a crop year and a season',
                text: 'The LIPA report is for one crop year and season. Pick them in the filters above, then export.',
            });

            return;
        }

        const params = new URLSearchParams({ ia_profile_id: button.dataset.profile, year, season });

        if (sector) {
            params.set('sector', sector);
        }

        download(`${button.dataset.url}?${params}`, 'LIPA report');
    });
}

bind();