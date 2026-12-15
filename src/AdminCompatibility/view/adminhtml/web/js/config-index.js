/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * "On this page" beside a configuration section, and the same groups folded into the Tree under the current section
 * where the index has no room (config/editor.phtml prints both in their final shape; module.css shows one):
 * - follows the scroll with an IntersectionObserver: the current group (aria-current="location", in the index and the
 *   fold alike) is the first group crossing a band near the top of the page pane, under the slim header bar;
 * - the current group's subsections (its own groups, one level) show under it in the index, the one in view marked
 *   (data-on); a group nested deeper counts as the subsection that holds it;
 * - an entry hides while its group is hidden by a dependency (config.js decides; this only mirrors it);
 * - a link is a plain hash link, so config.js's hashchange handling opens a closed group and brings it into view; a
 *   second click on the same link runs that handling again;
 * - the search button reveals "Group or field": it keeps the groups whose title or field labels contain every typed
 *   word; Enter opens the first, Escape clears and then closes it.
 * While the index is hidden its observer keeps the fold's current entry right.
 */
(() => {
    'use strict';

    const nav = document.querySelector('[data-config-index]');
    const form = document.getElementById('config-edit-form');
    const scroller = document.getElementById('hyva-admin-main');
    if (!nav || !form) {
        return;
    }

    const normalise = value => String(value ?? '').toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '')
        .replace(/\s+/g, ' ').trim();
    const groupOf = link => document.getElementById(decodeURIComponent(link.hash.slice(1)));
    const fold = [...document.querySelectorAll('[data-config-fold] [data-config-index-link]')];
    const entries = [...nav.querySelectorAll('[data-config-index-link]')].map(link => {
        const group = groupOf(link);
        const subList = group ? nav.querySelector(`[data-config-index-subs="${CSS.escape(group.id)}"]`) : null;
        return {
            link,
            group,
            folded: fold.find(item => item.hash === link.hash) ?? null,
            subList,
            subs: [...(subList?.querySelectorAll('[data-config-index-sub]') ?? [])]
                .map(sub => ({ link: sub, group: groupOf(sub) })).filter(sub => sub.group),
        };
    }).filter(entry => entry.group);
    const subs = entries.flatMap(entry => entry.subs);
    const foldSubs = [...document.querySelectorAll('[data-config-fold-sub]')]
        .map(link => ({ link, group: groupOf(link) })).filter(sub => sub.group);
    const toggle = nav.querySelector('[data-config-index-find-toggle]');
    const find = nav.querySelector('[data-config-index-find]');
    const filter = nav.querySelector('[data-config-index-filter]');
    const status = nav.querySelector('[role="status"]');
    const visible = new Set();
    let current = entries.find(entry => entry.link.hasAttribute('aria-current')) ?? null;
    let words = [];

    function setCurrent(entry) {
        if (entry === current) return;
        for (const link of [current?.link, current?.folded]) link?.removeAttribute('aria-current');
        for (const link of [entry?.link, entry?.folded]) link?.setAttribute('aria-current', 'location');
        current = entry;
        syncSubLists();
    }

    function syncSubLists() {
        for (const entry of entries) {
            if (!entry.subList) continue;
            const show = entry === current && !words.length && !entry.link.hidden;
            if (entry.subList.hidden === show) entry.subList.hidden = !show;
        }
    }

    function syncCurrent() {
        // The first group, in page order, that crosses the band; past the last one, the last group stays current.
        const crossing = entries.find(entry => visible.has(entry.group) && !entry.group.hidden);
        if (crossing) setCurrent(crossing);
        const sub = current?.subs.find(item => visible.has(item.group) && !item.group.hidden);
        if (sub) {
            for (const item of current.subs) item.link.toggleAttribute('data-on', item === sub);
        }
    }

    function matches(entry) {
        if (!words.length) return true;
        if (!entry.text) {
            entry.text = normalise([entry.group.querySelector(':scope > summary')?.textContent,
                ...[...entry.group.querySelectorAll('[data-config-label]')].map(label => label.textContent)].join(' '));
        }
        return words.every(word => entry.text.includes(word));
    }

    function syncEntries() {
        let shown = 0;
        for (const entry of entries) {
            const hide = entry.group.hidden || !matches(entry);
            if (entry.link.hidden !== hide) entry.link.hidden = hide;
            const foldEntry = entry.folded?.closest('[data-config-fold-entry]');
            if (foldEntry && foldEntry.hidden !== entry.group.hidden) foldEntry.hidden = entry.group.hidden;
            if (!hide) shown++;
        }
        for (const sub of subs) {
            if (sub.link.hidden !== sub.group.hidden) sub.link.hidden = sub.group.hidden;
        }
        for (const sub of foldSubs) {
            const item = sub.link.closest('li');
            if (item.hidden !== sub.group.hidden) item.hidden = sub.group.hidden;
        }
        syncSubLists();
        if (status) {
            const text = words.length && !shown ? status.dataset.none.replace('%1', filter.value.trim()) : '';
            if (status.textContent !== text) status.textContent = text;
        }
    }

    // A band from under the slim header bar to 40% down the pane.
    const observer = new IntersectionObserver(records => {
        for (const record of records) {
            if (record.isIntersecting) visible.add(record.target);
            else visible.delete(record.target);
        }
        syncCurrent();
    }, { root: scroller, rootMargin: '-72px 0px -60% 0px' });
    entries.forEach(entry => observer.observe(entry.group));
    subs.forEach(sub => observer.observe(sub.group));

    // Dependencies show and hide groups on change, and whenever config.js is asked to apply the fields' state again;
    // it has applied them by the next frame. Also once after config.js's first pass.
    form.addEventListener('change', () => requestAnimationFrame(syncEntries));
    form.closest('.ha-config')?.addEventListener('hyva-admin-config-field-state', () => requestAnimationFrame(syncEntries));
    requestAnimationFrame(syncEntries);

    document.addEventListener('click', event => {
        const link = event.target.closest('[data-config-index-link], [data-config-index-sub]');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const entry = entries.find(item => item.link.hash === link.hash || item.subs.some(sub => sub.link === link));
        if (entry) setCurrent(entry);
        if (window.location.hash === link.hash) {
            // The hash does not change, so open and reveal the group the way a new hash would.
            window.dispatchEvent(new HashChangeEvent('hashchange'));
        }
    });

    function setFilter(value) {
        filter.value = value;
        words = normalise(value).split(' ').filter(Boolean);
        syncEntries();
    }
    function showFind(open) {
        find.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        if (open) {
            filter.focus();
        } else {
            setFilter('');
            toggle.focus();
        }
    }
    toggle?.addEventListener('click', () => showFind(find.hidden));
    filter?.addEventListener('input', () => setFilter(filter.value));
    filter?.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            if (filter.value) setFilter('');
            else showFind(false);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            nav.querySelector('[data-config-index-link]:not([hidden])')?.click();
        }
    });
})();
