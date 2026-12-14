/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The section index ("On this page") of every record editor, and its field search. An element with
 * data-section-index holds the settings as JSON; every value is a selector looked up inside that element first, then
 * in the page:
 *
 * - form, section, title: the form, its sections and each section's title (focused when its link is followed).
 * - nav: the index. Its entries hide while their section is out of sight (a search missed it).
 * - link: the links that go to a section and carry aria-current="location" while it is in view; cardLink, card,
 *   cardTitle: the same for the cards inside a section, shown in a cardList (data-for="<section id>") under the
 *   current section's entry once it has two or more; jump: other links in the page that go to a section or a card.
 *   hashPrefix: a hash without this prefix of the section's id finds it too.
 * - build: { section, card }: templates the entries are built from, one per section (a link, or a group holding the
 *   link and its cardList) and card, labelled in their [data-section-index-label] or the link itself. min: the fewest
 *   sections that make an index (fewer hides nav).
 * - top: elements stuck to the top of the page pane, whose heights a section lands under; edge: elements whose bottom
 *   it lands under; strip: the root is a strip above the form while nav lays out as a row; gap: the space left.
 *   heightVar: { name, from }: sets that custom property on the root to the height of the first `from` element found.
 * - compact: a <details> picker the index folds into on narrow pages (its summary shows), closed after a choice;
 *   compactOffset: the picker is a strip of its own under the top; caption: elements naming the section in view;
 *   relocate: { element, wide, narrow, query }: moves the index between two places at a page width.
 * - history: the history state key that keeps the page's scroll while a link is followed.
 * - search: { input, toggle, wrap, openAttribute, status, empty, field, group, groupTitle, text, condition }: the
 *   field search. A field matches when every word is in its section's or group's title, its labels and help, its
 *   `text` attributes or its value. What does not match gets the class ha-find-miss; groups and sections without a
 *   match too. condition: a dataset key; a field whose value is "false" is hidden whatever the search.
 * - marks: entries get data-dirty once a field in their section or card changed, data-error while one is invalid.
 * - menu: links in a menu that list the sections; one whose section is hidden (not merely missed) hides.
 * - wake, dormant: attributes of a control that brings a dormant section (one the record does not use yet) into the
 *   page and goes to it.
 * - join: { aside, frames, workspace, width }: side column frames whose cards join a main section (the product page's
 *   data-product-join markup) while the workspace is narrower than `width` rem.
 */
