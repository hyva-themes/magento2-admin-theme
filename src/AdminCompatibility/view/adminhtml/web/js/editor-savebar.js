/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The shared editor header and save bar (toolbar/frame.phtml), for the editors other than the product's:
 * - the store view menu sets its hidden select, whose own handler asks before leaving with unsaved changes;
 * - the bar mirrors the editor's own unsaved state, read from the element its data-dirty-source selector names
 *   (a state element with text, an element that is not hidden, or an attribute on the editor); its data-dirty is
 *   also what leave-guard.js reads to ask before the page is left;
 * - "Show changes only" uses the store view banner's filter, so both always agree.
 */
(() => {
    'use strict';

    document.addEventListener('click', event => {
        const option = event.target instanceof Element ? event.target.closest('[data-editor-pick]') : null;
        if (!option) return;
        const select = document.getElementById(option.dataset.editorPick);
        option.closest('[popover]')?.hidePopover?.();
        if (!select || select.disabled || select.value === option.dataset.value) return;
        select.value = option.dataset.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // A menu follows its select, also when the editor refuses the change and puts the select back.
    for (const option of document.querySelectorAll('[data-editor-pick]')) {
        const select = document.getElementById(option.dataset.editorPick);
        if (!select || select.dataset.editorPickSynced) continue;
        select.dataset.editorPickSynced = '1';
        const menu = option.closest('[popover]');
        const sync = () => {
            menu.querySelectorAll('[data-editor-pick]').forEach(item => {
                item.setAttribute('aria-checked', String(item.dataset.value === select.value));
            });
            const label = menu.previousElementSibling?.querySelector('.truncate');
            if (label && select.selectedOptions[0]) label.textContent = select.selectedOptions[0].textContent.trim();
        };
        select.addEventListener('change', () => setTimeout(sync, 0));
    }

    for (const bar of document.querySelectorAll('[data-editor-toolbar][data-dirty-source]')) {
        const root = bar.parentElement?.closest('[data-category-editor], [data-cms-editor], [data-customer-editor], form, main')
            ?? document.body;
        const selector = bar.dataset.dirtySource;
        const clean = bar.querySelector('[data-editor-state-clean]');
        const dirtyLabel = bar.querySelector('[data-editor-state-dirty]');
        const discard = bar.querySelector('[data-editor-discard]');
        const defaultLabel = dirtyLabel?.textContent ?? '';

        // A form that does not report its own state: any edit marks it, a draft starts marked.
        if (selector === 'track') {
            const mark = event => {
                // The field search sits in some forms; looking for a field is not an edit.
                if (event?.target instanceof Element && event.target.closest('[data-editor-find], [data-editor-sections]')) return;
                root.setAttribute('data-editor-edited', '');
            };
            root.addEventListener('input', mark);
            root.addEventListener('change', mark);
            if (bar.hasAttribute('data-dirty-initial')) mark();
        }
        const read = () => {
            if (selector === 'track') return root.hasAttribute('data-editor-edited') ? defaultLabel : null;
            const source = root.matches(selector) ? root : root.querySelector(selector);
            if (!source) return null;
            // A state element that writes its message, or a marker that is simply there.
            if (source.matches('[data-unsaved], [data-message], [data-saving]')) {
                if (source.hidden) return null;
                const text = source.textContent.trim();
                return text === '' && !source.matches('[data-category-dirty]') ? null : (text || defaultLabel);
            }
            return source.hidden ? null : defaultLabel;
        };
        let queued = false;
        const update = () => {
            queued = false;
            const message = read();
            const dirty = message !== null;
            if (bar.hasAttribute('data-dirty') !== dirty) bar.toggleAttribute('data-dirty', dirty);
            if (clean && clean.hidden !== dirty) clean.hidden = dirty;
            if (dirtyLabel) {
                if (dirtyLabel.hidden === dirty) dirtyLabel.hidden = !dirty;
                if (dirty && dirtyLabel.textContent !== message) dirtyLabel.textContent = message;
            }
            if (discard && discard.classList.contains('inline-flex') !== dirty) discard.classList.toggle('inline-flex', dirty);
        };
        const queue = () => {
            if (!queued) {
                queued = true;
                requestAnimationFrame(update);
            }
        };
        new MutationObserver(queue).observe(root, {
            subtree: true,
            childList: true,
            characterData: true,
            attributes: true,
            attributeFilter: ['hidden', 'data-cms-edited', 'data-cms-submitting', 'data-editor-edited'],
        });
        update();

        const toggle = bar.querySelector('[data-editor-changes-filter]');
        const scene = root.querySelector('[data-scope-context]');
        const sceneButton = value => scene?.querySelector(`[data-scene-filter="${value}"]`);
        if (toggle && sceneButton('changed')) {
            const count = toggle.querySelector('[data-editor-changes-count]');
            const sync = () => {
                const changed = root.querySelectorAll('[data-scope-field][data-scope-changed]').length;
                const showing = scene.dataset.filter === 'changed';
                count.textContent = String(changed);
                toggle.hidden = changed === 0 && !showing;
                toggle.setAttribute('aria-pressed', String(showing));
            };
            toggle.addEventListener('click', () => sceneButton(scene.dataset.filter === 'changed' ? 'all' : 'changed')?.click());
            new MutationObserver(sync).observe(scene, { attributes: true, attributeFilter: ['data-filter'] });
            new MutationObserver(sync).observe(root, { subtree: true, attributes: true, attributeFilter: ['data-scope-changed'] });
            sync();
        }
    }
})();
