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
    const requiredRules = new Set([
        'required-entry', 'required-number', 'validate-greater-than-one', 'validate-per-page-value', 'validate-select',
    ]);
    // mage/validation.js's ipv4 pattern, as Magento writes it.
    const ipv4 = /^(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)\.(25[0-5]|2[0-4][0-9]|[01]?[0-9][0-9]?)$/i;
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
        // mage/validation.js: never optional, an empty value or "none" fails; a multiselect fails with nothing chosen.
        'validate-select': (value, tokens, control) => control.multiple
            ? control.selectedOptions.length > 0
            : value !== 'none' && value !== '',
        'validate-identifier': value => /^[a-z0-9][a-z0-9_\/-]+(\.[a-z0-9_-]+)?$/.test(value),
        ipv4: value => ipv4.test(value),
    };

    // refreshFields() runs on every keystroke over every field: write a state only when it changes, since each
    // write restyles the page and wakes the observers of the control (pickers, toggles).
    function setState(element, property, value) {
        if (element[property] !== value) element[property] = value;
    }

    // True while the invalid events of one form check arrive (openInvalidGroup).
    let invalidPass = false;

    // Frames are open sections; only a big section's later frames are <details> that can be closed.
    function openGroups(element) {
        let group = element.closest('[data-config-group]');
        while (group) {
            if (group instanceof HTMLDetailsElement) group.open = true;
            group = group.parentElement.closest('[data-config-group]');
        }
    }

    const inheritOf = field => field.querySelector('[data-config-inherit]');
    // Inherits (Magento's "Use Website", "Use Default", "Use system value"): its value is not what is saved.
    const inheriting = field => {
        const inherit = inheritOf(field);
        return Boolean(inherit?.checked && !inherit.disabled);
    };

    /* A setting's state as text: what each of its named controls holds, and its inherit flag. */
    function fieldState(field) {
        return JSON.stringify(Array.from(field.querySelectorAll('[name]'), element => {
            if (element instanceof HTMLSelectElement) return Array.from(element.selectedOptions, option => option.value).join('\u0001');
            return element.type === 'checkbox' || element.type === 'radio' ? String(element.checked) : element.value;
        }));
    }

    /* Put a setting's controls back to the values the page was printed with (inheriting again shows the inherited
       value, not the override typed before). Pickers follow the change event; it does not bubble, so it is no edit. */
    function resetControls(field, inherit) {
        for (const control of field.querySelectorAll('input, select, textarea')) {
            if (control === inherit || control.type === 'hidden') continue;
            let changed = false;
            if (control.type === 'file') {
                // A chosen file is dropped: the empty value is the only one a file input takes.
                changed = control.value !== '';
                if (changed) control.value = '';
            } else if (control instanceof HTMLSelectElement) {
                for (const option of control.options) {
                    if (option.selected !== option.defaultSelected) {
                        option.selected = option.defaultSelected;
                        changed = true;
                    }
                }
            } else if (control.type === 'checkbox' || control.type === 'radio') {
                changed = control.checked !== control.defaultChecked;
                control.checked = control.defaultChecked;
            } else if (control.value !== control.defaultValue) {
                control.value = control.defaultValue;
                changed = true;
            }
            if (changed) control.dispatchEvent(new Event('change'));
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
        validationMessages: {},
        dependentElements: [],
        fields: [],
        fieldStates: new Map(),
        refreshPaypal: null,

        init() {
            // A recovered draft is printed with unsaved changes.
            this.dirty = this.$root.hasAttribute('data-dirty');
            this.$nextTick(() => {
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
                // Required while it has a value of its own: an inherited value is not checked, as it is not saved.
                form.querySelectorAll('[data-config-input][required]').forEach(control => control.setAttribute('data-config-required', ''));
                // An inherited setting stays editable but posts only its inherit flag, as Magento expects (its
                // controls were disabled before). Registered before PayPal's, which sets values of its own.
                form.addEventListener('formdata', ({ formData }) => {
                    for (const field of this.fields) {
                        if (!inheriting(field)) continue;
                        const inherit = inheritOf(field);
                        for (const element of field.querySelectorAll('[name]')) {
                            if (element !== inherit && !element.hasAttribute('data-config-always-post')) formData.delete(element.name);
                        }
                    }
                });
                this.refreshPaypal = paypalActivation(form);
                this.refreshFields();
                this.fields.forEach(field => this.fieldStates.set(field, fieldState(field)));
                this.openLinkedGroup();
            });
        },

        refreshDependencies() {
            for (const dependency of this.dependentElements) {
                setState(dependency.element, 'hidden', dependency.element.hasAttribute('data-config-widget-hidden')
                    || !dependency.rules.every(({ id, values, negative }) => {
                        const source = document.getElementById(id);
                        return !source || values.map(String).includes(source.value) !== Boolean(negative);
                    }));
            }
            // The settings that depend on one sit under it; with none of them shown, their indent goes too.
            for (const group of this.$root.querySelectorAll('[data-config-dependents]')) {
                const empty = !Array.from(group.children).some(child => !child.hidden && !child.hasAttribute('data-config-hidden-field'));
                if (group.hasAttribute('data-empty') !== empty) group.toggleAttribute('data-empty', empty);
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
                const inherited = Boolean(inherit?.checked);
                const empty = field.querySelector('[data-config-empty]');
                // A module script that only hides a row still submits it; data-config-post-hidden keeps that.
                const hidden = field.closest('[hidden]') !== null
                    && !(field.hasAttribute('data-config-post-hidden') && field.parentElement.closest('[hidden]') === null);
                if (inherit) {
                    setState(inherit, 'disabled', hidden || inherit.hasAttribute('data-config-locked'));
                }
                for (const control of controls) {
                    // An inherited value stays open for editing: changing it makes it an override (fieldChanged).
                    setState(control, 'disabled', hidden || control.hasAttribute('data-config-locked')
                        || control.hasAttribute('data-config-unavailable'));
                    if (control.hasAttribute('data-config-required')) setState(control, 'required', !inherited);
                    this.validate(control, inherited);
                    // sortable-list.js follows its order inputs only once a list is used, so Override enables the handles here.
                    if (control.hasAttribute('data-sortable-order')) {
                        const handle = control.closest('[data-sortable-item]')?.querySelector('[data-sortable-handle]');
                        if (handle) setState(handle, 'disabled', control.disabled);
                    }
                }
                for (const action of field.querySelectorAll('[data-config-row-action]')) {
                    setState(action, 'disabled', hidden || action.hasAttribute('data-config-locked'));
                }
                if (empty) {
                    setState(empty, 'disabled', controls[0].disabled && !(empty.hasAttribute('data-config-empty-when-unavailable')
                        && !hidden && !inherited && !controls[0].hasAttribute('data-config-locked')));
                }
            }
        },

        validate(control, inherited = false) {
            const value = control.value;
            const tokens = control.dataset.validation.split(' ');
            const failed = control.willValidate && !inherited && tokens.find(rule =>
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
            const target = event?.target;
            const field = target?.closest?.('[data-config-field]');
            if (field) {
                const inherit = inheritOf(field);
                if (inherit && target !== inherit && inheriting(field) && target.closest('input, select, textarea')) {
                    // Changing an inherited value makes it this scope's own (scope.js does it first where it runs).
                    inherit.checked = false;
                    inherit.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (target === inherit && inherit.checked && inherit.defaultChecked) {
                    resetControls(field, inherit);
                }
            }
            // leave-guard.js asks before the page is left with these changes; the header and Discard read it too.
            if (!this.dirty) {
                this.dirty = true;
                this.$root.toggleAttribute('data-dirty', true);
            }
            this.refreshFields();
            this.markChanged(field ? [field] : this.fields);
        },

        /* A setting whose changed state flips gains or loses data-config-changed, and the form says so. */
        markChanged(fields) {
            const form = this.$refs.form;
            for (const field of fields) {
                if (!this.fieldStates.has(field)) continue;
                const changed = fieldState(field) !== this.fieldStates.get(field);
                if (field.hasAttribute('data-config-changed') === changed) continue;
                field.toggleAttribute('data-config-changed', changed);
                form?.dispatchEvent(new CustomEvent('hyva-admin-config-changed', { bubbles: true, detail: { field, changed } }));
            }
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
            // Adding or removing a row of an inherited list makes the list this scope's own.
            const owner = action.closest('[data-config-field]');
            const inherit = owner && inheriting(owner) ? inheritOf(owner) : null;
            if (inherit) {
                inherit.checked = false;
                inherit.dispatchEvent(new Event('change', { bubbles: true }));
            }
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
            this.fieldChanged({ target: widget });
            // Reorderable rows (hyva_admin_sortable): number the grips again, the added row's included.
            if (widget.querySelector('[data-sortable-list]')) {
                widget.dispatchEvent(new CustomEvent('hyva:admin-sortable:mount', { bubbles: true }));
            }
            focus?.focus();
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
            const control = event.target;
            control.setAttribute('aria-invalid', 'true');
            openGroups(control);
            // The browser focuses the first invalid control only if it was shown when the form was checked; one in a
            // closed frame was not (the frame opens just now). Once the check is over, focus the first one there.
            if (invalidPass) return;
            invalidPass = true;
            setTimeout(() => {
                invalidPass = false;
                if (control.isConnected && document.activeElement !== control && !control.validity.valid) {
                    control.focus({ preventScroll: true });
                    control.scrollIntoView({ block: 'center' });
                }
            });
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
    }));
});
