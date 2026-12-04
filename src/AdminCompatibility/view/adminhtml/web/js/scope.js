/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * Scope components (Hum Backstage): the store view switcher, the Scene under the page title, and the Aside in each
 * scoped field with its Cue Card. They sit on top of the page's own scope select and "Use Default" checkboxes, so
 * saving, drafts and unsaved-change prompts keep working as before.
 */
(() => {
    const INHERIT = '[data-config-inherit], [data-product-inherit], [data-category-inherit]';
    const RANK = { default: 0, global: 0, website: 1, store: 2, view: 2 };
    const ICONS = {};
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)');
    let scene = null;
    let context = null;
    const asides = [];

    const format = (text, ...values) => values.reduce((out, value, index) => out.replace('%' + (index + 1), value), text);
    const sameOrigin = url => { try { return new URL(url, location.href).origin === location.origin; } catch { return false; } };

    /* ---------- Floating panels ---------- */

    function place(panel, anchor, { align = 'start', width } = {}) {
        const rect = anchor.getBoundingClientRect();
        const vw = document.documentElement.clientWidth;
        const vh = document.documentElement.clientHeight;
        const margin = 8;
        const gap = 6;
        if (width) panel.style.width = `min(${width}px, ${vw - margin * 2}px)`;
        panel.style.maxHeight = `${Math.max(160, vh - margin * 2)}px`;
        const w = panel.offsetWidth;
        const h = panel.offsetHeight;
        const rtl = anchor.matches(':dir(rtl)');
        const start = (align === 'end') !== rtl ? rect.right - w : rect.left;
        const left = Math.max(margin, Math.min(start, vw - w - margin));
        const below = rect.bottom + gap;
        const top = below + h <= vh - margin ? below : Math.max(margin, rect.top - gap - h);
        panel.style.left = `${left}px`;
        panel.style.top = `${top}px`;
    }

    function show(panel) {
        panel.hidden = false;
        try {
            panel.showPopover?.();
        } catch {
            // Already open.
        }
    }

    function hide(panel) {
        try {
            panel.hidePopover?.();
        } catch {
            // Already closed.
        }
        panel.hidden = true;
    }

    /* ---------- Store view switcher ---------- */

    // The panel opens towards the room there is: from the trigger's start edge, or its end edge near the far side.
    const switcherAlign = trigger => {
        const rect = trigger.getBoundingClientRect();
        const room = trigger.matches(':dir(rtl)') ? rect.right : document.documentElement.clientWidth - rect.left;
        return room >= 396 ? 'start' : 'end';
    };

    function initSwitcher(root) {
        const select = document.getElementById(root.dataset.scopeSelect);
        const trigger = root.querySelector('[data-sv-trigger]');
        const menu = root.querySelector('[data-sv-menu]');
        const search = root.querySelector('[data-sv-search]');
        const none = root.querySelector('[data-sv-none]');
        const items = [...root.querySelectorAll('[data-sv-item]')];
        const headings = [...root.querySelectorAll('[data-sv-heading]')];
        if (!select || !trigger || !menu) return;
        document.body.append(menu);
        menu.hidden = true;
        let active = null;

        const visible = () => items.filter(item => !item.hidden);
        const setActive = item => {
            active?.removeAttribute('data-active');
            active = item ?? null;
            if (!active) return;
            active.toggleAttribute('data-active', true);
            active.scrollIntoView({ block: 'nearest' });
            if (!search || document.activeElement !== search) active.focus();
        };

        const open = () => {
            if (select.disabled) return;
            show(menu);
            trigger.setAttribute('aria-expanded', 'true');
            place(menu, trigger, { align: switcherAlign(trigger), width: 380 });
            const current = items.find(item => item.getAttribute('aria-checked') === 'true');
            if (search) {
                search.focus();
                setActive(current ?? visible()[0]);
            } else {
                setActive(current ?? visible()[0]);
            }
        };
        const close = (focus = true) => {
            if (menu.hidden) return;
            hide(menu);
            trigger.setAttribute('aria-expanded', 'false');
            if (focus) trigger.focus();
        };

        const mark = (element, term) => {
            const text = element.dataset.svText ?? (element.dataset.svText = element.textContent);
            element.textContent = '';
            if (!term) {
                element.textContent = text;
                return;
            }
            const lower = text.toLowerCase();
            let from = 0;
            let at = lower.indexOf(term);
            while (at !== -1) {
                element.append(text.slice(from, at));
                const hit = document.createElement('mark');
                hit.textContent = text.slice(at, at + term.length);
                element.append(hit);
                from = at + term.length;
                at = lower.indexOf(term, from);
            }
            element.append(text.slice(from));
        };

        const filter = () => {
            const term = (search?.value ?? '').trim().toLowerCase();
            for (const item of items) {
                item.hidden = term !== '' && !item.dataset.svSearch.includes(term);
                item.querySelectorAll('[data-sv-mark]').forEach(element => mark(element, item.hidden ? '' : term));
            }
            // A store heading shows while any of its store views shows.
            for (const heading of headings) {
                let next = heading.nextElementSibling;
                let any = false;
                while (next && !next.matches('[data-sv-heading], [data-sv-none]')) {
                    if (next.matches('[data-sv-item]') && !next.hidden) any = true;
                    next = next.nextElementSibling;
                }
                heading.hidden = !any;
            }
            const shown = visible();
            if (none) {
                none.hidden = shown.length > 0;
                none.textContent = format(none.dataset.template, search?.value ?? '');
            }
            // Enter in the search field picks the first matching store view, not the website.
            setActive(term ? shown.find(item => item.dataset.svType === 'view') ?? shown[0] : shown[0]);
        };

        const pick = item => {
            if (!item) return;
            close(false);
            if (item.getAttribute('aria-checked') === 'true') {
                trigger.focus();
                return;
            }
            select.value = item.dataset.svValue;
            select.dispatchEvent(new Event('change', { bubbles: true }));
            trigger.focus();
        };

        trigger.addEventListener('click', () => (menu.hidden ? open() : close()));
        trigger.addEventListener('keydown', event => {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                open();
            }
        });
        search?.addEventListener('input', filter);
        menu.addEventListener('click', event => pick(event.target.closest('[data-sv-item]')));
        menu.addEventListener('mousemove', event => {
            const item = event.target.closest('[data-sv-item]');
            if (item && item !== active) {
                active?.removeAttribute('data-active');
                active = item;
                item.toggleAttribute('data-active', true);
            }
        });
        menu.addEventListener('keydown', event => {
            const shown = visible();
            const index = shown.indexOf(active);
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const step = event.key === 'ArrowDown' ? 1 : -1;
                setActive(shown[(index + step + shown.length) % shown.length]);
                if (search && document.activeElement === search) search.focus();
            } else if (event.key === 'Home' && document.activeElement !== search) {
                event.preventDefault();
                setActive(shown[0]);
            } else if (event.key === 'End' && document.activeElement !== search) {
                event.preventDefault();
                setActive(shown.at(-1));
            } else if (event.key === 'Enter') {
                event.preventDefault();
                pick(active);
            } else if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.key === 'Tab') {
                close(false);
            }
        });
        menu.addEventListener('toggle', event => {
            if (event.newState === 'closed') {
                menu.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
            }
        });
        window.addEventListener('resize', () => !menu.hidden && place(menu, trigger, { align: switcherAlign(trigger), width: 380 }));
        document.addEventListener('scroll', () => !menu.hidden && place(menu, trigger, { align: switcherAlign(trigger), width: 380 }), true);

        // Keep the trigger in step with the page: the select is disabled while the page saves.
        new MutationObserver(() => trigger.toggleAttribute('disabled', select.disabled))
            .observe(select, { attributes: true, attributeFilter: ['disabled'] });
    }

    /* ---------- Fields ---------- */

    function fieldLabel(wrapper) {
        const label = wrapper.querySelector('[data-config-label], label.ha-label, .ha-label, label');
        return (label?.textContent ?? '').replace(/\s*\*\s*$/, '').trim();
    }

    function controlsOf(wrapper, checkbox) {
        return [...wrapper.querySelectorAll('input, select, textarea')].filter(control => control !== checkbox
            && control.type !== 'hidden' && !control.closest('.ha-scope-inherit, [data-cue]'));
    }

    function valueOf(wrapper, checkbox, words) {
        const controls = controlsOf(wrapper, checkbox);
        const control = controls[0];
        if (!control) return null;
        let text;
        if (control.matches('select')) {
            text = [...control.selectedOptions].map(option => option.textContent.trim()).join(', ');
        } else if (control.type === 'checkbox' || control.type === 'radio') {
            const group = controls.filter(item => item.type === control.type);
            if (control.type === 'checkbox' && group.length === 1) {
                text = control.checked ? words.yes : words.no;
            } else {
                text = group.filter(item => item.checked)
                    .map(item => item.closest('label')?.textContent.trim() || item.value).join(', ');
            }
        } else if (control.type === 'password' || control.type === 'file') {
            return null;
        } else {
            text = control.value;
        }
        text = (text ?? '').replace(/\s+/g, ' ').trim();
        if (text === '') return words.empty;
        return text.length > 120 ? `“${text.slice(0, 117)}…”` : `“${text}”`;
    }

    function parentKind(checkbox, words) {
        const text = (checkbox.closest('label')?.textContent ?? '').trim().toLowerCase();
        for (const [kind, labels] of Object.entries(words.inheritLabels)) {
            if (labels.some(label => text.includes(label.toLowerCase()))) return kind;
        }
        return context.parent === words.website ? 'website' : 'default';
    }

    /* The field's state on this scope: own, inherited, locked, or plain (nothing to override here). */
    function stateOf(aside) {
        const { checkbox, fieldScope } = aside;
        const words = context.words;
        const here = context.level;
        if (checkbox && !checkbox.disabled) {
            return checkbox.checked ? { state: 'inherited', from: parentKind(checkbox, words) } : { state: 'own' };
        }
        if (checkbox?.disabled) {
            return { state: 'locked', at: parentKind(checkbox, words) };
        }
        if (fieldScope in RANK && RANK[fieldScope] < RANK[here]) {
            return { state: 'locked', at: fieldScope === 'global' ? 'global' : fieldScope };
        }
        return { state: here === 'default' ? 'plain' : 'own-only' };
    }

    function levelName(kind) {
        const node = context.chain.find(item => item.level === (kind === 'global' ? 'default' : kind));
        return node?.name ?? '';
    }

    function levelSentence(kind) {
        const words = context.words;
        if (kind === 'system') return words.systemValue;
        if (kind === 'default' || kind === 'global') return words.defaultConfig;
        return levelName(kind) || words[kind] || kind;
    }

    function hereWord() {
        return context.words[context.level].toLowerCase();
    }

    function renderAside(aside) {
        const words = context.words;
        const info = stateOf(aside);
        const { trigger, word, lock, icon, wrapper } = aside;
        aside.info = info;
        trigger.classList.remove('is-icon', 'is-own', 'is-locked');
        lock.hidden = true;
        icon.hidden = true;
        let text;
        let title;
        if (info.state === 'own') {
            text = words.overridden;
            trigger.classList.add('is-own');
            title = format(words.ownTitle, hereWord());
        } else if (info.state === 'inherited') {
            text = words[info.from] ?? words.default;
            title = format(words.inheritedTitle, levelSentence(info.from));
        } else if (info.state === 'locked') {
            text = words[info.at] ?? words.default;
            lock.hidden = false;
            trigger.classList.add('is-locked');
            title = format(words.lockedTitle, aside.label || words[aside.fieldScope] || '', text);
        } else {
            text = words[aside.fieldScope] ?? aside.initialWord;
            icon.hidden = false;
            trigger.classList.add('is-icon');
            title = format(words.scopeLine, text);
        }
        if (word.textContent !== text) {
            word.textContent = text;
            if (!reduce.matches && aside.ready) {
                word.classList.remove('is-in');
                void word.offsetWidth;
                word.classList.add('is-in');
            }
        }
        trigger.setAttribute('aria-label', `${aside.label ? aside.label + ': ' : ''}${title}`);
        trigger.title = title;
        if (wrapper) {
            const previous = wrapper.dataset.scopeState;
            wrapper.dataset.scopeState = info.state;
            aside.nested.forEach(element => { element.dataset.scopeState = info.state; });
            if (aside.ready && previous !== info.state && info.state === 'own' && !reduce.matches) {
                wrapper.classList.remove('is-fresh');
                void wrapper.offsetWidth;
                wrapper.classList.add('is-fresh');
                trigger.classList.add('is-glint');
                setTimeout(() => trigger.classList.remove('is-glint'), 700);
            }
        }
        aside.ready = true;
        if (!aside.cue.hidden) renderCue(aside);
    }

    /* The Cue Card's classes, each a whole string so the stylesheet build finds it. The tree's indents and elbows
       (ha-cue-node d0–d3), Inherit's reveal on hover and the card's focus ring stay in scope.css. */
    const CUE = {
        node: 'ha-cue-node relative flex items-start gap-2.5 rounded-control py-1.5 pe-2',
        here: 'bg-accent-subtle',
        unused: 'opacity-60',
        tile: 'grid size-5.5 shrink-0 place-items-center rounded-full bg-surface text-secondary shadow-[inset_0_0_0_1px_var(--color-line-strong)] [&_svg]:size-3',
        tileInEffect: 'grid size-5.5 shrink-0 place-items-center rounded-full bg-action text-accent-ink shadow-none [&_svg]:size-3',
        text: 'grid min-w-0 gap-px',
        // The store row reads on one line: its level word and its value or note side by side.
        textHere: 'flex min-w-0 flex-wrap items-baseline gap-x-1.5 gap-y-px',
        name: 'flex min-w-0 flex-wrap items-center gap-1.5 text-small font-medium',
        nameHere: 'flex min-w-0 basis-full flex-wrap items-center gap-1.5 text-small font-medium',
        badge: 'inline-flex h-4.5 items-center rounded-pill bg-accent-muted px-1.5 text-micro font-semibold text-accent-strong',
        level: 'text-caption text-muted',
        value: 'text-small wrap-anywhere text-ink',
        remark: 'text-caption text-muted italic',
        dot: "before:me-1.5 before:text-muted before:not-italic before:content-['·']",
        rowActs: 'ms-auto flex shrink-0 items-center gap-1 self-center',
        // Its height and padding stay in scope.css, under the rule that hides it until the row is hovered.
        inherit: 'ha-cue-inherit inline-flex cursor-pointer items-center gap-1 rounded-control-sm bg-surface text-caption font-[560] text-ink '
            + 'shadow-[inset_0_0_0_1px_var(--color-line-strong)] hover:bg-control-hover [&_svg]:size-3.5',
        confirm: 'ha-cue-inherit inline-flex cursor-pointer items-center gap-1 rounded-control-sm bg-danger-subtle text-caption font-[560] '
            + 'text-danger shadow-[inset_0_0_0_1px_var(--color-danger-line)]',
        go: 'grid size-6.5 place-items-center rounded-control-sm text-muted hover:bg-control-hover hover:text-ink pointer-coarse:size-9 '
            + '[&_svg]:size-3.5',
        section: 'text-caption font-semibold text-muted',
        tree: 'grid gap-0.5',
        acts: 'grid gap-2.5 border-t border-line pt-3',
        note: 'text-small text-secondary',
        button: 'ha-cue-btn inline-flex min-h-(--size-control-sm) w-max max-w-full cursor-pointer items-center rounded-control-sm border '
            + 'border-line-strong bg-surface px-3 text-small font-[560] tracking-[-.003em] text-ink shadow-control hover:border-line-hover '
            + 'hover:bg-control-hover pointer-coarse:min-h-11',
        primary: 'ha-cue-btn inline-flex min-h-(--size-control-sm) w-max max-w-full cursor-pointer items-center rounded-control-sm border '
            + 'border-action bg-action px-3 text-small font-[560] tracking-[-.003em] text-accent-ink shadow-control '
            + 'hover:border-action-highlight hover:bg-action-highlight pointer-coarse:min-h-11',
        link: 'ha-cue-link w-max text-small font-medium text-accent hover:text-accent-strong hover:underline hover:underline-offset-3',
        ask: 'mt-3 grid gap-2.5 rounded-control bg-subtle p-3',
        stops: 'm-0 grid grid-cols-[auto_1fr] gap-x-3 gap-y-1 text-small',
        stop: 'text-caption font-medium text-muted',
        stopText: 'm-0 min-w-0 wrap-anywhere text-ink',
        askActs: 'flex justify-end gap-2',
    };

    function node(kind, name, levelWord, line, { depth, here, inEffect, unused }) {
        const element = document.createElement('span');
        element.className = [CUE.node, `d${depth}`, here && CUE.here, unused && CUE.unused].filter(Boolean).join(' ');
        const tile = document.createElement('span');
        tile.className = inEffect ? CUE.tileInEffect : CUE.tile;
        if (ICONS[kind]) tile.append(ICONS[kind].cloneNode(true));
        const body = document.createElement('span');
        body.className = here ? CUE.textHere : CUE.text;
        const title = document.createElement('span');
        title.className = here ? CUE.nameHere : CUE.name;
        title.textContent = name;
        if (inEffect) {
            const badge = document.createElement('span');
            badge.className = CUE.badge;
            badge.textContent = context.words.inEffect;
            title.append(badge);
        }
        const meta = document.createElement('span');
        meta.className = CUE.level;
        meta.textContent = levelWord;
        body.append(title, meta);
        if (line) {
            const value = document.createElement('span');
            value.className = [line.quote ? CUE.value : CUE.remark, here && CUE.dot].filter(Boolean).join(' ');
            value.textContent = line.text;
            body.append(value);
        }
        element.append(tile, body);
        return element;
    }

    // Small Lucide icons for the Cue Card's row actions (built in the DOM, so no markup strings).
    function svgIcon(...shapes) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        for (const [name, value] of Object.entries({ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor',
            'stroke-width': '2', 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': 'true' })) {
            svg.setAttribute(name, value);
        }
        for (const shape of shapes) {
            const element = document.createElementNS(ns, shape.rect ? 'rect' : 'path');
            Object.entries(shape.rect ?? { d: shape }).forEach(([name, value]) => element.setAttribute(name, value));
            svg.append(element);
        }
        return svg;
    }
    const replaceIcon = () => svgIcon('M14 4a1 1 0 0 1 1-1', 'M15 10a1 1 0 0 1-1-1', 'M21 4a1 1 0 0 0-1-1',
        'M21 9a1 1 0 0 1-1 1', 'm3 7 3 3 3-3', 'M6 10V5a2 2 0 0 1 2-2h2',
        { rect: { x: 3, y: 14, width: 7, height: 7, rx: 1 } });
    const goIcon = () => svgIcon('M7 7h10v10', 'M7 17 17 7');

    /* Inherit, then Undo: one click removes the override; the change toast shows Before and Now and offers Undo
       for 8 seconds before the change is kept. (A, B1 and B2 are still open with the team; this is A.) */
    function inheritWithToast(aside) {
        const words = context.words;
        const from = parentKind(aside.checkbox, words);
        const fromLevel = from === 'system' || from === 'global' ? 'default' : from;
        const before = (valueOf(aside.wrapper ?? aside.root, aside.checkbox, words) ?? '').replace(/^“|”$/g, '');
        setInherit(aside, true);
        closeCue();
        aside.trigger.focus();
        window.hyvaAdminToasts?.change({
            icon: replaceIcon(),
            eyebrow: aside.label || '',
            title: words.valueInherited,
            before: {
                label: words.before, value: before,
                scope: levelName(context.level) || words[context.level], icon: ICONS[context.level]?.cloneNode(true),
            },
            now: {
                label: words.now, value: format(words.followsLevel, levelSentence(from)),
                scope: words[fromLevel] ?? '', icon: ICONS[fromLevel]?.cloneNode(true),
            },
            undoLabel: words.undo,
            keepLabel: words.keepChange,
            undo: () => setInherit(aside, false),
        });
    }

    /* The confirmation the installation uses (Hyvä Admin › Inherit Confirmation): A inherits at once with Undo
       in the toast; B1 turns Inherit into Confirm in place, its tooltip naming the value that goes; B2 asks at
       the bottom of the card with Now and After. Nothing in the tree moves in either B. */
    function confirmInherit(aside, button, row) {
        const words = context.words;
        const mode = context.inheritConfirm ?? 'a';
        const value = (valueOf(aside.wrapper ?? aside.root, aside.checkbox, words) ?? '').replace(/^“|”$/g, '');
        const apply = () => {
            setInherit(aside, true);
            closeCue();
            aside.trigger.focus();
        };
        if (mode === 'b1') {
            if (button.dataset.confirming !== undefined) {
                apply();
                return;
            }
            button.dataset.confirming = '';
            row.classList.add('is-confirming');
            button.className = CUE.confirm;
            button.replaceChildren(document.createTextNode(words.confirm));
            button.title = format(words.confirmTip, value || words.empty, hereWord());
            button.setAttribute('aria-label', button.title);
            return;
        }
        if (mode === 'b2') {
            const body = aside.cue.querySelector('[data-cue-body]');
            body.querySelector('[data-cue-ask]')?.remove();
            const from = parentKind(aside.checkbox, words);
            const ask = document.createElement('div');
            ask.className = CUE.ask;
            ask.dataset.cueAsk = '';
            ask.setAttribute('role', 'group');
            const stops = document.createElement('dl');
            stops.className = CUE.stops;
            for (const [term, text] of [[words.now, value || words.empty],
                [words.after, format(words.followsLevel, levelSentence(from))]]) {
                const dt = document.createElement('dt');
                dt.className = CUE.stop;
                dt.textContent = term;
                const dd = document.createElement('dd');
                dd.className = CUE.stopText;
                dd.textContent = text;
                stops.append(dt, dd);
            }
            const note = document.createElement('p');
            note.className = CUE.note;
            note.textContent = format(words.inheritAsk, levelSentence(from));
            const buttons = document.createElement('div');
            buttons.className = CUE.askActs;
            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = CUE.button;
            cancel.textContent = words.cancel;
            cancel.addEventListener('click', () => {
                ask.remove();
                button.focus();
            });
            const confirm = document.createElement('button');
            confirm.type = 'button';
            confirm.className = CUE.primary;
            confirm.textContent = words.inheritShort;
            confirm.addEventListener('click', apply);
            buttons.append(cancel, confirm);
            ask.append(stops, note, buttons);
            body.append(ask);
            cancel.focus();
            return;
        }
        inheritWithToast(aside);
    }

    function renderCue(aside) {
        const words = context.words;
        const { info, cue } = aside;
        const body = cue.querySelector('[data-cue-body]');
        body.textContent = '';
        const value = valueOf(aside.wrapper ?? aside.root, aside.checkbox, words);
        const title = cue.querySelector('[data-cue-title]');
        if (aside.label) title.textContent = aside.label;
        cue.setAttribute('aria-label', format(words.cueLabel, aside.label || words[aside.fieldScope] || ''));

        const heading = document.createElement('span');
        heading.className = CUE.section;
        heading.textContent = words.whereFrom;
        const tree = document.createElement('span');
        tree.className = CUE.tree;

        // The level whose value is in effect.
        let effective = context.level;
        if (info.state === 'inherited') effective = info.from === 'system' ? 'default' : info.from;
        if (info.state === 'locked') effective = info.at === 'global' ? 'default' : info.at;

        const chain = context.chain;
        const hereIndex = chain.findIndex(level => level.level === context.level);
        // While the field is overridden, the level it would inherit from offers Inherit on hover or focus.
        let inheritLevel = null;
        if (info.state === 'own' && aside.checkbox) {
            const from = parentKind(aside.checkbox, words);
            inheritLevel = from === 'system' || from === 'global' ? 'default' : from;
        }
        chain.forEach((level, depth) => {
            const isHere = level.level === context.level;
            const isEff = level.level === effective;
            let unused = false;
            const kindWord = isHere ? `${words[level.level]} · ${words.here}` : words[level.level];
            let line = null;
            if (isEff && value !== null) {
                line = { text: info.state === 'inherited' && info.from === 'system'
                    ? `${value} · ${words.system}` : value, quote: true };
            } else if (isHere && info.state === 'inherited') {
                line = { text: format(words.follows, levelSentence(info.from)) };
            } else if (info.state === 'own' && !isHere && depth === chain.length - 2) {
                line = { text: words.replaced };
            } else if (info.state === 'locked' && RANK[level.level] > RANK[effective]) {
                line = { text: words.notUsed };
                unused = true;
            }
            const row = node(level.level, level.name, kindWord, line, { depth, here: isHere, inEffect: isEff, unused });
            const rowActs = document.createElement('span');
            rowActs.className = CUE.rowActs;
            if (level.level === inheritLevel) {
                const inherit = document.createElement('button');
                inherit.type = 'button';
                inherit.className = CUE.inherit;
                inherit.title = format(words.inheritTip, levelSentence(parentKind(aside.checkbox, words)));
                inherit.setAttribute('aria-label', inherit.title);
                inherit.append(replaceIcon(), document.createTextNode(words.inheritShort));
                inherit.addEventListener('click', () => confirmInherit(aside, inherit, row));
                rowActs.append(inherit);
                row.classList.add('has-inherit');
            }
            // Go to: every level above you that can hold a value. Clicking the tree itself changes nothing.
            if (depth < hereIndex && level.url && sameOrigin(level.url)) {
                const go = document.createElement('a');
                go.className = CUE.go;
                go.href = level.url;
                go.dataset.sceneLeave = '';
                go.title = format(words.goTo, level.name);
                go.setAttribute('aria-label', go.title);
                go.append(goIcon());
                rowActs.append(go);
            }
            if (rowActs.childNodes.length) row.append(rowActs);
            tree.append(row);
        });
        body.append(heading, tree);

        // The one action that fits.
        const acts = document.createElement('span');
        acts.className = CUE.acts;
        if (info.state === 'inherited' && aside.checkbox) {
            const note = document.createElement('span');
            note.className = CUE.note;
            note.textContent = format(words.overrideAsk, hereWord(), levelSentence(info.from));
            const button = document.createElement('button');
            button.type = 'button';
            button.className = CUE.button;
            button.textContent = format(words.override, hereWord());
            button.addEventListener('click', () => {
                setInherit(aside, false);
                closeCue();
                controlsOf(aside.wrapper ?? aside.root, aside.checkbox)[0]?.focus();
            });
            acts.append(note, button);
        } else if (info.state === 'locked') {
            const target = context.chain.find(level => level.level === (info.at === 'global' ? 'default' : info.at));
            if (target?.url && sameOrigin(target.url)) {
                const link = document.createElement('a');
                link.className = CUE.link;
                link.href = target.url;
                link.dataset.sceneLeave = '';
                link.textContent = `${format(words.changeAt, words[info.at] ?? words.default)} →`;
                acts.append(link);
            }
        }
        if (acts.childNodes.length) body.append(acts);
    }

    function setInherit(aside, inherit) {
        if (!aside.checkbox || aside.checkbox.disabled || aside.checkbox.checked === inherit) return;
        aside.checkbox.checked = inherit;
        aside.checkbox.dispatchEvent(new Event('input', { bubbles: true }));
        aside.checkbox.dispatchEvent(new Event('change', { bubbles: true }));
        renderAside(aside);
        trackChange(aside);
        updateScene();
    }

    /* ---------- Cue Card ---------- */

    let openAside = null;

    function closeCue() {
        if (!openAside) return;
        hide(openAside.cue);
        openAside.trigger.setAttribute('aria-expanded', 'false');
        openAside = null;
    }

    function openCue(aside) {
        if (openAside === aside) {
            closeCue();
            return;
        }
        closeCue();
        openAside = aside;
        renderCue(aside);
        show(aside.cue);
        aside.trigger.setAttribute('aria-expanded', 'true');
        place(aside.cue, aside.trigger, { width: 400 });
        (aside.cue.querySelector('.ha-cue-btn, .ha-cue-link, .ha-cue-inherit')
            ?? aside.cue.querySelector('[data-cue-close]'))?.focus();
    }

    function initAside(root) {
        const trigger = root.querySelector('[data-aside-trigger]');
        const cue = root.querySelector('[data-cue]');
        if (!trigger || !cue) return;
        // The field wrapper that holds the inherit checkbox; templates can nest (categories reuse the product
        // field inside their own wrapper), so walk up until one has it.
        const wrappers = [];
        for (let element = root.closest('[data-scope-field]'); element; element = element.parentElement?.closest('[data-scope-field]')) {
            wrappers.push(element);
        }
        const owner = wrappers.find(element => element.querySelector(INHERIT));
        const wrapper = owner ?? wrappers[0] ?? root.closest('.ha-field, [data-config-field], [data-product-field]');
        const nested = owner ? wrappers.slice(0, wrappers.indexOf(owner)) : [];
        const checkbox = wrapper?.querySelector(INHERIT) ?? null;
        const aside = {
            root,
            trigger,
            cue,
            wrapper,
            nested,
            checkbox,
            fieldScope: root.dataset.fieldScope,
            word: root.querySelector('[data-aside-word]'),
            lock: root.querySelector('[data-aside-lock]'),
            icon: root.querySelector('[data-aside-icon]'),
            initialWord: root.querySelector('[data-aside-word]').textContent,
            label: wrapper ? fieldLabel(wrapper) : '',
            ready: false,
        };
        // The card floats over the page; it lives outside the field so a disabled fieldset can't reach it.
        document.body.append(cue);
        cue.hidden = true;

        const activate = event => {
            if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
            event.preventDefault();
            event.stopPropagation();
            if (context) {
                openCue(aside);
            } else {
                // No Scene on this page: the card only names the field's scope.
                openAside === aside ? closeCue() : (closeCue(), openAside = aside, show(cue),
                trigger.setAttribute('aria-expanded', 'true'), place(cue, trigger, { width: 360 }));
            }
        };
        trigger.addEventListener('click', activate);
        trigger.addEventListener('keydown', activate);
        cue.querySelector('[data-cue-close]')?.addEventListener('click', () => {
            closeCue();
            trigger.focus();
        });
        cue.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closeCue();
                trigger.focus();
            }
        });
        const copy = cue.querySelector('[data-scope-copy]');
        copy?.addEventListener('click', async () => {
            const path = cue.querySelector('[data-scope-path]').textContent;
            try {
                await navigator.clipboard.writeText(path);
            } catch {
                return;
            }
            const status = cue.querySelector('[data-scope-copy-status]');
            const original = copy.textContent;
            copy.textContent = copy.dataset.scopeCopied;
            if (status) status.textContent = copy.dataset.scopeCopied;
            setTimeout(() => {
                copy.textContent = original;
                if (status) status.textContent = '';
            }, 1600);
        });

        asides.push(aside);
        if (context) {
            aside.initial = serialize(aside);
            aside.initialValues = snapshot(aside);
            renderAside(aside);
            const reset = root.querySelector('[data-aside-reset]');
            if (reset) {
                const label = format(context.words.undoField, aside.label || '');
                reset.setAttribute('aria-label', label);
                reset.title = label;
                const undoField = event => {
                    if (event.type === 'keydown' && event.key !== 'Enter' && event.key !== ' ') return;
                    event.preventDefault();
                    event.stopPropagation();
                    revertField(aside);
                    aside.trigger.focus();
                };
                reset.addEventListener('click', undoField);
                reset.addEventListener('keydown', undoField);
                aside.reset = reset;
            }
            const onEdit = event => {
                const target = event.target;
                if (target !== checkbox && !target.closest?.('input, select, textarea')) return;
                // With overrides allowed, the first change to an inherited field makes it an override.
                if (target !== checkbox && !applying && unlocked && aside.info?.state === 'inherited' && aside.checkbox
                    && !aside.checkbox.disabled) {
                    const values = snapshot(aside);
                    setInherit(aside, false);
                    restore(values, false);
                }
                requestAnimationFrame(() => {
                    renderAside(aside);
                    trackChange(aside);
                    updateScene();
                });
            };
            wrapper?.addEventListener('change', onEdit);
            wrapper?.addEventListener('input', onEdit);
        }
    }

    /* ---------- Scene ---------- */

    const SECTIONS = '[data-product-section], [data-category-section], [data-config-group]';
    let unlocked = false;
    let filter = 'all';
    // True while the script itself puts values back, so that isn't taken for a merchant's edit.
    let applying = false;

    function owned() {
        return asides.filter(aside => aside.info?.state === 'own' && aside.checkbox && !aside.checkbox.disabled);
    }

    function changed() {
        return asides.filter(aside => aside.changed);
    }

    function snapshot(aside) {
        return controlsOf(aside.wrapper ?? aside.root, aside.checkbox).map(control => ({
            control,
            value: control.value,
            checked: control.checked,
            selected: control.matches('select[multiple]') ? [...control.selectedOptions].map(option => option.value) : null,
        }));
    }

    function restore(entries, notify = true) {
        for (const { control, value, checked, selected } of entries) {
            if (selected) {
                [...control.options].forEach(option => { option.selected = selected.includes(option.value); });
            } else if (control.type === 'checkbox' || control.type === 'radio') {
                control.checked = checked;
            } else {
                control.value = value;
            }
            if (!notify) continue;
            control.dispatchEvent(new Event('input', { bubbles: true }));
            control.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    /* A field's state as text: its controls' values and its inherit checkbox. */
    function serialize(aside) {
        const values = snapshot(aside).map(({ control, value, checked, selected }) => {
            if (selected) return selected.join('\u0001');
            return control.type === 'checkbox' || control.type === 'radio' ? String(checked) : value;
        });
        return JSON.stringify([aside.checkbox?.checked ?? null, values]);
    }

    function fieldsOf(aside) {
        return [aside.wrapper, ...aside.nested].filter(Boolean);
    }

    function trackChange(aside) {
        if (aside.initial === undefined) return;
        aside.changed = serialize(aside) !== aside.initial;
        fieldsOf(aside).forEach(element => element.toggleAttribute('data-scope-changed', aside.changed));
        if (aside.reset) aside.reset.hidden = !aside.changed;
    }

    /* Put one field back the way the page loaded it: its values and whether it inherits. */
    function revertField(aside) {
        const [inherit] = JSON.parse(aside.initial);
        if (aside.checkbox && inherit !== null && aside.checkbox.checked !== inherit) {
            setInherit(aside, inherit);
        }
        applying = true;
        try {
            restore(aside.initialValues);
        } finally {
            applying = false;
        }
        if (inherit && unlocked) unlock(aside);
        renderAside(aside);
        trackChange(aside);
        updateScene();
    }

    function roll(element, value) {
        if (!element || element.textContent === String(value)) return;
        element.textContent = String(value);
        if (!reduce.matches) {
            element.classList.remove('is-roll');
            void element.offsetWidth;
            element.classList.add('is-roll');
        }
    }

    function updateScene() {
        if (!scene) return;
        const own = owned();
        roll(scene.querySelector('[data-scene-count]'), own.length);
        roll(scene.querySelector('[data-scene-changed]'), changed().length);
        const reset = scene.querySelector('[data-scene-reset]');
        const undo = scene.querySelector('[data-scene-undo]');
        if (reset) {
            reset.hidden = own.length === 0 || undo?.hidden === false;
            reset.title = format(context.words.reset, own.length);
        }
        applyFilter();
    }

    /* Show only the matching fields, and hide the sections (and their links in the section menu) left empty. */
    function applyFilter() {
        const root = document.documentElement;
        root.toggleAttribute('data-scope-filter-own', filter === 'own');
        root.toggleAttribute('data-scope-filter-changed', filter === 'changed');
        scene.dataset.filter = filter;
        scene.querySelectorAll('[data-scene-filter]').forEach(button => {
            button.setAttribute('aria-checked', String(button.dataset.sceneFilter === filter));
        });
        const matches = field => (filter === 'own'
            ? field.dataset.scopeState === 'own'
            : field.hasAttribute('data-scope-changed'));
        const empty = scene.querySelector('[data-scene-empty]');
        if (empty) {
            const none = filter !== 'all' && !asides.some(aside => aside.wrapper && matches(aside.wrapper));
            empty.hidden = !none;
            empty.textContent = none ? (filter === 'own' ? format(context.words.noOverrides, hereWord()) : context.words.noChanges) : '';
        }
        // Innermost first, so a group with a visible subgroup stays open.
        for (const section of [...document.querySelectorAll(SECTIONS)].reverse()) {
            const empty = filter !== 'all' && ![...section.querySelectorAll('[data-scope-field]')].some(matches);
            section.toggleAttribute('data-scope-empty', empty);
            if (filter !== 'all' && !empty && section.matches('details') && !section.open) {
                section.dataset.scopeOpened = '';
                section.open = true;
            } else if (filter === 'all' && 'scopeOpened' in section.dataset) {
                delete section.dataset.scopeOpened;
                section.open = false;
            }
            if (section.id) {
                document.querySelectorAll(`a[href="#${CSS.escape(section.id)}"]`).forEach(link => {
                    (link.closest('li') ?? link).toggleAttribute('data-scope-empty', empty);
                });
            }
        }
    }

    function setFilter(value) {
        filter = value;
        applyFilter();
    }

    /* Allow overrides: open every inherited field at once. Nothing is overridden until a value changes. */
    function unlock(aside) {
        const scope = aside.wrapper ?? aside.root;
        const opened = aside.unlockedHere ?? [];
        for (const element of scope.querySelectorAll('fieldset[disabled], input:disabled, select:disabled, textarea:disabled')) {
            if (element === aside.checkbox || element.matches('[data-config-locked], [data-category-redirect]')
                || element.closest('.ha-scope-inherit')) continue;
            element.disabled = false;
            opened.push(element);
        }
        aside.unlockedHere = opened;
        fieldsOf(aside).forEach(element => element.setAttribute('data-scope-open', ''));
    }

    function relock(aside) {
        if (aside.info?.state === 'inherited') {
            (aside.unlockedHere ?? []).forEach(element => { element.disabled = true; });
        }
        aside.unlockedHere = null;
        fieldsOf(aside).forEach(element => element.removeAttribute('data-scope-open'));
    }

    function setUnlocked(value) {
        unlocked = value;
        scene.querySelector('[data-scene-unlock]')?.setAttribute('aria-pressed', String(value));
        const note = scene.querySelector('[data-scene-note]');
        if (note) note.textContent = value ? format(context.words.unlocked, hereWord()) : '';
        for (const aside of asides) {
            if (value && aside.info?.state === 'inherited' && aside.checkbox && !aside.checkbox.disabled) unlock(aside);
            else if (!value && aside.unlockedHere) relock(aside);
        }
    }

    function initScene(element) {
        scene = element;
        try {
            context = JSON.parse(element.dataset.scopeContext);
        } catch {
            context = null;
            return;
        }
        // The chain's scope icons (globe, app-window, store) also mark the levels in every Cue Card.
        element.querySelectorAll('[data-scene-node]').forEach((tile, index) => {
            const svg = tile.querySelector('svg');
            if (svg && context.chain[index]) ICONS[context.chain[index].level] = svg;
        });
        let undoBatch = null;
        const reset = element.querySelector('[data-scene-reset]');
        const undo = element.querySelector('[data-scene-undo]');
        element.querySelectorAll('[data-scene-filter]').forEach(button => {
            button.addEventListener('click', () => setFilter(button.dataset.sceneFilter));
        });
        element.querySelector('[data-scene-unlock]')?.addEventListener('click', () => setUnlocked(!unlocked));
        reset?.addEventListener('click', () => {
            const own = owned();
            undoBatch = own.map(aside => ({ aside, values: snapshot(aside) }));
            own.forEach(aside => {
                setInherit(aside, true);
                trackChange(aside);
            });
            if (undo) {
                undo.hidden = false;
                undo.focus();
            }
            updateScene();
        });
        undo?.addEventListener('click', () => {
            for (const { aside, values } of undoBatch ?? []) {
                setInherit(aside, false);
                applying = true;
                try {
                    restore(values);
                } finally {
                    applying = false;
                }
                renderAside(aside);
                trackChange(aside);
            }
            undoBatch = null;
            undo.hidden = true;
            updateScene();
            reset?.focus();
        });
    }

    /* Chain links and "Change at … level" go through the page's own scope select when it lists the same address,
       so unsaved changes are asked about first. */
    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-scene-leave]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const select = document.getElementById(document.querySelector('[data-scope-switcher]')?.dataset.scopeSelect ?? '');
        const option = select && [...select.options].find(item => item.value === link.href);
        if (option) {
            event.preventDefault();
            closeCue();
            select.value = option.value;
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    });

    document.addEventListener('pointerdown', event => {
        if (openAside && !openAside.cue.contains(event.target) && !openAside.trigger.contains(event.target)) closeCue();
    });
    window.addEventListener('resize', () => openAside && place(openAside.cue, openAside.trigger, { width: 400 }));
    document.addEventListener('scroll', () => {
        if (!openAside) return;
        const rect = openAside.trigger.getBoundingClientRect();
        if (rect.bottom < 0 || rect.top > window.innerHeight) closeCue();
        else place(openAside.cue, openAside.trigger, { width: 400 });
    }, true);

    function init() {
        document.querySelectorAll('[data-scope-switcher]').forEach(initSwitcher);
        const sceneElement = document.querySelector('[data-scope-scene]');
        if (sceneElement) initScene(sceneElement);
        document.querySelectorAll('[data-scope-aside]').forEach(initAside);
        if (context) {
            document.documentElement.setAttribute('data-scope-ready', '');
            updateScene();
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