(() => {
    'use strict';

    const { json, fill, reducedMotion } = window.hyvaAdminUtils;
    const MISS = 'ha-find-miss';
    const CONTROLS = 'input:not([type="hidden"]), select, textarea, [contenteditable="true"]';
    const ACTIONS = 'button, a[href]';
    const SCROLL_KEYS = new Set(['ArrowDown', 'ArrowUp', 'PageDown', 'PageUp', 'Home', 'End', ' ']);
    const normalise = value => String(value ?? '').toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '')
        .replace(/\s+/g, ' ').trim();
    const shown = element => Boolean(element?.getClientRects().length);
    const usable = control => shown(control) && (control.tabIndex >= 0 || control.isContentEditable)
        && !control.matches(':disabled, [aria-hidden="true"], [readonly], [aria-readonly="true"]');
    let uid = 0;

    function values(field) {
        return [...field.querySelectorAll('input:not([type="hidden"], [type="password"], [type="file"]), textarea, select')]
            .flatMap(control => {
                if (control instanceof HTMLSelectElement) {
                    return [...control.selectedOptions].flatMap(option => [option.value, option.label]);
                }
                return control.matches('[type="checkbox"], [type="radio"]') && !control.checked
                    ? [] : [control.value.slice(0, 500)];
            }).join(' ');
    }

    function setup(root) {
        const o = json(root, 'data-section-index', null);
        if (!o?.form || !o.section || !o.title) return;
        const find = selector => (selector ? root.querySelector(selector) ?? document.querySelector(selector) : null);
        const all = selectors => [selectors ?? []].flat().map(find).filter(Boolean);
        const form = find(o.form);
        const pane = form?.closest('.ha-main') ?? document.scrollingElement;
        if (!form || !pane) return;
        const scroller = pane === document.scrollingElement ? window : pane;
        const nav = find(o.nav);
        const compact = find(o.compact);
        const compactSummary = compact?.querySelector(':scope > summary');
        const search = o.search ?? {};
        const input = find(search.input);
        const toggle = find(search.toggle);
        const wrap = find(search.wrap);
        const status = find(search.status) ?? document.getElementById(input?.getAttribute('aria-describedby') ?? '');
        const empty = find(search.empty);
        const captions = o.caption ? document.querySelectorAll(o.caption) : [];
        const defaultCaption = captions[0]?.textContent.trim() ?? '';
        const linkSelector = [o.link, o.cardLink, o.jump].filter(Boolean).join(', ');
        const groupSelector = search.group ?? null;

        let sections = [];
        let cards = new Map();
        let links = [];
        let active;
        let activeCard;
        let followed;
        let compactOn;
        let scrollFrame = 0;
        let layoutFrame = 0;
        let renderFrame = 0;

        // Sections and cards, and the index entries that go to them
        const idOf = hash => {
            try {
                return decodeURIComponent(String(hash ?? '').replace(/^#/, ''));
            } catch {
                return '';
            }
        };
        const sectionForHash = hash => {
            const id = idOf(hash);
            return id ? sections.find(({ element }) => element.id === id || element.id === (o.hashPrefix ?? '') + id) : undefined;
        };
        const sectionOf = element => sections.find(section => section.element.contains(element));
        const cardForHash = hash => {
            const element = o.card ? document.getElementById(idOf(hash)) : null;
            return element?.matches(o.card) ? element : null;
        };
        const inNav = element => Boolean(nav?.contains(element));
        const entryOf = link => (o.build && link.matches(o.link) ? link.closest('[data-section-index-group]') ?? link : link);
        const pick = (element, selector) => (selector && element ? element.querySelector(selector) : null);

        function build() {
            const sectionTemplate = find(o.build.section)?.content.firstElementChild;
            const cardTemplate = find(o.build.card)?.content.firstElementChild;
            if (!sectionTemplate || !nav) return;
            nav.removeAttribute('data-section-index-printed');
            nav.replaceChildren();
            for (const section of sections) {
                const group = sectionTemplate.cloneNode(true);
                const link = group.matches(o.link) ? group : group.querySelector(o.link);
                if (!link) continue;
                if (group !== link) group.setAttribute('data-section-index-group', '');
                link.href = '#' + encodeURIComponent(section.element.id);
                (link.querySelector('[data-section-index-label]') ?? link).textContent = section.title.textContent.trim();
                const list = o.cardList && group.querySelector(o.cardList);
                if (list && cardTemplate) {
                    list.dataset.for = section.element.id;
                    for (const card of cardsIn(section)) {
                        const entry = cardTemplate.cloneNode(true);
                        entry.href = '#' + encodeURIComponent(card.id);
                        (entry.querySelector('[data-section-index-label]') ?? entry).textContent
                            = card.querySelector(o.cardTitle).textContent.trim();
                        list.append(entry);
                    }
                    if (list.childElementCount < 2) list.replaceChildren();
                }
                nav.append(group);
            }
        }

        function cardsIn(section) {
            if (!o.card) return [];
            return [...section.element.querySelectorAll(o.card)].filter(card => card.id
                && card.querySelector(o.cardTitle) && !card.parentElement.closest(o.card));
        }

        function read() {
            sections = [...form.querySelectorAll(o.section)].flatMap(element => {
                const title = element.querySelector(o.title);
                if (!title?.textContent.trim()) return [];
                if (!element.id) element.id = 'hyva-admin-section-' + (++uid);
                return [{ element, title, aside: Boolean(o.join?.aside && element.closest(o.join.aside)) }];
            });
            // A list the server printed stays when it names these sections in this order.
            const printed = nav?.hasAttribute('data-section-index-printed') ? [...nav.querySelectorAll(o.link)] : null;
            const fits = printed ? printed.length === sections.length
                && printed.every((link, index) => idOf(link.hash) === sections[index].element.id) : Boolean(nav?.querySelector(o.link));
            if (o.build && !fits) build();
            links = linkSelector ? [...root.querySelectorAll(linkSelector)] : [];
            cards = new Map();
            for (const link of links) {
                if (o.cardLink && link.matches(o.cardLink)) cards.set(link, cardForHash(link.hash));
            }
            if (nav) nav.hidden = sections.length < (o.min ?? 1);
            if (compact && !o.relocate) compact.hidden = sections.length === 0;
            active = undefined;
            activeCard = undefined;
        }

        // Where a section lands: under the elements stuck to the top of the pane
        function boundary() {
            let top = pane === document.scrollingElement ? 0 : pane.getBoundingClientRect().top;
            for (const element of all(o.top)) top += shown(element) ? element.offsetHeight : 0;
            const edges = all(o.edge);
            if (o.strip && nav && getComputedStyle(nav).flexDirection === 'row') edges.push(root);
            for (const element of edges) if (shown(element)) top = Math.max(top, element.getBoundingClientRect().bottom);
            if (compactOn && o.compactOffset && compactSummary) top += compactSummary.offsetHeight + 8;
            return top + (o.gap ?? 12);
        }

        function reveal(element) {
            for (let box = element.parentElement; box && box !== root.parentElement && box !== pane; box = box.parentElement) {
                const style = getComputedStyle(box);
                const vertical = box.scrollHeight > box.clientHeight + 1 && /auto|scroll/.test(style.overflowY);
                const sideways = box.scrollWidth > box.clientWidth + 1 && /auto|scroll/.test(style.overflowX);
                if (!vertical && !sideways) continue;
                const outer = box.getBoundingClientRect();
                const inner = element.getBoundingClientRect();
                if (vertical && inner.bottom > outer.bottom) box.scrollTop += inner.bottom - outer.bottom;
                if (vertical && inner.top < outer.top) box.scrollTop += inner.top - outer.top;
                if (sideways && inner.right > outer.right) box.scrollLeft += inner.right - outer.right;
                if (sideways && inner.left < outer.left) box.scrollLeft += inner.left - outer.left;
                return;
            }
        }

        // The section and card in view
        function setActive(section, card) {
            if (section !== active) {
                active = section;
                for (const link of links) {
                    if (!link.matches(o.link)) continue;
                    if (section && link.hash && sectionForHash(link.hash) === section) link.setAttribute('aria-current', 'location');
                    else link.removeAttribute('aria-current');
                }
                const label = section?.title.textContent.trim() || defaultCaption;
                for (const caption of captions) caption.textContent = label;
            }
            if (card !== activeCard) {
                activeCard = card;
                for (const [link, element] of cards) {
                    const on = Boolean(card) && element === card;
                    link.toggleAttribute('data-on', on);
                    if (on) link.setAttribute('aria-current', 'location');
                    else link.removeAttribute('aria-current');
                }
            }
            if (o.cardList) {
                for (const list of root.querySelectorAll(o.cardList)) {
                    const entries = [...list.querySelectorAll(o.cardLink)].filter(link => !link.hidden && !link.classList.contains(MISS));
                    list.hidden = list.dataset.for !== section?.element.id || entries.length < 2;
                }
            }
            const current = nav && links.find(link => inNav(link) && link.matches(o.link) && link.hasAttribute('aria-current'));
            if (current) {
                const list = o.cardList ? nav.querySelector(`${o.cardList}[data-for="${CSS.escape(section.element.id)}"]:not([hidden])`) : null;
                if (list) reveal(list);
                reveal(current);
            }
        }

        function sync() {
            scrollFrame = 0;
            const visible = sections.filter(section => !section.aside && shown(section.element));
            for (const link of links) {
                if (!inNav(link)) continue;
                const target = link.matches(o.link) ? sectionForHash(link.hash)?.element : cards.get(link);
                if (target) entryOf(link).classList.toggle(MISS, !shown(target));
            }
            if (followed && shown(followed.section.element)) {
                setActive(followed.section, followed.card ?? currentCard(followed.section));
                return;
            }
            let section;
            if (pane.scrollTop > 0 && pane.scrollHeight - pane.clientHeight - pane.scrollTop <= 2) {
                section = visible.at(-1);
            } else {
                const cutoff = boundary() + 2;
                section = visible.findLast(({ element }) => element.getBoundingClientRect().top <= cutoff) ?? visible[0];
            }
            setActive(section, section && currentCard(section));
        }

        function currentCard(section) {
            if (!o.card) return undefined;
            const inView = cardsIn(section).filter(shown);
            const cutoff = boundary() + 24;
            return inView.findLast(card => card.getBoundingClientRect().top <= cutoff) ?? inView[0];
        }

        const scheduleSync = () => {
            if (!scrollFrame) scrollFrame = requestAnimationFrame(sync);
        };

        // Going to a section or card, and back
        function release() {
            if (!followed) return;
            followed = undefined;
            pane.removeAttribute('data-section-following');
            scheduleSync();
        }

        function align(element, behavior = 'instant') {
            if (!shown(element)) return;
            if (window.scrollX || window.scrollY) window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
            const offset = element.getBoundingClientRect().top - boundary();
            if (Math.abs(offset) >= 1) scroller.scrollTo({ top: pane.scrollTop + offset, behavior });
        }

        function goTo(section, focus = false, card = null) {
            history.scrollRestoration = 'manual';
            if (input?.value) {
                input.value = '';
                render();
            }
            for (const element of [section.element, card]) {
                if (element?.matches('details:not([open])')) element.open = true;
            }
            if (!shown(card ?? section.element)) return;
            followed = { section, card };
            pane.setAttribute('data-section-following', '');
            if (focus) {
                if (compactOn) compact.open = false;
                const title = card?.querySelector(o.cardTitle) ?? section.title;
                title.focus({ preventScroll: true });
            }
            align(card ?? section.element, focus && !reducedMotion() ? 'smooth' : 'instant');
            scheduleSync();
        }

        function follow(hash, focus) {
            const card = cardForHash(hash);
            const section = card ? sectionOf(card) : sectionForHash(hash);
            if (section) goTo(section, focus, card);
            return Boolean(section);
        }

        function restore() {
            if (follow(window.location.hash, false)) return;
            history.scrollRestoration = 'auto';
            release();
            const previous = o.history ? history.state?.[o.history] : undefined;
            if (!window.location.hash && Number.isFinite(previous)) scroller.scrollTo({ top: previous, behavior: 'instant' });
            scheduleSync();
        }

        root.addEventListener('click', event => {
            const link = linkSelector && event.target instanceof Element ? event.target.closest(linkSelector) : null;
            if (!link || !root.contains(link) || event.defaultPrevented || event.button !== 0
                || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            const card = cardForHash(link.hash);
            const section = card ? sectionOf(card) : sectionForHash(link.hash);
            if (!section) return;
            event.preventDefault();
            if (link.hash !== window.location.hash) {
                if (!window.location.hash && o.history) history.replaceState({ ...history.state, [o.history]: pane.scrollTop }, '');
                history.pushState(null, '', link.hash);
            }
            const menu = link.closest('[popover]');
            if (menu?.matches(':popover-open')) menu.hidePopover();
            goTo(section, true, card);
        });

        // A section the record does not use yet comes into the page and the index
        if (o.wake) {
            root.addEventListener('click', event => {
                const wake = event.target instanceof Element ? event.target.closest(`[${o.wake}]`) : null;
                const section = wake && sections.find(({ element }) => element.id === wake.getAttribute(o.wake));
                if (!section) return;
                if (o.dormant) section.element.removeAttribute(o.dormant);
                section.element.hidden = false;
                for (const link of links) if (sectionForHash(link.hash) === section) link.hidden = false;
                wake.hidden = true;
                wake.closest('[popover]')?.hidePopover?.();
                render();
                history.pushState(null, '', '#' + section.element.id);
                goTo(section, true);
            });
        }

        // A menu that lists the sections leaves out the ones out of the page (a search hiding one does not count)
        if (o.menu) {
            const menus = new Set([...root.querySelectorAll(o.menu)].map(link => link.closest('[popover]')).filter(Boolean));
            for (const menu of menus) {
                menu.addEventListener('beforetoggle', event => {
                    if (event.newState !== 'open') return;
                    for (const link of menu.querySelectorAll(o.menu)) {
                        const target = sectionForHash(link.hash)?.element;
                        link.hidden = !target || target.hidden;
                    }
                });
            }
        }

        // The user scrolling, clicking or typing elsewhere lets the index follow the page again
        for (const type of ['wheel', 'touchmove']) scroller.addEventListener(type, release, { passive: true });
        pane.addEventListener('pointerdown', ({ target }) => {
            if (!(target instanceof Element) || !linkSelector || !target.closest(linkSelector)) release();
        }, { passive: true });
        pane.addEventListener('keydown', ({ key, target }) => {
            if (SCROLL_KEYS.has(key) && !target.closest?.('input, textarea, select, [contenteditable]')) release();
        });
        // The folded index closes on a press outside it, and on Escape inside it.
        document.addEventListener('pointerdown', ({ target }) => {
            if (compactOn && compact.open && !compact.contains(target)) compact.open = false;
        });
        compact?.addEventListener('keydown', event => {
            if (!compactOn || event.key !== 'Escape' || !compact.open) return;
            compact.open = false;
            compactSummary?.focus({ preventScroll: true });
            event.preventDefault();
            event.stopPropagation();
        });
        form.addEventListener('focusin', ({ target }) => {
            if (!target.matches([o.title, o.cardTitle].filter(Boolean).join(', '))) release();
        });
        scroller.addEventListener('scroll', scheduleSync, { passive: true });
        window.addEventListener('hashchange', restore);

        // Unsaved and invalid marks on the index
        function mark(element, attribute, on) {
            if (!o.marks) return;
            const section = sectionOf(element);
            if (!section || section.aside) return;
            const card = o.card ? element.closest(o.card) : null;
            for (const link of links) {
                if (!inNav(link)) continue;
                if ((link.matches(o.link) && sectionForHash(link.hash) === section) || (card && cards.get(link) === card)) {
                    link.toggleAttribute(attribute, on);
                }
            }
        }

        function syncErrors(section) {
            const invalid = element => Boolean(element?.querySelector(':invalid:not(fieldset, form), [aria-invalid="true"]'));
            for (const link of links) {
                if (!inNav(link)) continue;
                if (link.matches(o.link) && sectionForHash(link.hash) === section) link.toggleAttribute('data-error', invalid(section.element));
                if (section.element.contains(cards.get(link))) link.toggleAttribute('data-error', invalid(cards.get(link)));
            }
        }

        for (const type of ['input', 'change']) {
            form.addEventListener(type, ({ target, isTrusted }) => {
                if (!(target instanceof Element) || target === input) return;
                if (isTrusted) {
                    release();
                    mark(target, 'data-dirty', true);
                }
                const section = o.marks ? sectionOf(target) : null;
                if (section && links.some(link => link.hasAttribute('data-error') && sectionForHash(link.hash) === section)) {
                    syncErrors(section);
                }
                if (type === 'change') scheduleRender();
            });
        }

        let revealing = false;
        form.addEventListener('invalid', ({ target }) => {
            if (input?.value && target.closest('.' + MISS)) {
                input.value = '';
                render();
            }
            const folded = target.closest('details:not([open])');
            if (folded && form.contains(folded)) folded.open = true;
            mark(target, 'data-error', true);
            const section = sectionOf(target);
            if (revealing || !section) return;
            revealing = true;
            queueMicrotask(() => { revealing = false; });
            history.replaceState(history.state, '', '#' + section.element.id);
            goTo(section);
        }, true);

        // The field search
        function describe(field, sectionTitle) {
            const group = groupSelector ? field.closest(groupSelector) : null;
            const parts = [sectionTitle, pick(group, search.groupTitle)?.textContent];
            // The field's own label and help, not those of the controls nested in it (an image's alt text).
            for (const selector of ['label, legend, [id$="-label"]', '.ha-help, p', '[data-product-readout]']) {
                parts.push(field.querySelector(selector)?.textContent);
            }
            for (const attribute of search.text ?? []) parts.push(field.getAttribute(attribute));
            return normalise(parts.join(' '));
        }

        function render() {
            renderFrame = 0;
            const words = input ? normalise(input.value).split(' ').filter(Boolean) : [];
            const has = (text, list = words) => list.every(word => text.includes(word));
            const fieldSelector = search.field ?? null;
            let total = 0;
            for (const section of sections) {
                const sectionTitle = normalise(section.title.textContent);
                const matched = new Set();
                const fields = fieldSelector ? [...section.element.querySelectorAll(fieldSelector)] : [];
                for (const field of fields) {
                    if (search.condition) field.hidden = field.dataset[search.condition] === 'false';
                    let hit = true;
                    if (words.length) {
                        const text = describe(field, sectionTitle);
                        const rest = words.filter(word => !text.includes(word));
                        hit = rest.length === 0 || has(normalise(values(field)), rest);
                    }
                    field.classList.toggle(MISS, !hit);
                    if (hit && !field.closest('[hidden]')) matched.add(field);
                }
                let count = matched.size;
                const groups = groupSelector ? [...section.element.querySelectorAll(groupSelector)] : [];
                for (const group of groups) {
                    const own = fields.filter(field => group.contains(field));
                    let hits = own.filter(field => matched.has(field)).length;
                    if (own.length === 0) {
                        const title = normalise(pick(group, search.groupTitle)?.textContent);
                        hits = words.length === 0 || has(sectionTitle + ' ' + title) ? 1 : 0;
                        if (words.length && hits) count++;
                    }
                    group.classList.toggle(MISS, words.length > 0 && hits === 0);
                    if (words.length && hits) openFolded(group);
                }
                if (fields.length === 0 && groups.length === 0 && words.length && has(sectionTitle)) count = 1;
                const miss = words.length > 0 && count === 0;
                section.element.classList.toggle(MISS, miss);
                if (!miss && words.length) openFolded(section.element);
                total += words.length ? count : 0;
            }
            if (status) {
                status.textContent = words.length === 0 ? ''
                    : (total === 1 && status.dataset.one ? status.dataset.one : fill(status.dataset.matches ?? '%1', total));
            }
            if (empty) empty.hidden = words.length === 0 || total > 0;
            scheduleSync();
        }

        // A folded group shows what the search found in it, without taking the search's focus.
        function openFolded(element) {
            if (element.matches('details:not([open])')) element.open = true;
            const folded = element.querySelector('[data-card-summary-body][hidden]');
            if (!folded) return;
            folded.hidden = false;
            const summary = folded.previousElementSibling?.matches('[data-card-summary]') ? folded.previousElementSibling : null;
            summary?.querySelector('[data-card-summary-open]')?.setAttribute('aria-expanded', 'true');
            if (summary) summary.hidden = true;
        }

        function scheduleRender() {
            if (!renderFrame) renderFrame = requestAnimationFrame(render);
        }

        const isOpen = () => (search.openAttribute ? wrap.hasAttribute(search.openAttribute) : !wrap.hidden);
        const setOpen = open => {
            if (search.openAttribute) wrap.toggleAttribute(search.openAttribute, open);
            else wrap.hidden = !open;
            toggle?.setAttribute('aria-expanded', String(open));
        };

        if (input) {
            if (wrap && !search.toggle) setOpen(true);
            toggle?.addEventListener('click', () => {
                const open = !isOpen();
                setOpen(open);
                if (open) {
                    input.focus();
                } else if (input.value) {
                    input.value = '';
                    render();
                }
            });
            input.addEventListener('input', () => {
                release();
                render();
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Escape') {
                    if (input.value) {
                        input.value = '';
                        render();
                    } else if (toggle && wrap && isOpen() && !compactOn) {
                        setOpen(false);
                        toggle.focus();
                    } else {
                        return;
                    }
                    event.preventDefault();
                    event.stopPropagation();
                } else if (event.key === 'Enter' && input.value) {
                    event.preventDefault();
                    jumpToMatch();
                }
            });
        }

        // Enter in the search: the first usable control of the first matching field
        function jumpToMatch() {
            const fields = search.field ? [...form.querySelectorAll(search.field)].filter(shown) : [];
            let target;
            for (const field of fields) {
                target = [...field.querySelectorAll(CONTROLS)].find(usable) ?? [...field.querySelectorAll(ACTIONS)].find(usable);
                if (target) break;
            }
            target ??= fields[0]?.querySelector('[data-product-readout]')
                ?? sections.find(({ element }) => shown(element))?.title;
            if (!target) return;
            if (compactOn) compact.open = false;
            target.focus({ preventScroll: true });
            align(target.closest(search.field) ?? target);
        }

        // Side column frames join a main section while the workspace is narrow
        function join() {
            const { aside: asideSelector, frames: framesSelector, workspace: workspaceSelector, width = 64 } = o.join ?? {};
            const aside = find(asideSelector);
            const frames = find(framesSelector);
            const workspace = find(workspaceSelector);
            if (!aside || !frames || !workspace) return;
            const rem = parseFloat(getComputedStyle(document.documentElement).fontSize || '16');
            const together = workspace.clientWidth < width * rem;
            // The page renders the cards where they were last (editor.phtml reads this), so the next load paints them
            // in place.
            const remembered = `${o.join.cookie ?? 'hyva_admin_product_joined'}=${together ? 1 : 0}`;
            if (!document.cookie.split('; ').includes(remembered)) {
                document.cookie = `${remembered}; path=/; max-age=31536000; SameSite=Lax`;
            }
            for (const side of aside.querySelectorAll(':scope > [data-product-section][data-product-join]')) {
                const target = frames.querySelector(`:scope > [data-product-node="${CSS.escape(side.dataset.productJoin)}"]`);
                const own = side.querySelector('[data-product-cards]');
                if (!own) continue;
                const entries = root.querySelectorAll(`[data-product-join-entry="${CSS.escape(side.id)}"]`);
                if (together && target) {
                    const list = target.querySelector('[data-product-cards]');
                    const moving = [...own.children];
                    if (!moving.length) continue;
                    const first = side.dataset.productJoinAt === 'start';
                    const after = list.firstElementChild;
                    for (const card of moving.reverse()) {
                        card.dataset.productJoined = side.id;
                        if (first) list.prepend(card);
                        else if (after) after.after(card);
                        else list.append(card);
                    }
                    side.setAttribute('data-product-joined-away', '');
                    side.hidden = true;
                    for (const entry of entries) entry.hidden = false;
                } else if (!together && side.hasAttribute('data-product-joined-away')) {
                    for (const card of form.querySelectorAll(`[data-product-joined="${CSS.escape(side.id)}"]`)) {
                        delete card.dataset.productJoined;
                        own.append(card);
                    }
                    side.removeAttribute('data-product-joined-away');
                    side.hidden = false;
                    for (const entry of entries) entry.hidden = true;
                }
            }
            aside.toggleAttribute('data-product-aside-empty',
                ![...aside.children].some(child => !child.hidden && !child.hasAttribute('data-product-joined-away')));
            const content = form.closest('.ha-main-content');
            const end = content ? Math.max(0, Math.ceil(content.getBoundingClientRect().bottom - workspace.getBoundingClientRect().bottom)) : 0;
            root.style.setProperty('--ha-product-workspace-end', end + 'px');
        }

        // The index between its two places, and folded on narrow pages
        let relocate;
        if (o.relocate) {
            const { element, wide: wideSelector, narrow: narrowSelector, query = '47rem' } = o.relocate;
            const moving = find(element);
            const wide = find(wideSelector);
            const narrow = find(narrowSelector);
            const media = window.hyvaAdminPageQuery?.(query) ?? window.matchMedia(`(min-width: ${query})`);
            if (moving && wide && narrow) {
                relocate = () => {
                    if (compact) {
                        compact.open = false;
                        compact.hidden = media.matches;
                    }
                    wide.hidden = !media.matches;
                    (media.matches ? wide : narrow).append(moving);
                    scheduleLayout();
                };
                media.addEventListener('change', relocate);
            }
        }

        function layout() {
            layoutFrame = 0;
            join();
            if (o.heightVar) {
                const from = all(o.heightVar.from)[0];
                if (from) root.style.setProperty(o.heightVar.name, from.offsetHeight + 'px');
            }
            const nowCompact = Boolean(compactSummary) && shown(compactSummary);
            if (nowCompact !== compactOn) {
                compactOn = nowCompact;
                if (compact && !o.relocate) compact.open = !compactOn;
            }
            if (followed) align(followed.card ?? followed.section.element);
            scheduleSync();
        }

        function scheduleLayout() {
            if (!layoutFrame) layoutFrame = requestAnimationFrame(layout);
        }

        form.addEventListener('product:fields-updated', scheduleRender);
        form.addEventListener('hyva:admin-product:fields-inserted', () => {
            const id = followed?.section.element.id;
            read();
            if (id) {
                const section = sectionForHash('#' + id);
                if (section) followed = { section };
                else release();
            }
            join();
            render();
            scheduleLayout();
        });
        window.addEventListener('pageshow', event => {
            scheduleLayout();
            if (event.persisted) restore();
        });
        const observer = new ResizeObserver(scheduleLayout);
        for (const element of [form, pane, ...all(o.top), ...all(o.heightVar?.from), find(o.join?.workspace)]) {
            if (element instanceof Element) observer.observe(element);
        }

        read();
        if (sections.length === 0) return;
        relocate?.();
        sync();
        layout();
        render();
        restore();
    }

    document.querySelectorAll('[data-section-index]').forEach(setup);
})();
