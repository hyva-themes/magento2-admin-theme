/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const enabled = new URLSearchParams(window.location.search).get('hyva_admin_configurations') === '1';
    if (!enabled || window.parent === window) return;

    const origin = window.location.origin;
    const send = (type, data = {}) => window.parent.postMessage({ ...data, type: 'hyva:configurations:' + type }, origin);
    document.body.classList.add('ha-configurations-frame');

    document.addEventListener('submit', event => {
        const action = new URL(event.target.action, window.location.href);
        if (/\/catalog\/product\/save(?:\/|$)/.test(action.pathname)) event.preventDefault();
    }, true);

    if (typeof window.require !== 'function') {
        send('failed');
        return;
    }

    function rows() {
        const data = {};
        for (const input of document.querySelectorAll('[name^="configurations["]:enabled')) {
            const [, id, key] = input.name.match(/^configurations\[(\d+)\]\[([a-z0-9_]+)\]$/i) || [];
            if (id && key && (!['checkbox', 'radio'].includes(input.type) || input.checked)) {
                data[id] ??= {};
                data[id][key] = input.value;
            }
        }
        return data;
    }

    window.require(['uiRegistry'], registry => {
        const start = Date.now();
        const wait = setInterval(() => {
            const editor = registry.filter(component => typeof component.serializeData === 'function'
                && typeof component.checkForNewAttributes === 'function'
                && typeof component.usedAttributes === 'function')[0];
            const section = document.querySelector('.fieldset-wrapper[data-index="configurable"]');
            if (editor && section) {
                clearInterval(wait);
                const title = section.querySelector(':scope > .fieldset-wrapper-title[data-state-collapsible="closed"]');
                title?.click();
                const matrix = registry.filter(component => component.index === 'configurable-matrix'
                    && typeof component.getUnionInsertData === 'function')[0];
                bind(editor, matrix);
                send('ready');
            } else if (Date.now() - start > 18000) {
                clearInterval(wait);
                send('failed');
            }
        }, 80);

        function bind(editor, matrix) {
            const form = editor.formElement();
            let choosingAttributeSet = false;
            let beforeRowActions;

            function applyRowActions(actions) {
                if (!matrix || beforeRowActions || !actions) return;
                const current = matrix.getUnionInsertData();
                const removed = new Set(actions.removed);
                const statuses = actions.statuses;
                const added = actions.added ?? [];
                if (!removed.size && !Object.keys(statuses).length && !added.length) return;

                beforeRowActions = {
                    rows: JSON.parse(JSON.stringify(current)),
                    attributes: editor.source.get('data.attributes'),
                    attributesTmp: matrix.attributesTmp,
                    cache: matrix.cacheGridData,
                };
                const ids = new Set(current.map(row => String(row.id)));
                const replacements = new Map();
                const appended = [];
                for (const { replaces, ...row } of added) {
                    if (ids.has(String(row.id))) continue;
                    if (ids.has(String(replaces))) replacements.set(String(replaces), row);
                    else appended.push(row);
                }
                const next = [...current.map(row => replacements.get(String(row.id)) ?? row), ...appended]
                    .filter(row => !removed.has(String(row.id))).map(row => {
                    const status = statuses[row.id];
                    return [1, 2].includes(status) && Number(row.status) !== status
                        ? { ...row, status, hyvaAdminStatusOnly: true } : row;
                });
                if (!next.length) {
                    matrix.attributesTmp = beforeRowActions.attributes;
                    editor.source.set('data.attributes', []);
                    matrix.cacheGridData = [];
                }
                matrix.unionInsertData(next);
            }

            function discardRowActions() {
                if (!beforeRowActions) return;
                editor.source.set('data.attributes', beforeRowActions.attributes);
                matrix.attributesTmp = beforeRowActions.attributesTmp;
                matrix.cacheGridData = beforeRowActions.cache;
                matrix.unionInsertData(beforeRowActions.rows);
                beforeRowActions = undefined;
            }

            if (form) {
                form.save = () => {
                    if (!choosingAttributeSet) return;
                    choosingAttributeSet = false;
                    output(editor);
                };
            }
            window.addEventListener('message', event => {
                if (event.origin !== origin || event.source !== window.parent) return;
                const { type, values, rowActions } = event.data ?? {};
                if (type === 'hyva:configurations:defaults') {
                    for (const key of ['name', 'sku', 'price', 'weight', 'quantity_and_stock_status.qty']) {
                        if (typeof values?.[key] === 'string') editor.source.set('data.product.' + key, values[key]);
                    }
                    applyRowActions(rowActions);
                } else if (type === 'hyva:configurations:commit-row-actions') {
                    beforeRowActions = undefined;
                } else if (type === 'hyva:configurations:discard-row-actions') {
                    discardRowActions();
                } else if (type === 'hyva:configurations:apply') {
                    if (document.querySelector('.modal-slide._show, .modal-popup._show')) {
                        send('active');
                    } else if (editor.checkForNewAttributes()) {
                        const attributeSet = editor.attributeSetHandlerModal();
                        if (!form || !attributeSet) {
                            send('failed');
                            return;
                        }
                        choosingAttributeSet = true;
                        attributeSet.openModal();
                        send('attribute-set');
                    } else {
                        output(editor);
                    }
                }
            });
        }
    }, () => send('failed'));

    function output(editor) {
        const attributes = editor.usedAttributes();
        if (!attributes.length) {
            send('output', { draft: {}, count: 0 });
            return;
        }
        const data = editor.source.get('data');
        editor.serializeData();
        const draft = {
            attributes,
            affect_configurable_product_attributes: data.affect_configurable_product_attributes,
            'configurable-matrix-serialized': data['configurable-matrix-serialized'],
            associated_product_ids_serialized: data.associated_product_ids_serialized,
            'new-variations-attribute-set-id': data['new-variations-attribute-set-id'],
            configurations: rows(),
            'product[configurable_attributes_data]': editor.attributesData()
        };
        const matrix = data['configurable-matrix'] ?? editor.value();
        send('output', { draft: JSON.parse(JSON.stringify(draft)), count: matrix.length });
    }
})();
