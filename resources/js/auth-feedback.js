// Feedback for the sign-in pages: waiting state, client-side validation, success/error toasts.
//
// Opt in with markup only:
//   <form data-auth-form data-loading-text="Signing in…"> ... <button type="submit" data-auth-submit>
//   <x-auth-feedback />            -> carries the server's success / error / info messages
//   data-cooldown="60"             -> on a button: disabled with a countdown (e.g. "Resend code")
import { toast } from './ia-swal';

const SLOW_AFTER_MS = 8000; // tell the user it is taking a while
const GIVE_UP_AFTER_MS = 20000; // let them retry if the server never answers

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

/* --------------------------------------------------------------- messages */

const label = (input) =>
    input.closest('[data-flux-field]')?.querySelector('[data-flux-label]')?.textContent.trim().toLowerCase() ||
    input.name;

function validate(input) {
    const value = input.value.trim();
    // a code field can declare its length on its error slot (the Flux OTP renders a hidden input)
    const digits = Number(input.dataset.digits || input.form?.querySelector(`[data-error-for="${input.name}"]`)?.dataset.digits || 0);

    if ((input.required || digits) && value === '') {
        return digits ? `Enter the ${digits}-digit code.` : `Enter your ${label(input)}.`;
    }

    if (input.type === 'email' && value !== '' && !EMAIL_RE.test(value)) {
        return 'Enter a valid email address, like name@example.com.';
    }

    if (digits && !new RegExp(`^\\d{${digits}}$`).test(value)) {
        return `The code must be exactly ${digits} digits.`;
    }

    return '';
}

/* ------------------------------------------------------------ inline errors */

function errorSlot(input) {
    const form = input.form;
    const named = form?.querySelector(`[data-error-for="${input.name}"]`);

    if (named) {
        return named;
    }

    const field = input.closest('[data-flux-field]') ?? input.parentElement;
    let slot = field.querySelector(':scope > .auth-field-error');

    if (!slot) {
        slot = document.createElement('p');
        slot.className = 'auth-field-error';
        slot.setAttribute('role', 'alert');
        field.append(slot);
    }

    return slot;
}

function showError(input, message) {
    const slot = errorSlot(input);

    slot.textContent = message;
    slot.classList.add('auth-field-error--show');
    input.setAttribute('aria-invalid', 'true');
    input.setAttribute('data-invalid', '');

    // restart the shake animation
    slot.classList.remove('auth-shake');
    void slot.offsetWidth;
    slot.classList.add('auth-shake');
}

function clearError(input) {
    const slot = errorSlot(input);

    slot.textContent = '';
    slot.classList.remove('auth-field-error--show', 'auth-shake');
    input.removeAttribute('aria-invalid');
    input.removeAttribute('data-invalid');
}

/* ------------------------------------------------------------ loading state */

const SPINNER =
    '<svg class="auth-spinner" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
    '<circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"/>' +
    '<path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>';

function setLoading(form, on) {
    const button = form.querySelector('[data-auth-submit]');

    form.dataset.submitting = on ? '1' : '';
    form.setAttribute('aria-busy', on ? 'true' : 'false');

    // readonly (not disabled) so the values are still posted
    form.querySelectorAll('input:not([type=hidden]):not([type=checkbox])').forEach((el) => {
        el.readOnly = on;
    });

    if (!button) {
        return;
    }

    if (on) {
        button.dataset.originalHtml = button.innerHTML;
        button.innerHTML = `${SPINNER}<span>${form.dataset.loadingText || 'Please wait…'}</span>`;
        button.classList.add('auth-btn-loading');
    } else if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        button.classList.remove('auth-btn-loading');
    }

    // aria-disabled keeps the button focusable for screen readers; clicks are blocked in onSubmit
    button.setAttribute('aria-disabled', on ? 'true' : 'false');
}

function watchSlowRequest(form) {
    const slow = setTimeout(() => {
        if (form.dataset.submitting) {
            toast('info', 'Still working… this is taking longer than usual.');
        }
    }, SLOW_AFTER_MS);

    const giveUp = setTimeout(() => {
        if (form.dataset.submitting) {
            setLoading(form, false);
            toast('error', 'The server is not responding. Check your connection and try again.');
        }
    }, GIVE_UP_AFTER_MS);

    form._authTimers = [slow, giveUp];
}

function stopWatching(form) {
    (form._authTimers ?? []).forEach(clearTimeout);
    form._authTimers = [];
}

/* ------------------------------------------------------------ countdowns */

