/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

document.addEventListener('alpine:init', () => {
    const unicode = '\\u00A0-\\uD7FF\\uF900-\\uFDCF\\uFDF0-\\uFFEF';
    const mailbox = `[a-z0-9,!#$%&'*+/=?^_\`{|}~\\-${unicode}]+`;
    const domain = `[a-z0-9\\-${unicode}]+`;
    const email = new RegExp(`^${mailbox}(?:\\.${mailbox})*@${domain}(?:\\.${domain})*\\.[a-z${unicode}]{2,}$`, 'i');
    // The page's width, not the window's: a docked second menu level narrows the page (shell.js).
    const wideDirectory = (window.hyvaAdminPageQuery?.('52rem') ?? window.matchMedia('(min-width: 68rem)'));
    const requiredRules = new Set(['required-entry', 'required-number', 'validate-greater-than-one', 'validate-per-page-value']);
    const lengthRule = /^(minimum|maximum)-length-(\d+)$/;
    let groupStateRequests = Promise.resolve();

    function parseNumber(value) {
        const dot = value.indexOf('.');
        const comma = value.indexOf(',');
        if (comma !== -1) {
            value = dot === -1 || comma > dot
                ? value.replace('.', '').replace(',', '.')
                : value.replace(',', '');
        }
        return parseFloat(value);
    }

    function inBounds(minimum, maximum, from, to) {
        return (from === undefined || minimum >= parseNumber(from))
            && (to === undefined || maximum <= parseNumber(to));
    }

    function isNumberInRange(value, tokens, pattern) {
        const number = parseNumber(value);
        const range = tokens.map(token => pattern.exec(token)).findLast(Boolean);
        return !Number.isNaN(number) && (!range || inBounds(number, number, range[1], range[2]));
    }

    function isRangeValid(value, tokens) {
        const range = /^\d+$/.test(value) ? [value, value] : /^(-?\d+)?-(-?\d+)?$/.exec(value)?.slice(1);
        if (!range) {
            return false;
        }
        const [minimum, maximum] = range.map(number => number === undefined ? NaN : parseNumber(number));
        return !(minimum > maximum) && tokens.every(token => {
            const bounds = /^range-(-?\d+)?-(-?\d+)?$/.exec(token);
            return !bounds || inBounds(minimum, maximum, bounds[1], bounds[2]);
        });
    }

    function failedLength(value, tokens) {
        return tokens.map(token => lengthRule.exec(token)).find(bound => bound && (
            bound[1] === 'maximum'
                ? value.length > Number(bound[2])
                : value.trim() !== '' && value.length < Number(bound[2])
        ));
    }

    function isJson(value) {
        try {
            JSON.parse(value);
            return true;
        } catch {
            return false;
        }
    }

    const rules = {
        'required-entry': value => value.trim() !== '',
        'required-number': value => value.length > 0,
        digits: value => /^\d+$/.test(value),
        integer: value => /^-?\d+$/.test(value),
        'no-whitespace': value => /^\S+$/.test(value),
        'validate-number': value => !Number.isNaN(parseNumber(value)) && /^\s*-?\d*(\.\d*)?\s*$/.test(value),
        'validate-digits': value => /^\d+$/.test(value),
        'validate-number-range': (value, tokens) => isNumberInRange(value, tokens, /^number-range-(-?[\d.,]+)?-(-?[\d.,]+)?$/),
        'validate-digits-range': (value, tokens) => isNumberInRange(value, tokens, /^digits-range-(-?\d+)?-(-?\d+)?$/),
        'validate-range': isRangeValid,
        'validate-length': (value, tokens) => !failedLength(value, tokens),
        'validate-zero-or-greater': value => parseNumber(value) >= 0,
        'validate-greater-than-zero': value => parseNumber(value) > 0,
        'validate-greater-than-one': value => !(value <= 1),
        'validate-email': value => email.test(value),
        'validate-emails': value => value.trim() === '' || value.split(/[\s,]+/).every(address => email.test(address)),
        'validate-emailSender': value => /^(?!.*:)[\S ]+$/.test(value),
        'validate-url': value => /^(https?|ftp):\/\/[a-z0-9].*$/i.test(value.trim()),
        'validate-no-html-tags': value => !/<\/?\w+/.test(value),
        'validate-alphanum': value => /^[a-z0-9]+$/i.test(value),
        'positive-numeric': value => /^\d+(?:\.\d+)?$/.test(value) && Number(value) > 0,
        'validate-hex-colors': value => value.split(',').every(color => /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(color)),
        'single-hex-color-validator': value => /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(value),
        'validate-per-page-value-list': value => /^\d+(?:,\d+)*$/.test(value),
        'validate-per-page-value': (value, tokens, control) =>
            document.getElementById(control.id + '_values')?.value.split(',').includes(value),
        'validate-google-map-style': isJson,
        'validate-default-grid-size': (value, tokens, control) => !(parseInt(value, 10) > parseInt(
            control.form?.elements.namedItem('groups[pagebuilder][fields][column_grid_max][value]')?.value, 10
        )),
    };

    // refreshFields() runs on every keystroke over every field: write a state only when it changes, since each
    // write restyles the page and wakes the observers of the control (pickers, toggles).
    function setState(element, property, value) {
        if (element[property] !== value) element[property] = value;
    }

    function openGroups(element) {
        let group = element.closest('[data-config-group]');
        while (group) {
            group.open = true;
            group = group.parentElement.closest('[data-config-group]');
        }
    }

    function storeGroupState(group) {
        const state = group.querySelector(':scope > [data-config-state]');
        if (state) {
            state.value = group.open ? '1' : '0';
        }
    }

    function paypalActivation(form) {
        if (!form.dataset.paypalActivation) return null;
        const config = JSON.parse(form.dataset.paypalActivation);
        const activation = document.getElementById(config.control);
        const context = config.context ? document.getElementById(config.context) : null;
        const bundled = config.bundled ? document.getElementById(config.bundled) : null;
        const credit = config.credit ? document.getElementById(config.credit) : null;
        const creditOrder = config.creditSort ? document.getElementById(config.creditSort)?.closest('[data-config-field]') : null;
        const vault = config.vault ? document.getElementById(config.vault) : null;
        const credentials = document.getElementById(config.credentials);
        if (!activation || !credentials) return null;

        const activationField = activation.closest('[data-config-field]');
        const notice = activationField.querySelector('[data-config-activation-notice]');
        const pendingSwitch = activationField.querySelector('[data-config-paypal-switch]');
        const requiredFields = [...credentials.querySelectorAll('[data-config-field]:not([data-config-activation-optional])')];
        const gated = [activation, vault].filter(Boolean);
        const dependent = context ?? bundled;
        const scopeControl = field => field.querySelector('[data-config-inherit]');
        const inherits = field => Boolean(scopeControl(field)?.checked);
        const editable = control => !control.hasAttribute('data-config-locked') && !inherits(control.closest('[data-config-field]'));
        const missing = field => {
            if (field.closest('[hidden]') || inherits(field)) return false;
            const input = field.querySelector('[data-config-input]');
            if (input?.type === 'file') {
                return field.querySelector('input[name$="[delete]"]')?.checked
                    || (!input.files.length && !field.querySelector('input[name$="[value][value]"]')?.value);
            }
            return input instanceof HTMLSelectElement ? input.selectedIndex < 0 : input?.value === '';
        };
        const setValue = (control, value, bubbles = false) => {
            if (control.value === value) return false;
            control.value = value;
            control.dispatchEvent(new Event('change', { bubbles }));
            return true;
        };
        const setDependent = (control, enabled) => {
            if (control.hasAttribute('data-config-locked')) return false;
            const inherit = scopeControl(control.closest('[data-config-field]'));
            if (inherit && !inherit.hasAttribute('data-config-locked')) inherit.checked = false;
            return setValue(control, enabled ? '1' : '0');
        };
        const originallyActive = activation.value === '1';
        const originallyInherited = inherits(activationField);
        const shared = config.sharedExpress;
        let active = originallyActive;
        let expressActive = active && (!bundled || bundled.value === '1');
        let initial = true;
        let switched = false;
        let disableStandalone = false;

        pendingSwitch?.querySelector('[data-config-paypal-undo]').addEventListener('click', () => {
            switched = false;
            disableStandalone = false;
            pendingSwitch.hidden = true;
            setValue(activation, '0', true);
            (document.getElementById(activation.id + '-trigger') ?? activation).focus();
        });

        form.addEventListener('formdata', ({ formData }) => {
            for (const control of [...gated, dependent, credit].filter(Boolean)) {
                const includeCredit = control === credit && (!shared || originallyActive || switched);
                if (editable(control) && control.hasAttribute('data-config-unavailable')
                    && (control === bundled || includeCredit || (control !== credit && control.value === '0'))
                ) {
                    formData.set(control.name, control.value);
                }
            }
            if (switched) {
                for (const name of config.switch.fields) formData.set(name, '0');
            }
            if (disableStandalone) {
                for (const name of config.standalone.fields) formData.set(name, '0');
            }
            if (shared) {
                const inherited = inherits(activationField);
                if (shared.credit && inherited !== originallyInherited) {
                    formData.set(shared.express, inherited ? '0' : '1');
                    if (inherited) formData.set(shared.credit, '0');
                } else if (active !== originallyActive || switched) {
                    formData.set(shared.express, active ? '1' : '0');
                }
            }
        });

        return () => {
            const incomplete = requiredFields.some(missing);
            let changed = false;
            let unavailable = false;
            for (const control of gated) {
                const locked = editable(control) && incomplete;
                control.toggleAttribute('data-config-unavailable', locked);
                changed = (locked && setValue(control, '0')) || changed;
                unavailable ||= locked;
            }
            if (notice) notice.hidden = !unavailable;
            if (!initial && config.switch && pendingSwitch && !switched && editable(activation) && activation.value === '1') {
                switched = window.confirm(config.switch.message);
                if (!switched) changed = setValue(activation, '0') || changed;
            }
            const enabled = activation.value === '1';
            if (dependent) {
                dependent.toggleAttribute('data-config-unavailable', !enabled);
                if ((context && initial && !enabled) || enabled !== active) {
                    changed = setDependent(dependent, enabled) || changed;
                }
            }
            if (credit) {
                const available = enabled && (!bundled || bundled.value === '1');
                credit.toggleAttribute('data-config-unavailable', !available);
                if ((initial && !shared && !available) || available !== expressActive) {
                    changed = setDependent(credit, available) || changed;
                }
                if (creditOrder && creditOrder.hasAttribute('data-config-widget-hidden') === available) {
                    creditOrder.toggleAttribute('data-config-widget-hidden', !available);
                    changed = true;
                }
                expressActive = available;
            }
            if (config.standalone && enabled && !active) disableStandalone = true;
            if (pendingSwitch) pendingSwitch.hidden = !switched && !(disableStandalone && config.standalone?.enabled);
            active = enabled;
            initial = false;
            return changed;
        };
    }

    Alpine.data('hyvaAdminConfig', () => ({
        dirty: false,
        saving: false,
        startingScope: '',
        validationMessages: {},
        dependentElements: [],
        fields: [],
        refreshPaypal: null,
        directoryWide: null,

        init() {
            // A recovered draft is printed with unsaved changes.
            this.dirty = this.$root.hasAttribute('data-dirty');
            wideDirectory.addEventListener('change', () => this.syncDirectoryMode());
            this.$nextTick(() => {
                this.syncDirectoryMode();
                this.startingScope = this.$refs.scope?.value || '';
                const form = this.$refs.form;
                if (!form) {
                    return;
                }

                this.validationMessages = JSON.parse(this.$root.dataset.validationMessages);
                this.dependentElements = Array.from(form.querySelectorAll('[data-config-depends]'), element => ({
                    element,
                    rules: JSON.parse(element.dataset.configDepends),
                }));
                this.fields = Array.from(form.querySelectorAll('[data-config-field]'));
                this.refreshPaypal = paypalActivation(form);
                this.refreshFields();
                this.openLinkedGroup();
            });
        },

        syncDirectoryMode() {
            if (this.directoryWide !== wideDirectory.matches) {
                this.directoryWide = wideDirectory.matches;
                this.$refs.directory.open = this.directoryWide;
            }
        },

        refreshDependencies() {
            for (const dependency of this.dependentElements) {
                setState(dependency.element, 'hidden', dependency.element.hasAttribute('data-config-widget-hidden')
                    || !dependency.rules.every(({ id, values, negative }) => {
                        const source = document.getElementById(id);
                        return !source || values.map(String).includes(source.value) !== Boolean(negative);
                    }));
            }
            // "N settings are set higher up": the group's read-only rows its dependencies show now.
            for (const toggle of this.$root.querySelectorAll('[data-config-locked-toggle]')) {
                const shown = toggle.parentElement.querySelectorAll(':scope > [data-config-locked-row]:not([hidden])').length;
                const count = toggle.querySelector('[data-config-locked-count]');
                if (count && count.textContent !== String(shown)) count.textContent = String(shown);
                setState(toggle, 'hidden', shown === 0);
            }
        },

        refreshFields() {
            this.refreshDependencies();
            if (this.refreshPaypal?.()) this.refreshDependencies();
            for (const field of this.fields) {
                const controls = field.querySelectorAll('[data-config-input]');
                if (!controls.length) {
                    continue;
                }
                const inherit = field.querySelector('[data-config-inherit]');
                const empty = field.querySelector('[data-config-empty]');
                // A module script that only hides a row still submits it; data-config-post-hidden keeps that.
                const hidden = field.closest('[hidden]') !== null
                    && !(field.hasAttribute('data-config-post-hidden') && field.parentElement.closest('[hidden]') === null);
                if (inherit) {
                    setState(inherit, 'disabled', hidden || inherit.hasAttribute('data-config-locked'));
                }
                for (const control of controls) {
                    setState(control, 'disabled', hidden || control.hasAttribute('data-config-locked')
                        || control.hasAttribute('data-config-unavailable') || Boolean(inherit?.checked));
                    this.validate(control);
                    // sortable-list.js follows its order inputs only once a list is used, so Override enables the handles here.
                    if (control.hasAttribute('data-sortable-order')) {
                        const handle = control.closest('[data-sortable-item]')?.querySelector('[data-sortable-handle]');
                        if (handle) setState(handle, 'disabled', control.disabled);
                    }
                }
                for (const action of field.querySelectorAll('[data-config-row-action]')) {
                    setState(action, 'disabled', hidden || action.hasAttribute('data-config-locked') || Boolean(inherit?.checked));
                }
                if (empty) {
                    setState(empty, 'disabled', controls[0].disabled && !(empty.hasAttribute('data-config-empty-when-unavailable')
                        && !hidden && !inherit?.checked && !controls[0].hasAttribute('data-config-locked')));
                }
            }
        },

        validate(control) {
            const value = control.value;
            const tokens = control.dataset.validation.split(' ');
            const failed = control.willValidate && tokens.find(rule =>
                Object.hasOwn(rules, rule) && (value !== '' || requiredRules.has(rule)) && !rules[rule](value, tokens, control)
            );
            let message = failed ? this.validationMessages[failed] : '';
            if (failed === 'validate-length') {
                const [, type, length] = failedLength(value, tokens);
                message = this.validationMessages[type + '-length'].replace('%1', length);
            }
            control.setCustomValidity(message);
            if (!failed) {
                control.removeAttribute('aria-invalid');
            }
        },

        fieldChanged(event) {
            const widget = event?.target.closest('[data-config-widget]')?.dataset.configWidget;
            if (widget) {
                const data = JSON.parse(widget);
                if (data.kind === 'merchantCountry' && (event.type === 'input' || this.previewMerchantCountry(event.target, data))) {
                    return;
                }
            }
            // leave-guard.js asks before the page is left with these changes; the header and Discard read it too.
            if (!this.dirty) {
                this.dirty = true;
                this.$root.toggleAttribute('data-dirty', true);
            }
            this.refreshFields();
        },

        previewMerchantCountry(control, widget) {
            const inherit = control.hasAttribute('data-config-inherit');
            if (inherit && (!control.checked || !widget.inherit)) {
                return false;
            }
            if (this.dirty && !window.confirm(widget.confirm)) {
                if (inherit) {
                    control.checked = false;
                    this.refreshFields();
                } else {
                    control.value = [...control.options].find(option => option.defaultSelected)?.value ?? '';
                    control.dispatchEvent(new Event('change'));
                }
                return true;
            }
            const url = inherit ? widget.inherit : /^[A-Z]{2}$/i.test(control.value)
                ? widget.preview.replace('__country__', control.value) : widget.reset;
            document.dispatchEvent(new Event('hyva:admin-editor:leave'));
            window.location.assign(url);
            return true;
        },

        rowAction(event) {
            const action = event.target.closest('[data-config-row-action]');
            if (!action || action.disabled) {
                return;
            }

            const widget = action.closest('[data-config-rows]');
            const remove = action.dataset.configRowAction === 'remove';
            let row;
            let focus;
            if (remove) {
                row = action.closest('[data-config-row]');
                const sibling = row.nextElementSibling || row.previousElementSibling;
                focus = sibling?.querySelector('[data-config-row-action="remove"]')
                    || widget.querySelector('[data-config-row-action="add"]');
                row.remove();
            } else {
                row = widget.querySelector('template').content.firstElementChild.cloneNode(true);
                // Magento's field array row id (`_<time>_<milliseconds>`), unique within the field.
                let time = Date.now();
                while (widget.querySelector(`[name*="[_${time}_${time % 1000}]"]`)) {
                    time++;
                }
                const key = `_${time}_${time % 1000}`;
                for (const element of row.querySelectorAll('[id], [name], [for]')) {
                    for (const attribute of ['id', 'name', 'for']) {
                        const value = element.getAttribute(attribute);
                        if (value) {
                            element.setAttribute(attribute, value.replace('__row__', key));
                        }
                    }
                }
                if (action.dataset.configRowAction === 'add-after') {
                    action.closest('[data-config-row]').after(row);
                } else {
                    widget.querySelector('[data-config-row-list]').append(row);
                }
                focus = row.querySelector('[data-config-input]');
            }

            this.$root.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', { detail: { row, remove } }));
            this.fieldChanged();
            focus?.focus();
        },

        // "N settings are set higher up · Show": unfold or fold a group's read-only rows.
        toggleLocked(event) {
            const button = event.currentTarget;
            const folded = button.closest('.ha-config-fields').toggleAttribute('data-config-locked-folded');
            const word = button.querySelector('[data-show]');
            button.setAttribute('aria-expanded', String(!folded));
            word.textContent = folded ? word.dataset.show : word.dataset.hide;
        },

        groupToggled(event) {
            storeGroupState(event.target);
        },

        groupDisclosure(event) {
            if (!event.isTrusted || event.defaultPrevented) return;
            const group = event.currentTarget.parentElement;
            const current = group.open;
            const form = this.$refs.form;
            const url = form.dataset.configStateUrl;
            const formKey = form.elements.namedItem('form_key')?.value;
            if (!url || !formKey) return;

            window.setTimeout(() => {
                if (group.open === current) return;
                const data = new URLSearchParams({
                    form_key: formKey,
                    isAjax: 'true',
                    container: group.id,
                    value: group.open ? '1' : '0',
                });
                groupStateRequests = groupStateRequests.then(() => window.hyvaAdminUtils.post(url, data, {
                    as: 'response', keepalive: true,
                })).catch(() => {});
            }, 0);
        },

        submitConfig(event) {
            if (this.saving) {
                event.preventDefault();
                return;
            }
            this.saving = true;
            event.currentTarget.querySelectorAll('[data-config-group]').forEach(storeGroupState);
        },

        resetSaving() {
            this.saving = false;
        },

        openInvalidGroup(event) {
            event.target.setAttribute('aria-invalid', 'true');
            openGroups(event.target);
        },

        openLinkedGroup() {
            const id = window.location.hash.slice(1).replace(/-link$/, '');
            const form = this.$refs.form;
            const prefix = form?.dataset.sectionId + '_';
            const preparedId = id.startsWith(prefix) ? form.dataset.preparedSectionId + id.slice(prefix.length - 1) : id;
            const element = document.getElementById(id) ?? document.getElementById(preparedId);
            if (element && form?.contains(element)) {
                openGroups(element);
                element.scrollIntoView({ block: 'nearest' });
            }
        },

        changeScope(event) {
            const select = event.currentTarget;
            const dirty = this.dirty || this.$root.querySelector('[data-config-frame][data-config-dirty]');
            if (dirty && !window.confirm(select.dataset.confirm)) {
                select.value = this.startingScope;
                return;
            }
            // Asked here, so a refusal can put the select back; the page then leaves without asking again.
            document.dispatchEvent(new Event('hyva:admin-editor:leave'));
            window.location.assign(select.value);
        },
    }));
});
