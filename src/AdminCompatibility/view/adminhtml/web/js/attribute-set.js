/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    for (const editor of document.querySelectorAll('[data-attribute-set]')) {
        const { groups, unassigned } = JSON.parse(editor.dataset.tree);
        const labels = JSON.parse(editor.dataset.labels);
        const tree = editor.querySelector('[data-set-tree]');
        const form = editor.querySelector('[data-set-form]');
        const save = form.querySelector('[data-set-save]');
        const error = form.querySelector('[data-set-error]');
        const status = editor.querySelector('[data-set-status]');
        const groupList = editor.querySelector('[data-set-groups]');
        const unassignedList = editor.querySelector('[data-set-unassigned]');
        const filter = editor.querySelector('[data-set-filter]');
        const groupDialog = editor.querySelector('[data-set-group-dialog]');
        const moveDialog = editor.querySelector('[data-set-move-dialog]');
        const deleteDialog = editor.querySelector('#hyva-attribute-set-delete');
        const open = new Set();
        const removed = [];
        let nextGroup = 0;
        let groupAction;
        let moveAction;
        let drag;
        let dropTarget;
        let saving = false;

        const findGroup = id => groups.find(group => group.id === id);
        const letters = value => value.toLocaleLowerCase();
        const format = (message, ...values) => message.replace(/%([1-9])/g, (_, index) => values[Number(index) - 1] ?? '');
        const clone = name => editor.querySelector('[data-set-template="' + name + '"]').content.firstElementChild.cloneNode(true);
        const commands = (row, command) => row.querySelector('[data-set-command="' + command + '"]');
        const label = (element, message) => {
            element.setAttribute('aria-label', message);
            element.title = message;
        };
        if (groups[0]) open.add(groups[0].id);
        // Any change to the set marks the editor's data-leave-guard, so leave-guard.js asks before the page is left.
        const edited = () => {
            if (!editor.hasAttribute('data-dirty')) editor.setAttribute('data-dirty', '');
        };
        if (!save) commands(tree, 'add').remove();

        function renderAttributes(list, attributes, group) {
            const rows = attributes.map((attribute, index) => {
                const row = clone('attribute');
                row.dataset.setAttribute = attribute.id;
                row.id = 'hyva-set-attribute-' + attribute.id;
                row.querySelector('[data-set-name]').textContent = attribute.name;
                row.querySelector('[data-set-locked]').hidden = !group || attribute.removable;
                if (!save) {
                    row.querySelector('[data-set-tools]').remove();
                    row.querySelector('[data-set-drag]').remove();
                } else {
                    const up = commands(row, 'attribute-up');
                    const down = commands(row, 'attribute-down');
                    label(up, format(labels.moveUp, attribute.name));
                    label(down, format(labels.moveDown, attribute.name));
                    label(commands(row, 'move'), format(group ? labels.moveAttribute : labels.assignAttribute, attribute.name));
                    commands(row, 'move').disabled = group ? groups.length === 1 && !attribute.removable : !groups.length;
                    up.hidden = down.hidden = !group;
                    up.disabled = index === 0;
                    down.disabled = index === attributes.length - 1;
                }

                return row;
            });

            list.replaceChildren(...rows);
        }

        function renderUnassigned() {
            const query = letters(filter.value.trim());
            const attributes = unassigned.filter(attribute => letters(attribute.name).includes(query));
            renderAttributes(unassignedList, attributes);
            editor.querySelector('[data-set-no-unassigned]').hidden = attributes.length > 0;
        }

        function render(id, command) {
            const rows = groups.map((group, index) => {
                const row = clone('group');
                row.dataset.setGroup = group.id;
                row.id = 'hyva-set-group-' + group.id;
                row.querySelector('[data-set-name]').textContent = group.name;
                row.querySelector('[data-set-count]').textContent = format(labels.attributeCount, group.attributes.length);
                const disclosure = commands(row, 'toggle');
                const attributes = row.querySelector('[data-set-attributes]');
                attributes.id = row.id + '-attributes';
                disclosure.setAttribute('aria-controls', attributes.id);
                disclosure.setAttribute('aria-expanded', String(open.has(group.id)));
                attributes.hidden = !open.has(group.id);
                if (!attributes.hidden) renderAttributes(attributes, group.attributes, group);

                if (!save) {
                    row.querySelector('[data-set-tools]').remove();
                } else {
                    const up = commands(row, 'group-up');
                    const down = commands(row, 'group-down');
                    const remove = commands(row, 'remove');
                    const locked = group.attributes.some(attribute => !attribute.removable);
                    label(up, format(labels.moveUp, group.name));
                    label(down, format(labels.moveDown, group.name));
                    label(commands(row, 'rename'), format(labels.renameGroup, group.name));
                    label(remove, format(locked ? labels.groupBlocked : labels.deleteGroup, group.name));
                    remove.disabled = locked;
                    up.disabled = index === 0;
                    down.disabled = index === groups.length - 1;
                }

                return row;
            });
            groupList.replaceChildren(...rows);
            editor.querySelector('[data-set-no-groups]').hidden = groups.length > 0;
            renderUnassigned();
            if (id) {
                const row = document.getElementById(id);
                const target = row && (row.querySelector(
                    '[data-set-command="' + command + '"]:not(:disabled):not([hidden]), [data-set-command="toggle"]'
                ) || commands(row, 'move'));
                (target || commands(tree, 'add'))?.focus({ preventScroll: true });
            }
        }

        function move(list, from, to, item, command) {
            if (to < 0 || to >= list.length) return;
            edited();
            list.splice(from, 1);
            list.splice(to, 0, item);
            status.textContent = format(labels.moved, item.name);
            render((command.startsWith('group-') ? 'hyva-set-group-' : 'hyva-set-attribute-') + item.id, command);
        }

        function moveAttribute(attribute, group, destination, beforeId = null) {
            if (!destination && !attribute.removable) return;
            edited();
            const source = group?.attributes ?? unassigned;
            const target = destination?.attributes ?? unassigned;
            source.splice(source.indexOf(attribute), 1);
            const index = beforeId === null ? -1 : target.findIndex(item => item.id === beforeId);
            target.splice(index < 0 ? target.length : index, 0, attribute);
            if (destination) open.add(destination.id);
            status.textContent = format(labels.moveTo, attribute.name, destination?.name ?? labels.unassigned);
            render('hyva-set-attribute-' + attribute.id, 'move');
        }

        tree.addEventListener('click', event => {
            const button = event.target.closest('button[data-set-command]');
            if (!button || button.disabled || saving) return;
            const command = button.dataset.setCommand;
            const group = findGroup(button.closest('[data-set-group]')?.dataset.setGroup);
            if (command === 'toggle') {
                const attributes = button.closest('[data-set-group]').querySelector('[data-set-attributes]');
                if (open.has(group.id)) {
                    open.delete(group.id);
                    attributes.hidden = true;
                } else {
                    open.add(group.id);
                    renderAttributes(attributes, group.attributes, group);
                    attributes.hidden = false;
                }
                button.setAttribute('aria-expanded', String(open.has(group.id)));
                return;
            }

            const source = group?.attributes ?? unassigned;
            const attributeId = Number(button.closest('[data-set-attribute]')?.dataset.setAttribute);
            const attribute = source.find(item => item.id === attributeId);
            switch (command) {
                case 'group-up':
                case 'group-down': {
                    const index = groups.indexOf(group);
                    move(groups, index, index + (command === 'group-up' ? -1 : 1), group, command);
                    break;
                }
                case 'attribute-up':
                case 'attribute-down': {
                    const index = source.indexOf(attribute);
                    move(source, index, index + (command === 'attribute-up' ? -1 : 1), attribute, command);
                    break;
                }
                case 'add':
                case 'remove':
                case 'rename':
                    openGroupDialog(command, group);
                    break;
                case 'move':
                    openMoveDialog(attribute, group);
                    break;
            }
        });

        function openGroupDialog(command, group) {
            if (command === 'remove' && group.attributes.some(attribute => !attribute.removable)) return;
            const removing = command === 'remove';
            const name = groupDialog.querySelector('[data-set-group-name]');
            const field = name.querySelector('input');
            name.hidden = field.disabled = removing;
            field.value = removing ? '' : (group?.name ?? '');
            groupDialog.querySelector('[data-set-remove-note]').hidden = !removing;
            groupDialog.querySelector('[data-set-dialog-error]').hidden = true;
            groupDialog.querySelector('[data-set-dialog-title]').textContent = command === 'add'
                ? labels.addGroup
                : format(removing ? labels.deleteGroup : labels.renameGroup, group.name);
            groupAction = { command, group };
            groupDialog.showModal();
            (removing ? groupDialog.querySelector('[data-set-cancel]') : field).focus();
        }

        groupDialog?.querySelector('form').addEventListener('submit', event => {
            event.preventDefault();
            const { command, group } = groupAction;
            if (command === 'remove') {
                edited();
                if (!group.id.startsWith('new-')) removed.push(group.id);
                unassigned.push(...group.attributes);
                groups.splice(groups.indexOf(group), 1);
                open.delete(group.id);
                status.textContent = format(labels.groupRemoved, group.name);
                groupDialog.close();
                render('hyva-set-groups-label', 'add');
                return;
            }

            const name = groupDialog.querySelector('input').value.trim();
            if (groups.some(item => item !== group && letters(item.name) === letters(name))) {
                const message = groupDialog.querySelector('[data-set-dialog-error]');
                message.textContent = labels.groupExists;
                message.hidden = false;
                return;
            }
            edited();
            const target = group ?? { id: 'new-' + (++nextGroup), attributes: [] };
            target.name = name;
            if (!group) groups.push(target);
            open.add(target.id);
            status.textContent = format(group ? labels.renamedGroup : labels.newGroup, name);
            groupDialog.close();
            render('hyva-set-group-' + target.id, 'toggle');
        });

        function openMoveDialog(attribute, group) {
            if (!attribute) return;
            const select = moveDialog.querySelector('select');
            const options = groups.filter(item => item !== group).map(item => new Option(item.name, item.id));
            if (group && attribute.removable) options.push(new Option(labels.unassigned, 'unassigned'));
            if (!options.length) return;
            select.replaceChildren(...options);
            moveDialog.querySelector('[data-set-dialog-title]').textContent = format(
                group ? labels.moveAttribute : labels.assignAttribute,
                attribute.name
            );
            moveAction = { attribute, group };
            moveDialog.showModal();
            select.focus();
        }

        moveDialog?.querySelector('form').addEventListener('submit', event => {
            event.preventDefault();
            const { attribute, group } = moveAction;
            const value = moveDialog.querySelector('select').value;
            const destination = findGroup(value);
            if (!destination && value !== 'unassigned') return;
            moveDialog.close();
            moveAttribute(attribute, group, destination);
        });

        for (const dialog of editor.querySelectorAll('dialog')) {
            for (const button of dialog.querySelectorAll('[data-set-cancel], [data-set-close]')) {
                button.addEventListener('click', () => dialog.close());
            }
        }

        editor.querySelector('[data-set-delete]')?.addEventListener('click', () => deleteDialog.showModal());
        deleteDialog?.querySelector('form').addEventListener('submit', event => {
            const button = event.currentTarget.querySelector('button[type=submit]');
            if (button.disabled) event.preventDefault();
            button.disabled = true;
        });

        function targetAt(element) {
            if (drag.kind === 'group') {
                return element.closest('[data-set-group]');
            }
            return element.closest('[data-set-attribute], [data-set-group], [data-unassigned-drop]');
        }

        function markTarget(target) {
            if (dropTarget === target) return;
            dropTarget?.removeAttribute('data-drop');
            dropTarget = target;
            dropTarget?.setAttribute('data-drop', '');
        }

        tree.addEventListener('dragstart', event => {
            const handle = event.target.closest('[data-set-drag]');
            if (!handle || saving) return;
            const group = findGroup(handle.closest('[data-set-group]')?.dataset.setGroup);
            drag = { kind: handle.dataset.setDrag, group };
            if (drag.kind === 'attribute') {
                const id = Number(handle.closest('[data-set-attribute]').dataset.setAttribute);
                drag.attribute = (group?.attributes ?? unassigned).find(attribute => attribute.id === id);
            }
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'attribute-set');
        });

        tree.addEventListener('dragover', event => {
            if (!drag) return;
            const target = targetAt(event.target);
            if (!target || target.closest('[data-unassigned-drop]') && drag.attribute && !drag.attribute.removable) {
                markTarget(null);
                return;
            }
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            markTarget(target);
        });

        tree.addEventListener('drop', event => {
            if (!drag) return;
            const target = targetAt(event.target);
            if (!target) return;
            event.preventDefault();
            markTarget(null);
            const destination = findGroup(target.closest('[data-set-group]')?.dataset.setGroup);
            if (drag.kind === 'group' && destination && destination !== drag.group) {
                move(groups, groups.indexOf(drag.group), groups.indexOf(destination), drag.group, 'group-up');
            } else if (drag.attribute && Number(target.dataset.setAttribute) !== drag.attribute.id) {
                moveAttribute(drag.attribute, drag.group, destination, Number(target.dataset.setAttribute) || null);
            }
            drag = null;
        });

        tree.addEventListener('dragend', () => {
            drag = null;
            markTarget(null);
        });
        filter.addEventListener('input', renderUnassigned);
        // The set's name is the form's field; looking for an attribute is not an edit.
        form.addEventListener('input', event => {
            if (!filter.contains(event.target)) edited();
        });

        function showError(message) {
            error.textContent = message;
            error.hidden = false;
            error.focus({ preventScroll: true });
            error.scrollIntoView({ block: 'nearest' });
        }

        function navigate(url) {
            const destination = new URL(url, location.href);
            if (destination.origin !== location.origin || !['https:', 'http:'].includes(destination.protocol)) {
                throw new Error(labels.requestFailed);
            }
            // Saved (or signed out): leave-guard.js lets the page go without asking.
            document.dispatchEvent(new Event('hyva:admin-editor:leave'));
            location.assign(destination.href);
        }

        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (!save || saving) return;
            saving = true;
            save.disabled = true;
            error.hidden = true;
            const fields = new FormData(form);
            const payload = {
                attribute_set_name: fields.get('attribute_set_name').trim(),
                form_key: fields.get('form_key'),
                groups: groups.map((group, index) => [group.id, group.name, index + 1]),
                attributes: groups.flatMap(group => group.attributes.map(
                    (attribute, index) => [attribute.id, group.id, index + 1, attribute.entityId]
                )),
                not_attributes: unassigned.map(attribute => attribute.entityId).filter(id => id > 0),
                removeGroups: removed,
            };
            try {
                const result = await window.hyvaAdminUtils.post(form.action, {
                    form_key: payload.form_key, data: JSON.stringify(payload),
                }, { timeout: 0 }).catch(failure => { if (failure.response?.ok && failure.body) return failure.body; throw failure; });
                if (result.ajaxExpired && result.ajaxRedirect) {
                    navigate(result.ajaxRedirect);
                    return;
                }
                if (!result.error && typeof result.url === 'string') {
                    navigate(result.url);
                    return;
                }
                const message = document.createElement('template');
                if (typeof result.message === 'string') message.innerHTML = result.message;
                showError(message.content.textContent.trim() || labels.requestFailed);
            } catch {
                showError(labels.requestFailed);
            }
            saving = false;
            save.disabled = false;
        });

        window.addEventListener('pageshow', () => {
            saving = false;
            if (save) save.disabled = false;
            const destroy = deleteDialog?.querySelector('button[type=submit]');
            if (destroy) destroy.disabled = false;
        });
        render();
        tree.hidden = false;
        if (save) save.disabled = false;
    }
})();
