/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function inheritControl(id) {
        return document.getElementById(id)?.closest('[data-config-field]')?.querySelector('[data-config-inherit]');
    }

    function bindRegion(row, widget, country) {
        country.addEventListener('change', () => {
            const previous = row.querySelector('[data-config-input]');
            const options = Object.hasOwn(widget.regions, country.value) ? widget.regions[country.value] : [];
            const control = document.createElement(options.length ? 'select' : 'input');
            const validation = new Set(widget.validation);
            if (options.length) {
                control.setAttribute('data-config-picker', '');
                control.add(new Option(widget.emptyLabel, ''));
                options.forEach(({ label, value }) => {
                    control.add(new Option(label, value, false, previous.value === value || previous.value === label));
                });
                if (widget.requiredWhenListed !== false) validation.add('required-entry');
            } else {
                control.type = 'text';
            }
            control.className = [...previous.classList].filter(name => name !== 'ha-picker-source').join(' ');
            control.disabled = previous.disabled;
            control.required = (options.length > 0 && widget.requiredWhenListed !== false) || widget.required;
            control.dataset.validation = [...validation].join(' ');
            for (const name of ['id', 'name', 'data-config-input', 'data-config-locked', 'aria-describedby']) {
                if (previous.hasAttribute(name)) {
                    control.setAttribute(name, previous.getAttribute(name));
                }
            }
            previous.replaceWith(control);
            control.dispatchEvent(new CustomEvent('hyva-admin-config-control-replaced', {
                bubbles: true,
                detail: { previous, control },
            }));
        });

        const useCountry = inheritControl(country.id);
        useCountry?.addEventListener('change', () => {
            if (useCountry.checked) {
                return;
            }
            const region = row.querySelector('[data-config-input]');
            for (const inherit of [inheritControl(region.id), inheritControl(widget.postcodeId)]) {
                if (inherit?.checked) {
                    inherit.click();
                }
            }
        });
    }

    function bindVat(row, widget, country) {
        const button = row.querySelector('[data-config-vat-action]');
        const status = row.querySelector('[data-config-vat-status]');
        const vat = document.getElementById(widget.valueId);
        const formKey = button?.form?.elements.namedItem('form_key');
        if (!button || !status || !vat || !formKey || !widget.allowed) {
            row.hidden = true;
            return;
        }

        let pending;
        const permitted = () => widget.countries.includes(country.value);
        const clearStatus = () => {
            pending?.abort();
            pending = undefined;
            button.disabled = button.hasAttribute('data-config-locked');
            status.textContent = '';
            status.classList.remove('text-danger');
        };
        row.hidden = !permitted();
        country.addEventListener('change', () => {
            vat.value = '';
            clearStatus();
            row.hidden = !permitted();
        });
        vat.addEventListener('input', clearStatus);
        button.addEventListener('click', async () => {
            if (pending || !permitted()) {
                return;
            }
            const request = new AbortController();
            pending = request;
            button.disabled = true;
            const body = new URLSearchParams({ country: country.value, vat: vat.value, form_key: formKey.value });
            let message = widget.error;
            let valid = false;
            try {
                const url = new URL(widget.url, document.baseURI);
                if (url.origin !== window.location.origin) {
                    return;
                }
                const response = await fetch(url, {
                    method: 'POST',
                    body,
                    signal: request.signal,
                    credentials: 'same-origin',
                    redirect: 'error',
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (response.ok) {
                    const result = await response.json();
                    valid = Number(result.valid) === 1;
                    message = typeof result.message === 'string' ? result.message : widget.error;
                }
            } catch {
                // Keep Magento's localized error when the request or response fails.
            } finally {
                if (!request.signal.aborted) {
                    pending = undefined;
                    button.disabled = false;
                    status.textContent = message;
                    status.classList.toggle('text-danger', !valid);
                }
            }
        });
    }

    function bindTaxRegion(row, widget, country) {
        const region = row.querySelector('select[data-config-input]');
        if (!region) return;

        const update = (replaceOptions) => {
            const options = widget.regions[country.value] ?? [];
            if (replaceOptions) {
                const value = region.value;
                region.replaceChildren(...[widget.wildcard, ...options]
                    .map(option => new Option(option.label, option.value, false, option.value === value)));
                region.dispatchEvent(new Event('change'));
            }
            const required = widget.requiredCountries.includes(country.value);
            region.required = required;
            const hidden = !widget.showAll && !required;
            row.toggleAttribute('data-config-widget-hidden', hidden);
            if (!row.hasAttribute('data-config-depends')) row.hidden = hidden;
        };
        update(false);
        country.addEventListener('change', () => update(true));
    }

    // Region widgets name the page's one copy of the regions list (config/field.phtml) instead of carrying it.
    const regionLists = {};
    function regionsOf(key) {
        if (!Object.hasOwn(regionLists, key)) {
            const data = [...document.querySelectorAll('script[data-config-regions]')]
                .find(script => script.dataset.configRegions === key);
            regionLists[key] = data ? JSON.parse(data.textContent) : {};
        }
        return regionLists[key];
    }

    for (const row of document.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (typeof widget.regions === 'string') {
            widget.regions = regionsOf(widget.regions);
        }
        const country = document.getElementById(widget.countryId);
        if (widget.kind === 'region' && country) {
            bindRegion(row, widget, country);
        } else if (widget.kind === 'taxRegion' && country) {
            bindTaxRegion(row, widget, country);
        } else if (widget.kind === 'vat') {
            if (country) {
                bindVat(row, widget, country);
            } else {
                row.hidden = true;
            }
        }
    }
})();
