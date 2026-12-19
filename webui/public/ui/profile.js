(() => {
    'use strict';
    const root = document.querySelector('[data-profile-tokens]');
    if (!root || !window.Smf) return;
    const { toast, copy } = window.Smf;
    let i18n = {};
    try { i18n = JSON.parse(root.dataset.tokenI18n || '{}'); } catch (_) { i18n = {}; }
    const eye = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>';
    const eyeOff = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 19c-6 0-10-7-10-7a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c6 0 10 7 10 7a18.5 18.5 0 0 1-2.16 3.19M1 1l22 22"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/></svg>';

    root.querySelectorAll('[data-token-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const code = button.parentElement?.querySelector('[data-token-secret]');
            if (!code) return;
            const secret = code.dataset.tokenSecret || '';
            const visible = code.dataset.visible === '1';
            const next = !visible;
            code.dataset.visible = next ? '1' : '0';
            code.textContent = next ? secret : '•'.repeat(Math.min(48, Math.max(12, secret.length)));
            button.setAttribute('aria-pressed', String(next));
            const label = next ? (i18n.hide || 'Hide') : (i18n.show || 'Show');
            button.title = label;
            button.setAttribute('aria-label', label);
            button.innerHTML = next ? eyeOff : eye;
        });
    });

    root.querySelectorAll('[data-token-copy]').forEach(button => {
        button.addEventListener('click', async () => {
            const code = button.parentElement?.querySelector('[data-token-secret]');
            const secret = code?.dataset.tokenSecret || '';
            if (!secret) return;
            try {
                await copy(secret);
            } catch (error) {
                toast(error.message || 'Error');
            }
        });
    });

})();
