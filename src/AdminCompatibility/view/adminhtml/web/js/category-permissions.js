/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

'use strict';

/*
 * Adobe Commerce's Category Permissions on the native category page (templates/category/permissions.phtml).
 *
 * The visible controls have no names. After every change the script writes what Magento's grid posts into
 * [data-permission-post]: `permissions[n][…]` for each row that is new, changed or removed, in the order Magento keeps
 * its rows (saved rows first, then added ones), numbered from 0. A row carries its fields, its `record_id`,
 * `_changed` = true once a field differs from its first value and `_deleted` = 1 once removed; saved rows that are
 * unchanged are not posted. As in Magento's grid, Deny on a grant switches off the grants that follow it (their values
 * stay as they are; Magento saves them as Deny), "Use parent" names the parent category's value for the row's website
 * and customer group, and two rows may not share a website and customer group.
 */
(() => {
    const keysOf = row => JSON.parse(row.dataset.permissionInitial || '{}');

    function mount(root) {
        if (root.hyvaAdminPermissions) return;
        root.hyvaAdminPermissions = true;
        const config = JSON.parse(root.dataset.permissionConfig || '{}');
        const rowsBox = root.querySelector('[data-permission-rows]');
        const post = root.querySelector('[data-permission-post]');
        const template = root.querySelector('[data-permission-template]');
        const add = root.querySelector('[data-permission-add]');
        const empty = root.querySelector('[data-permission-empty]');
        const count = root.closest('[data-category-subsection]')?.querySelector('[data-permission-count]');
        const parents = config.parents || {};
        const unique = config.unique || [];

        const record = (row, index, isNew) => ({
            row,
            index,
            initial: keysOf(row),
            isNew,
            deleted: row.hasAttribute('data-permission-deleted'),
            forced: row.hasAttribute('data-permission-changed'),
        });
        const records = [...rowsBox.children].map((row, index) => record(row, index, !keysOf(row).id));
        const control = (entry, key) => entry.row.querySelector(`[data-permission-field="${key}"]`);
        const values = entry => {
            const result = {};
            for (const key of Object.keys(entry.initial)) {
                const field = control(entry, key);
                result[key] = field ? field.value : entry.initial[key];
            }
            return result;
        };
        const changed = entry => {
            const current = values(entry);
            return entry.forced || Object.keys(current).some(key => String(current[key]) !== String(entry.initial[key]));
        };

        // "Use parent (Allow)": the parent's value for this website and customer group (-1 when not chosen).
        const parentLabels = entry => {
            const current = values(entry);
            const key = (current.website_id || '-1') + '_' + (current.customer_group_id || '-1');
            for (const select of entry.row.querySelectorAll('[data-permission-grant]')) {
                const parent = parents[key]?.[select.dataset.permissionGrant];
                const secondary = [...select.options].find(option => option.value === parent)?.dataset.permissionParent || '';
                const option = [...select.options].find(option => option.value === '0');
                if (!option) continue;
                const text = (option.dataset.permissionOption + ' ' + secondary).trim();
                if (option.textContent !== text) {
                    option.textContent = text;
                    select.dispatchEvent(new Event('change'));
                }
            }
        };

        // A grant is off while a grant it follows is Deny, or while the row may not be changed.
        const dependents = entry => {
            const locked = entry.deleted || entry.row.hasAttribute('data-permission-locked');
            // A removed row is hidden: its controls leave the form's validation.
            for (const field of entry.row.querySelectorAll('[data-permission-field]:not([data-permission-follows])')) {
                field.disabled = locked;
            }
            for (const select of entry.row.querySelectorAll('[data-permission-follows]')) {
                const follows = select.dataset.permissionFollows.split(' ').filter(Boolean);
                select.disabled = locked || follows.some(code => control(entry, code)?.value === '-2');
            }
        };

        const validateUnique = () => {
            const seen = new Set();
            for (const entry of records) {
                const group = control(entry, 'customer_group_id');
                if (!group) continue;
                let duplicate = false;
                if (!entry.deleted && unique.length) {
                    const current = values(entry);
                    const parts = unique.map(key => current[key] ?? '');
                    if (parts.every(part => part !== '')) {
                        const key = parts.join('_');
                        duplicate = seen.has(key);
                        seen.add(key);
                    }
                }
                group.setCustomValidity(duplicate ? config.duplicate : '');
                if (!duplicate && group.getAttribute('aria-invalid') === 'true') group.removeAttribute('aria-invalid');
            }
        };

        const number = () => {
            const visible = records.filter(entry => !entry.deleted);
            visible.forEach((entry, position) => {
                for (const text of entry.row.querySelectorAll('[data-permission-row-text]')) {
                    text.textContent = (config.rowText || '%1, row %2').replace('%1', '').replace('%2', String(position + 1));
                }
                const remove = entry.row.querySelector('[data-permission-remove]');
                remove?.setAttribute('aria-label', remove.dataset.permissionRemoveText.replace('%1', String(position + 1)));
            });
            empty.hidden = visible.length > 0;
            if (count) {
                count.hidden = !visible.length;
                count.textContent = visible.length === 1 ? config.one : (config.many || '%1').replace('%1', String(visible.length));
            }
        };

        // What Magento's grid posts: new rows, changed rows and removed rows, renumbered from 0.
        const write = () => {
            const inputs = [];
            let position = 0;
            for (const entry of records) {
                const isChanged = changed(entry);
                if (!entry.isNew && !isChanged && !entry.deleted) continue;
                const current = values(entry);
                const fields = { ...current, record_id: String(entry.index) };
                if (entry.isNew && current.customer_group_id === '') delete fields.customer_group_id;
                if (isChanged) fields._changed = 'true';
                if (entry.deleted) fields._deleted = '1';
                for (const [key, value] of Object.entries(fields)) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = `permissions[${position}][${key}]`;
                    input.value = value;
                    inputs.push(input);
                }
                position += 1;
            }
            post.replaceChildren(...inputs);
        };

        const sync = () => {
            records.forEach(dependents);
            validateUnique();
            number();
            write();
        };

        rowsBox.addEventListener('change', ({ target }) => {
            const entry = records.find(item => item.row.contains(target));
            if (!entry) return;
            if (['website_id', 'customer_group_id'].includes(target.dataset.permissionField)) parentLabels(entry);
            sync();
        });

        add?.addEventListener('click', () => {
            const row = template.content.firstElementChild.cloneNode(true);
            const index = records.length;
            for (const field of row.querySelectorAll('[data-permission-field]')) {
                field.id = `category-permission-${index}-${field.dataset.permissionField}`;
            }
            for (const label of row.querySelectorAll('[data-permission-label]')) {
                label.htmlFor = `category-permission-${index}-${label.dataset.permissionLabel}`;
            }
            rowsBox.append(row);
            const entry = record(row, index, true);
            records.push(entry);
            parentLabels(entry);
            sync();
            row.dispatchEvent(new Event('hyva:admin-picker:mounted', { bubbles: true }));
            const first = row.querySelector('[data-permission-field]');
            (document.getElementById(first.id + '-trigger') || first).focus();
            row.dispatchEvent(new Event('input', { bubbles: true }));
        });

        rowsBox.addEventListener('click', ({ target }) => {
            const remove = target.closest('[data-permission-remove]');
            if (!remove || remove.disabled) return;
            const entry = records.find(item => item.row.contains(remove));
            const visible = records.filter(item => !item.deleted);
            const position = visible.indexOf(entry);
            entry.deleted = true;
            entry.row.hidden = true;
            sync();
            const next = visible[position + 1] || visible[position - 1];
            (next?.row.querySelector('[data-permission-remove]:not(:disabled)') || add).focus();
            rowsBox.dispatchEvent(new Event('input', { bubbles: true }));
        });

        sync();
    }

    document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-category-permissions]').forEach(mount));
})();
