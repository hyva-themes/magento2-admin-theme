/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

/*
 * The Keyboard shortcuts dialog (shortcuts.phtml): every shortcut of hyvaAdminShortcuts (shortcuts.js) by group,
 * found with the filter, and changed in place.
 *
 * Change (the pencil) records the next keys pressed while it has focus: Escape cancels, Backspace or Delete
 * removes the shortcut, and Tab moves on as usual (leaving the row stops recording). Keys the browser or system
 * keeps, or that operate controls, are refused; keys another shortcut has offer Swap or Replace; a single key or a
 * browser shortcut asks first. Opened from the account menu ([data-admin-shortcuts-open]) or with its own shortcut.
 */
(window.hyvaAdminShortcuts ||= []).push(shortcuts => {
    'use strict';

    const dialog = document.querySelector('[data-shortcuts-dialog]');
    if (!dialog || shortcuts.openDialog) return;

    const find = selector => dialog.querySelector(selector);
    const filter = find('[data-shortcuts-filter]');
    const groupsHost = find('[data-shortcuts-groups]');
    const empty = find('[data-shortcuts-empty]');
    const options = find('[data-shortcuts-options]');
    const singleKeys = find('[data-shortcuts-single-keys]');
    const status = find('[data-shortcuts-status]');
    const template = name => find(`[data-shortcuts-${name}-template]`)?.content.firstElementChild;
    const coarse = window.matchMedia('(pointer: coarse)');
    const label = name => shortcuts.label(name, '');
    const format = (text, ...values) => values.reduce((result, value, index) => result.replaceAll(`%${index + 1}`, value), text);
    const fold = text => text.toLocaleLowerCase().normalize('NFKD').replace(/\p{M}/gu, '');

    const rows = new Map();
    let signature = '';
    let recording = null;
    let prompt = null;
    let swallowCancel = false;
    let announceTimer = 0;

    function say(text) {
        if (!status) return;
        status.textContent = '';
        // A new node each time, so the same message twice is still announced.
        requestAnimationFrame(() => { status.textContent = text; });
    }

    /* ---------- Rows ---------- */

    function cap(text) {
        const element = template('cap').cloneNode(true);
        element.textContent = text;

        return element;
    }

    function quiet(text) {
        const element = template('or').cloneNode(true);
        element.textContent = text;

        return element;
    }

    function build() {
        rows.clear();
        const list = shortcuts.list();
        const sections = [];
        shortcuts.groups().forEach((group, groupIndex) => {
            const members = list.filter(shortcut => shortcut.group === group.id);
            if (!members.length || !template('group')) return;
            const section = template('group').cloneNode(true);
            const title = section.querySelector('[data-shortcuts-group-title]');
            title.id = `hyva-admin-shortcuts-group-${groupIndex}`;
            title.textContent = group.label;
            section.setAttribute('aria-labelledby', title.id);
            const host = section.querySelector('[data-shortcuts-rows]');
            host.setAttribute('aria-labelledby', title.id);
            members.forEach(shortcut => host.append(makeRow(shortcut, group)));
            sections.push(section);
        });
        groupsHost.replaceChildren(...sections);
        signature = list.map(shortcut => shortcut.id).join(' ');
    }

    function makeRow(shortcut, group) {
        const row = template('row').cloneNode(true);
        const id = `hyva-admin-shortcut-${rows.size}`;
        const parts = {
            label: row.querySelector('[data-shortcut-label]'),
            note: row.querySelector('[data-shortcut-note]'),
            caps: row.querySelector('[data-shortcut-caps]'),
            spoken: row.querySelector('[data-shortcut-spoken]'),
            held: row.querySelector('[data-shortcut-held]'),
            edit: row.querySelector('[data-shortcut-edit]'),
            reset: row.querySelector('[data-shortcut-reset]'),
            prompt: row.querySelector('[data-shortcut-prompt]'),
            message: row.querySelector('[data-shortcut-message]'),
        };
        row.dataset.shortcutRow = shortcut.id;
        parts.label.id = `${id}-label`;
        parts.label.textContent = shortcut.label;
        parts.note.id = `${id}-note`;
        parts.spoken.id = `${id}-keys`;
        parts.message.id = `${id}-message`;
        parts.prompt.setAttribute('aria-labelledby', parts.message.id);
        parts.edit.setAttribute('aria-describedby', parts.spoken.id);
        parts.edit.hidden = !shortcut.rebindable;
        parts.reset.dataset.shortcutReset = shortcut.id;
        parts.edit.dataset.shortcutEdit = shortcut.id;
        if (!shortcut.rebindable) parts.reset.hidden = true;
        rows.set(shortcut.id, { row, parts, shortcut, group });

        return row;
    }

    function othersWith(id, combos) {
        return [...rows.values()]
            .filter(entry => entry.shortcut.id !== id && shortcuts.bindings(entry.shortcut.id).some(combo => combos.includes(combo)))
            .map(entry => entry.shortcut.label);
    }

    function refreshRow(entry) {
        const { shortcut, parts, row, group } = entry;
        const combos = shortcuts.bindings(shortcut.id);
        const changed = shortcuts.isOverridden(shortcut.id);
        const keys = [];
        combos.forEach((combo, index) => {
            if (index) keys.push(quiet(label('or')));
            shortcuts.caps(combo).forEach(text => keys.push(cap(text)));
        });
        if (!combos.length) keys.push(quiet(label('notSet')));
        parts.caps.replaceChildren(...keys);
        parts.spoken.textContent = combos.length
            ? combos.map(shortcuts.spoken).join(`, ${label('or')} `) : label('notSet');

        const notes = [];
        if (shortcut.description) notes.push(shortcut.description);
        if (changed) {
            const defaults = [...new Set(shortcuts.defaults(shortcut.id))];
            notes.push(defaults.length ? format(label('default'), defaults.map(shortcuts.text).join(` ${label('or')} `))
                : label('defaultNone'));
        }
        othersWith(shortcut.id, combos).forEach(name => notes.push(format(label('alsoUsed'), name)));
        if (!shortcuts.singleKeys && combos.some(combo => shortcuts.isSingleKey(combo))) notes.push(label('off'));
        parts.note.textContent = notes.join(' · ');
        parts.note.hidden = !notes.length;

        const name = shortcut.label;
        parts.edit.setAttribute('aria-label', format(label('change'), name));
        parts.reset.setAttribute('aria-label', format(label('reset'), name));
        parts.reset.hidden = !changed;
        row.toggleAttribute('data-changed', changed);
        row.dataset.search = fold([shortcut.label, shortcut.description, group.label,
            ...combos.map(shortcuts.text), ...combos.map(shortcuts.spoken)].join(' '));
    }

    function refresh() {
        if (shortcuts.list().map(shortcut => shortcut.id).join(' ') !== signature) build();
        rows.forEach(refreshRow);
        if (singleKeys) singleKeys.checked = shortcuts.singleKeys;
        applyFilter(false);
    }

    /* ---------- Filtering ---------- */

    function applyFilter(announce = true) {
        const query = fold(filter?.value.trim() ?? '');
        let count = 0;
        groupsHost.querySelectorAll('[data-shortcuts-group]').forEach(section => {
            let any = false;
            section.querySelectorAll('[data-shortcut-row]').forEach(row => {
                const match = !query || row.dataset.search.includes(query);
                row.hidden = !match;
                if (match) {
                    any = true;
                    count++;
                }
            });
            section.hidden = !any;
        });
        if (empty) {
            empty.hidden = count > 0;
            empty.textContent = format(label('noResults'), filter?.value.trim() ?? '');
        }
        if (options) options.hidden = query !== '';
        window.clearTimeout(announceTimer);
        if (announce && query) {
            announceTimer = window.setTimeout(() => say(count ? format(label('results'), String(count)) : empty.textContent), 500);
        }
    }

    filter?.addEventListener('input', () => applyFilter());
    // Enter would submit the dialog's form, and so close it.
    filter?.addEventListener('keydown', event => {
        if (event.key === 'Enter') event.preventDefault();
    });

    /* ---------- Recording ---------- */

    function showPrompt(entry, message, choices) {
        entry.parts.message.textContent = message;
        entry.parts.prompt.querySelectorAll('[data-shortcut-choice]').forEach(button => {
            button.hidden = !choices.includes(button.dataset.shortcutChoice);
        });
        entry.parts.prompt.hidden = false;
    }

    function hidePrompt(entry) {
        entry.parts.prompt.hidden = true;
        entry.parts.message.textContent = '';
        delete entry.row.dataset.prompting;
    }

    function showHeld(entry, event) {
        const held = ['Mod', 'Ctrl', 'Alt', 'Shift', 'Meta'].filter(name => ({
            Mod: shortcuts.mac ? event?.metaKey : event?.ctrlKey,
            Ctrl: shortcuts.mac && event?.ctrlKey,
            Alt: event?.altKey,
            Shift: event?.shiftKey,
            Meta: !shortcuts.mac && event?.metaKey,
        })[name]);
        // The modifiers held so far, as caps; nothing held reads "Press keys…".
        const caps = held.length ? shortcuts.caps([...held, 'A'].join('+')).slice(0, -1) : [];
        entry.parts.held.replaceChildren(...(caps.length ? caps.map(text => document.createTextNode(text)) : [document.createTextNode(label('press'))]));
    }

    function startRecording(id) {
        const entry = rows.get(id);
        if (!entry?.shortcut.rebindable) return;
        stopRecording();
        cancelPrompt();
        recording = { id };
        entry.row.dataset.recording = '';
        entry.parts.edit.setAttribute('aria-pressed', 'true');
        showHeld(entry, null);
        showPrompt(entry, label('recordingHint'), shortcuts.bindings(id).length ? ['remove', 'cancel'] : ['cancel']);
        entry.parts.edit.focus();
        say(format(label('recording'), entry.shortcut.label));
    }

    function stopRecording(message = '') {
        if (!recording) return;
        const entry = rows.get(recording.id);
        recording = null;
        if (entry) {
            delete entry.row.dataset.recording;
            entry.parts.edit.setAttribute('aria-pressed', 'false');
            hidePrompt(entry);
        }
        if (message) say(message);
    }

    function cancelPrompt(message = '') {
        if (!prompt) return;
        const entry = rows.get(prompt.id);
        prompt = null;
        if (entry) hidePrompt(entry);
        if (message) say(message);
    }

    function focusEdit(id) {
        rows.get(id)?.parts.edit.focus({ preventScroll: true });
    }

    function commit(id, combo, others = {}) {
        const name = rows.get(id)?.shortcut.label ?? '';
        stopRecording();
        cancelPrompt();
        shortcuts.update({ ...others, [id]: combo });
        focusEdit(id);
        say(combo === null ? format(label('removed'), name) : format(label('saved'), name, shortcuts.spoken(combo)));
    }

    // A decision the keys need before they're kept: whose keys they are, or what they'll stand in for.
    function ask(id, result) {
        const entry = rows.get(id);
        stopRecording();
        prompt = { id, result };
        entry.row.dataset.prompting = '';
        const nameOf = otherId => rows.get(otherId)?.shortcut.label ?? otherId;
        const message = keys => {
            if (result.conflicts.length) return format(label('conflict'), keys, result.conflicts.map(nameOf).join(', '));
            if (result.shared.length) return format(label('shared'), keys, result.shared.map(nameOf).join(', '));
            return format(label(result.warning), keys);
        };
        // Swapping gives the other shortcut these keys' old place, so it needs one other shortcut and keys to give.
        const swappable = result.conflicts.length === 1 && shortcuts.bindings(id).length > 0;
        const choices = result.conflicts.length ? [...(swappable ? ['swap'] : []), 'replace', 'cancel'] : ['keep', 'cancel'];
        showPrompt(entry, message(shortcuts.text(result.combo)), choices);
        entry.parts.prompt.querySelector('[data-shortcut-choice]:not([hidden])')?.focus();
        say(message(shortcuts.spoken(result.combo)));
    }

    function consider(id, combo) {
        const entry = rows.get(id);
        const result = shortcuts.check(id, combo);
        if (result.problem) {
            // Still recording: the next keys get their chance.
            const keys = result.combo ?? combo;
            entry.parts.message.textContent = format(label(result.problem), shortcuts.text(keys));
            say(format(label(result.problem), shortcuts.spoken(keys)));
            return;
        }
        const current = shortcuts.bindings(id);
        if (current.length === 1 && current[0] === shortcuts.resolve(result.combo)) {
            stopRecording(format(label('unchanged'), entry.shortcut.label, shortcuts.spoken(result.combo)));
            return;
        }
        if (result.conflicts.length || result.shared.length || result.warning) {
            ask(id, result);
            return;
        }
        commit(id, result.combo);
    }

    function choose(choice) {
        const { id, result } = prompt ?? { id: recording?.id };
        if (!id) return;
        if (choice === 'remove') {
            commit(id, null);
        } else if (choice === 'cancel') {
            stopRecording();
            cancelPrompt();
            focusEdit(id);
            say(label('cancelled'));
        } else if (choice === 'keep' && result) {
            commit(id, result.combo);
        } else if (choice === 'swap' && result) {
            commit(id, result.combo, { [result.conflicts[0]]: shortcuts.bindings(id)[0] });
        } else if (choice === 'replace' && result) {
            // The others keep any other keys they had.
            const resolved = shortcuts.resolve(result.combo);
            const others = Object.fromEntries(result.conflicts.map(other => [
                other, shortcuts.bindings(other).find(combo => combo !== resolved) ?? null,
            ]));
            commit(id, result.combo, others);
        }
    }

    // Recording takes the keys pressed on the Change button; everywhere else they do what they always do.
    dialog.addEventListener('keydown', event => {
        if (!recording || event.target !== rows.get(recording.id)?.parts.edit) return;
        if (event.isComposing || event.keyCode === 229 || event.key === 'Tab') return;
        event.preventDefault();
        event.stopPropagation();
        const entry = rows.get(recording.id);
        if (['Shift', 'Control', 'Alt', 'Meta', 'AltGraph', 'OS'].includes(event.key)) {
            showHeld(entry, event);
            return;
        }
        if (event.repeat) return;
        const bare = !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey;
        if (bare && event.key === 'Escape') {
            // The dialog must not close on the same key.
            swallowCancel = true;
            window.setTimeout(() => { swallowCancel = false; });
            const id = recording.id;
            stopRecording(label('cancelled'));
            focusEdit(id);
            return;
        }
        if (bare && (event.key === 'Backspace' || event.key === 'Delete')) {
            commit(recording.id, null);
            return;
        }
        const combo = shortcuts.comboFromEvent(event);
        if (!combo) {
            entry.parts.message.textContent = label('invalid');
            say(label('invalid'));
            return;
        }
        consider(recording.id, combo);
    }, true);

    dialog.addEventListener('keyup', event => {
        if (recording && event.target === rows.get(recording.id)?.parts.edit) showHeld(rows.get(recording.id), event);
    }, true);

    // Leaving the row (Tab, a click elsewhere) stops recording and drops an open question.
    groupsHost.addEventListener('focusout', event => {
        const current = recording ?? prompt;
        const row = current ? rows.get(current.id)?.row : null;
        if (!row || !row.contains(event.target) || row.contains(event.relatedTarget)) return;
        stopRecording();
        cancelPrompt();
        say(label('cancelled'));
    });

    groupsHost.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.matches('[data-shortcut-edit]')) {
            const id = button.dataset.shortcutEdit;
            if (recording?.id === id) {
                stopRecording(label('cancelled'));
            } else {
                startRecording(id);
            }
        } else if (button.matches('[data-shortcut-reset]')) {
            const id = button.dataset.shortcutReset;
            stopRecording();
            cancelPrompt();
            shortcuts.reset(id);
            focusEdit(id);
            say(format(label('restored'), rows.get(id)?.shortcut.label ?? ''));
        } else if (button.matches('[data-shortcut-choice]')) {
            choose(button.dataset.shortcutChoice);
        }
    });

    singleKeys?.addEventListener('change', () => shortcuts.setSingleKeys(singleKeys.checked));

    /* ---------- The dialog ---------- */

    function askReset(asking) {
        const confirm = find('[data-shortcuts-reset-confirm]');
        const actions = find('[data-shortcuts-actions]');
        if (!confirm || !actions) return;
        confirm.hidden = !asking;
        actions.hidden = asking;
        find(asking ? '[data-shortcuts-reset-cancel]' : '[data-shortcuts-reset]')?.focus();
    }

    dialog.addEventListener('click', event => {
        const target = event.target.closest('button');
        if (target?.matches('[data-shortcuts-reset]')) {
            stopRecording();
            cancelPrompt();
            askReset(true);
        } else if (target?.matches('[data-shortcuts-reset-cancel]')) {
            askReset(false);
        } else if (target?.matches('[data-shortcuts-reset-apply]')) {
            shortcuts.resetAll();
            askReset(false);
            if (target.dataset.done) window.hyvaAdminToasts?.show(target.dataset.done);
        }
    });

    // Escape steps back out of recording, a question or the filter before it closes the dialog.
    dialog.addEventListener('cancel', event => {
        const current = recording ?? prompt;
        if (swallowCancel || current) {
            event.preventDefault();
            swallowCancel = false;
            if (current) {
                stopRecording();
                cancelPrompt();
                focusEdit(current.id);
                say(label('cancelled'));
            }
        } else if (document.activeElement === filter && filter.value) {
            event.preventDefault();
            filter.value = '';
            applyFilter();
        }
    });

    dialog.addEventListener('close', () => {
        stopRecording();
        cancelPrompt();
        askReset(false);
    });

    window.addEventListener('hyva-admin-shortcuts-change', () => {
        if (dialog.open) refresh();
    });

    function open() {
        if (dialog.open) return;
        // From the account menu: its button takes focus so closing the dialog returns there.
        document.querySelectorAll('details[data-side-pop][open]').forEach(details => {
            if (details.contains(document.activeElement)) details.querySelector('summary')?.focus();
            details.open = false;
        });
        if (filter) filter.value = '';
        build();
        refresh();
        askReset(false);
        dialog.showModal();
        if (filter && !coarse.matches) filter.focus();
    }

    shortcuts.openDialog = open;
    shortcuts.on('global.shortcuts', () => {
        if (document.querySelector('dialog[open]')) return false;
        open();
        return true;
    });
    document.addEventListener('click', event => {
        if (!event.target.closest?.('[data-admin-shortcuts-open]')) return;
        event.preventDefault();
        open();
    });
});
