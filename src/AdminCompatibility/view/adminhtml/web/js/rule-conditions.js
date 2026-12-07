/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * The condition tree of a Magento rule on a discovered PHP form (RuleConditionsElement). Each condition is drawn from
 * the hidden inputs, sentence text and controls Magento's own condition markup has, under the same input names. A new
 * condition is requested from the rule's newConditionHtml action, as Magento's rules.js does, and read the same way.
 */
(() => {
    const NAME = /^rule\[(conditions|actions)\]\[(1(?:--[1-9][0-9]*)*)\]\[([a-z_]+)\](\[\])?$/;

    function clean(text) {
        return text.replace(/ /g, ' ').replace(/\s+/g, ' ').trim();
    }

    /** Reads Magento's markup of one condition into the shape RuleConditionsElement produces; null when unknown. */
    function parse(nodes, prefix, expected) {
        const node = {id: null, hidden: [], parts: [], removable: false, children: null, newChild: null};
        const key = (name, id) => {
            const match = NAME.exec(name);
            if (!match || match[1] !== prefix || (id && match[2] !== id)) throw new Error('name ' + name);
            return [match[2], match[3]];
        };
        const options = select => {
            const list = [];
            for (const child of select.children) {
                const group = child.tagName === 'OPTGROUP' ? child.label : '';
                for (const option of group ? child.children : [child]) {
                    if (option.tagName === 'OPTION') list.push({value: option.value, label: clean(option.textContent), group});
                }
            }
            return list;
        };
        const addText = text => {
            text = clean(text);
            if (!text) return;
            const last = node.parts[node.parts.length - 1];
            if (last && 'text' in last) last.text = (last.text + ' ' + text).trim();
            else node.parts.push({text});
        };
        for (const dom of nodes) {
            if (dom.nodeType === Node.TEXT_NODE) { addText(dom.textContent); continue; }
            if (dom.nodeType !== Node.ELEMENT_NODE) continue;
            const tag = dom.tagName;
            if (tag === 'INPUT' && dom.type === 'hidden') {
                const [id, name] = key(dom.name, node.id);
                node.id ??= id;
                node.hidden.push({key: name, name: dom.name, value: dom.value});
                continue;
            }
            if (!node.id) throw new Error('type first');
            if (tag === 'BR') continue;
            if (tag === 'SPAN' && dom.classList.contains('rule-param')) {
                if (dom.querySelector('a.rule-param-remove')) { node.removable = true; continue; }
                const wrapper = dom.querySelector('span.element');
                const controls = wrapper ? [...wrapper.children].filter(child =>
                    child.tagName === 'SELECT' || (child.tagName === 'INPUT' && child.type === 'text')) : [];
                const others = wrapper ? [...wrapper.children].filter(child => !controls.includes(child)
                    && !child.matches('a.rule-param-apply, a.rule-chooser-trigger')
                    // Product attribute conditions wrap the chooser trigger in a label after the input.
                    && !(child.matches('label.addafter') && child.children.length === 1
                        && child.firstElementChild.matches('a.rule-chooser-trigger') && !clean(child.textContent))
                    && !(child.tagName === 'SCRIPT' && /calendar\(/.test(child.textContent))) : [];
                if (controls.length !== 1 || others.length) throw new Error('param');
                const control = controls[0];
                const multiple = control.multiple;
                const [, name] = key(multiple ? control.name.replace(/\[\]$/, '') : control.name, node.id);
                const part = {key: name, name: control.name, label: clean(dom.querySelector('a.label')?.textContent ?? ''),
                    tag: control.tagName.toLowerCase(), multiple, value: '', options: [], chooser: false};
                if (control.tagName === 'SELECT') {
                    part.options = options(control);
                    const selected = [...control.options].filter(option => option.hasAttribute('selected')).map(option => option.value);
                    part.value = multiple ? selected : (selected[0] ?? part.options[0]?.value ?? '');
                } else {
                    part.value = control.getAttribute('value') ?? '';
                }
                node.parts.push({control: part});
                continue;
            }
            if (tag === 'DIV' && dom.classList.contains('rule-chooser')) {
                const last = [...node.parts].reverse().find(part => part.control);
                if (last) last.control.chooser = true;
                continue;
            }
            if (tag === 'UL' && dom.classList.contains('rule-param-children')) {
                node.children = [];
                for (const item of dom.children) {
                    const add = [...item.children].find(child => child.matches('span.rule-param-new-child'));
                    if (add) {
                        const select = add.querySelector('select');
                        node.newChild = {name: select.name, options: options(select)};
                        continue;
                    }
                    node.children.push(parse([...item.childNodes], prefix, null));
                }
                continue;
            }
            throw new Error('element ' + tag);
        }
        if (!node.id || (expected && node.id !== expected) || !node.hidden.some(input => input.key === 'type')) {
            throw new Error('node');
        }
        node.parts = node.parts.filter(part => !('text' in part) || part.text.trim() !== '');
        return node;
    }

    function mount(editor) {
        const prefix = editor.dataset.rulePrefix;
        const texts = JSON.parse(editor.dataset.ruleTexts);
        const inputClass = editor.dataset.ruleInputClass;
        const error = editor.querySelector('[data-rule-error]');
        const form = editor.closest('form');
        const hidden = (container, name, value) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            container.append(input);
        };
        const fill = (select, options, selection) => {
            const groups = new Map();
            for (const option of options) {
                let parent = select;
                if (option.group) {
                    if (!groups.has(option.group)) {
                        const group = document.createElement('optgroup');
                        group.label = option.group;
                        select.append(group);
                        groups.set(option.group, group);
                    }
                    parent = groups.get(option.group);
                }
                parent.append(new Option(option.label, option.value, false, selection.includes(option.value)));
            }
        };

        function control(part, labelText) {
            const label = document.createElement('label');
            label.className = 'min-w-0';
            const sr = document.createElement('span');
            sr.className = 'sr-only';
            sr.textContent = labelText;
            label.append(sr);
            let input;
            if (part.tag === 'select') {
                input = document.createElement('select');
                input.multiple = part.multiple;
                fill(input, part.options, Array.isArray(part.value) ? part.value : [String(part.value)]);
            } else {
                input = document.createElement('input');
                input.type = 'text';
                input.value = part.value;
            }
            input.name = part.name;
            input.className = inputClass + (part.multiple ? ' min-h-24' : '');
            label.append(input);
            return label;
        }

        function build(node) {
            const item = document.createElement('div');
            item.className = 'grid min-w-0 gap-2';
            item.dataset.ruleNode = node.id;
            const row = document.createElement('div');
            row.className = 'flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1.5 rounded-control border border-line bg-surface px-3 py-2 text-body text-ink';
            for (const input of node.hidden) hidden(row, input.name, input.value);
            let lastText = '';
            for (const part of node.parts) {
                if ('text' in part) {
                    const text = document.createElement('span');
                    text.className = 'whitespace-pre-wrap text-secondary';
                    text.textContent = part.text;
                    row.append(text);
                    lastText = part.text;
                } else {
                    row.append(control(part.control, part.control.label || lastText || part.control.key));
                }
            }
            if (node.removable) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = editor.dataset.ruleRemoveClass + ' ms-auto';
                remove.textContent = '×';
                remove.setAttribute('aria-label', texts.remove);
                remove.addEventListener('click', () => {
                    item.remove();
                    form?.dispatchEvent(new Event('input', {bubbles: true}));
                });
                row.append(remove);
            }
            item.append(row);
            if (node.children) {
                const children = document.createElement('div');
                children.className = 'grid min-w-0 gap-2 ps-4 sm:ps-5';
                children.dataset.ruleChildren = node.id;
                node.children.forEach(child => children.append(build(child)));
                item.append(children);
                if (node.newChild) item.append(adder(node, children));
            }
            return item;
        }

        function adder(node, children) {
            const bar = document.createElement('div');
            bar.className = 'flex min-w-0 flex-wrap items-center gap-2 ps-4 sm:ps-5';
            // Magento posts the empty "new child" select of every combination.
            const label = document.createElement('label');
            label.className = 'min-w-0';
            const sr = document.createElement('span');
            sr.className = 'sr-only';
            sr.textContent = texts.choose;
            const select = document.createElement('select');
            select.name = node.newChild.name;
            select.className = inputClass;
            select.append(new Option(texts.choose, ''));
            fill(select, node.newChild.options.filter(option => option.value !== ''), []);
            label.append(sr, select);
            const add = document.createElement('button');
            add.type = 'button';
            add.className = editor.dataset.ruleButtonClass;
            add.textContent = texts.add;
            add.disabled = true;
            select.addEventListener('change', () => { add.disabled = !select.value; });
            add.addEventListener('click', async () => {
                const type = select.value;
                if (!type) return;
                const used = [...children.children].map(child => Number(child.dataset.ruleNode.split('--').pop()));
                const id = node.id + '--' + (Math.max(0, ...used) + 1);
                add.disabled = true;
                error.hidden = true;
                const body = new URLSearchParams({
                    form_key: form?.querySelector('input[name=form_key]')?.value ?? window.FORM_KEY ?? '',
                    type: type.replace('/', '-'),
                    id,
                });
                try {
                    const response = await fetch(editor.dataset.ruleNewChildUrl, {
                        method: 'POST', body, credentials: 'same-origin',
                        headers: {'X-Requested-With': 'XMLHttpRequest'},
                    });
                    const html = await response.text();
                    if (!response.ok || /^\s*\{/.test(html)) throw new Error('response');
                    const template = document.createElement('template');
                    template.innerHTML = html;
                    const child = parse([...template.content.childNodes], prefix, id);
                    children.append(build(child));
                    select.value = '';
                    form?.dispatchEvent(new Event('input', {bubbles: true}));
                    children.lastElementChild.querySelector('select, input:not([type=hidden])')?.focus();
                } catch {
                    error.textContent = texts.failed;
                    error.hidden = false;
                } finally {
                    add.disabled = !select.value;
                }
            });
            bar.append(label, add);
            return bar;
        }

        editor.append(build(JSON.parse(editor.dataset.ruleTree)));
    }

    const start = () => document.querySelectorAll('[data-rule-conditions]').forEach(mount);
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
    else start();
})();
