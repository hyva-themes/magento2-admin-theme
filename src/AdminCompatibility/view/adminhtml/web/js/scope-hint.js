/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const selector = '[data-admin-scope-hint]';
    let current;
    let pinned = false;
    let closeTimer;
    const copyTimers = new WeakMap();

    function setPinned(value) {
        pinned = value;
        current?.panel.classList.toggle('pointer-events-none', !value);
    }

    function close() {
        clearTimeout(closeTimer);
        if (!current) return;
        const { trigger, panel } = current;
        if (panel.hidePopover) panel.hidePopover();
        trigger.setAttribute('aria-expanded', 'false');
        panel.hidden = true;
        current = null;
        pinned = false;
    }

    function position() {
        if (!current) return;
        const { trigger, panel } = current;
        const rect = trigger.getBoundingClientRect();
        const viewportWidth = document.documentElement.clientWidth;
        const viewportHeight = document.documentElement.clientHeight;
        const margin = 8;
        const gap = 6;
        if (rect.bottom <= 0 || rect.top >= viewportHeight) {
            close();
            return;
        }

        panel.style.maxWidth = `min(24rem, ${viewportWidth - margin * 2}px)`;
        panel.style.maxHeight = `${viewportHeight - margin * 2}px`;
        const width = panel.offsetWidth;
        const height = panel.offsetHeight;
        const anchorLeft = trigger.matches(':dir(rtl)') ? rect.right - width : rect.left;
        const left = Math.max(margin, Math.min(anchorLeft, viewportWidth - width - margin));
        const control = trigger.closest('[data-config-field]')?.querySelector('.ha-config-control')?.getBoundingClientRect();
        const overlapsColumn = control && left < control.right && left + width > control.left;
        const below = rect.bottom + gap;
        const above = rect.top - gap - height;
        const candidates = [below, above];
        if (overlapsColumn) candidates.push(control.bottom + gap, control.top - gap - height);
        const lastTop = viewportHeight - height - margin;
        const top = candidates.find(y => y >= margin && y <= lastTop
            && (!overlapsColumn || y >= control.bottom || y + height <= control.top));
        panel.style.left = left + 'px';
        panel.style.top = Math.max(margin, top ?? (below <= lastTop ? below : above)) + 'px';
    }

    function show(hint) {
        clearTimeout(closeTimer);
        if (hint === current?.hint) return;
        close();
        const trigger = hint.querySelector('[data-scope-trigger]');
        const panel = hint.querySelector('[data-scope-panel]');
        current = { hint, trigger, panel };
        setPinned(false);
        panel.hidden = false;
        panel.showPopover?.();
        trigger.setAttribute('aria-expanded', 'true');
        position();
    }

    function maybeClose(hint, target) {
        if (!pinned && hint === current?.hint && !hint.contains(target)) {
            closeTimer = setTimeout(close, 160);
        }
    }

    document.addEventListener('pointerover', event => {
        const hint = event.target.closest(selector);
        if (!hint || event.pointerType === 'touch' || pinned) return;
        if (event.target.closest('[data-scope-trigger]') || hint === current?.hint) show(hint);
    });
    document.addEventListener('pointerout', event => {
        const hint = event.target.closest(selector);
        if (hint) maybeClose(hint, event.relatedTarget);
    });
    document.addEventListener('focusin', event => {
        const trigger = event.target.closest('[data-scope-trigger]');
        if (trigger?.matches(':focus-visible') && !pinned) show(trigger.closest(selector));
    });
    document.addEventListener('focusout', event => {
        const hint = event.target.closest(selector);
        if (hint) maybeClose(hint, event.relatedTarget);
    });

    document.addEventListener('click', async event => {
        const hint = event.target.closest(selector);
        if (!hint) {
            close();
            return;
        }
        if (event.target.closest('[data-scope-trigger]')) {
            if (pinned && hint === current?.hint) {
                close();
            } else {
                show(hint);
                setPinned(true);
            }
            return;
        }

        const button = event.target.closest('[data-scope-copy]');
        const path = hint.querySelector('[data-scope-path]');
        if (!button || !path) return;
        setPinned(true);
        try {
            await navigator.clipboard.writeText(path.textContent);
            hint.querySelector('[data-scope-copy-status]').textContent = button.dataset.scopeCopied;
            button.dataset.scopeCopyLabel ??= button.textContent;
            button.textContent = button.dataset.scopeCopied;
            clearTimeout(copyTimers.get(button));
            copyTimers.set(button, setTimeout(() => button.textContent = button.dataset.scopeCopyLabel, 1600));
        } catch {
            const range = document.createRange();
            range.selectNodeContents(path);
            const selection = window.getSelection();
            selection.removeAllRanges();
            selection.addRange(range);
        }
    });

    document.addEventListener('keydown', event => {
        if (!current || event.key !== 'Escape') return;
        const { trigger, panel } = current;
        const restoreFocus = panel.contains(document.activeElement);
        if (restoreFocus) trigger.focus();
        close();
        event.stopPropagation();
    }, true);

    window.addEventListener('scroll', position, { capture: true, passive: true });
    window.addEventListener('resize', position);
})();
