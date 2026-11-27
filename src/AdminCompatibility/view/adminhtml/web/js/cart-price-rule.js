/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    'use strict';

    const form = document.getElementById('hyva-admin-cart-price-rule-form');
    if (!form) return;
    const couponType = form.elements.namedItem('coupon_type');
    const code = document.getElementById('ha-cart-price-rule-coupon_code');
    const auto = document.getElementById('ha-cart-price-rule-use_auto_generation');
    const limit = document.getElementById('ha-cart-price-rule-uses_per_coupon');
    const section = document.querySelector('[data-cart-coupons]');
    const shipping = form.querySelector('[data-cart-shipping-notices]');

    function updateCoupons() {
        const specific = couponType.value === '2';
        if (!specific) auto.checked = false;
        code.closest('[data-product-field]').hidden = !specific;
        auto.closest('[data-product-field]').hidden = !specific;
        limit.closest('[data-product-field]').hidden = couponType.value === '1';
        code.disabled = !specific || auto.checked;
        code.required = specific && !auto.checked;
        limit.disabled = couponType.value === '1';
        if (section) section.hidden = !(couponType.value === '3' || specific && auto.checked);
    }

    couponType.addEventListener('change', updateCoupons);
    auto.addEventListener('change', updateCoupons);
    window.addEventListener('pageshow', updateCoupons);
    updateCoupons();

    if (shipping) {
        const checkbox = shipping.querySelector('input[type=checkbox]');
        const notice = shipping.querySelector('.ha-help');
        const action = form.elements.namedItem('simple_action');
        const notices = JSON.parse(shipping.dataset.cartShippingNotices);
        const updateNotice = () => {
            if (notice) {
                notice.textContent = checkbox.checked && notices.actions[action.value]
                    ? notices.actions[action.value] : (notices.states[Number(checkbox.checked)] ?? '');
            }
        };
        checkbox.addEventListener('change', updateNotice);
        action.addEventListener('change', updateNotice);
        updateNotice();
    }

    if (!section) return;
    const status = section.querySelector('[data-cart-coupon-status]');
    const confirmation = section.querySelector('[data-cart-coupon-confirm]');
    const baseHeaders = {'X-Requested-With': 'XMLHttpRequest'};
    let pending;
    let busy = false;

    function showMessage(message) {
        status.textContent = message;
        status.hidden = !message;
    }

    function selection() {
        return [...section.querySelectorAll('input[name="ids[]"]')];
    }

    function syncSelection() {
        const boxes = selection();
        const count = boxes.filter(box => box.checked).length;
        const all = section.querySelector('[data-cart-coupon-select-all]');
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
        section.querySelector('[data-cart-coupon-remove]').disabled = count === 0;
    }

    async function request(url, options = {}) {
        const endpoint = new URL(url, location.href);
        if (endpoint.origin !== location.origin) throw new Error(section.dataset.error);
        const result = await fetch(endpoint, {mode: 'same-origin', redirect: 'error', cache: 'no-store', ...options});
        if (!result.ok) throw new Error(section.dataset.error);
        return result;
    }

    async function reload(url, trigger) {
        pending?.abort();
        const operation = new AbortController();
        pending = operation;
        const grid = section.querySelector('[data-cart-coupon-grid]');
        grid.setAttribute('aria-busy', 'true');
        try {
            const response = await request(url, {signal: operation.signal});
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            const next = template.content.querySelector('[data-cart-coupon-grid]');
            if (operation.signal.aborted) return;
            if (!next) throw new Error(section.dataset.error);
            const focusName = trigger?.getAttribute('name');
            const focused = grid.contains(document.activeElement);
            grid.replaceWith(next);
            next.dispatchEvent(new CustomEvent('hyva:admin-grid:updated', {bubbles: true, detail: {previous: grid}}));
            if (focused) {
                const target = focusName && [...next.querySelectorAll('[name]')].find(control => control.name === focusName);
                (target || next.querySelector('input[type=search]')).focus({preventScroll: true});
            }
        } catch {
            if (!operation.signal.aborted) showMessage(section.dataset.error);
        } finally {
            grid.removeAttribute('aria-busy');
        }
    }

    async function write(target, button, displayResult) {
        if (busy) return;
        const body = new FormData(target);
        busy = true;
        if (button) button.disabled = true;
        showMessage('');
        try {
            const response = await request(target.action, {method: 'POST', headers: baseHeaders, body});
            if (displayResult) {
                const data = await response.json();
                const template = document.createElement('template');
                if (typeof data.messages === 'string') template.innerHTML = data.messages;
                const message = typeof data.error === 'string' ? data.error : template.content.textContent.trim();
                showMessage(message || section.dataset.error);
            }
            await reload(section.querySelector('[data-cart-coupon-grid]').dataset.url);
        } catch {
            showMessage(section.dataset.error);
        } finally {
            busy = false;
            if (button?.isConnected) button.disabled = false;
            syncSelection();
        }
    }

    section.addEventListener('change', event => {
        if (event.target.matches('[data-cart-coupon-select-all]')) {
            selection().forEach(box => { box.checked = event.target.checked; });
        } else if (!event.target.matches('input[name="ids[]"]')) {
            return;
        }
        syncSelection();
    });

    section.addEventListener('click', event => {
        const anchor = event.target.closest('a');
        if (!anchor) return;
        if (anchor.matches('[data-cart-coupon-nav]') && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            if (!busy) reload(anchor.href, anchor);
        }
    });
    for (const type of ['pointerdown', 'focusin']) {
        section.addEventListener(type, event => {
            const link = event.target.closest('[data-cart-coupon-export]');
            if (!link) return;
            const url = new URL(link.href);
            url.searchParams.delete('internal_ids');
            const selected = selection().filter(box => box.checked).map(box => box.value);
            if (selected.length) url.searchParams.set('internal_ids', selected.join(','));
            link.href = url.href;
        });
    }

    section.addEventListener('submit', event => {
        const target = event.target;
        if (target.matches('[data-cart-coupon-search]')) {
            event.preventDefault();
            if (busy) return;
            const url = new URL(target.action);
            url.search = new URLSearchParams(new FormData(target));
            reload(url, target.querySelector('[name=coupon_code]'));
        } else if (target.matches('[data-cart-coupon-generate]')) {
            event.preventDefault();
            write(target, event.submitter, true);
        } else if (target.matches('[data-cart-coupon-delete]')) {
            event.preventDefault();
            if (busy || !selection().some(box => box.checked)) return;
            confirmation.returnValue = '';
            confirmation.showModal();
            confirmation.addEventListener('close', () => {
                if (confirmation.returnValue === 'delete') write(target, event.submitter, false);
            }, {once: true});
        }
    });
})();
