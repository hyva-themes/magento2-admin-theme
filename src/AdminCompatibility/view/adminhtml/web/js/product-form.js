/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const editor = document.querySelector('[data-product-editor]');
    if (!editor) return;

    // leave-guard.js asks before leaving while data-dirty is set; this form and the framed original page
    // (product-frame.js) both report through data-product-dirty.
    const syncDirty = () => editor.toggleAttribute('data-dirty', editor.hasAttribute('data-product-dirty'));
    new MutationObserver(syncDirty).observe(editor, { attributes: true, attributeFilter: ['data-product-dirty'] });
    syncDirty();

    const sections = editor.querySelector('[data-product-section-nav]');
    // The page's width, not the window's: a docked second menu level narrows the page (shell.js).
    const wide = (window.hyvaAdminPageQuery?.('47rem') ?? window.matchMedia('(min-width: 64rem)'));
    sections.open = wide.matches;
    wide.addEventListener('change', () => { sections.open = wide.matches; });

    // With unsaved changes the select goes back and the shared dialog asks (leave-guard.js), with Save; it goes on
    // to the chosen store view or attribute set from there. Without changes the page simply goes. A product not
    // created yet offers no Save: saving would create it and then open a blank form.
    const created = editor.hasAttribute('data-product-created');
    for (const select of editor.querySelectorAll('[data-product-context]')) {
        const initial = select.value;
        select.addEventListener('change', () => {
            const url = select.value;
            if (!url || url === initial) return;
            const guard = window.hyvaAdminLeaveGuard;
            if (editor.hasAttribute('data-product-dirty') && guard) {
                select.value = initial;
                guard.ask(url, { save: created });
            } else if (!editor.hasAttribute('data-product-dirty') || window.confirm(editor.dataset.confirmLeave)) {
                document.dispatchEvent(new Event('hyva:admin-editor:leave'));
                window.location.assign(url);
            } else {
                select.value = initial;
            }
        });
    }

    const form = editor.querySelector('[data-product-form]');
    if (!form) return;

    const attributeSet = editor.querySelector('[data-product-attribute-set]');
    const attributeSetInput = form.elements.namedItem('product[attribute_set_id]');
    const originalAttributeSet = attributeSetInput?.value;
    const attributeActions = editor.querySelectorAll('[data-product-attributes-open]');
    const saveButtons = editor.querySelectorAll('[data-product-save], [data-product-save-option]');
    // The Save options: a shared menu (menus.js), a popover after its toggle.
    const saveMenu = editor.querySelector('[data-product-save-options]');
    const saveToggle = editor.querySelector('[data-product-save-toggle]');
    const closeSaveMenu = () => { if (saveMenu?.matches(':popover-open')) saveMenu.hidePopover(); };
    const error = editor.querySelector('[data-product-submit-error]');
    const status = editor.querySelector('[data-product-status][data-unsaved]');
    const inputLimit = Number(form.dataset.productInputLimit);
    let submitting = false;
    let prepared = false;
    let loadingSet = false;
    if (saveMenu) {
        saveMenu.addEventListener('beforetoggle', event => {
            if (submitting && event.newState === 'open') event.preventDefault();
        });
        form.addEventListener('invalid', closeSaveMenu, true);
    }
    const urlKey = form.elements.namedItem('product[url_key]');
    const redirect = form.querySelector('[data-product-url-redirect] input[type="checkbox"]');
    if (urlKey && redirect) {
        const inheritUrlKey = form.elements.namedItem('use_default[url_key]');
        const syncRedirect = () => {
            // Magento gives the redirect checkbox the saved URL key as its value.
            redirect.disabled = urlKey.value === redirect.value || Boolean(inheritUrlKey?.checked);
        };
        urlKey.addEventListener('input', syncRedirect);
        inheritUrlKey?.addEventListener('change', syncRedirect);
        syncRedirect();
    }
    const hasWeight = form.elements.namedItem('product[product_has_weight]');
    const weight = form.elements.namedItem('product[weight]');
    // A virtual product's weight comes disabled by its "no weight" (Magento's switch), so it follows the select too.
    if (hasWeight && weight && hasWeight.tagName === 'SELECT' && !hasWeight.disabled
        && (!weight.disabled || hasWeight.value === '0')
    ) {
        // Asked as Shipped or Nothing to ship (choice cards), nothing to ship leaves the weight out of sight too.
        const asked = hasWeight.parentElement?.querySelector('[data-choice-cards-select]');
        const weightField = asked ? weight.closest('[data-product-field]') : null;
        const syncWeight = () => {
            weight.disabled = hasWeight.value === '0';
            if (weightField) {
                // The index's search shows a field again unless its condition says otherwise (section-index.js).
                weightField.dataset.productConditionMet = String(!weight.disabled);
                weightField.hidden = weight.disabled;
            }
        };
        hasWeight.addEventListener('change', syncWeight);
        syncWeight();
    }
    // Hints worked out from the prices as they are typed (field.phtml data-product-computed): "9% off" under the
    // special price, "margin 52%" under the cost. Nothing is posted from them.
    const computedHints = [...form.querySelectorAll('[data-product-computed]')];
    if (computedHints.length) {
        const amount = name => {
            const control = form.elements.namedItem(name);
            let text = String(control?.value ?? '').replace(/[^\d.,-]/g, '');
            // 1.234,56 and 1,234.56: with both, the last separator is the decimal one; alone, a point is and so is a
            // single comma (499,00).
            const both = text.includes('.') && text.includes(',');
            const decimal = both ? Math.max(text.lastIndexOf('.'), text.lastIndexOf(','))
                : text.includes('.') ? text.lastIndexOf('.')
                    : text.split(',').length === 2 ? text.indexOf(',') : -1;
            text = decimal === -1 ? text.replace(/[.,]/g, '')
                : text.slice(0, decimal).replace(/[.,]/g, '') + '.' + text.slice(decimal + 1);
            const number = text === '' ? NaN : Number(text);
            return Number.isFinite(number) ? number : NaN;
        };
        const percent = value => new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 0 })
            .format(value);
        const syncHints = () => {
            const price = amount('product[price]');
            for (const hint of computedHints) {
                const other = amount(hint.dataset.productComputed === 'discount' ? 'product[special_price]' : 'product[cost]');
                let value = NaN;
                if (price > 0 && other >= 0) {
                    value = hint.dataset.productComputed === 'discount'
                        ? (other < price ? (1 - other / price) * 100 : NaN)
                        : (price - other) / price * 100;
                }
                const help = hint.closest('[data-product-computed-help]');
                const notice = help?.querySelector('[data-product-computed-notice]')?.textContent.trim() ?? '';
                const shown = Number.isFinite(value)
                    && (hint.dataset.productComputed === 'margin' || Math.round(value) > 0);
                const text = shown ? hint.dataset.text.replace('%1', percent(Math.round(value))) : '';
                hint.textContent = text && notice ? ` · ${text}` : text;
                if (help) help.hidden = !text && !notice;
            }
        };
        form.addEventListener('input', event => {
            if (['product[price]', 'product[special_price]', 'product[cost]'].includes(event.target?.name)) syncHints();
        });
        syncHints();
    }
    const dependencies = [...form.querySelectorAll('[data-product-disabled-by]')].map(control => ({
        control,
        trigger: document.getElementById(control.dataset.productDisabledBy),
    }));
    for (const { control, trigger } of dependencies) {
        if (!trigger || control.hasAttribute('data-product-always-disabled')) continue;
        const sync = () => { control.disabled = trigger.checked; };
        trigger.addEventListener('change', sync);
        sync();
    }
    // "Use Config Settings" beside a value disables it, as Magento's checkbox does; Magento still posts the value.
    const configFlags = [...form.querySelectorAll('[data-product-config-flag]')].map(flag => ({
        flag, control: document.getElementById(flag.dataset.productConfigFlag),
    })).filter(({ control }) => control);
    for (const { flag, control } of configFlags) {
        const sync = () => { control.disabled = flag.checked; };
        flag.addEventListener('change', sync);
        sync();
    }
    // A field Magento disables while a switch is off, such as a gift card open amount; its value is still posted.
    const switched = [...form.querySelectorAll('[data-product-enabled-by]')].map(control => ({
        control, trigger: document.getElementById(control.dataset.productEnabledBy),
    })).filter(({ trigger }) => trigger);
    for (const { control, trigger } of switched) {
        const sync = () => { control.disabled = !trigger.checked; };
        trigger.addEventListener('change', sync);
        sync();
    }
    // Magento's greater-than-equals-to rule between two number fields.
    for (const control of form.querySelectorAll('[data-product-minimum-from]')) {
        const minimum = document.getElementById(control.dataset.productMinimumFrom);
        if (!minimum) continue;
        const check = () => {
            const low = minimum.value.trim();
            const high = control.value.trim();
            const invalid = low !== '' && high !== '' && Number.isFinite(Number(low)) && Number.isFinite(Number(high))
                && Number(high) < Number(low);
            control.setCustomValidity(invalid ? control.dataset.productMinimumMessage.replace('%1', low) : '');
        };
        control.addEventListener('input', check);
        minimum.addEventListener('input', check);
        check();
    }
    for (const field of form.querySelectorAll('[data-product-condition]')) {
        const trigger = document.getElementById(field.dataset.productCondition);
        if (!trigger) continue;
        const controls = field.matches('input') ? [field] : [...field.querySelectorAll('input, select, textarea')];
        const syncCondition = () => {
            const enabled = trigger.checked && !trigger.disabled;
            field.dataset.productConditionMet = String(enabled);
            field.hidden = !enabled;
            controls.forEach(control => { control.disabled = !enabled; });
        };
        trigger.addEventListener('change', syncCondition);
        syncCondition();
    }

    function valueOf(control) {
        if (control.type === 'checkbox') {
            return control.checked;
        }
        if (control.multiple) {
            return JSON.stringify(Array.from(control.selectedOptions, option => option.value));
        }

        return control.value;
    }

    const unsetBaseline = control => [control, control.dataset.productUnsetInitial ?? valueOf(control)];
    const unset = Array.from(form.querySelectorAll('[data-product-unset]'), unsetBaseline);
    form.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => {
        for (const field of fields) {
            field.querySelectorAll('[data-product-unset]').forEach(control => unset.push(unsetBaseline(control)));
        }
    });
    form.addEventListener('formdata', ({ formData }) => {
        if (urlKey && redirect) {
            formData.set(redirect.name, redirect.checked ? redirect.value : '');
        }
        for (const { control, trigger } of dependencies) {
            if (trigger?.checked && !control.hasAttribute('data-product-always-disabled')) {
                formData.set(control.name, control.value);
            }
        }
        // A field left untouched posts what Magento's form posts for it (its stored value, or empty); an empty
        // multiselect posts nothing, as there.
        for (const [control, initial] of unset) {
            if (control.form === form && valueOf(control) === initial) {
                formData.delete(control.name);
                if (control.multiple) {
                    formData.delete(control.name.slice(0, -2));
                } else if (control.dataset.productUnsetValue !== undefined) {
                    formData.set(control.name, control.dataset.productUnsetValue);
                }
            }
        }
        // A date another module keeps outside the product's attributes: Magento's date element posts it in its own
        // format (Hyva\AdminCompatibility\Model\Form\UiDateFormat), which that module's code reads.
        for (const control of form.querySelectorAll('input[data-product-date-format]')) {
            const date = /^(\d{4})-(\d{2})-(\d{2})$/.exec(control.value);
            if (date && control.name && formData.has(control.name)) {
                formData.set(control.name, control.dataset.productDateFormat.replace(/YYYY|DD|MM|M/g, token =>
                    ({ YYYY: date[1], DD: date[3], MM: date[2], M: String(Number(date[2])) })[token]));
            }
        }
        for (const { flag, control } of configFlags) {
            if (flag.checked && !flag.disabled) formData.set(control.name, control.value);
        }
        for (const { control } of switched) {
            if (control.disabled) formData.set(control.name, control.value);
        }
        for (const control of form.querySelectorAll('[data-product-use-config]:not(:disabled)')) {
            const useConfig = control.value === '2';
            formData.set(control.dataset.productUseConfig, useConfig ? '1' : '0');
            if (useConfig) formData.set(control.name, control.dataset.productConfigValue);
        }
    });

    function validate(input) {
        if (input.matches('[data-product-no-marginal-whitespace]')) {
            input.setCustomValidity(input.value === input.value.trim() ? '' : form.dataset.invalidWhitespace);
        }
    }

    for (const field of form.querySelectorAll('[data-product-mask]')) {
        const mask = field.dataset.productMask;
        const keys = [...new Set(Array.from(mask.matchAll(/{{([a-z0-9_]+)}}/gi), match => match[1]))];
        const sources = new Map(keys.map(key => [key, form.elements.namedItem(`product[${key}]`)]));
        let automatic = !field.value;
        const update = () => {
            if (!automatic || field.disabled) return;
            const empty = ![...sources.values()].some(source => source?.value);
            field.value = empty ? '' : mask.replace(/{{([a-z0-9_]+)}}/gi, (_, key) => sources.get(key)?.value || '')
                .replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, '')
                .replace(/{{widget\b[\s\S]*?}}/gi, '')
                .replace(/<[^>]+>/g, '');
            validate(field);
        };
        field.addEventListener('input', () => {
            automatic = !field.value;
            if (automatic && field.hasAttribute('data-product-mask-refill')) update();
        });
        for (const source of sources.values()) {
            if (!source || source === field) continue;
            source.addEventListener('input', update);
            source.addEventListener('change', update);
        }
    }

    function markDirty() {
        if (editor.hasAttribute('data-product-dirty')) return;
        editor.dataset.productDirty = '';
        if (status) window.hyvaAdminUtils.setText(status, status.dataset.unsaved);
    }

    function setSaving(saving, submitter = null) {
        submitting = saving;
        saveButtons.forEach(button => { button.disabled = saving && button !== submitter; });
        if (attributeSet) attributeSet.disabled = saving || form.hasAttribute('data-product-conversion-pending');
        if (saveMenu) {
            if (saving) closeSaveMenu();
            // Clean, an existing product keeps Save looking disabled (product-savebar.js).
            const clean = editor.hasAttribute('data-product-save-needs-changes') && !editor.hasAttribute('data-product-dirty');
            if (saving || clean) saveToggle.setAttribute('aria-disabled', 'true');
            else saveToggle.removeAttribute('aria-disabled');
        }
        editor.toggleAttribute('data-product-saving', saving);
        if (status) {
            window.hyvaAdminUtils.setText(status, saving
                ? status.dataset.saving
                : (editor.hasAttribute('data-product-dirty') ? status.dataset.unsaved : ''));
        }
    }

    function showError(message) {
        error.textContent = message;
        error.hidden = false;
        error.focus({ preventScroll: true });
    }

    // The page's structure, as the attribute-set refresh sees it: sections and cards (data-product-node, in their
    // column), and in each card one fields container (data-product-fields) whose direct children are the fields.
    const nodes = root => new Map([...root.querySelectorAll('[data-product-node]')].map(node => [node.dataset.productNode, node]));
    const containers = root => new Map([...root.querySelectorAll('[data-product-fields]')]
        .map(container => [container.dataset.productFields, container]));
    const containerFields = container => [...container.querySelectorAll(':scope > [data-product-field-code]')];
    const fieldsOnly = node => !node.matches('[data-product-template]') && !node.querySelector('[data-product-template]');
    const retainedFields = new Map();
    window.hyvaAdminProductStructure = {
        // The current page's fields container for one from a fresh copy of the page, made (empty) if it is new.
        ensureContainer(freshContainer) {
            const key = freshContainer.dataset.productFields;
            const existing = form.querySelector(`[data-product-fields="${CSS.escape(key)}"]`);
            if (existing) return existing;
            const freshNode = freshContainer.closest('[data-product-node]');
            return placeNode(freshNode) ? form.querySelector(`[data-product-fields="${CSS.escape(key)}"]`) : null;
        },
        // The section index and the More menu's sections, from a fresh copy of the page.
        syncLists(freshEditor) {
            syncList('[data-product-navigation]', freshEditor);
            syncList('[data-product-goto]', freshEditor);
        },
    };

    // Puts a fresh node (section or card) into the page after the page's copy of its previous fresh sibling, empty of
    // fields; a card whose section is new comes with it.
    function placeNode(freshNode) {
        const key = freshNode.dataset.productNode;
        const current = nodes(form);
        if (current.has(key)) return current.get(key);
        const freshParent = freshNode.parentElement.closest('[data-product-node]');
        if (freshParent && !current.has(freshParent.dataset.productNode)) return placeNode(freshParent) && nodes(form).get(key);
        const clone = freshNode.cloneNode(true);
        clone.querySelectorAll('[data-product-fields]').forEach(container => container.replaceChildren());
        let previous = freshNode.previousElementSibling;
        while (previous && !(previous.dataset.productNode && current.has(previous.dataset.productNode))) {
            previous = previous.previousElementSibling;
        }
        if (previous) {
            current.get(previous.dataset.productNode).after(clone);
        } else {
            const host = freshParent
                ? current.get(freshParent.dataset.productNode).querySelector('[data-product-cards]')
                : form.querySelector(freshNode.closest('[data-product-aside]') ? '[data-product-aside]' : '[data-product-frames]');
            host.prepend(clone);
        }
        return clone;
    }

    function syncList(selector, freshEditor) {
        const host = editor.querySelector(selector);
        const fresh = freshEditor.querySelector(selector);
        if (!host || !fresh) return;
        const marks = new Map([...host.querySelectorAll('a[href^="#"]')].map(link => [link.getAttribute('href'), link]));
        const copy = fresh.cloneNode(true);
        for (const link of copy.querySelectorAll('a[href^="#"]')) {
            const old = marks.get(link.getAttribute('href'));
            for (const name of ['data-dirty', 'data-error']) link.toggleAttribute(name, Boolean(old?.hasAttribute(name)));
        }
        host.replaceChildren(...copy.childNodes);
    }

    function refreshSetFields(freshEditor, freshForm) {
        const current = nodes(form);
        const next = nodes(freshForm);
        const currentContainers = containers(form);
        const nextContainers = containers(freshForm);
        const currentFields = [...currentContainers.values()].flatMap(containerFields);
        const nextFields = [...nextContainers.values()].flatMap(containerFields);
        const duplicateCodes = new Set();
        for (const fields of [currentFields, nextFields]) {
            const seen = new Set();
            for (const { dataset: { productFieldCode: code } } of fields) {
                if (seen.has(code)) duplicateCodes.add(code);
                seen.add(code);
            }
        }
        const fieldKey = field => {
            const code = field.dataset.productFieldCode;
            return duplicateCodes.has(code) ? `${field.parentElement.dataset.productFields}/${code}` : code;
        };
        const codes = new Set(nextFields.map(fieldKey));
        const live = new Map(currentFields.map(field => [fieldKey(field), field]));
        if (!codes.size || codes.size !== nextFields.length || live.size !== currentFields.length
            || [...current].some(([key, node]) => !next.has(key) && !fieldsOnly(node))
            || [...next].some(([key, node]) => !current.has(key) && !fieldsOnly(node))
        ) {
            return false;
        }
        // A kept field must post the same controls as the fresh one. Compared across the page: a script may have
        // moved a control into a neighbouring field (a date range's To date joins its From date).
        const controlsOf = root => [...root.querySelectorAll('input[name], select[name], textarea[name]')]
            .map(control => `${control.tagName}:${control.type}:${control.name}`);
        const liveControls = new Set([form, ...retainedFields.values()].flatMap(controlsOf));
        if (nextFields.some(field => {
            const key = fieldKey(field);
            const existing = live.get(key) ?? retainedFields.get(key);
            return existing ? controlsOf(field).some(control => !liveControls.has(control))
                : field.matches('[data-product-condition], [data-product-url-redirect]')
                    || field.querySelector('[data-product-mask], [data-product-disabled-by]');
        })) {
            return false;
        }

        for (const [code, field] of live) {
            if (codes.has(code)) continue;
            retainedFields.set(code, field);
            field.remove();
        }
        for (const freshNode of next.values()) placeNode(freshNode);
        const inserted = [];
        for (const [key, source] of nextContainers) {
            const parent = form.querySelector(`[data-product-fields="${CSS.escape(key)}"]`);
            if (!parent) continue;
            let before = null;
            for (const field of containerFields(source).reverse()) {
                const fieldId = fieldKey(field);
                const existing = live.get(fieldId) ?? retainedFields.get(fieldId);
                const node = existing ?? field;
                if (node.parentElement !== parent || node.nextElementSibling !== before) parent.insertBefore(node, before);
                if (!existing) inserted.push(node);
                before = node;
            }
        }
        // Cards before their sections, so a section's own cards go with it.
        for (const [key, node] of [...current].reverse()) {
            if (!next.has(key)) node.remove();
        }
        // Titles that name the attribute set ("From the attribute set Bags").
        const titleOf = node => node?.querySelector(node.matches('[data-product-card]')
            ? '[data-product-card-title]' : '[data-product-section-title]');
        for (const [key, freshNode] of next) {
            const title = titleOf(nodes(form).get(key));
            const freshTitle = titleOf(freshNode);
            if (title && freshTitle && title.textContent !== freshTitle.textContent) title.textContent = freshTitle.textContent;
        }
        syncList('[data-product-navigation]', freshEditor);
        syncList('[data-product-goto]', freshEditor);
        form.dispatchEvent(new CustomEvent('hyva:admin-product:fields-inserted', { bubbles: true, detail: { fields: inserted } }));
        return true;
    }

    async function validateProduct(url) {
        const fallback = form.dataset.productValidationFailed;
        let result;
        try {
            // An OK answer with `error: true` is the validation result; a refused one leaves only the fallback.
            result = await window.hyvaAdminUtils.post(url, new FormData(form), { timeout: 15000 }).catch(failure => {
                if (!failure.response) throw failure;
                return failure.response.ok ? failure.body : undefined;
            });
        } catch {
            throw new Error(fallback);
        }
        if (result?.error === false) return;
        const message = [result?.message, ...(Array.isArray(result?.messages) ? result.messages : [])]
            .filter(text => typeof text === 'string' && text.trim()).join('\n');
        const markup = document.createElement('template');
        if (typeof result?.html_message === 'string') markup.innerHTML = result.html_message;
        throw new Error(message || markup.content.textContent.trim() || fallback);
    }

    form.querySelectorAll('[data-product-no-marginal-whitespace]').forEach(validate);
    form.addEventListener('input', event => {
        markDirty();
        validate(event.target);
    });
    form.addEventListener('change', markDirty);
    attributeSet?.addEventListener('change', async () => {
        const set = attributeSet.value;
        if (loadingSet || submitting || set === attributeSetInput.value) return;
        const withSet = url => {
            const target = new URL(url);
            target.pathname = target.pathname.replace(/\/set\/\d+\//, `/set/${set}/`);
            return target.href;
        };
        const url = withSet(form.dataset.productSetPreview);
        // The picker's button is disabled while the set loads, so a pick leaves focus nowhere; it goes back there.
        const trigger = document.getElementById(`${attributeSet.id}-trigger`) ?? attributeSet;
        loadingSet = true;
        attributeSet.disabled = true;
        attributeActions.forEach(button => { button.disabled = true; });
        saveButtons.forEach(button => { button.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        error.hidden = true;
        try {
            const html = await window.hyvaAdminUtils.get(url, null, { as: 'text', ajax: false, timeout: 15000 });
            const fresh = new DOMParser().parseFromString(html, 'text/html');
            const freshEditor = fresh?.querySelector('[data-product-editor]');
            const freshForm = freshEditor?.querySelector('[data-product-form]');
            const dialog = editor.querySelector('[data-product-attributes]');
            const freshDialog = freshEditor?.querySelector('[data-product-attributes]');
            if (freshForm?.elements.namedItem('product[attribute_set_id]')?.value !== set
                || Boolean(dialog) !== Boolean(freshDialog)
                || !refreshSetFields(freshEditor, freshForm)) {
                throw new Error();
            }
            if (dialog && freshDialog) Object.assign(dialog.dataset, freshDialog.dataset);
            editor.dataset.productFieldsUrl = url;
            attributeSetInput.value = set;
            form.dispatchEvent(new Event('product:attribute-set-updated'));
            // Say which fields the new set leaves out: kept on the page for a switch back, not posted.
            const dropped = editor.querySelector('[data-product-set-dropped]');
            if (dropped) {
                const names = [...retainedFields.values()].filter(field => !field.isConnected)
                    .map(field => [...(field.querySelector('label, legend, .ha-label')?.childNodes ?? [])]
                        .filter(node => node.nodeType === Node.TEXT_NODE).map(node => node.textContent).join('').trim())
                    .filter(Boolean);
                dropped.textContent = names.length ? dropped.dataset.productSetDropped.replace('%1', names.join(', ')) : '';
            }
            form.action = withSet(form.action);
            form.dataset.productValidateUrl = withSet(form.dataset.productValidateUrl);
            for (const button of saveButtons) {
                if (button.hasAttribute('formaction')) button.formAction = withSet(button.formAction);
            }
            markDirty();
        } catch {
            attributeSet.value = attributeSetInput.value;
            attributeSet.dispatchEvent(new Event('change'));
            showError(form.dataset.productSetUnavailable);
        } finally {
            loadingSet = false;
            attributeSet.disabled = false;
            attributeActions.forEach(button => { button.disabled = false; });
            saveButtons.forEach(button => { button.disabled = false; });
            form.removeAttribute('aria-busy');
            requestAnimationFrame(() => {
                if (!document.activeElement || document.activeElement === document.body) trigger.focus();
            });
        }
    });
    form.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        if (submitting || loadingSet) {
            event.preventDefault();
            return;
        }
        if (inputLimit > 0 && [...new FormData(form).keys()].length > inputLimit) {
            event.preventDefault();
            showError(form.dataset.limitMessage);
            return;
        }
        error.hidden = true;
        if (!prepared) {
            const work = [];
            form.dispatchEvent(new CustomEvent('hyva:admin-product:prepare-save', {
                detail: { waitUntil: promise => work.push(promise) },
            }));
            const validationUrl = !attributeSet || attributeSetInput.value !== originalAttributeSet
                || form.hasAttribute('data-product-conversion-pending')
                ? form.dataset.productValidateUrl : null;
            if (work.length || validationUrl) {
                event.preventDefault();
                setSaving(true);
                form.inert = true;
                work.push(new Promise(resolve => setTimeout(resolve, 0)));
                Promise.all(work).then(() => validationUrl ? validateProduct(validationUrl) : undefined).then(() => {
                    form.inert = false;
                    setSaving(false);
                    prepared = true;
                    try {
                        form.requestSubmit(event.submitter);
                    } finally {
                        prepared = false;
                    }
                }, failure => {
                    form.inert = false;
                    setSaving(false);
                    showError(failure.message);
                });
                return;
            }
        }
        setSaving(true, event.submitter);
    });
    window.addEventListener('pageshow', () => setSaving(false));

    // The stock card's big number follows the Quantity field it reads out (stock-summary.phtml).
    for (const type of ['input', 'change']) {
        form.addEventListener(type, ({ target }) => {
            if (!target.id) return;
            for (const number of form.querySelectorAll(`[data-product-stock-number="${CSS.escape(target.id)}"]`)) {
                const quantity = Number.parseFloat(target.value);
                number.textContent = Number.isFinite(quantity) ? String(quantity) : '–';
            }
        });
    }
})();
