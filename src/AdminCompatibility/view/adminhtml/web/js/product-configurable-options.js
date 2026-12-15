/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Steps one and two of the variation wizard (a part of product-configurable-generation.js): finding and choosing the
 * options, each option's values (search, All or Chosen, Select all, Clear), the count of chosen values and variants,
 * and creating a value ("Add value") or a whole option ("New option") as Magento's wizard does.
 *
 * Adds to the wizard's context: resetDimension(group, values), updateCounts(), changedSelection().
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;
    const { json } = window.hyvaAdminUtils;

    ns.wizard.options = w => {
        const { dialog, field, form, config, text, dimensions, attributeChoices, panels, state: s } = w;
        const total = field('total');
        const optionTemplate = field('new-option').content.firstElementChild;
        const attributeSearch = field('attribute-search');
        const formKey = () => form.elements.namedItem('form_key').value;

        Object.assign(w, { resetDimension, updateCounts, changedSelection });

        // A value's checkbox, chosen, as "Add value" and "New option" add it.
        function optionItem(value, label) {
            const item = optionTemplate.cloneNode(true);
            const checkbox = item.querySelector('input');
            checkbox.value = String(value);
            checkbox.dataset.generationOption = label;
            item.querySelector('span').textContent = label;
            return item;
        }

        function updateCounts() {
            for (const group of dimensions) {
                const options = [...group.querySelectorAll('[data-generation-option]')];
                const checked = options.filter(input => input.checked).length;
                group.querySelector('[data-generation-selected]').textContent = text.selectedLabel
                    .replace('%1', checked).replace('%2', options.length);
            }
            const count = w.combinations();
            const added = w.edit ? w.classify().added : count - (w.expansion ? w.retained.length : 0);
            total.textContent = !count ? text.totalNone
                : w.expansion || w.edit ? text.totalNew.replace('%1', count).replace('%2', Math.max(added, 0))
                    : ns.count(count, { one: text.totalOne, many: text.totalLabel });
            total.dataset.tone = added > config.variantLimit ? 'danger' : added > config.variantWarning ? 'warning' : '';
            if (added > config.variantWarning && added <= config.variantLimit) {
                total.textContent = text.warningLabel.replace('%1', count);
            }
            // Each option's head counts its chosen values; the total shows only when it nears or passes the limit.
            total.hidden = !total.dataset.tone;
        }

        function changedSelection() {
            updateCounts();
            w.renderInventory();
        }

        function filterOptions(group) {
            const query = group.querySelector('[data-generation-search]').value.trim().toLocaleLowerCase();
            const chosenOnly = group.querySelector('[data-generation-show="chosen"]').getAttribute('aria-pressed') === 'true';
            let visible = 0;
            for (const input of group.querySelectorAll('[data-generation-option]')) {
                const match = (!query || input.dataset.generationOption.toLocaleLowerCase().includes(query))
                    && (!chosenOnly || input.checked);
                input.closest('label').hidden = !match;
                visible += Number(match);
            }
            group.querySelector('[data-generation-no-match]').hidden = visible > 0;
        }

        // Opening the wizard: no search, all values shown, `values` chosen (and the locked ones).
        function resetDimension(group, values) {
            group.querySelector('[data-generation-search]').value = '';
            for (const button of group.querySelectorAll('[data-generation-show]')) {
                button.setAttribute('aria-pressed', String(button.dataset.generationShow === 'all'));
            }
            for (const input of group.querySelectorAll('[data-generation-option]')) {
                input.checked = input.disabled || values.includes(input.value);
            }
            filterOptions(group);
        }

        // Step two's controls for one option's values (search, All or Chosen, Select all, Clear, a new value).
        function bindDimension(group) {
            const show = [...group.querySelectorAll('[data-generation-show]')];
            for (const button of show) {
                button.addEventListener('click', () => {
                    for (const item of show) item.setAttribute('aria-pressed', String(item === button));
                    filterOptions(group);
                });
            }
            const search = group.querySelector('[data-generation-search]');
            search.addEventListener('input', () => filterOptions(group));
            search.addEventListener('keydown', event => {
                if (event.key === 'Escape' && search.value) {
                    event.preventDefault();
                    event.stopPropagation();
                    search.value = '';
                    filterOptions(group);
                }
            });
            const setVisible = checked => {
                for (const input of group.querySelectorAll('[data-generation-option]:not(:disabled)')) {
                    if (!input.closest('label').hidden) input.checked = checked;
                }
                changedSelection();
            };
            group.querySelector('[data-generation-select-all]').addEventListener('click', () => setVisible(true));
            group.querySelector('[data-generation-clear-values]').addEventListener('click', () => setVisible(false));
            const create = group.querySelector('[data-generation-create]');
            if (create) bindCreateValue(group, create);
        }

        // "Create New Value" as in Magento's wizard: the value is saved on the attribute right away and selected here.
        function bindCreateValue(group, create) {
            const input = create.querySelector('[data-generation-new-value]');
            const add = create.querySelector('[data-generation-create-value]');
            const status = create.querySelector('[data-generation-create-status]');
            const options = group.querySelector('[data-generation-options]');
            const submit = async () => {
                const label = input.value.trim();
                if (!label || add.disabled) return;
                const exists = [...group.querySelectorAll('[data-generation-option]')]
                    .some(option => option.dataset.generationOption.trim().toLocaleLowerCase() === label.toLocaleLowerCase());
                if (exists) {
                    status.textContent = text.valueExists.replace('%1', () => group.dataset.label);
                    input.setAttribute('aria-invalid', 'true');
                    input.focus();
                    return;
                }
                input.removeAttribute('aria-invalid');
                add.disabled = input.disabled = true;
                status.textContent = text.valueSaving;
                try {
                    // What Magento's wizard posts for a new value: a temporary id the response answers with.
                    const temporary = Math.random().toString(36).slice(2, 9).toUpperCase().padEnd(7, '0');
                    const body = new URLSearchParams([
                        ['options[0][value]', '0'],
                        ['options[0][label]', label],
                        ['options[0][id]', temporary],
                        ['options[0][attribute_id]', group.dataset.id],
                        ['options[0][is_new]', 'true'],
                        ['form_key', formKey()],
                    ]);
                    const response = await w.request(config.optionUrl, body);
                    const result = response.ok ? await response.json() : null;
                    const value = String(result?.[temporary] ?? '');
                    if (!/^[1-9][0-9]*$/.test(value)) {
                        throw new Error(typeof result?.message === 'string' ? result.message : '');
                    }
                    options.append(optionItem(value, label));
                    input.value = '';
                    group.querySelector('[data-generation-search]').value = '';
                    filterOptions(group);
                    changedSelection();
                    status.textContent = text.valueAdded.replace('%1', () => label).replace('%2', () => group.dataset.label);
                } catch (error) {
                    status.textContent = error?.message || text.valueError;
                } finally {
                    add.disabled = input.disabled = false;
                    input.focus();
                }
            };
            add.addEventListener('click', submit);
            input.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                submit();
            });
        }

        // Edit: options outside the product's attribute set. Step one finds them by name.
        function filterAttributes() {
            if (!attributeSearch) return;
            const query = attributeSearch.value.trim().toLocaleLowerCase();
            let shown = 0;
            for (const row of dialog.querySelectorAll('[data-generation-attribute-row]')) {
                const input = row.querySelector('[data-generation-attribute]');
                row.hidden = Boolean(query) && !input.checked && !row.dataset.label.toLocaleLowerCase().includes(query);
                if (!row.hidden) shown++;
            }
            const found = field('attribute-found');
            found.textContent = found.dataset.label.replace('%1', shown).replace('%2', attributeChoices.length);
            field('attribute-none').hidden = shown > 0;
        }

        // "New option": Magento's "Create New Attribute". The attribute is posted to Magento's popup validate and save
        // as its popup form posts it; the page Magento then opens hands it back (catalog/product/addAttribute), and it
        // joins step one, chosen, with its values in step two, outside the attribute set until applied.
        function bindNewAttribute(attributeDialog) {
            const labels = json(attributeDialog, 'labels', {});
            const nameInput = attributeDialog.querySelector('[data-generation-attribute-label]');
            const valuesInput = attributeDialog.querySelector('[data-generation-attribute-values]');
            const errorText = attributeDialog.querySelector('[data-generation-attribute-error]');
            const statusText = attributeDialog.querySelector('[data-generation-attribute-status]');
            const createButton = attributeDialog.querySelector('[data-generation-attribute-create]');
            const rowTemplate = field('attribute-template');
            const groupTemplate = field('dimension-template');
            const rowList = panels.options.querySelector('[data-generation-attribute-row]')?.parentElement;
            const placeholder = '';
            let busy = false;

            const fill = (root, attribute) => {
                const walker = document.createTreeWalker(root, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);
                for (let node = walker.currentNode; node; node = walker.nextNode()) {
                    if (node.nodeType === Node.TEXT_NODE) {
                        if (node.data.includes(placeholder)) node.data = node.data.replaceAll(placeholder, attribute.label);
                        continue;
                    }
                    for (const attr of [...node.attributes]) {
                        let value = attr.value.replaceAll(placeholder, attribute.label);
                        if (attr.name === 'id' || attr.name === 'aria-labelledby') value = value.replace(/-0$/, '-' + attribute.id);
                        if (value !== attr.value) attr.value = value;
                    }
                }
            };
            const formFields = label => {
                // The fields Magento's popup posts for a new dropdown with one value for all store views.
                const body = new URLSearchParams();
                body.append('form_key', formKey());
                const values = valuesInput.value.split('\n').map(value => value.trim()).filter(Boolean);
                body.append('serialized_options', JSON.stringify(values.map((value, index) => {
                    // Encoded as the popup's form serialisation encodes it (spaces as %20).
                    const option = [[`option[order][option_${index}]`, String(index + 1)], [`option[value][option_${index}][0]`, value],
                        ...config.newAttribute.stores.filter(Boolean).map(store => [`option[value][option_${index}][${store}]`, '']),
                        [`option[delete][option_${index}]`, '']];
                    return option.map(pair => pair.map(encodeURIComponent).join('=')).join('&');
                })));
                body.append('frontend_label[0]', label);
                for (const [name, value] of [
                    ['frontend_input', 'select'], ['is_required', '0'], ['update_product_preview_image', '0'],
                    ['use_product_image_for_swatch', '0'], ['visual_swatch_validation', ''],
                    ['visual_swatch_validation_unique', ''], ['reset_is-default_option', ''], ['text_swatch_validation', ''],
                    ['text_swatch_validation_unique', ''], ['reset_is-default_option', ''],
                    ['dropdown_attribute_validation', ''], ['dropdown_attribute_validation_unique', ''],
                    ['reset_is-default_option', ''], ['attribute_code', ''], ['is_global', '1'], ['default_value_text', ''],
                    ['default_value_yesno', '0'], ['default_value_date', ''], ['default_value_datetime', ''],
                    ['default_value_textarea', ''], ['is_unique', '0'], ['is_used_in_grid', '1'], ['is_visible_in_grid', '1'],
                    ['is_filterable_in_grid', '1'],
                ]) body.append(name, value);
                for (const store of config.newAttribute.stores) {
                    if (store) body.append(`frontend_label[${store}]`, '');
                }
                for (const [name, value] of [
                    ['is_searchable', '0'], ['is_comparable', '0'], ['is_filterable', '0'], ['is_filterable_in_search', '0'],
                    ['position', ''], ['is_used_for_promo_rules', '0'], ['is_html_allowed_on_front', '1'],
                    ['is_visible_on_front', '0'], ['used_in_product_listing', '0'], ['used_for_sort_by', '0'],
                ]) body.append(name, value);
                return { body, values };
            };
            const post = (url, body) => w.request(url, body, { timeout: 30000, redirect: 'follow' });
            const textOf = html => {
                const doc = new DOMParser().parseFromString(String(html ?? ''), 'text/html');
                return doc.body.textContent.replace(/\s+/g, ' ').trim();
            };
            const addAttribute = attribute => {
                const row = rowTemplate.content.firstElementChild.cloneNode(true);
                const group = groupTemplate.content.firstElementChild.cloneNode(true);
                fill(row, attribute);
                fill(group, attribute);
                const checkbox = row.querySelector('[data-generation-attribute]');
                checkbox.value = String(attribute.id);
                checkbox.checked = true;
                row.dataset.label = attribute.label + ' ' + attribute.code;
                row.querySelector('[data-generation-value-count]').textContent = ns.count(attribute.options.length, labels);
                Object.assign(group.dataset, { id: String(attribute.id), code: attribute.code, label: attribute.label });
                group.querySelector('[data-generation-options]')
                    .append(...attribute.options.map(({ value, label }) => optionItem(value, label)));
                rowList.append(row);
                panels.values.insertBefore(group, total);
                attributeChoices.push(checkbox);
                dimensions.push(group);
                bindDimension(group);
                s.order = s.order.filter(id => id !== checkbox.value);
                s.order.push(checkbox.value);
                filterAttributes();
                w.showChosenDimensions();
                changedSelection();
                return checkbox;
            };
            const close = () => {
                if (!busy) attributeDialog.close();
            };
            field('new-attribute').addEventListener('click', () => {
                nameInput.value = valuesInput.value = '';
                errorText.textContent = statusText.textContent = '';
                nameInput.removeAttribute('aria-invalid');
                attributeDialog.showModal();
                nameInput.focus();
            });
            for (const button of attributeDialog.querySelectorAll('[data-generation-attribute-cancel]')) {
                button.addEventListener('click', close);
            }
            attributeDialog.addEventListener('cancel', event => {
                event.preventDefault();
                close();
            });
            attributeDialog.addEventListener('keydown', event => event.stopPropagation());
            nameInput.addEventListener('keydown', event => {
                if (event.key !== 'Enter') return;
                event.preventDefault();
                createButton.click();
            });
            createButton.addEventListener('click', async () => {
                if (busy) return;
                const label = nameInput.value.trim();
                nameInput.setCustomValidity(label ? '' : nameInput.validationMessage || ' ');
                if (!label) {
                    nameInput.value = '';
                    nameInput.reportValidity();
                    return;
                }
                const { body, values } = formFields(label);
                const seen = new Set();
                const twice = values.find(value => seen.size === seen.add(value.toLocaleLowerCase()).size);
                if (twice) {
                    errorText.textContent = labels.duplicate.replace('%1', () => twice);
                    valuesInput.focus();
                    return;
                }
                busy = true;
                createButton.disabled = true;
                errorText.textContent = '';
                statusText.textContent = labels.saving;
                try {
                    const validation = await post(config.newAttribute.validate, body).then(response => response.json());
                    if (validation?.error) {
                        throw new Error(textOf(validation.html_message ?? validation.message) || labels.failed);
                    }
                    const response = await post(config.newAttribute.save, body);
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    const data = page.querySelector('[data-hyva-admin-attribute-created]')?.dataset.hyvaAdminAttributeCreated;
                    if (!data) {
                        throw new Error(textOf(page.querySelector('.message-error, [data-ui-id*="message-error"]')?.innerHTML)
                            || labels.failed);
                    }
                    const created = JSON.parse(data).attribute ?? {};
                    const attribute = {
                        id: Number(created.id), code: String(created.code ?? ''), label: String(created.label ?? label),
                        options: (Array.isArray(created.options) ? created.options : [])
                            .filter(option => /^[1-9][0-9]*$/.test(String(option?.value ?? '')))
                            .map(option => ({ value: String(option.value), label: String(option.label ?? '') })),
                    };
                    if (!Number.isInteger(attribute.id) || attribute.id < 1 || !/^[a-z][a-z0-9_]*$/i.test(attribute.code)) {
                        throw new Error(labels.notUsable.replace('%1', () => label));
                    }
                    const checkbox = addAttribute(attribute);
                    busy = false;
                    attributeDialog.close();
                    checkbox.focus();
                } catch (error) {
                    errorText.textContent = error?.message || labels.failed;
                } finally {
                    busy = false;
                    createButton.disabled = false;
                    statusText.textContent = '';
                }
            });
        }

        dimensions.forEach(bindDimension);
        const attributeDialog = field('attribute-dialog');
        if (attributeDialog && config.newAttribute) bindNewAttribute(attributeDialog);
        attributeSearch?.addEventListener('input', filterAttributes);
        attributeSearch?.addEventListener('keydown', event => {
            if (event.key === 'Enter') event.preventDefault();
        });
        filterAttributes();
        panels.options.addEventListener('change', event => {
            const input = event.target.closest('[data-generation-attribute]');
            if (!input) return;
            s.order = s.order.filter(id => id !== input.value);
            if (input.checked) s.order.push(input.value);
            w.showChosenDimensions();
            changedSelection();
        });
        panels.values.addEventListener('change', event => {
            if (event.target.matches('[data-generation-option]')) changedSelection();
        });
    };
})();
