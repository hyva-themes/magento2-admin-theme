/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The product header and save bar:
 * - the store view and attribute set menus set their hidden selects, whose own handlers ask before leaving and
 *   preview a new attribute set;
 * - "Show changes only" uses the scope filter, so it agrees with the store view banner's own buttons;
 * - the bar says how many fields this store view overrides.
 */
(() => {
    'use strict';

    const editor = document.querySelector('[data-product-editor]');
    if (!editor) return;
    const form = editor.querySelector('[data-product-form]');

    editor.addEventListener('click', event => {
        const option = event.target instanceof Element ? event.target.closest('[data-product-pick]') : null;
        if (!option) return;
        const select = document.getElementById(option.dataset.productPick);
        option.closest('[popover]')?.hidePopover?.();
        if (!select || select.disabled || select.value === option.dataset.value) return;
        select.value = option.dataset.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });

    // A menu follows its select, also when a change is refused and the select goes back.
    for (const select of editor.querySelectorAll('#hyva-admin-product-store, #hyva-admin-product-set')) {
        const sync = () => {
            const menu = editor.querySelector(`[data-product-pick="${select.id}"]`)?.closest('[popover]');
            menu?.querySelectorAll('[data-product-pick]').forEach(option => {
                option.setAttribute('aria-checked', String(option.dataset.value === select.value));
            });
            const label = menu?.previousElementSibling?.querySelector('.truncate');
            if (label && select.selectedOptions[0]) label.textContent = select.selectedOptions[0].textContent.trim();
        };
        new MutationObserver(sync).observe(select, { attributes: true, subtree: true });
        select.addEventListener('change', () => setTimeout(sync, 0));
    }

    const toggle = editor.querySelector('[data-product-changes-filter]');
    const scene = document.querySelector('[data-scope-context]');
    const sceneButton = value => scene?.querySelector(`[data-scene-filter="${value}"]`);
    if (toggle && form && sceneButton('changed')) {
        const count = toggle.querySelector('[data-product-changes-count]');
        const sync = () => {
            const changed = form.querySelectorAll('[data-scope-field][data-scope-changed]').length;
            const showing = scene.dataset.filter === 'changed';
            count.textContent = String(changed);
            toggle.hidden = changed === 0 && !showing;
            toggle.setAttribute('aria-pressed', String(showing));
        };
        toggle.addEventListener('click', () => {
            sceneButton(scene.dataset.filter === 'changed' ? 'all' : 'changed')?.click();
        });
        new MutationObserver(sync).observe(scene, { attributes: true, attributeFilter: ['data-filter'] });
        new MutationObserver(sync).observe(form, { subtree: true, attributes: true, attributeFilter: ['data-scope-changed'] });
        sync();
    }

    const overridden = editor.querySelector('[data-product-overridden]');
    if (overridden && form) {
        let queued = false;
        const update = () => {
            queued = false;
            const count = form.querySelectorAll('[data-product-section-fields] > [data-scope-field][data-scope-state="own"]').length;
            overridden.textContent = count
                ? ' · ' + (count === 1 ? overridden.dataset.one : overridden.dataset.many.replace('%1', String(count)))
                : '';
            overridden.classList.toggle('hidden', count === 0);
        };
        new MutationObserver(() => {
            if (!queued) {
                queued = true;
                requestAnimationFrame(update);
            }
        }).observe(form, { subtree: true, attributes: true, attributeFilter: ['data-scope-state'] });
        update();
    }
})();
