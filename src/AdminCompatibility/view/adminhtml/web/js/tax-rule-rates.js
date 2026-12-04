/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const dialog = document.querySelector('[data-tax-rate-manager]');
    const open = document.querySelector('[data-tax-rate-manage]');
    if (!dialog || !open) return;

    const field = open.closest('[data-tax-rule-field]');
    const select = field.querySelector('select');
    const form = dialog.querySelector('form');
    const choice = dialog.querySelector('[data-tax-rate-choice]');
    const fields = dialog.querySelector('[data-tax-rate-fields]');
    const error = dialog.querySelector('[data-tax-rate-error]');
    const close = dialog.querySelector('[data-tax-rate-close]');
    const remove = dialog.querySelector('[data-tax-rate-remove]');
    const confirm = dialog.querySelector('[data-tax-rate-confirm]');
    const confirmDelete = dialog.querySelector('[data-tax-rate-confirm-delete]');
    const cancelDelete = dialog.querySelector('[data-tax-rate-cancel-delete]');
    const actions = dialog.querySelector('[data-tax-rate-actions]');
    const save = form.querySelector('[type=submit]');
    const country = form.elements.namedItem('tax_country_id');
    const regionName = 'tax_region_id';
    const defaults = new Map([...fields.querySelectorAll('[name]')].map(input => [
        input.name, input.type === 'checkbox' ? Number(input.checked) : input.value,
    ]));
    let busy = false;
    let rateId = '';

    // A rate that failed to load hides its fields but keeps their space, so the dialog doesn't change size.
    const showFields = shown => {
        fields.inert = !shown;
        fields.classList.toggle('invisible', !shown);
    };
    // The delete question takes the foot's place, so the dialog keeps its size.
    const confirming = shown => {
        confirm.hidden = !shown;
        actions.hidden = shown;
    };
    const change = element => element.dispatchEvent(new Event('change', { bubbles: true }));
    const setError = (message = '') => {
        error.textContent = message;
        error.hidden = !message;
    };

    function updateControls() {
        fields.disabled = save.disabled = busy || fields.inert;
        choice.disabled = close.disabled = remove.disabled = confirmDelete.disabled = cancelDelete.disabled = busy;
        remove.hidden = !rateId;
        if (busy) dialog.setAttribute('aria-busy', 'true');
        else dialog.removeAttribute('aria-busy');
    }

    function fill(data = {}) {
        const value = name => data[name] ?? (name.startsWith('title[') && rateId ? '' : defaults.get(name));
        country.value = value(country.name);
        change(country);
        for (const input of fields.querySelectorAll('[name]')) {
            if (input === country) continue;
            const next = value(input.name);
            if (input.type === 'checkbox') input.checked = Number(next) === 1;
            else input.value = input.name === regionName && String(next) === '0' ? '' : next;
            if (input.type === 'checkbox' || input instanceof HTMLSelectElement) change(input);
        }
    }

    async function request(url, data) {
        data.set('form_key', form.elements.namedItem('form_key').value);
        const response = await fetch(url, {
            method: 'POST', body: data, mode: 'same-origin', redirect: 'error',
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
        const result = response.ok && await response.json();
        if (!result?.success) throw new Error(result?.error_message || dialog.dataset.error);
        return result;
    }

    async function selectRate() {
        rateId = '';
        confirming(false);
        setError();
        if (!choice.value) {
            fill();
            showFields(true);
            updateControls();
            return;
        }

        busy = fields.inert = true;
        updateControls();
        try {
            const result = await request(dialog.dataset.load, new URLSearchParams({ id: choice.value }));
            if (String(result.result?.tax_calculation_rate_id) !== choice.value) throw new Error(dialog.dataset.error);
            rateId = choice.value;
            fill(result.result);
            showFields(true);
        } catch (exception) {
            showFields(false);
            setError(exception.message);
        } finally {
            busy = false;
            updateControls();
        }
    }

    async function updateRate(deleting) {
        if (busy || fields.inert || (deleting && !rateId)) return;
        const params = deleting ? new URLSearchParams() : new URLSearchParams(new FormData(form));
        if (rateId) params.set('tax_calculation_rate_id', rateId);
        busy = true;
        setError();
        updateControls();
        let failed = false;
        try {
            const result = await request(deleting ? dialog.dataset.delete : form.action, params);
            const option = [...select.options].find(entry => entry.value === rateId);
            if (deleting) {
                option?.remove();
            } else {
                const savedId = String(result.tax_calculation_rate_id);
                if (!/^[1-9]\d*$/.test(savedId) || (rateId && rateId !== savedId)) throw new Error(dialog.dataset.error);
                const label = params.get('code').trim();
                if (option) option.text = label;
                else select.add(new Option(label, savedId, false, !rateId));
            }
            change(select);
            dialog.close();
        } catch (exception) {
            setError(exception.message);
            failed = true;
            if (deleting) confirming(false);
        } finally {
            busy = false;
            updateControls();
        }
        if (failed && deleting) remove.focus();
    }

    open.addEventListener('click', () => {
        choice.replaceChildren(new Option(dialog.dataset.newRate, ''), ...[...select.options]
            .filter(option => option.value && !option.disabled)
            .map(option => new Option(option.label, option.value)));
        selectRate();
        dialog.showModal();
    });
    choice.addEventListener('change', selectRate);
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => {
        if (busy) event.preventDefault();
    });
    remove.addEventListener('click', () => {
        confirming(true);
        cancelDelete.focus();
    });
    cancelDelete.addEventListener('click', () => {
        confirming(false);
        remove.focus();
    });
    confirmDelete.addEventListener('click', () => updateRate(true));
    form.addEventListener('submit', event => {
        event.preventDefault();
        updateRate(false);
    });
})();
