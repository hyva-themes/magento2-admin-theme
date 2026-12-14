/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * "On this page" beside a configuration section (config/editor.phtml prints it in its final shape):
 * - follows the scroll with an IntersectionObserver: the current entry (aria-current="location") is the first group
 *   crossing a band near the top of the page pane, under the sticky toolbar;
 * - an entry hides while its group is hidden by a dependency (config.js decides; this only mirrors it);
 * - a link is a plain hash link, so config.js's hashchange handling opens a closed group and brings it into view; a
 *   second click on the same link runs that handling again;
 * - from 12 groups a filter box keeps the entries whose group title or field labels contain every typed word.
 * The index only shows where the editor has room (module.css); while hidden, its observer has nothing to do.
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
    const entries = [...nav.querySelectorAll('[data-config-index-link]')].map(link => ({
        link,
        group: document.getElementById(decodeURIComponent(link.hash.slice(1))),
    })).filter(entry => entry.group);
    const filter = nav.querySelector('[data-config-index-filter]');
    const status = nav.querySelector('[role="status"]');
    const visible = new Set();
    let current = entries.find(entry => entry.link.hasAttribute('aria-current'))?.link ?? null;
    let words = [];

    function setCurrent(link) {
        if (link === current) return;
        current?.removeAttribute('aria-current');
        link?.setAttribute('aria-current', 'location');
        current = link;
    }

    function syncCurrent() {
        // The first group, in page order, that crosses the band; past the last one, the last group stays current.
        const crossing = entries.find(entry => visible.has(entry.group) && !entry.group.hidden);
        if (crossing) setCurrent(crossing.link);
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
            if (!hide) shown++;
        }
        if (status) {
            const text = words.length && !shown ? status.dataset.none : '';
            if (status.textContent !== text) status.textContent = text;
        }
    }

    // A band from under the sticky toolbar to 40% down the pane.
    const observer = new IntersectionObserver(records => {
        for (const record of records) {
            if (record.isIntersecting) visible.add(record.target);
            else visible.delete(record.target);
        }
        syncCurrent();
    }, { root: scroller, rootMargin: '-80px 0px -60% 0px' });
    entries.forEach(entry => observer.observe(entry.group));

    // Dependencies show and hide groups on change, and whenever config.js is asked to apply the fields' state again;
    // it has applied them by the next frame. Also once after config.js's first pass.
    form.addEventListener('change', () => requestAnimationFrame(syncEntries));
    form.closest('.ha-config')?.addEventListener('hyva-admin-config-field-state', () => requestAnimationFrame(syncEntries));
    requestAnimationFrame(syncEntries);

    nav.addEventListener('click', event => {
        const link = event.target.closest('[data-config-index-link]');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        setCurrent(link);
        if (window.location.hash === link.hash) {
            // The hash does not change, so open and reveal the group the way a new hash would.
            window.dispatchEvent(new HashChangeEvent('hashchange'));
        }
    });

    filter?.addEventListener('input', () => {
        words = normalise(filter.value).split(' ').filter(Boolean);
        syncEntries();
    });
    filter?.addEventListener('keydown', event => {
        if (event.key === 'Escape' && filter.value) {
            event.preventDefault();
            filter.value = '';
            words = [];
            syncEntries();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            nav.querySelector('[data-config-index-link]:not([hidden])')?.click();
        }
    });
})();
