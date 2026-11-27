/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function carryDraft(previous, refreshed) {
        for (const field of previous.elements) {
            if (!field.name || field.type === 'hidden') continue;
            const replacement = refreshed.elements.namedItem(field.name);
            if (replacement?.type !== field.type) continue;
            if (field.type === 'checkbox' && field.checked !== field.defaultChecked) replacement.checked = field.checked;
            if (field.type !== 'checkbox' && field.value !== field.defaultValue) replacement.value = field.value;
        }
        for (const gift of refreshed.querySelectorAll('[data-order-gift]')) {
            const name = gift.querySelector('[data-order-gift-message]').name;
            if (previous.elements.namedItem(name)?.closest('[data-order-gift]')?.open) gift.open = true;
        }
    }

    function initialize(review) {
        const form = review.querySelector('#hyva-order-submit');
        const submit = review.querySelector('[data-order-submit]');
        const account = review.querySelector('[data-order-account]');
        const accountButton = account.querySelector('button[type="submit"]');
        const accountStatus = account.querySelector('[data-order-account-status]');
        const accountFields = [...account.querySelectorAll(
            '[data-order-account-field], [data-order-account-extra] :is(input:not([type=hidden]), select, textarea)'
        )];
        const value = field => field.multiple ? JSON.stringify([...field.selectedOptions].map(option => option.value)) : field.value;
        const originals = accountFields.map(value);
        const send = form.querySelector('[data-order-send-confirmation]');
        const notify = form.querySelector('[data-order-notify]');
        const status = review.querySelector('[data-order-submit-status]');
        const lifecycle = new AbortController();
        let updating = false;
        let submitting = false;
        let pendingRefresh = false;

        function sync() {
            const changed = accountFields.some((field, index) => value(field) !== originals[index]);
            accountButton.disabled = (!changed && !pendingRefresh) || updating || submitting;
            submit.disabled = review.dataset.ready !== 'true' || changed || pendingRefresh || updating || submitting;
        }

        async function saveAccount(data) {
            const response = await fetch(account.action, {
                method: 'POST', body: data, cache: 'no-store', mode: 'same-origin', redirect: 'error',
            });
            const result = await response.json();
            if (!response.ok || typeof result.message !== 'string') {
                throw new Error(typeof result.error === 'string' ? result.error : account.dataset.error);
            }
            const markup = new DOMParser().parseFromString(result.message, 'text/html');
            const message = markup.querySelector('.message-error, .message-warning, .error');
            if (message) throw new Error(message.textContent.trim());
        }

        async function refreshReview() {
            const response = await fetch(location.href, { cache: 'no-store', mode: 'same-origin', redirect: 'error' });
            if (!response.ok) throw new Error(account.dataset.error);
            const markup = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = markup.querySelector('[data-order-review]');
            if (next?.dataset.orderQuote !== review.dataset.orderQuote) throw new Error(account.dataset.error);

            carryDraft(form, next.querySelector('#hyva-order-submit'));
            review.replaceWith(next);
            lifecycle.abort();
            initialize(next);
            const nextStatus = next.querySelector('[data-order-account-status]');
            nextStatus.textContent = account.dataset.updated;
            nextStatus.focus({ preventScroll: true });
        }

        account.addEventListener('input', sync);
        account.addEventListener('change', sync);
        account.addEventListener('submit', async event => {
            event.preventDefault();
            if (accountButton.disabled) return;
            const data = new URLSearchParams(new FormData(account));
            updating = true;
            account.inert = true;
            sync();
            accountStatus.classList.remove('text-danger');
            accountStatus.textContent = account.dataset.saving;
            try {
                if (!pendingRefresh) {
                    await saveAccount(data);
                    pendingRefresh = true;
                }
                await refreshReview();
            } catch (error) {
                updating = false;
                account.inert = false;
                if (pendingRefresh) {
                    accountFields.forEach(field => { field.disabled = true; });
                    accountButton.textContent = account.dataset.refreshLabel;
                }
                accountStatus.classList.add('text-danger');
                accountStatus.textContent = error.message || account.dataset.error;
                sync();
            }
        });

        if (send) {
            const syncNotify = () => { notify.disabled = !send.checked; };
            send.addEventListener('change', syncNotify);
            syncNotify();
        }
        for (const gift of form.querySelectorAll('[data-order-gift]')) {
            const message = gift.querySelector('[data-order-gift-message]');
            const fields = gift.querySelectorAll('[data-order-gift-address]');
            const syncGift = () => {
                for (const field of fields) field.required = Boolean(message.value.trim());
            };
            message.addEventListener('input', syncGift);
            syncGift();
        }
        form.addEventListener('invalid', event => {
            event.target.closest('[data-order-gift]')?.setAttribute('open', '');
        }, true);
        form.addEventListener('submit', event => {
            if (submit.disabled) {
                event.preventDefault();
                return;
            }
            submitting = true;
            sync();
            status.textContent = review.dataset.submitting;
        });
        window.addEventListener('pageshow', () => {
            submitting = updating = false;
            account.inert = false;
            status.textContent = '';
            sync();
        }, { signal: lifecycle.signal });
        sync();
    }

    const review = document.querySelector('[data-order-review]');
    if (review) initialize(review);
})();