/** Disable `button` for `seconds`, showing the remaining time in its label. */
function countdown(button, seconds, template = (s) => `Wait ${s}s`) {
    clearInterval(button._authTick);

    const original = button.dataset.cooldownLabel ?? button.textContent.trim();
    button.dataset.cooldownLabel = original;

    let left = Math.ceil(seconds);

    const render = () => {
        if (left <= 0) {
            clearInterval(button._authTick);
            button.disabled = false;
            button.textContent = original;

            return;
        }

        button.disabled = true;
        button.textContent = template(left);
        left -= 1;
    };

    render();
    button._authTick = setInterval(render, 1000);
}

/* ------------------------------------------------------------ form wiring */

function bindForm(form) {
    if (form.dataset.authBound) {
        return;
    }

    form.dataset.authBound = '1';
    form.noValidate = true; // we show our own messages instead of the browser bubble

    // visible inputs, plus hidden ones that have a declared error slot (the OTP's real value lives in a hidden input)
    const fields = () =>
        [...form.querySelectorAll('input[name]:not([type=checkbox])')].filter(
            (input) =>
                input.type !== 'hidden' || form.querySelector(`[data-error-for="${input.name}"]`),
        );

    // clear a message as soon as the user starts fixing it (OTP cells have no name: clear them all)
    form.addEventListener('input', (event) => {
        if (event.target.matches?.('input[name]')) {
            clearError(event.target);
        } else {
            fields().forEach(clearError);
        }
    });

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting) {
            event.preventDefault(); // double click / Enter spam

            return;
        }

        let firstBad = null;

        fields().forEach((input) => {
            const message = validate(input);

            if (message) {
                showError(input, message);
                firstBad ??= input;
            } else {
                clearError(input);
            }
        });

        if (firstBad) {
            event.preventDefault();
            (firstBad.type === 'hidden' ? form.querySelector('input:not([type=hidden])') : firstBad)?.focus();

            return;
        }

        if (navigator.onLine === false) {
            event.preventDefault();
            toast('error', 'You appear to be offline. Reconnect and try again.');

            return;
        }

        setLoading(form, true);
        watchSlowRequest(form);
    });
}

/** Server said "too many attempts, try in N seconds": lock the submit button with a countdown. */
function lockOnThrottle(form) {
    const text = form.textContent;
    const match = text.match(/(\d+)\s*(second|minute)/i);
    const button = form.querySelector('[data-auth-submit]');

    if (!match || !button || !/too many/i.test(text)) {
        return;
    }

    const seconds = Number(match[1]) * (/minute/i.test(match[2]) ? 60 : 1);

    countdown(button, seconds, (s) => `Try again in ${s}s`);
}

/** After a server-side failure, put the cursor where the user needs to type next. */
function focusAfterServerError(form) {
    const bad = form.querySelector('[data-flux-control][data-invalid], [aria-invalid="true"]');

    if (!bad) {
        return;
    }

    const password = form.querySelector('input[type=password], input[name=password]');

    // wrong credentials with the e-mail still filled in: jump to the password
    if (password && bad.name === 'email' && bad.value) {
        password.focus();

        return;
    }

    bad.focus();
}

/* ------------------------------------------------------------ flash toasts */

function showFlash() {
    const box = document.getElementById('auth-feedback');

    if (!box || box.dataset.shown) {
        return;
    }

    box.dataset.shown = '1';

    const { success, info, error } = box.dataset;

    if (success) {
        toast('success', success);
    }

    if (info) {
        toast('info', info);
    }

    if (error) {
        toast('error', error);
    }
}

/* ------------------------------------------------------------------ boot */

function init() {
    document.querySelectorAll('form[data-auth-form]').forEach((form) => {
        bindForm(form);
        focusAfterServerError(form);
        lockOnThrottle(form);
    });

    document.querySelectorAll('[data-cooldown]').forEach((button) => {
        const seconds = Number(button.dataset.cooldown);

        if (seconds > 0 && !button._authTick) {
            countdown(button, seconds, (s) => `Resend in ${s}s`);
        }
    });

    showFlash();
}

// Back button / bfcache restores the page with the spinner still on: undo it.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-auth-form]').forEach((form) => {
            stopWatching(form);
            setLoading(form, false);
        });
    }
});

window.addEventListener('offline', () => toast('warning', 'You are offline.'));
window.addEventListener('online', () => toast('success', 'Back online.'));

document.addEventListener('DOMContentLoaded', init);
document.addEventListener('livewire:navigated', init); // wire:navigate swaps pages without a reload
