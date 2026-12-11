/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The date picker (Hyva\AdminCompatibility\Ui\DatePicker, docs/ui-components.md): every native <input type="date">
// becomes a text field showing the date written out in the admin's language ("12 Dec 2026"), typable, with a
// calendar button; a from/to pair ui-fields.js joined ([data-ui-date-range-control]) becomes one field
// ("5 – 20 Dec 2026") with two months and presets. The native inputs stay in the form, visually hidden, and keep
// everything that posts: name, value (YYYY-MM-DD), min, max, required, disabled and read-only. The picker writes
// them and fires input and change, so localized-date.js and the leave guard follow as before.
(() => {
    'use strict';

    const holder = document.querySelector('[data-date-picker-config]');
    if (!holder || !window.HTMLElement.prototype.hasOwnProperty('popover')) return;
    const { classes, texts, icons } = JSON.parse(holder.dataset.datePickerConfig);

    const locale = (() => {
        const lang = document.documentElement.lang || navigator.language || 'en';
        try {
            return Intl.getCanonicalLocales(lang)[0];
        } catch {
            return 'en';
        }
    })();
    const fill = (text, ...values) => values.reduce((result, value, index) => result.replaceAll('%' + (index + 1), value), text);
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const button = (className, label) => {
        const node = element('button', className, label);
        node.type = 'button';
        return node;
    };

    // Dates are calendar days: UTC midnights, written as YYYY-MM-DD.
    const day = (year, month, date) => new Date(Date.UTC(year, month, date));
    const iso = value => value ? value.toISOString().slice(0, 10) : '';
    const read = value => /^\d{4}-\d{2}-\d{2}$/.test(value || '') ? new Date(value + 'T00:00:00Z') : null;
    const add = (value, days) => day(value.getUTCFullYear(), value.getUTCMonth(), value.getUTCDate() + days);
    const addMonths = (value, months) => {
        const last = day(value.getUTCFullYear(), value.getUTCMonth() + months + 1, 0).getUTCDate();
        return day(value.getUTCFullYear(), value.getUTCMonth() + months, Math.min(value.getUTCDate(), last));
    };
    const same = (a, b) => Boolean(a && b) && a.getTime() === b.getTime();
    const monthStart = value => day(value.getUTCFullYear(), value.getUTCMonth(), 1);
    const today = () => {
        const now = new Date();
        return day(now.getFullYear(), now.getMonth(), now.getDate());
    };

    const short = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
    const shortNoYear = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'short', timeZone: 'UTC' });
    const full = new Intl.DateTimeFormat(locale, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' });
    const dayMonth = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'long', timeZone: 'UTC' });
    const monthName = new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' });
    const monthShort = new Intl.DateTimeFormat(locale, { month: 'short', timeZone: 'UTC' });
    const yearName = new Intl.DateTimeFormat(locale, { year: 'numeric', timeZone: 'UTC' });
    const weekdayShort = new Intl.DateTimeFormat(locale, { weekday: 'narrow', timeZone: 'UTC' });
    const weekdayLong = new Intl.DateTimeFormat(locale, { weekday: 'long', timeZone: 'UTC' });
    const number = new Intl.NumberFormat(locale, { useGrouping: false });
    const format = value => value ? short.format(value) : '';
    const formatRange = (start, end) => {
        if (start && end) return short.formatRange(start, end);
        if (start) return fill(texts.from, format(start));
        if (end) return fill(texts.until, format(end));
        return '';
    };

    // The locale's first day of the week: Monday in most of Europe, Sunday in the US.
    const firstDay = (() => {
        try {
            const info = new Intl.Locale(locale);
            const week = info.getWeekInfo?.() ?? info.weekInfo;
            if (week?.firstDay) return week.firstDay % 7;
        } catch {
            // Fall through.
        }
        return /-(US|CA|MX|BR|JP|KR|IL|PH|IN)$/i.test(locale) || locale === 'en' ? 0 : 1;
    })();

    // Typing: "12/12", "12 dec", "dec 12 2026", "2026-12-12" or "t" for today; the numbers in the locale's order.
    const order = new Intl.DateTimeFormat(locale, { day: 'numeric', month: 'numeric', year: 'numeric' })
        .formatToParts(day(2026, 10, 25)).map(part => part.type).filter(type => ['day', 'month', 'year'].includes(type));
    const clean = text => text.toLocaleLowerCase(locale).normalize('NFD').replace(/[̀-ͯ.]/g, '');
    const months = Array.from({ length: 12 }, (unused, index) => {
        const value = day(2026, index, 1);
        return [monthName.format(value), monthShort.format(value),
            new Intl.DateTimeFormat('en', { month: 'long', timeZone: 'UTC' }).format(value)].map(clean);
    });
    const example = format(day(today().getUTCFullYear(), 11, 12));

    // A date from what was typed, or an error; defaults fill a missing month or year (the first day of a range).
    function parse(raw, defaults = {}) {
        const text = clean(raw.trim());
        if (!text) return { value: null };
        if (['t', 'today', clean(texts.today)].includes(text)) return { value: today() };
        const isoMatch = text.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
        let year;
        let month;
        let date;
        if (isoMatch) {
            [year, month, date] = [Number(isoMatch[1]), Number(isoMatch[2]) - 1, Number(isoMatch[3])];
        } else {
            const words = text.split(/[\s,/\-–]+/).filter(Boolean);
            const numbers = [];
            for (const word of words) {
                if (/^\d+$/.test(word)) {
                    numbers.push(Number(word));
                    continue;
                }
                if (word.length < 3) return { error: fill(texts.unknown, example) };
                const index = months.findIndex(names => names.some(name => name.startsWith(word) || word.startsWith(name)));
                if (index < 0 || month !== undefined) return { error: fill(texts.unknown, example) };
                month = index;
            }
            if (month !== undefined) {
                // A month by name: the first number is the day, a second (or one over 31) the year.
                const yearAt = numbers.findIndex(value => value > 31);
                if (yearAt >= 0) year = numbers.splice(yearAt, 1)[0];
                [date] = numbers;
                if (year === undefined && numbers.length > 1) year = numbers[1];
            } else if (numbers.length === 1) {
                [date] = numbers;
            } else if (numbers.length <= 3) {
                // In the locale's order ("12/12" is day and month), or year first when it starts with one.
                const types = numbers[0] > 31 ? ['year', 'month', 'day']
                    : order.filter(type => numbers.length === 3 || type !== 'year');
                const parts = Object.fromEntries(types.map((type, index) => [type, numbers[index]]));
                [date, month, year] = [parts.day, parts.month === undefined ? undefined : parts.month - 1, parts.year];
            } else {
                return { error: fill(texts.unknown, example) };
            }
        }
        month ??= defaults.month;
        year ??= defaults.year ?? today().getUTCFullYear();
        if (year < 100) year += 2000;
        if (date === undefined || month === undefined || month < 0 || month > 11) {
            return { error: fill(texts.unknown, example) };
        }
        const value = day(year, month, date);
        if (date < 1 || value.getUTCMonth() !== month) {
            return { error: fill(texts.noDate, dayMonth.format(day(2024, month, 1)).replace(/\d+/, String(date))) };
        }
        return { value };
    }

    // A range typed as "5 – 20 Dec 2026", "5 Dec – 3 Jan" or "2026-12-05 to 2026-12-20".
    function parseRange(raw) {
        const text = raw.trim();
        if (!text) return { start: null, end: null };
        const sides = text.split(/\s+[–—-]\s+|\s*[–—]\s*|\s+to\s+/i);
        if (sides.length > 2) return { error: fill(texts.unknown, example) };
        const last = parse(sides.at(-1));
        if (last.error) return last;
        if (sides.length === 1) return { start: last.value, end: null };
        const first = sides[0].trim()
            ? parse(sides[0], { month: last.value?.getUTCMonth(), year: last.value?.getUTCFullYear() })
            : { value: null };
        if (first.error) return first;
        let start = first.value;
        let end = last.value;
        // "20 Dec – 3 Jan": an end typed without its year that lands before the start is in the year after.
        if (start && end && start > end && !/\d{3,}|\d+\D+\d+\D+\d+/.test(sides[1])) {
            end = day(end.getUTCFullYear() + 1, end.getUTCMonth(), end.getUTCDate());
        }
        return { start, end };
    }

    const limit = (native, value) => {
        const min = read(native.min);
        const max = read(native.max);
        if (value && min && value < min) return fill(texts.min, format(min));
        if (value && max && value > max) return fill(texts.max, format(max));
        return '';
    };

    let panelId = 0;
    const enhanced = new WeakMap();

    /**
     * One picker: a field over one native input (single) or two (a range).
     */
    function create(natives, range, labelSource) {
        const [startInput, endInput] = natives;
        const id = 'ha-date-' + ++panelId;
        const field = element('div', classes.field);
        field.dataset.datePicker = range ? 'range' : 'single';
        const input = element('input', classes.input);
        input.type = 'text';
        input.id = id + '-input';
        input.autocomplete = 'off';
        input.spellcheck = false;
        input.inputMode = 'text';
        input.setAttribute('aria-haspopup', 'dialog');
        const labels = [...new Set([...startInput.labels].map(label => {
            label.id ||= id + '-label-' + Math.random().toString(36).slice(2, 7);
            return label.id;
        }))];
        if (labelSource?.id) labels.splice(0, labels.length, labelSource.id);
        if (labels.length) input.setAttribute('aria-labelledby', labels.join(' '));
        else if (startInput.getAttribute('aria-label')) input.setAttribute('aria-label', startInput.getAttribute('aria-label'));
        if (!startInput.labels.length && startInput.placeholder) input.placeholder = startInput.placeholder;
        const toggle = button(classes.toggle);
        toggle.setAttribute('aria-label', range ? texts.chooseRange : texts.choose);
        toggle.setAttribute('aria-haspopup', 'dialog');
        toggle.setAttribute('aria-expanded', 'false');
        toggle.setAttribute('aria-controls', id + '-panel');
        toggle.innerHTML = range ? icons.range : icons.calendar;
        const error = element('p', classes.error);
        error.id = id + '-error';
        error.hidden = true;
        const describedBy = [startInput.getAttribute('aria-describedby'), endInput?.getAttribute('aria-describedby')]
            .filter(Boolean).join(' ').split(' ').filter((token, index, all) => token && all.indexOf(token) === index);
        if (describedBy.length) input.setAttribute('aria-describedby', describedBy.join(' '));

        // The native inputs move into the field, visually hidden; a click on their label lands on the text field.
        const anchor = range ? startInput.closest('[data-ui-date-range-control]') : startInput;
        anchor.before(field);
        field.append(input, toggle);
        field.after(error);
        // A scope pill laid over the field's end (product fields at a store view): the button joins it.
        const overlay = [...field.parentElement.children].find(node => node !== field
            && node.querySelector?.('[data-scope-aside]')
            && getComputedStyle(node).position === 'absolute');
        if (overlay) {
            toggle.className = classes.toggleBeside;
            input.classList.add(...classes.inputBeside.split(' '));
            overlay.append(toggle);
        }
        for (const native of natives) {
            native.dataset.datePickerNative = '';
            native.tabIndex = -1;
            native.setAttribute('aria-hidden', 'true');
            native.classList.add('sr-only');
            field.append(native);
        }
        if (range) anchor.remove();

        const panel = element('div', classes.panel);
        panel.id = id + '-panel';
        panel.popover = 'auto';
        panel.setAttribute('role', 'dialog');
        panel.setAttribute('aria-label', range ? texts.chooseRange : texts.choose);
        document.body.append(panel);

        const state = {
            start: null,
            end: null,
            picking: false,
            hover: null,
            focus: null,
            view: null,
            mode: 'days',
            preset: '',
        };

        const values = () => [read(startInput.value), endInput ? read(endInput.value) : null];
        const text = () => {
            const [start, end] = values();
            return range ? formatRange(start, end) : format(start);
        };
        const showError = message => {
            error.textContent = message;
            error.hidden = !message;
            input.setCustomValidity(message);
            if (message) {
                input.setAttribute('aria-invalid', 'true');
                input.setAttribute('aria-errormessage', error.id);
            } else {
                input.removeAttribute('aria-invalid');
                input.removeAttribute('aria-errormessage');
            }
        };
        const refresh = () => {
            // What is being typed stays until it's written or the form is reset.
            if (!('dirty' in input.dataset)) input.value = text();
            const disabled = startInput.disabled && (!endInput || endInput.disabled);
            const readOnly = startInput.readOnly || Boolean(endInput?.readOnly);
            input.disabled = disabled;
            input.readOnly = readOnly;
            toggle.disabled = disabled || readOnly;
            input.required = startInput.required;
            if (disabled) showError('');
        };
        const write = (start, end) => {
            const pairs = range ? [[startInput, start], [endInput, end]] : [[startInput, start]];
            for (const [native, value] of pairs) {
                if (native.disabled || native.readOnly || native.value === iso(value)) continue;
                native.value = iso(value);
                native.dispatchEvent(new Event('input', { bubbles: true }));
                native.dispatchEvent(new Event('change', { bubbles: true }));
            }
            delete input.dataset.dirty;
            showError('');
            refresh();
        };

        // Typing: checked and written when the field is left or Enter is pressed.
        const commitTyped = () => {
            if (!('dirty' in input.dataset)) return true;
            if (range) {
                const result = parseRange(input.value);
                if (result.error) return showError(result.error), false;
                if (result.start && result.end && result.start > result.end) return showError(texts.order), false;
                const problem = limit(startInput, result.start) || limit(endInput, result.end);
                if (problem) return showError(problem), false;
                write(result.start, result.end);
                return true;
            }
            const result = parse(input.value);
            if (result.error) return showError(result.error), false;
            const problem = limit(startInput, result.value);
            if (problem) return showError(problem), false;
            write(result.value);
            return true;
        };
        input.addEventListener('input', () => {
            input.dataset.dirty = '';
        });
        input.addEventListener('blur', () => {
            if (commitTyped()) refresh();
        });
        input.addEventListener('keydown', event => {
            if (event.key === 'Enter' && 'dirty' in input.dataset) {
                // Enter writes what was typed; it doesn't submit the form with the old date.
                event.preventDefault();
                if (commitTyped()) refresh();
            } else if (event.key === 'ArrowDown' && (event.altKey || !event.shiftKey) && !toggle.disabled) {
                event.preventDefault();
                open();
            }
        });

        // A required native input left empty: its message shows under the field, and the field takes the focus.
        for (const native of natives) {
            native.addEventListener('invalid', event => {
                event.preventDefault();
                showError(native.validationMessage);
                if (!input.disabled) input.focus();
            });
            native.addEventListener('focus', () => {
                if (!input.disabled) input.focus();
            });
            native.addEventListener('input', refresh);
            native.addEventListener('change', refresh);
            new MutationObserver(refresh).observe(native, {
                attributes: true,
                attributeFilter: ['disabled', 'readonly', 'required', 'min', 'max', 'value'],
            });
        }
        startInput.form?.addEventListener('reset', event => setTimeout(() => {
            if (event.defaultPrevented) return;
            delete input.dataset.dirty;
            showError('');
            refresh();
        }));

        // The calendar.
        const minOf = () => {
            const mins = natives.map(native => read(native.min)).filter(Boolean);
            return mins.length ? new Date(Math.max(...mins)) : null;
        };
        const maxOf = () => {
            const maxes = natives.map(native => read(native.max)).filter(Boolean);
            return maxes.length ? new Date(Math.min(...maxes)) : null;
        };
        const allowed = value => {
            const min = minOf();
            const max = maxOf();
            return (!min || value >= min) && (!max || value <= max);
        };
        const twoMonths = () => range && matchMedia('(min-width: 40rem)').matches;

        const presets = range ? [
            ['custom', texts.custom, null],
            ['today', texts.today, now => [now, now]],
            ['tomorrow', texts.tomorrow, now => [add(now, 1), add(now, 1)]],
            ['next7', texts.next7, now => [now, add(now, 6)]],
            ['next30', texts.next30, now => [now, add(now, 29)]],
            ['thisMonth', texts.thisMonth, now => [monthStart(now), add(monthStart(addMonths(monthStart(now), 1)), -1)]],
            ['nextMonth', texts.nextMonth, now => {
                const first = monthStart(addMonths(monthStart(now), 1));
                return [first, add(monthStart(addMonths(first, 1)), -1)];
            }],
            ['thisYear', texts.thisYear, now => [day(now.getUTCFullYear(), 0, 1), day(now.getUTCFullYear(), 11, 31)]],
        ] : [];
        const matchPreset = () => {
            if (!state.start || !state.end) return 'custom';
            const now = today();
            const found = presets.find(([, , make]) => {
                if (!make) return false;
                const [start, end] = make(now);
                return same(start, state.start) && same(end, state.end);
            });
            return found ? found[0] : 'custom';
        };

        let summary = null;
        function render() {
            const focusDay = state.focus;
            panel.replaceChildren();
            panel.toggleAttribute('data-presets', presets.length > 0);
            if (presets.length) {
                const list = element('div', classes.presets);
                list.setAttribute('role', 'listbox');
                list.setAttribute('aria-label', texts.presets);
                const current = matchPreset();
                for (const [key, label, make] of presets) {
                    const option = button(classes.preset, label);
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', String(key === current));
                    option.setAttribute('aria-checked', String(key === current));
                    option.insertAdjacentHTML('beforeend', icons.check);
                    option.addEventListener('click', () => {
                        if (!make) {
                            state.focus = state.start || today();
                            render();
                            focusGrid();
                            return;
                        }
                        const [start, end] = make(today());
                        if (!allowed(start) || !allowed(end)) return;
                        state.start = start;
                        state.end = end;
                        state.picking = false;
                        state.focus = start;
                        state.view = monthStart(start);
                        render();
                        panel.querySelector('[aria-checked="true"]')?.focus();
                    });
                    list.append(option);
                }
                panel.append(list);
            }
            const main = element('div', classes.main);
            const count = twoMonths() ? 2 : 1;
            for (let index = 0; index < count; index++) {
                main.append(month(addMonths(state.view, index), index, count));
            }
            panel.append(main);
            {
                const foot = element('div', classes.foot);
                summary = element('span', classes.summary);
                summary.setAttribute('aria-live', 'polite');
                updateSummary();
                const buttons = element('div', classes.footButtons);
                const clear = button(classes.quiet, texts.clear);
                clear.addEventListener('click', () => {
                    if (range) {
                        state.start = null;
                        state.end = null;
                        state.picking = false;
                        render();
                        focusGrid();
                    } else {
                        write(null);
                        close();
                    }
                });
                if (range || !startInput.required) buttons.append(clear);
                if (range) {
                    const cancel = button(classes.button, texts.cancel);
                    cancel.addEventListener('click', () => close());
                    const apply = button(classes.primary, texts.apply);
                    apply.addEventListener('click', () => {
                        write(state.start, state.end ?? (state.picking ? state.start : null));
                        close();
                    });
                    buttons.append(cancel, apply);
                }
                let lead = summary;
                if (!range) {
                    lead = button(classes.quiet, texts.today);
                    lead.disabled = !allowed(today());
                    lead.addEventListener('click', () => {
                        write(today());
                        close();
                    });
                }
                foot.append(lead, buttons);
                panel.append(foot);
            }
            if (focusDay && panel.contains(document.activeElement) === false && panel.matches(':popover-open')) {
                // Rendering replaced the focused day: keep the focus on its replacement.
                focusGrid();
            }
        }

        function updateSummary() {
            if (!summary) return;
            if (state.start && state.end) {
                const days = Math.round((state.end - state.start) / 864e5) + 1;
                const sameYear = state.start.getUTCFullYear() === state.end.getUTCFullYear();
                const dates = sameYear && state.start.getUTCFullYear() === today().getUTCFullYear()
                    ? shortNoYear.formatRange(state.start, state.end)
                    : short.formatRange(state.start, state.end);
                summary.textContent = dates + ' · ' + (days === 1 ? texts.day : fill(texts.days, number.format(days)));
            } else {
                summary.textContent = state.start ? texts.pickEnd : '';
            }
        }

        function month(first, index, count) {
            const box = element('div', classes.month);
            const head = element('div', classes.head);
            const previous = button(classes.arrow);
            previous.innerHTML = icons.previous;
            const next = button(classes.arrow);
            next.innerHTML = icons.next;
            const title = element('div', classes.title);
            const monthButton = button(classes.titleButton, monthName.format(first));
            const yearButton = button(classes.titleButton, yearName.format(first));
            monthButton.setAttribute('aria-label', fill(texts.chooseMonth, monthName.format(first)));
            yearButton.setAttribute('aria-label', fill(texts.chooseYear, yearName.format(first)));
            monthButton.setAttribute('aria-expanded', String(state.mode === 'months' && index === 0));
            yearButton.setAttribute('aria-expanded', String(state.mode === 'years' && index === 0));
            title.append(monthButton, yearButton);
            // With two months, the first carries Previous and the last Next, so the arrows sit at the panel's edges.
            if (index > 0) previous.classList.add('invisible');
            if (index < count - 1) next.classList.add('invisible');
            const years = state.mode === 'years' && index === 0;
            previous.setAttribute('aria-label', years ? texts.previousYears : texts.previous);
            next.setAttribute('aria-label', years ? texts.nextYears : texts.next);
            previous.addEventListener('click', () => page(years ? -144 : state.mode === 'months' ? -12 : -1));
            next.addEventListener('click', () => page(years ? 144 : state.mode === 'months' ? 12 : 1));
            monthButton.addEventListener('click', () => switchMode(state.mode === 'months' ? 'days' : 'months', index));
            yearButton.addEventListener('click', () => switchMode(state.mode === 'years' ? 'days' : 'years', index));
            head.append(previous, title, next);
            box.append(head);
            if (state.mode !== 'days' && index === 0) {
                box.append(state.mode === 'months' ? monthGrid(first) : yearGrid(first));
                return box;
            }
            if (state.mode !== 'days') {
                box.classList.add('max-sm:hidden');
            }

            const grid = element('div', classes.grid);
            grid.setAttribute('role', 'grid');
            grid.setAttribute('aria-label', monthName.format(first) + ' ' + yearName.format(first));
            const header = element('div', 'contents');
            header.setAttribute('role', 'row');
            const startOffset = (first.getUTCDay() - firstDay + 7) % 7;
            const gridStart = add(first, -startOffset);
            for (let column = 0; column < 7; column++) {
                const weekday = add(gridStart, column);
                const cell = element('span', classes.weekday, weekdayShort.format(weekday));
                cell.setAttribute('role', 'columnheader');
                cell.setAttribute('aria-label', weekdayLong.format(weekday));
                header.append(cell);
            }
            grid.append(header);
            const now = today();
            const min = minOf();
            const max = maxOf();
            const [lo, hi] = band();
            // Six weeks keep the panel the same height month to month. With two months, the days the two share
            // are shown only in the month they belong to.
            for (let week = 0; week < 6; week++) {
                const row = element('div', 'contents');
                row.setAttribute('role', 'row');
                for (let column = 0; column < 7; column++) {
                    const value = add(gridStart, week * 7 + column);
                    const out = value.getUTCMonth() !== first.getUTCMonth();
                    const hideOut = out && count > 1 && ((index === 0 && value > first) || (index === count - 1 && value < first));
                    if (hideOut) {
                        const blank = element('span', '');
                        blank.setAttribute('role', 'gridcell');
                        row.append(blank);
                        continue;
                    }
                    const cell = button(classes.day, number.format(value.getUTCDate()));
                    cell.setAttribute('role', 'gridcell');
                    cell.setAttribute('aria-label', full.format(value));
                    cell.dataset.date = iso(value);
                    cell.tabIndex = -1;
                    if (out) cell.dataset.out = '';
                    if (same(value, now)) {
                        cell.dataset.today = '';
                        cell.setAttribute('aria-current', 'date');
                    }
                    if ((min && value < min) || (max && value > max)) cell.disabled = true;
                    const selected = range ? same(value, lo) || same(value, hi) : same(value, state.start);
                    cell.setAttribute('aria-selected', String(selected));
                    if (range && lo && hi && !same(lo, hi)) {
                        if (same(value, lo)) cell.dataset.start = '';
                        else if (same(value, hi)) cell.dataset.end = '';
                        else if (value > lo && value < hi) cell.dataset.in = '';
                    }
                    row.append(cell);
                }
                grid.append(row);
            }
            grid.addEventListener('click', event => {
                const cell = event.target.closest('[data-date]');
                if (cell && !cell.disabled) pick(read(cell.dataset.date));
            });
            grid.addEventListener('pointerover', event => {
                const cell = event.target.closest('[data-date]');
                if (!range || !state.picking || !cell || cell.disabled) return;
                state.hover = read(cell.dataset.date);
                paintBand();
            });
            grid.addEventListener('keydown', keys);
            box.append(grid);
            return box;
        }

        // The range shown: the chosen ends, or while picking, the start and the day under the pointer or focus.
        function band() {
            if (!range) return [state.start, state.start];
            const other = state.picking ? state.hover || state.focus : state.end;
            if (!state.start) return [null, null];
            if (!other) return [state.start, state.start];
            return state.start <= other ? [state.start, other] : [other, state.start];
        }

        function paintBand() {
            const [lo, hi] = band();
            for (const cell of panel.querySelectorAll('[data-date]')) {
                const value = read(cell.dataset.date);
                delete cell.dataset.start;
                delete cell.dataset.end;
                delete cell.dataset.in;
                cell.setAttribute('aria-selected', String(same(value, lo) || same(value, hi)));
                if (lo && hi && !same(lo, hi)) {
                    if (same(value, lo)) cell.dataset.start = '';
                    else if (same(value, hi)) cell.dataset.end = '';
                    else if (value > lo && value < hi) cell.dataset.in = '';
                }
            }
        }

        function monthGrid(first) {
            const grid = element('div', classes.picks);
            grid.setAttribute('role', 'grid');
            const min = minOf();
            const max = maxOf();
            for (let row = 0; row < 4; row++) {
                const line = element('div', 'contents');
                line.setAttribute('role', 'row');
                for (let column = 0; column < 3; column++) {
                    const index = row * 3 + column;
                    const value = day(first.getUTCFullYear(), index, 1);
                    const cell = button(classes.pick, monthShort.format(value));
                    cell.setAttribute('role', 'gridcell');
                    cell.setAttribute('aria-label', monthName.format(value) + ' ' + yearName.format(value));
                    cell.setAttribute('aria-selected', String(index === first.getUTCMonth()));
                    cell.dataset.pick = iso(value);
                    cell.tabIndex = index === first.getUTCMonth() ? 0 : -1;
                    if (same(monthStart(today()), value)) cell.dataset.now = '';
                    const last = day(first.getUTCFullYear(), index + 1, 0);
                    if ((min && last < min) || (max && value > max)) cell.disabled = true;
                    line.append(cell);
                }
                grid.append(line);
            }
            grid.addEventListener('click', event => {
                const cell = event.target.closest('[data-pick]');
                if (!cell || cell.disabled) return;
                state.view = read(cell.dataset.pick);
                state.focus = clampFocus(state.view);
                state.mode = 'days';
                render();
                focusGrid();
            });
            grid.addEventListener('keydown', event => pickKeys(event, 3));
            return grid;
        }

        function yearGrid(first) {
            const grid = element('div', classes.picks);
            grid.setAttribute('role', 'grid');
            const year = first.getUTCFullYear();
            const from = year - (year % 12);
            const min = minOf();
            const max = maxOf();
            for (let row = 0; row < 4; row++) {
                const line = element('div', 'contents');
                line.setAttribute('role', 'row');
                for (let column = 0; column < 3; column++) {
                    const value = day(from + row * 3 + column, first.getUTCMonth(), 1);
                    const cell = button(classes.pick, yearName.format(value));
                    cell.setAttribute('role', 'gridcell');
                    cell.setAttribute('aria-selected', String(value.getUTCFullYear() === year));
                    cell.dataset.pick = iso(value);
                    cell.tabIndex = value.getUTCFullYear() === year ? 0 : -1;
                    if (value.getUTCFullYear() === today().getUTCFullYear()) cell.dataset.now = '';
                    if ((min && value.getUTCFullYear() < min.getUTCFullYear()) || (max && value.getUTCFullYear() > max.getUTCFullYear())) {
                        cell.disabled = true;
                    }
                    line.append(cell);
                }
                grid.append(line);
            }
            grid.addEventListener('click', event => {
                const cell = event.target.closest('[data-pick]');
                if (!cell || cell.disabled) return;
                state.view = read(cell.dataset.pick);
                state.mode = 'months';
                render();
                panel.querySelector('[data-pick][tabindex="0"]')?.focus();
            });
            grid.addEventListener('keydown', event => pickKeys(event, 3));
            return grid;
        }

        function pickKeys(event, columns) {
            const cells = [...event.currentTarget.querySelectorAll('[data-pick]')];
            const index = cells.indexOf(document.activeElement);
            const move = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns }[event.key];
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                switchMode('days', 0);
                return;
            }
            if (move === undefined || index < 0) return;
            event.preventDefault();
            const target = cells[Math.max(0, Math.min(cells.length - 1, index + move))];
            cells.forEach(cell => { cell.tabIndex = -1; });
            target.tabIndex = 0;
            target.focus();
        }

        function switchMode(mode, index) {
            if (index > 0) state.view = addMonths(state.view, index);
            state.mode = mode;
            render();
            if (mode === 'days') focusGrid();
            else panel.querySelector('[data-pick][tabindex="0"]')?.focus();
        }

        function page(months) {
            state.view = addMonths(state.view, months);
            if (state.mode === 'days') state.focus = clampFocus(addMonths(state.focus || state.view, months));
            const focusedArrow = document.activeElement?.getAttribute('aria-label');
            render();
            // Keep the focus on the arrow that was used.
            if (focusedArrow) {
                [...panel.querySelectorAll('button')].find(node => node.getAttribute('aria-label') === focusedArrow
                    && !node.classList.contains('invisible'))?.focus();
            }
        }

        const clampFocus = value => {
            const min = minOf();
            const max = maxOf();
            if (min && value < min) return min;
            if (max && value > max) return max;
            return value;
        };

        function focusGrid() {
            const target = iso(state.focus);
            const cells = [...panel.querySelectorAll('[data-date]')];
            const cell = cells.find(node => node.dataset.date === target && !node.disabled && !('out' in node.dataset))
                || cells.find(node => node.dataset.date === target && !node.disabled)
                || cells.find(node => !node.disabled && !('out' in node.dataset));
            cells.forEach(node => { node.tabIndex = -1; });
            if (cell) {
                cell.tabIndex = 0;
                cell.focus();
            }
        }

        function shown(value) {
            const first = state.view;
            const last = add(monthStart(addMonths(first, twoMonths() ? 2 : 1)), -1);
            return value >= first && value <= last;
        }

        function moveFocus(value, step) {
            let target = value;
            // Days that can't be chosen are skipped, up to a year away.
            for (let tries = 0; tries < 366 && !allowed(target); tries++) target = add(target, step);
            if (!allowed(target)) return;
            state.focus = target;
            if (!shown(target)) {
                state.view = target < state.view ? monthStart(target)
                    : monthStart(addMonths(monthStart(target), twoMonths() ? -1 : 0));
                render();
            }
            if (range && state.picking) {
                state.hover = target;
                paintBand();
            }
            focusGrid();
        }

        function keys(event) {
            const current = read(document.activeElement?.dataset?.date);
            if (!current) return;
            const weekday = (current.getUTCDay() - firstDay + 7) % 7;
            const rtl = getComputedStyle(panel).direction === 'rtl';
            const moves = {
                ArrowLeft: [rtl ? 1 : -1, rtl ? 1 : -1],
                ArrowRight: [rtl ? -1 : 1, rtl ? -1 : 1],
                ArrowUp: [-7, -1],
                ArrowDown: [7, 1],
                Home: [-weekday, -1],
                End: [6 - weekday, 1],
            };
            if (event.key in moves) {
                event.preventDefault();
                const [days, step] = moves[event.key];
                moveFocus(add(current, days), step);
            } else if (event.key === 'PageUp' || event.key === 'PageDown') {
                event.preventDefault();
                const months = (event.key === 'PageUp' ? -1 : 1) * (event.shiftKey ? 12 : 1);
                moveFocus(addMonths(current, months), months < 0 ? -1 : 1);
            } else if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                if (allowed(current)) pick(current);
            }
        }

        function pick(value) {
            state.focus = value;
            if (!range) {
                write(value);
                close();
                return;
            }
            if (!state.picking) {
                state.start = value;
                state.end = null;
                state.picking = true;
                state.hover = null;
            } else {
                // Picking an earlier day than the start swaps them.
                const [lo, hi] = value < state.start ? [value, state.start] : [state.start, value];
                state.start = lo;
                state.end = hi;
                state.picking = false;
            }
            if (!shown(value)) state.view = monthStart(value);
            render();
            focusGrid();
            updateSummary();
        }

        function open() {
            if (!toggle.disabled && !panel.matches(':popover-open')) panel.showPopover();
        }

        // The button toggles the panel itself (popovertarget), so a click on it while open closes it.
        function prepare() {
            commitTyped();
            const [start, end] = values();
            state.start = start;
            state.end = end;
            state.picking = false;
            state.hover = null;
            state.mode = 'days';
            const anchorDate = start || end || clampFocus(today());
            state.focus = clampFocus(anchorDate);
            state.view = monthStart(state.focus);
            if (twoMonths() && end && start && monthStart(end) > monthStart(start)) {
                // A range that ends in a later month shows the start's month and the next.
                state.view = monthStart(start);
            }
            render();
        }

        function close() {
            if (panel.matches(':popover-open')) panel.hidePopover();
        }

        function place() {
            if (matchMedia('(max-width: 39.999rem)').matches) {
                panel.style.left = '';
                panel.style.top = '';
                return;
            }
            const rect = field.getBoundingClientRect();
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const rtl = getComputedStyle(field).direction === 'rtl';
            const left = rtl ? rect.right - width : rect.left;
            panel.style.left = Math.max(8, Math.min(left, innerWidth - width - 8)) + 'px';
            const below = rect.bottom + 6;
            panel.style.top = (below + height <= innerHeight - 8 || rect.top - height - 6 < 8
                ? Math.max(8, Math.min(below, innerHeight - height - 8))
                : rect.top - height - 6) + 'px';
        }

        panel.addEventListener('beforetoggle', event => {
            if (event.newState !== 'open') return;
            if (toggle.disabled) {
                event.preventDefault();
                return;
            }
            prepare();
        });
        panel.addEventListener('toggle', event => {
            const opened = event.newState === 'open';
            if (opened) {
                place();
                focusGrid();
            }
            toggle.setAttribute('aria-expanded', String(opened));
            input.setAttribute('aria-expanded', String(opened));
            if (!opened && (panel.contains(document.activeElement) || document.activeElement === document.body)) {
                input.focus({ preventScroll: true });
            }
        });
        // Escape inside a month or year grid goes back to the days; elsewhere the popover closes itself.
        panel.addEventListener('keydown', event => {
            if (event.key === 'Escape' && state.mode !== 'days') {
                event.preventDefault();
                switchMode('days', 0);
            }
        });
        addEventListener('resize', () => {
            if (panel.matches(':popover-open')) {
                render();
                place();
            }
        });
        toggle.popoverTargetElement = panel;
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', panel.id);

        refresh();
        return { field, natives, error, panel };
    }

    function enhance(native) {
        if (enhanced.has(native) || native.type !== 'date' || native.dataset.datePicker === 'off'
            || native.closest('[data-date-picker-skip], template')) return;
        const control = native.closest('[data-ui-date-range-control]');
        if (control) {
            const pair = [...control.querySelectorAll('input[type="date"]')];
            if (pair.length !== 2 || pair.some(input => enhanced.has(input))) return;
            const owner = control.closest('[data-ui-date-range]');
            const label = owner ? document.getElementById(pair[0].id + '-label') : null;
            const picker = create(pair, true, label);
            pair.forEach(input => enhanced.set(input, picker));
            return;
        }
        enhanced.set(native, create([native], false));
    }

    // A native input some script moved out of its picker (ui-fields.js joining a pair later) gets a new one.
    function scan(root = document) {
        for (const native of root.querySelectorAll('input[type="date"]')) {
            const picker = enhanced.get(native);
            if (picker && !picker.field.contains(native)) {
                picker.natives.forEach(input => {
                    enhanced.delete(input);
                    input.classList.remove('sr-only');
                    input.removeAttribute('aria-hidden');
                    input.removeAttribute('tabindex');
                });
                picker.error.remove();
                picker.panel.remove();
                picker.field.remove();
            }
            enhance(native);
        }
    }

    scan();
    let queued = 0;
    new MutationObserver(() => {
        cancelAnimationFrame(queued);
        queued = requestAnimationFrame(() => scan());
    }).observe(document.body, { childList: true, subtree: true });
})();
