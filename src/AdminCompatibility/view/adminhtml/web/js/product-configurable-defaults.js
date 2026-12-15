/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Step three of the variation wizard (a part of product-configurable-generation.js): the price and quantity of the new
 * variants (one value for all, one per value of an option, or later in Review) and, on multi-source sites, the
 * quantity per source (the same sources for all, or per value of an option).
 *
 * Adds to the wizard's context: bulkText(), perLabel(element, attributes), renderGroupedDefaults(),
 * renderInventory(code), resetDefaults(), readDefaults(), defaultValue(preset, name, values),
 * sourcesFor(preset, values), sourceRow(source).
 */
(() => {
    'use strict';

    const ns = window.hyvaAdminConfigurable;

    ns.wizard.defaults = w => {
        const { dialog, field, text, inventory, bulkFields, panels, state: s } = w;
        const controls = Object.fromEntries(bulkFields.map(name => [name, field(name)]));
        const groupOption = field('group-option')?.content.firstElementChild;
        const currencyAddon = field('currency');
        const sourceTemplate = field('source-row')?.content.firstElementChild;
        const sourceMode = field('source-mode');
        const sourceAll = field('source-all');
        const sourceGroups = field('source-groups');
        const sourceGroupTemplate = field('source-group')?.content.firstElementChild;
        const groups = {};
        for (const group of dialog.querySelectorAll('[data-generation-group]')) {
            const name = group.dataset.generationGroup;
            if (!bulkFields.includes(name)) continue;
            groups[name] = {
                radios: [...group.querySelectorAll('[data-generation-mode]')],
                panels: Object.fromEntries([...group.querySelectorAll('[data-generation-mode-panel]')]
                    .map(panel => [panel.dataset.generationModePanel, panel])),
                mode: group.querySelector('[data-generation-group-mode]'),
                pick: group.querySelector('[data-generation-group-pick]'),
                values: group.querySelector('[data-generation-group-values]'),
                perLabel: group.querySelector('[data-generation-per-label]'),
            };
        }
        const groupedFields = Object.keys(groups);
        const checkedMode = radios => radios.find(radio => radio.checked)?.value ?? radios[0]?.value ?? '';
        let activeSources;
        let openSourcePicker;

        Object.assign(w, {
            bulkText, perLabel, renderGroupedDefaults, renderInventory, resetDefaults, readDefaults, defaultValue,
            sourcesFor, sourceRow,
        });

        function bulkText() {
            if (!w.edit) {
                return w.expansion && w.retained.length ? text.bulkKept.replace('%1', w.retained.length) : text.bulkNew;
            }
            const { kept, added } = w.classify();
            const made = !added ? text.bulkNone
                : added === 1 ? text.bulkAddedOne : text.bulkAdded.replace('%1', added);
            const stay = !kept.length ? (added ? text.bulkRebuilt : '')
                : kept.length === 1 ? text.bulkKeptOne : text.bulkKeptMany.replace('%1', kept.length);
            return (made + ' ' + stay).trim();
        }

        function perLabel(element, attributes) {
            if (!element) return;
            const name = attributes.length === 1 ? attributes[0].label : text.perOption;
            element.textContent = element.dataset.generationPerLabel.replace('%1', () => name);
        }

        // Price and quantity: one value for every new variant, one per value of an option, or later.
        function renderGroupedDefaults() {
            const attributes = w.selection();
            for (const name of groupedFields) {
                const { radios, panels: modePanels, mode, pick, values, perLabel: label } = groups[name];
                const chosen = checkedMode(radios);
                const code = attributes.find(item => item.code === mode.value)?.code ?? attributes[0]?.code ?? '';
                const attribute = attributes.find(item => item.code === code);
                perLabel(label, attributes);
                mode.replaceChildren(...attributes.map(item => new Option(item.label, item.code)));
                mode.value = code;
                pick.hidden = attributes.length < 2;
                for (const [key, panel] of Object.entries(modePanels)) panel.hidden = key !== chosen;
                controls[name].disabled = chosen !== 'single';
                values.replaceChildren(...(chosen === 'option' ? attribute?.options ?? [] : []).map(option => {
                    const item = groupOption.cloneNode(true);
                    item.querySelector('span').textContent = option.label;
                    const input = item.querySelector('input');
                    input.value = s.groupValues[name][option.value] ?? '';
                    input.addEventListener('input', () => { s.groupValues[name][option.value] = input.value; });
                    return item;
                }));
            }
        }

        // A new variant's value from step three's choice: `values` are its option values ({ color: "12" }).
        function defaultValue(preset, name, values) {
            const mode = preset.modes?.[name] ?? 'single';
            if (mode === 'later') return '';
            if (mode === 'option') {
                const rule = preset.groups?.[name];
                return rule?.values[values[rule.code]] ?? '';
            }
            return preset[name] ?? '';
        }

        function sourceRow(source) {
            const row = sourceTemplate.cloneNode(true);
            row.querySelector('span').textContent = source.source;
            row.querySelector('input').value = source.quantity_per_source;
            return row;
        }

        function renderSourceDefaults(panel, sources) {
            const empty = panel.querySelector('[data-generation-source-empty]');
            const button = panel.querySelector('[data-generation-source-open]');
            if (empty) empty.hidden = sources.size > 0;
            panel.querySelector('[data-generation-source-defaults]').replaceChildren(...[...sources.values()].map(source => {
                const row = sourceRow(source);
                const input = row.querySelector('input');
                input.addEventListener('input', () => { source.quantity_per_source = input.value; });
                const remove = row.querySelector('[data-generation-source-remove]');
                remove.hidden = false;
                remove.setAttribute('aria-label', remove.dataset.label.replace('%1', () => source.source));
                remove.addEventListener('click', () => {
                    sources.delete(source.source_code);
                    row.remove();
                    if (empty) empty.hidden = sources.size > 0;
                    button.focus();
                });
                return row;
            }));
        }

        function pickSources(panel, sources) {
            activeSources = { panel, sources };
            openSourcePicker ??= window.hyvaAdminInventorySourcePicker(
                dialog, inventory.picker, JSON.parse(field('inventory').dataset.labels), {
                    isAssigned: code => activeSources.sources.has(code),
                    select(items) {
                        for (const { code, name } of items) {
                            activeSources.sources.set(code, { source_code: code, source: name, quantity_per_source: '0' });
                        }
                        renderSourceDefaults(activeSources.panel, activeSources.sources);
                    },
                }
            );
            openSourcePicker();
        }

        // Sources: the same for every new variant, or per value of the option `attributeCode`.
        function renderInventory(attributeCode = sourceMode?.value) {
            if (!sourceMode) {
                if (sourceAll) renderSourceDefaults(sourceAll, s.bulkSources);
                return;
            }
            const attributes = w.selection();
            const grouped = attributes.find(attribute => attribute.code === attributeCode);
            sourceMode.replaceChildren(sourceMode.options[0], ...attributes.map(attribute => new Option(attribute.label, attribute.code)));
            sourceMode.value = grouped?.code ?? '';
            sourceMode.closest('label').hidden = !attributes.length;
            sourceAll.hidden = Boolean(grouped);
            sourceGroups.hidden = !grouped;
            sourceGroups.replaceChildren(...(grouped?.options ?? []).map(option => {
                const panel = sourceGroupTemplate.cloneNode(true);
                panel.querySelector('[data-generation-source-option]').textContent = option.label;
                if (!s.sourcesByOption.has(option.value)) s.sourcesByOption.set(option.value, new Map());
                const sources = s.sourcesByOption.get(option.value);
                panel.querySelector('[data-generation-source-open]').addEventListener('click', () => pickSources(panel, sources));
                renderSourceDefaults(panel, sources);
                return panel;
            }));
            if (!grouped) renderSourceDefaults(sourceAll, s.bulkSources);
        }

        const restoreSources = (sources = []) => new Map(sources.map(source => [source.source_code, { ...source }]));
        const sourceValues = sources => [...sources.values()].map(source => ({
            ...source, quantity_per_source: String(Number(source.quantity_per_source)),
        }));

        function sourcesFor(preset, values) {
            return (preset.sourceAttribute ? preset.sourcesByOption[values[preset.sourceAttribute]] : preset.sources) ?? [];
        }

        // Opening the wizard: step three as the last Apply left it (or the product's price).
        function resetDefaults() {
            const { defaults } = s;
            s.groupValues = Object.fromEntries(groupedFields.map(name => [name, { ...defaults.groups?.[name]?.values }]));
            s.bulkSources = restoreSources(defaults.sources);
            s.sourcesByOption = new Map(Object.entries(defaults.sourcesByOption ?? {}).map(
                ([value, sources]) => [value, restoreSources(sources)]
            ));
            for (const name of bulkFields) controls[name].value = defaults[name] ?? '';
            for (const name of groupedFields) {
                const mode = defaults.modes?.[name] ?? 'single';
                for (const radio of groups[name].radios) radio.checked = radio.value === mode;
                groups[name].mode.value = defaults.groups?.[name]?.code ?? '';
            }
            if (currencyAddon) {
                currencyAddon.textContent = s.currency;
                currencyAddon.hidden = !s.currency;
                controls.price.toggleAttribute('data-addon', Boolean(s.currency));
            }
            renderInventory(defaults.sourceAttribute);
        }

        // Step three's values for the chosen options, or null (with the problem shown) when one is missing or invalid.
        function readDefaults() {
            const groupedSources = s.selected.find(attribute => attribute.code === sourceMode?.value);
            const missing = groupedSources?.options.findIndex(option => !s.sourcesByOption.get(option.value)?.size) ?? -1;
            if (missing >= 0) {
                w.message(text.sourceGroupError.replace('%1', () => groupedSources.options[missing].label));
                sourceGroups.children[missing].querySelector('[data-generation-source-open]').focus();
                return null;
            }
            const sourcePanel = groupedSources ? sourceGroups : sourceAll;
            const inputs = [
                ...Object.values(controls).filter(input => !input.disabled),
                ...panels.bulk.querySelectorAll('[data-generation-group-values] input'),
                ...(sourcePanel?.querySelectorAll('[data-generation-source-defaults] input') ?? []),
            ];
            if (inputs.some(input => !input.reportValidity())) return null;
            return {
                ...Object.fromEntries(bulkFields.map(key => [key, controls[key].value])),
                modes: Object.fromEntries(groupedFields.map(name => [name, checkedMode(groups[name].radios)])),
                sources: sourceValues(s.bulkSources),
                sourceAttribute: groupedSources?.code ?? '',
                sourcesByOption: Object.fromEntries((groupedSources?.options ?? []).map(option =>
                    [option.value, sourceValues(s.sourcesByOption.get(option.value))])),
                groups: Object.fromEntries(groupedFields.map(name => [name, {
                    code: groups[name].mode.value, values: { ...s.groupValues[name] },
                }])),
            };
        }

        sourceMode?.addEventListener('change', () => renderInventory());
        sourceAll?.querySelector('[data-generation-source-open]').addEventListener('click', () => {
            pickSources(sourceAll, s.bulkSources);
        });
        panels.bulk.addEventListener('change', event => {
            if (event.target.matches('[data-generation-mode], [data-generation-group-mode]')) {
                renderGroupedDefaults();
                const panel = event.target.closest('[data-generation-group]')
                    ?.querySelector('[data-generation-mode-panel]:not([hidden])');
                if (event.target.matches('[data-generation-mode]')) {
                    panel?.querySelector('input:not(:disabled), select')?.focus({ preventScroll: true });
                }
            }
        });
    };
})();
