/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    function setAvailable(control, available) {
        const field = control.closest('[data-config-field]');
        control.toggleAttribute('data-config-unavailable', !available);
        control.disabled = !available || control.hasAttribute('data-config-locked')
            || Boolean(field.querySelector('[data-config-inherit]')?.checked) || Boolean(field.closest('[hidden]'));
    }

    function setVisible(control, visible) {
        const field = control.closest('[data-config-field]');
        field.toggleAttribute('data-config-widget-hidden', !visible);
        if (!field.hasAttribute('data-config-depends')) field.hidden = !visible;
    }

    function bindCountries(mode, widget) {
        const countries = document.getElementById(widget.countriesId);
        if (!countries) return;
        countries.closest('[data-config-field]').querySelector('[data-config-empty]')
            ?.setAttribute('data-config-empty-when-unavailable', '');

        const update = (clear) => {
            const available = mode.value === '1';
            if (clear && !available && widget.kind === 'shippingCountries') {
                countries.selectedIndex = -1;
                countries.dispatchEvent(new Event('change'));
            }
            setAvailable(countries, available);
        };
        update(false);
        mode.addEventListener('change', () => update(true));
    }

    function bindFreeMethod(method, widget) {
        const cutoff = document.getElementById(widget.cutoffId);
        if (!cutoff) return;
        const update = () => setAvailable(cutoff, method.value !== '');
        update();
        method.addEventListener('change', update);
    }

    function bindDhlUnits(unit, widget) {
        const labels = Object.entries(widget.dimensions).map(([id, text]) => [
            document.getElementById(id)?.closest('[data-config-field]')?.querySelector('[data-config-label]'),
            text,
        ]);
        const weightNote = document.getElementById(widget.weightNoteId);
        const update = () => {
            const value = unit.value === 'K' ? 'K' : 'L';
            for (const [label, text] of labels) {
                if (label) label.textContent = text + ' (' + widget.units[value] + ')';
            }
            if (weightNote) weightNote.textContent = widget.weightNotes[value];
        };
        update();
        unit.addEventListener('change', update);
    }

    function bindUpsType(type, widget) {
        const get = name => document.getElementById(widget.prefix + name);
        const active = get('active');
        const origin = get('origin_shipment');
        const allowed = get('allowed_methods');
        const free = get('free_method');
        if (!active || !origin || !allowed || !free) return;

        const names = new Set(Object.values(widget.fields).flat());
        const storedType = type.value;
        const storedOrigin = origin.value;
        const chosen = new Map();
        let methodGroup;

        function updateMethods(group) {
            if (group === methodGroup) return;
            if (methodGroup) {
                chosen.set(methodGroup, {
                    allowed: [...allowed.selectedOptions].map(option => option.value),
                    free: free.value,
                });
            }
            methodGroup = group;
            const options = widget.methods[group] ?? [];
            const storedGroup = storedType === 'UPS' ? 'default' : storedOrigin;
            const state = chosen.get(group) ?? {
                allowed: group === storedGroup ? widget.selectedMethods : options.map(option => option.value),
                free: group === 'default' || group === storedOrigin ? widget.selectedFreeMethod : '',
            };
            allowed.replaceChildren(...options.map(({ label, value }) => new Option(label, value, false, state.allowed.includes(value))));
            free.replaceChildren(new Option(widget.emptyLabel, ''), ...options.map(({ label, value }) => new Option(label, value)));
            free.value = options.some(option => option.value === state.free) ? state.free : '';
            allowed.dispatchEvent(new Event('change'));
            free.dispatchEvent(new Event('change'));
        }

        function update() {
            const mode = Object.hasOwn(widget.fields, type.value) ? type.value : 'UPS_XML';
            const enabled = active.value === '1';
            const visible = widget.fields[mode];
            const required = widget.required[mode];
            for (const name of names) {
                const control = get(name);
                if (!control) continue;
                const show = visible.includes(name)
                    && (mode !== 'UPS_XML' || enabled || !widget.hideInactiveXml.includes(name));
                const requiresValue = required.includes(name);
                control.required = show && enabled && requiresValue;
                setVisible(control, show);
                setAvailable(control, show && (enabled || !requiresValue));
            }
            updateMethods(mode === 'UPS' ? 'default' : origin.value);
        }

        update();
        for (const control of [type, active, origin]) control.addEventListener('change', update);
    }

    function bindTableRates(control, widget) {
        const condition = document.getElementById(widget.conditionId);
        if (!condition) return;
        const marker = control.closest('[data-config-field]').querySelector('[data-config-empty]');
        if (!marker && !control.matches('[data-config-table-rates-export]')) return;
        condition.addEventListener('change', () => {
            if (marker) {
                marker.value = `_${condition.value}/${Math.random()}`;
                return;
            }
            const url = new URL(control.href);
            url.searchParams.set('conditionName', condition.value);
            control.href = url.href;
        });
    }

    const bind = {
        shippingCountries: bindCountries,
        paymentCountries: bindCountries,
        shippingFreeMethod: bindFreeMethod,
        dhlUnits: bindDhlUnits,
        upsType: bindUpsType,
        tableRates: bindTableRates,
    };

    for (const row of document.querySelectorAll('[data-config-widget]')) {
        const widget = JSON.parse(row.dataset.configWidget);
        if (Object.hasOwn(bind, widget.kind)) {
            const control = row.querySelector('[data-config-input], [data-config-table-rates-export]');
            if (control) bind[widget.kind](control, widget);
        }
    }
})();
