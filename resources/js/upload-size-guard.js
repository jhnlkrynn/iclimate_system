// TC-FED-005 (2026-12-07): an attachment over the limit is stopped in the browser, before it is uploaded, with the same
// plain message the server gives ("File is larger than 50 MB. Choose a smaller file and try again.").
// Guarded inputs: feed attachments (attachments[]), a message attachment (attachment), or any file input with
// data-max-upload-kb. The message and the limit come from the page (<meta name="iclimate-upload-limit">), so they are
// in the user's language and match the server's max: rule.

const meta = () => document.querySelector('meta[name="iclimate-upload-limit"]');
const limitKb = (input) => Number(input.dataset.maxUploadKb || meta()?.dataset.maxKb || 51200);
const message = () => meta()?.content || 'File is larger than 50 MB. Choose a smaller file and try again.';
const isGuarded = (el) => el instanceof HTMLInputElement && el.type === 'file'
    && (el.name === 'attachments[]' || el.name === 'attachment' || el.dataset.maxUploadKb !== undefined);

const tooBig = (input) => Array.from(input.files || []).some((file) => file.size > limitKb(input) * 1024);

const errorFor = (input) => {
    let error = input.parentElement?.querySelector(':scope > [data-upload-size-error]');
    if (!error) {
        error = document.createElement('div');
        error.className = 'invalid-feedback d-block';
        error.setAttribute('role', 'alert');
        error.dataset.uploadSizeError = '';
        input.insertAdjacentElement('afterend', error);
    }
    return error;
};

const showError = (input) => {
    const error = errorFor(input);
    error.textContent = message();
    error.hidden = false;
    input.classList.add('is-invalid');
    input.setAttribute('aria-invalid', 'true');
    // A hidden input (the message composer's) has no visible place for the error: say it in the composer's status line.
    const status = input.form?.querySelector('#composeStatus');
    if (status && input.classList.contains('d-none')) {
        status.textContent = message();
        status.className = 'small mt-1 ps-2 text-danger';
    }
};

const clearError = (input) => {
    const error = input.parentElement?.querySelector(':scope > [data-upload-size-error]');
    if (error) error.hidden = true;
    input.classList.remove('is-invalid');
    input.removeAttribute('aria-invalid');
};

export function initUploadSizeGuard() {
    if (document.documentElement.dataset.uploadGuard) return;
    document.documentElement.dataset.uploadGuard = 'true';

    // Capture phase: runs before the page's own change handlers, so they never see the oversized file.
    document.addEventListener('change', (event) => {
        const input = event.target;
        if (!isGuarded(input)) return;
        if (tooBig(input)) {
            input.value = '';
            showError(input);
        } else {
            clearError(input);
        }
    }, true);

    // Belt and braces: a form is never sent with an oversized attachment.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) return;
        const oversized = Array.from(form.querySelectorAll('input[type="file"]')).filter((input) => isGuarded(input) && tooBig(input));
        if (oversized.length === 0) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        oversized.forEach((input) => { input.value = ''; showError(input); });
    }, true);
}

/** The plain message for a 413 / attachment size error from the server (fetch-based forms). */
export function uploadTooLargeMessage(response, data) {
    if (response?.status === 413) return data?.message || message();
    const errors = data?.errors || {};
    const key = Object.keys(errors).find((k) => /^attachments?(\.\d+)?$/.test(k));
    return key ? errors[key][0] : null;
}

window.iClimateUploadTooLargeMessage = uploadTooLargeMessage;
