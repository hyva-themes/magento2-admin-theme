/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const script = document.currentScript.src;

    function initialize(editor, primary) {
        const form = editor.closest('form');
        const tree = JSON.parse(editor.dataset.conditionTree);
        const groups = tree.groups ?? { [tree.combine.type]: { ...tree.combine, choices: tree.choices } };
        const prefix = editor.dataset.ruleTreePrefix || 'conditions';
        const namespace = editor.dataset.ruleTreeNamespace || 'rule';
        const controlId = id => 'ha-' + (editor.dataset.ruleControlPrefix || 'catalog-rule') + '-' + id;
        const maxDepth = Number(editor.dataset.conditionDepth);
        const root = editor.querySelector('[data-condition-root]');
        const from = form.elements.namedItem('from_date');
        const to = form.elements.namedItem('to_date');
        const discount = form.elements.namedItem('discount_amount');
        const action = form.elements.namedItem('simple_action');
        const sizeError = editor.querySelector('[data-condition-error]');
        const saveOptions = form.querySelector('[data-catalog-rule-saves]');

        const format = new Intl.DateTimeFormat(editor.dataset.dateLocale, {
            dateStyle: 'short', timeZone: 'UTC', calendar: 'gregory',
        });
        const year = new Intl.NumberFormat(editor.dataset.dateLocale, {useGrouping: false});
        const split = value => String(value || '').split(/\s*[,;]\s*/).filter(Boolean);
        const clone = kind => editor.querySelector('[data-condition-' + kind + '-template]').content.firstElementChild.cloneNode(true);
        const path = (id, key) => namespace + '[' + prefix + '][' + id + '][' + key + ']';

        function hidden(container, id, key, value) {
            const control = document.createElement('input');
            control.type = 'hidden';
            control.name = path(id, key);
            control.value = value;
            container.prepend(control);
        }

        function fill(select, options, selection) {
            for (const {label, value} of options) {
                select.append(new Option(label, value, false, selection.includes(value)));
            }
        }

        function fillSelection(control, options, selection) {
            const missing = selection.filter(selected => selected && !options.some(option => option.value === selected));
            fill(control, [...options, ...missing.map(selected => ({value: selected, label: selected}))], selection);
        }

        function selectField(control, id, key, options, value) {
            control.id = controlId(id + '-' + key);
            control.name = path(id, key) + (control.multiple ? '[]' : '');
            const selection = control.multiple ? (Array.isArray(value) ? value : split(value)) : [String(value)];
            fillSelection(control, options, selection);
        }

        function pickerChange(row, remove = false) {
            form.dispatchEvent(new CustomEvent('hyva-admin-config-rows-changed', {bubbles: true, detail: {row, remove}}));
        }

        function focus(control) {
            (document.getElementById(control.id + '-trigger') || control).focus();
        }

        function connectRemove(container, nextFocus) {
            const remove = container.querySelector('[data-condition-remove]');
            if (!nextFocus) {
                remove.remove();
                return;
            }
            remove.addEventListener('click', () => {
                pickerChange(container, true);
                container.remove();
                focus(nextFocus);
            });
        }

        function buildGroup(node, id, depth, nextFocus) {
            const group = clone('group');
            const add = group.querySelector('[data-condition-add]');
            const type = add.querySelector('[data-condition-type]');
            const insert = add.querySelector('[data-condition-insert]');
            const children = group.querySelector('[data-condition-children]');
            const groupType = node.type ?? tree.combine.type;
            const specification = groups[groupType];
            const label = group.querySelector('[data-condition-group-label]');
            if (specification.label && nextFocus) {
                label.textContent = specification.label;
                label.hidden = false;
            }
            hidden(group, id, 'type', groupType);
            selectField(group.querySelector('[data-condition-aggregator]'), id, 'aggregator', specification.aggregators, node.aggregator);
            const result = group.querySelector('[data-condition-result]');
            if (specification.comparison) {
                result.closest('label').remove();
                const comparison = clone('comparison');
                selectField(comparison.querySelector('[data-condition-comparison-attribute]'), id, 'attribute',
                    specification.comparison.attributes, node.attribute);
                selectField(comparison.querySelector('[data-condition-comparison-operator]'), id, 'operator',
                    specification.comparison.operators, node.operator);
                const value = comparison.querySelector('input');
                value.name = path(id, 'value');
                value.value = node.value;
                group.insertBefore(comparison, children);
            } else {
                selectField(result, id, 'value', specification.values, node.value);
            }
            connectRemove(group, nextFocus);
            if (depth < 5) group.classList.add('border-s', 'border-line', 'ps-2', 'sm:ps-3');
            if (depth === maxDepth) add.remove();

            type.id = controlId(id + '-new');
            for (const [label, options] of Object.entries(specification.choices)) {
                const parent = label ? document.createElement('optgroup') : type;
                if (label) parent.label = label;
                fill(parent, options, []);
                if (label) type.append(parent);
            }
            let childIndex = 0;
            const append = condition => {
                const childId = id + '--' + (++childIndex);
                const child = condition.children
                    ? buildGroup(condition, childId, depth + 1, type)
                    : buildField(condition, childId, type);
                children.append(child);
                return child;
            };
            node.children.forEach(append);
            insert.disabled = true;
            type.addEventListener('change', () => { insert.disabled = !type.value; });
            insert.addEventListener('click', () => {
                if (!type.value) return;
                const groupSpec = groups[type.value];
                const comparison = groupSpec?.comparison;
                const child = append(groupSpec
                    ? {
                        type: type.value,
                        aggregator: groupSpec.aggregators[0].value,
                        attribute: comparison?.attributes[0].value,
                        operator: comparison?.operators[0].value,
                        value: comparison ? '' : '1',
                        children: [],
                    }
                    : {attribute: type.value, operator: tree.fields[type.value].operators[0].value, value: ''});
                type.value = '';
                type.dispatchEvent(new Event('change'));
                pickerChange(child);
                focus(child.querySelector('[data-condition-aggregator], [data-condition-operator]'));
            });
            return group;
        }

        function buildField(node, id, nextFocus) {
            const row = clone('field');
            const spec = tree.fields[node.attribute];
            row.querySelector('[data-condition-label]').textContent = spec.label;
            const attribute = spec.attribute ?? node.attribute;
            hidden(row, id, 'type', spec.type ?? tree.product);
            hidden(row, id, 'attribute', attribute);
            if (spec.attributeScope) hidden(row, id, 'attribute_scope', spec.attributeScope);
            selectField(row.querySelector('[data-condition-operator]'), id, 'operator', spec.operators, node.operator);
            connectRemove(row, nextFocus);

            const input = ['select', 'multiselect'].includes(spec.element) ? clone('select') : clone('input');
            if (input instanceof HTMLSelectElement) {
                input.multiple = spec.element === 'multiselect';
                selectField(input, id, 'value', spec.options, node.value);
            } else {
                input.id = controlId(id + '-value');
                input.name = path(id, 'value');
                if (spec.element === 'date') {
                    input.type = 'date';
                    input.value = node.dateValue ?? String(node.value).slice(0, 10);
                    input.dataset.originalConditionDate = node.value;
                    input.dataset.displayedConditionDate = input.value;
                } else {
                    input.value = node.value;
                }
            }
            const valueLabel = row.querySelector('[data-condition-value]');
            valueLabel.htmlFor = input.id;
            valueLabel.append(input);

            const category = row.querySelector('[data-condition-category]');
            if (attribute === 'category_ids' && spec.options.length) {
                const chooser = category.querySelector('select');
                chooser.id = input.id + '-categories';
                fillSelection(chooser, spec.options, split(input.value));
                chooser.addEventListener('change', () => {
                    input.value = [...chooser.selectedOptions].map(option => option.value).join(',');
                });
                input.addEventListener('change', () => {
                    const selected = split(input.value);
                    chooser.replaceChildren();
                    fillSelection(chooser, spec.options, selected);
                    chooser.dispatchEvent(new Event('change'));
                });
                category.hidden = false;
            } else {
                category.remove();
            }
            const find = row.querySelector('[data-catalog-rule-find-skus]');
            if (attribute === 'sku' && find) {
                find.hidden = false;
                find.addEventListener('click', () => openSkuDialog(input));
            } else {
                find?.remove();
            }
            return row;
        }

        const skuDialog = editor.querySelector('[data-catalog-rule-sku-dialog]');
        async function openSkuDialog(input) {
            const { openSkuPicker } = await import(new URL('sku-picker.js', script));
            openSkuPicker(skuDialog, {
                url: skuDialog.dataset.url,
                values: split(input.value),
                apply(skus) {
                    input.value = skus.join(',');
                    return true;
                },
            });
        }

        root.append(buildGroup(tree.root, '1', 0));
        form.addEventListener('formdata', ({formData}) => {
            for (const input of root.querySelectorAll('[data-original-condition-date]')) {
                if (input.value !== '' && input.value === input.dataset.displayedConditionDate) {
                    formData.set(input.name, input.dataset.originalConditionDate);
                }
            }
        });
        if (!primary) return;
        form.addEventListener('submit', event => {
            let count = 0;
            for (const name of new FormData(form).keys()) {
                if (namespace !== 'rule' || name.startsWith('rule[conditions]') || name.startsWith('rule[actions]')) count++;
            }
            if (count <= tree.budget) {
                sizeError.hidden = true;
                return;
            }
            event.preventDefault();
            sizeError.textContent = editor.dataset.sizeError;
            sizeError.hidden = false;
            sizeError.focus();
        }, true);
        if (namespace !== 'rule') return;
        saveOptions?.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || !saveOptions.open) return;
            event.preventDefault();
            saveOptions.open = false;
            saveOptions.querySelector('summary').focus();
        });
        const updateDate = () => {
            if (from && to) {
                to.setCustomValidity(from.value && to.value && to.value < from.value ? editor.dataset.dateError : '');
            }
        };
        function updateDiscount() {
            if (discount && action && editor.hasAttribute('data-rule-limit-percent')) {
                discount.max = action.value.endsWith('_percent') ? '100' : '';
            }
        }
        from?.addEventListener('input', updateDate);
        to?.addEventListener('input', updateDate);
        action?.addEventListener('change', updateDiscount);
        window.addEventListener('pageshow', () => {
            updateDate();
            updateDiscount();
        });
        updateDate();
        updateDiscount();

        form.addEventListener('formdata', ({formData}) => {
            for (const field of [from, to]) {
                if (!field?.value) continue;
                const date = new Date(field.value + 'T00:00:00Z');
                const localized = format.formatToParts(date).map(part =>
                    part.type === 'year' ? year.format(date.getUTCFullYear()) : part.value
                ).join('');
                formData.set(field.name, localized);
            }
        });
    }

    const mount = container => container.querySelectorAll('[data-catalog-rule-conditions]')
        .forEach((editor, index) => initialize(editor, index === 0));
    mount(document);
    document.addEventListener('hyva:admin-rule-conditions:mount', ({target}) => mount(target));
})();
