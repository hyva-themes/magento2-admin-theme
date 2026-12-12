/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const form = document.querySelector('[data-order-draft-addresses]');
    if (!form) return;

    const same = form.querySelector('[data-order-same-address]');
    const shipping = form.querySelector('[data-order-address-form="shipping_address"]');
    const shippingValue = form.querySelector('[data-order-shipping-value]');
    const status = form.querySelector('[data-order-address-status]');
    const controls = form.querySelectorAll('button[type="submit"]');

    same?.addEventListener('change', () => {
        shipping.hidden = shipping.disabled = same.checked;
        shippingValue.value = same.checked ? '1' : '0';
    });

    for (const fieldset of form.querySelectorAll('[data-order-address-form]')) {
        const saved = fieldset.querySelector('[data-order-saved-address]');
        if (!saved) continue;
        const country = document.getElementById(fieldset.dataset.countryId);
        const prefix = fieldset.dataset.addressName + '[';
        const fieldName = name => name.slice(prefix.length, -1);
        const addressFields = [...fieldset.elements].filter(element =>
            element.name.startsWith(prefix) && !['save_in_address_book', 'customer_address_id'].includes(fieldName(element.name))
        );
        let applying = false;
        saved.addEventListener('change', () => {
            const option = saved.selectedOptions[0];
            if (!option?.dataset.address) return;
            const values = window.hyvaAdminUtils.json(option, 'address', {});
            applying = true;
            country.value = values.country_id ?? country.value;
            country.dispatchEvent(new Event('change'));
            for (const element of addressFields) {
                if (element === country || element.disabled || element.type === 'hidden') continue;
                const code = fieldName(element.name);
                const street = /^street\]\[(\d+)$/.exec(code);
                if (street) {
                    const lines = Array.isArray(values.street) ? values.street : String(values.street ?? '').split('\n');
                    element.value = values['street' + street[1]] ?? lines[Number(street[1])] ?? '';
                } else {
                    element.value = values[code] ?? '';
                }
                element.dispatchEvent(new Event('change'));
            }
            applying = false;
        });
        for (const element of addressFields) {
            const detach = () => {
                if (applying || !saved.value) return;
                saved.value = '';
                saved.dispatchEvent(new Event('change'));
            };
            element.addEventListener('input', detach);
            element.addEventListener('change', detach);
        }
    }

    const setBusy = busy => {
        for (const button of controls) button.disabled = busy;
        form.setAttribute('aria-busy', String(busy));
    };

    const announce = (element, message, error = false) => {
        element.textContent = message;
        element.classList.toggle('text-danger', error);
        element.classList.toggle('text-muted', !error);
    };

    const post = async (url, body, signal) => {
        const response = await fetch(url, {
            method: 'POST', body, signal, cache: 'no-store', mode: 'same-origin', redirect: 'error',
        });
        return [response.ok, await response.json()];
    };

    const save = async payload => {
        const [ok, result] = await post(form.action, payload);
        if (!ok || typeof result.message !== 'string') {
            return typeof result.error === 'string' ? result.error : form.dataset.error;
        }
        const rendered = new DOMParser().parseFromString(result.message, 'text/html');
        return rendered.querySelector('.message-error, .message-warning, .error')?.textContent.trim() ?? '';
    };

    const busy = () => form.getAttribute('aria-busy') === 'true';

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy()) return;
        setBusy(true);
        announce(status, form.dataset.working);
        try {
            const error = await save(new URLSearchParams(new FormData(form)));
            if (error) {
                announce(status, error, true);
                return;
            }
            if (event.submitter?.dataset.continue) {
                location.assign(event.submitter.dataset.continue);
            } else {
                announce(status, form.dataset.saved);
            }
        } catch (error) {
            announce(status, form.dataset.error, true);
        } finally {
            setBusy(false);
        }
    });
    setBusy(false);

    if (!form.dataset.orderVat) return;
    const settings = window.hyvaAdminUtils.json(form, 'orderVat');
    if (!settings) return;
    const resetVat = new EventTarget();
    const formKey = window.hyvaAdminUtils.formKey(form);
    const token = form.querySelector('[data-order-draft-token]');

    for (const control of form.querySelectorAll('[data-order-vat-control]')) {
        const fieldset = control.closest('[data-order-address-form]');
        const country = document.getElementById(fieldset.dataset.countryId);
        const vat = document.getElementById(control.dataset.orderVatControl);
        const check = control.querySelector('[data-order-vat-check]');
        const offer = control.querySelector('[data-order-vat-offer]');
        const apply = control.querySelector('[data-order-vat-apply]');
        const dismiss = control.querySelector('[data-order-vat-dismiss]');
        const feedback = control.querySelector('[data-order-vat-status]');
        let revision = 0;
        let suggested = '';
        let validation = null;
        const report = (message, error = false) => announce(feedback, message, error);
        const clear = () => {
            revision += 1;
            validation?.abort();
            validation = null;
            check.disabled = false;
            suggested = '';
            if (offer.contains(document.activeElement)) check.focus();
            offer.hidden = true;
            report('');
        };
        country.addEventListener('change', clear);
        vat.addEventListener('input', clear);
        vat.addEventListener('change', clear);
        same?.addEventListener('change', clear);
        resetVat.addEventListener('change', clear);
        dismiss.addEventListener('click', () => {
            clear();
            report(settings.valid);
        });
        check.disabled = false;

        check.addEventListener('click', async () => {
            if (busy()) return;
            clear();
            const value = vat.value.trim();
            if (!value) {
                report(settings.missing, true);
                vat.focus();
                return;
            }
            const started = revision;
            validation = new AbortController();
            check.disabled = true;
            report(settings.checking);
            try {
                const [ok, result] = await post(settings.url, new URLSearchParams({
                    form_key: formKey, store_id: settings.store, country: country.value, vat: value,
                }), validation.signal);
                if (started !== revision) return;
                if (!ok || !result.success || typeof result.valid !== 'boolean') {
                    report(settings.failed, true);
                } else if (!result.valid) {
                    report(settings.invalid, true);
                } else if (result.group === null) {
                    report(settings.valid);
                } else {
                    const group = String(result.group);
                    const label = Object.hasOwn(settings.groups, group) ? settings.groups[group] : '';
                    if (group !== '0' && group === settings.currentGroup) {
                        report(settings.valid + ' ' + settings.current);
                    } else if (!label || !settings.currentGroup || group === '0') {
                        report(settings.valid + ' ' + settings.unavailable);
                    } else {
                        suggested = group;
                        offer.hidden = false;
                        report(settings.valid + ' ' + settings.group.replace('%1', () => label));
                    }
                }
            } catch (error) {
                if (started === revision) report(settings.failed, true);
            } finally {
                if (started === revision) {
                    validation = null;
                    check.disabled = false;
                }
            }
        });

        apply.addEventListener('click', async () => {
            if (!suggested || busy()) return;
            const group = suggested;
            const started = revision;
            setBusy(true);
            apply.disabled = dismiss.disabled = true;
            report(settings.changing);
            try {
                const error = await save(new URLSearchParams({
                    form_key: formKey, [token.name]: token.value, operation: settings.operation,
                    group, current_group: settings.currentGroup,
                }));
                if (error) {
                    if (started === revision) report(error, true);
                    return;
                }
                settings.currentGroup = group;
                resetVat.dispatchEvent(new Event('change'));
                report(settings.changed.replace('%1', () => settings.groups[group]));
            } catch (error) {
                if (started === revision) report(form.dataset.error, true);
            } finally {
                apply.disabled = dismiss.disabled = false;
                setBusy(false);
            }
        });
    }
})();
