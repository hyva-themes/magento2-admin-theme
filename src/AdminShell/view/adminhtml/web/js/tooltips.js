/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const overflowSelector = '[data-admin-tooltip-overflow]';
    const selector = '[data-admin-tooltip], ' + overflowSelector;
    const tooltip = document.createElement('div');
    tooltip.id = 'hyva-admin-tooltip';
    // Tooltips are light: the white Float surface shared by menus and popovers (named style control.tooltip).
    tooltip.className = window.hyvaAdminStyles?.get('control.tooltip') ?? '';
    tooltip.setAttribute('role', 'tooltip');
    const popoverSupported = typeof tooltip.showPopover === 'function';
    if (popoverSupported) tooltip.setAttribute('popover', 'manual');
    tooltip.hidden = true;
    document.body.append(tooltip);

    const nativeTitles = new WeakMap();
    let hovered;
    let focused;
    let active;
    let dismissed;
    let timeout;
    let frame;
    let hoverArea;

    const findTrigger = target => target instanceof Element ? target.closest(selector) : null;

    function overflowText(trigger) {
        const text = trigger.querySelector('[data-admin-tooltip-text]');
        return text?.clientWidth && text.scrollWidth > text.clientWidth ? text.textContent.trim() : '';
    }

    function hasVisibleLabel(trigger) {
        const labels = document.createTreeWalker(trigger, NodeFilter.SHOW_TEXT);
        for (let node = labels.nextNode(); node; node = labels.nextNode()) {
            const parent = node.parentElement;
            if (node.data.trim() && parent && !parent.closest('[aria-hidden="true"], .sr-only')
                && parent.getClientRects().length && getComputedStyle(parent).visibility === 'visible') {
                return true;
            }
        }
        return false;
    }

    function position() {
        const overflow = active?.matches(overflowSelector);
        if (!active?.isConnected || (overflow ? !overflowText(active) : hasVisibleLabel(active))) {
            show(null);
            return;
        }
        const viewport = window.visualViewport;
        const left = viewport?.offsetLeft ?? 0;
        const top = viewport?.offsetTop ?? 0;
        const width = Math.min(viewport?.width ?? Infinity, document.documentElement.clientWidth);
        const height = viewport?.height ?? document.documentElement.clientHeight;
        const margin = 8;
        const gap = 6;
        const rect = active.getBoundingClientRect();
        const scrollArea = active.closest('[data-grid-viewport], .ha-main, .ha-rail, .ha-nav-panel')?.getBoundingClientRect();

        tooltip.style.maxInlineSize = overflow
            ? `min(32rem, ${Math.max(0, width - 2 * margin)}px)`
            : Math.max(0, width - 2 * margin) + 'px';
        const { width: tooltipWidth, height: tooltipHeight } = tooltip.getBoundingClientRect();
        const right = left + width;
        const bottom = top + height;
        // Above the trigger, 6px away (Hum Backstage Tooltip); below it when there is no room above.
        const above = rect.top - tooltipHeight - gap;
        const placedBelow = above < top + margin;
        const preferredY = placedBelow ? rect.bottom + gap : above;
        const x = Math.max(left + margin, Math.min(
            rect.left + (rect.width - tooltipWidth) / 2,
            right - tooltipWidth - margin
        ));
        const y = Math.max(top + margin, Math.min(preferredY, bottom - tooltipHeight - margin));
        tooltip.style.left = x + 'px';
        tooltip.style.top = y + 'px';
        const visible = rect.right > Math.max(left, scrollArea?.left ?? left)
            && rect.left < Math.min(right, scrollArea?.right ?? right)
            && rect.bottom > Math.max(top, scrollArea?.top ?? top)
            && rect.top < Math.min(bottom, scrollArea?.bottom ?? bottom)
            && active.getClientRects().length;
        tooltip.style.visibility = visible ? '' : 'hidden';
        hoverArea = visible ? {
            left: x,
            right: x + tooltipWidth,
            top: y - (placedBelow ? gap : 0),
            bottom: y + tooltipHeight + (placedBelow ? 0 : gap),
        } : null;
    }

    // Placed before it first paints, and again when its text changes its size (utils.js).
    window.hyvaAdminUtils?.placeOnOpen(tooltip, position);

    function schedulePosition() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(position);
    }

    function updateDescription(target, add) {
        const ids = (target.getAttribute('aria-describedby') || '').split(/\s+/)
            .filter(id => id && id !== tooltip.id);
        if (add) ids.push(tooltip.id);
        if (ids.length) target.setAttribute('aria-describedby', ids.join(' '));
        else target.removeAttribute('aria-describedby');
    }

    function show(trigger) {
        const overflow = trigger?.matches(overflowSelector);
        if (trigger && (trigger.closest('[inert], [hidden]') || trigger.matches('details[open] > summary')
            || (!overflow && hasVisibleLabel(trigger)))) trigger = null;
        if (active && active !== trigger) {
            updateDescription(active, false);
            observer.disconnect();
        }

        if (!trigger || trigger === dismissed) {
            active = null;
            hoverArea = null;
            if (popoverSupported && tooltip.matches(':popover-open')) tooltip.hidePopover();
            tooltip.hidden = true;
            return;
        }

        const title = trigger.getAttribute('title');
        if (title) {
            nativeTitles.set(trigger, title);
            trigger.removeAttribute('title');
        }
        const label = trigger.getAttribute('aria-label');
        const text = overflow ? overflowText(trigger) : trigger.dataset.adminTooltip || label || nativeTitles.get(trigger);
        if (!text) {
            show(null);
            return;
        }

        active = trigger;
        // Keyboard focus shows the tooltip without the pause a passing pointer gets (host.css).
        tooltip.toggleAttribute('data-focus', trigger === focused && trigger !== hovered);
        tooltip.textContent = text;
        tooltip.hidden = false;
        if (popoverSupported && !tooltip.matches(':popover-open')) {
            try {
                tooltip.showPopover();
            } catch (error) {
                // A closing menu gives the focus back to its trigger while the browser is still hiding it, and no
                // popover may open until that ends: show the tooltip on the next frame instead.
                if (error?.name !== 'InvalidStateError') throw error;
                active = null;
                tooltip.hidden = true;
                cancelAnimationFrame(frame);
                frame = requestAnimationFrame(refresh);
                return;
            }
        }
        updateDescription(trigger, !overflow && text !== label);
        position();
        observer.observe(trigger, { attributes: true, attributeFilter: ['aria-label', 'data-admin-tooltip', 'title'] });
    }

    const observer = new MutationObserver(() => active && show(active));
    function refresh() {
        show(hovered || focused);
    }

    document.addEventListener('toggle', event => {
        if (event.target instanceof HTMLDetailsElement) refresh();
    }, true);

    function leaveTrigger() {
        hovered = null;
        clearTimeout(timeout);
        timeout = setTimeout(refresh, 150);
    }

    document.addEventListener('pointermove', event => {
        if (event.pointerType === 'touch') return;
        const trigger = findTrigger(event.target);
        if (trigger && trigger === hovered) return;

        if (hoverArea && event.clientX >= hoverArea.left && event.clientX <= hoverArea.right
            && event.clientY >= hoverArea.top && event.clientY <= hoverArea.bottom) {
            clearTimeout(timeout);
            hovered = active;
        } else if (trigger) {
            clearTimeout(timeout);
            dismissed = null;
            hovered = trigger;
            refresh();
        } else if (hovered) {
            leaveTrigger();
        }
    });
    document.documentElement.addEventListener('pointerleave', leaveTrigger);
    document.addEventListener('pointerdown', () => {
        if (!active) return;
        dismissed = active;
        show(null);
    }, true);

    document.addEventListener('focusin', event => {
        focused = event.target.matches(':focus-visible') ? findTrigger(event.target) : null;
        if (focused) dismissed = null;
        refresh();
    });
    document.addEventListener('focusout', event => {
        if (!focused?.contains(event.target)) return;
        focused = null;
        refresh();
    });

    document.addEventListener('keydown', event => {
        if (event.key !== 'Escape' || tooltip.hidden || document.querySelector('dialog[open]')) return;
        dismissed = active;
        const canDismiss = !active?.closest('[inert], [hidden]') && !active?.matches('details[open] > summary');
        show(null);
        if (canDismiss) {
            event.preventDefault();
            event.stopPropagation();
        }
    }, true);
    window.addEventListener('scroll', () => active && schedulePosition(), { capture: true, passive: true });
    window.addEventListener('resize', () => active && schedulePosition());
    document.addEventListener('hyva:admin-grid:updated', () => {
        if (hovered && !hovered.isConnected) hovered = null;
        if (focused && !focused.isConnected) focused = null;
        refresh();
    });
    window.visualViewport?.addEventListener('resize', () => active && schedulePosition());
    window.visualViewport?.addEventListener('scroll', () => active && schedulePosition());

    // Toggletips: place an open .ha-toggletip popover under its button, or above it when there's no room, before it
    // first paints (utils.js).
    window.hyvaAdminUtils?.placeOnOpen('.ha-toggletip', tip => {
        const button = document.querySelector('[popovertarget="' + CSS.escape(tip.id) + '"]');
        if (!button) return;
        const anchor = button.getBoundingClientRect();
        const box = tip.getBoundingClientRect();
        const margin = 8;
        const below = anchor.bottom + 6;
        const top = below + box.height + margin > window.innerHeight ? anchor.top - box.height - 6 : below;
        const left = Math.min(Math.max(margin, anchor.left + anchor.width / 2 - box.width / 2), window.innerWidth - box.width - margin);
        tip.style.setProperty('top', Math.max(margin, top) + 'px');
        tip.style.setProperty('left', left + 'px');
    });
})();
