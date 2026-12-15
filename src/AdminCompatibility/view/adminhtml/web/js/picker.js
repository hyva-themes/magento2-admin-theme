/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    // From about ten options a select can be searched (design system Select / Searchable select).
    const searchThreshold = 9;
    // Choice chips only for short labels: longer ones read better in a list.
    const chipLabelLength = 18;
    const chipsLength = 48;
    const popover = window.matchMedia('(min-width: 48rem) and (pointer: fine)');

    function element(tag, className, text = '') {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;
        if (tag === 'button') {
            node.type = 'button';
        }
        return node;
    }

    // The icons are cloned from the shell's template; these utilities size and place each one.
    const iconClasses = {
        close: 'size-3.5 shrink-0',
        // The chevron turns over while its list is open.
        chevron: 'me-[.15rem] mb-[.2rem] size-[.4rem] shrink-0 rotate-45 text-muted [[aria-expanded=true]>&]:mt-[.2rem]'
            + ' [[aria-expanded=true]>&]:mb-0 [[aria-expanded=true]>&]:-rotate-135',
        selected: 'mb-[.15rem] h-[.65rem] w-[.35rem] shrink-0 rotate-45',
    };

    function icon(name) {
        const icon = document.querySelector('template[data-hyva-admin-picker-icons]')?.content
            .querySelector('[data-picker-icon="' + name + '"]')?.cloneNode(true);
        if (icon && iconClasses[name]) icon.classList.add(...iconClasses[name].split(' '));
        return icon ?? null;
    }

    // Watch a select's attributes, but call back only when one really changed: a form script that re-applies the
    // same disabled state to every field (config.js does on each keystroke) would otherwise rebuild every picker.
    function watchAttributes(target, attributeFilter, callback) {
        const observer = new MutationObserver(records => {
            if (records.some(({ attributeName, oldValue }) => target.getAttribute(attributeName) !== oldValue)) callback();
        });
        observer.observe(target, { attributes: true, attributeFilter, attributeOldValue: true });
        return observer;
    }

    // Value tokens a multiselect's field builds at most: more never fit on its one line.
    const maxTokens = 48;

    // Fit token fields in three passes (show, measure, apply), so a batch of them costs one layout, not one each.
    function fitTokens(fits) {
        fits.forEach(fit => fit.show());
        fits.map(fit => fit.measure()).forEach((shown, index) => fits[index].apply(shown));
    }

    // Pickers refreshed in one go (the page building them, a form script disabling fields) fit together once the
    // current script is done; a resize waits for the next frame.
    const fitQueue = new Set();
    let fitScheduled = false;
    function queueFit(fit, schedule = queueMicrotask) {
        fitQueue.add(fit);
        if (fitScheduled) return;
        fitScheduled = true;
        schedule(() => {
            fitScheduled = false;
            const fits = [...fitQueue];
            fitQueue.clear();
            fitTokens(fits);
        });
    }

    function isSelectable(option) {
        return !option.disabled && !(option.parentElement?.tagName === 'OPTGROUP' && option.parentElement.disabled);
    }

    // A stepped select (data-picker-steps="M" on the select, data-picker-step="N" on an option) shows N of M steps
    // as one filled block over N small steps, then the empty ones.
    function stepMeter(steps, option, fill) {
        if (!steps || !option || option.dataset.pickerStep === undefined) {
            return null;
        }
        const meter = element('span', 'inline-grid shrink-0 gap-0.5');
        meter.style.gridTemplateColumns = 'repeat(' + steps + ', 0.25rem)';
        meter.setAttribute('aria-hidden', 'true');
        meter.dataset.pickerMeter = '';
        const filled = Math.max(0, Math.min(steps, parseInt(option.dataset.pickerStep, 10) || 0));
        if (filled) {
            const block = element('span', 'h-2 rounded-[1px] ' + fill);
            block.style.gridColumn = 'span ' + filled;
            meter.append(block);
        }
        for (let step = filled; step < steps; step++) {
            meter.append(element('span', 'h-2 rounded-[1px] bg-muted-surface shadow-[inset_0_0_0_1px_var(--color-line)]'));
        }
        return meter;
    }

    class OptionsDialog {
        constructor(labels, classes) {
            this.classes = classes;
            this.labels = labels;
            // The column direction must not hang on [open]: the closing fade keeps the box displayed after `open` goes.
            // Anchored to its field (popover) it is the design system's listbox: no head, a 6px inset, the float
            // shadow (its own hairline, so no border), at least as wide as the field and up to 320px tall. As a sheet
            // on small or touch screens it keeps its head, whose close button is the only visible way out.
            this.dialog = element('dialog', classes.dialog);
            this.dialog.id = 'hyva-admin-picker';
            this.title = element('h2', 'min-w-0 text-sm font-semibold wrap-anywhere');
            this.title.id = 'hyva-admin-picker-title';
            this.dialog.setAttribute('aria-labelledby', this.title.id);
            this.icons = document.querySelector('template[data-hyva-admin-picker-icons]')?.content;
            const icon = this.icon('close');
            const close = icon ? element('button', classes.icon) : element('button', classes.quiet, labels.close);
            close.setAttribute('aria-label', labels.close);
            close.setAttribute('data-admin-tooltip', '');
            if (icon) close.append(icon);
            const header = element('header', 'flex shrink-0 items-center justify-between gap-3 border-b border-line'
                + ' bg-control-hover px-5 py-3');
            header.append(this.title, close);
            this.header = header;

            this.search = element('input', classes.input);
            this.search.type = 'search';
            this.search.placeholder = labels.search;
            this.search.setAttribute('aria-label', labels.search);
            this.search.autocomplete = 'off';
            this.searchArea = element('div', 'shrink-0 px-5 pt-4 pb-1 in-data-[mode=popover]:border-b'
                + ' in-data-[mode=popover]:border-line in-data-[mode=popover]:p-1.5');
            this.searchArea.append(this.search);
            // A plain list (anchored, no search, one choice: the design system's Select listbox) has no inset: the
            // options run edge to edge, the first and last taking the panel's corners (data-plain, see open()).
            this.list = element('div', 'grid min-h-0 grow content-start gap-px overflow-auto overscroll-contain px-4 pt-3 pb-4'
                + ' [scrollbar-width:thin] in-data-[mode=popover]:p-1.5 in-data-[mode=popover]:in-data-plain:p-0!');
            this.list.setAttribute('role', 'listbox');
            this.list.setAttribute('aria-labelledby', this.title.id);
            this.empty = element('p', classes.help + ' p-2', labels.empty);
            this.empty.setAttribute('role', 'status');

            // Several of many (design system Multi-select): All or only the Chosen ones, Select all (the matches
            // while searching) or Clear, a count and Done.
            this.views = element('div', classes.segments);
            this.views.setAttribute('role', 'radiogroup');
            this.views.setAttribute('aria-label', labels.show);
            this.viewButtons = ['all', 'chosen'].map(view => {
                const button = element('button', classes.segment, labels[view]);
                button.setAttribute('role', 'radio');
                button.dataset.view = view;
                button.addEventListener('click', () => this.setView(view));
                this.views.append(button);
                return button;
            });
            this.views.addEventListener('keydown', event => {
                if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].includes(event.key)) return;
                event.preventDefault();
                event.stopPropagation();
                this.setView(this.view === 'all' ? 'chosen' : 'all');
                this.viewButtons.find(button => button.dataset.view === this.view).focus();
            });
            this.searchArea.append(this.views);
            this.selectAll = element('button', classes.small);
            this.clear = element('button', classes.small, labels.clear);
            this.count = element('span', 'me-auto text-small text-muted tabular-nums');
            this.count.setAttribute('aria-live', 'polite');
            this.done = element('button', classes.primary, labels.done);
            const footer = element('footer', 'flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-line'
                + ' px-5 py-3 in-data-[mode=popover]:px-3 in-data-[mode=popover]:py-2');
            footer.append(this.count, this.selectAll, this.clear, this.done);
            this.footer = footer;
            this.dialog.append(header, this.searchArea, this.list, this.empty, footer);
            this.selectAll.addEventListener('click', () => this.setAll(true));
            this.clear.addEventListener('click', () => this.setAll(false));
            document.body.append(this.dialog);

            close.addEventListener('click', () => this.hide());
            this.done.addEventListener('click', () => this.hide());
            this.search.addEventListener('input', () => this.filter());
            this.dialog.addEventListener('keydown', event => this.navigate(event));
            this.dialog.addEventListener('close', () => this.closed());
            this.dialog.addEventListener('toggle', event => event.newState === 'closed' && this.closed());
            // Anchored to its field, the list is a manual popover, not a modal dialog: a modal makes the rest of the
            // page inert, which restyles every element of the page on each open and close. So the dialog's own ways
            // out are added here: Escape, a press outside it, and Tab leaving it.
            this.dialog.addEventListener('keydown', event => {
                // Tab closes the list and leaves the focus on its field, as Escape does (and as menus do).
                if ((event.key === 'Escape' || event.key === 'Tab') && this.anchored) {
                    event.preventDefault();
                    this.hide();
                }
            });
            // Once focus has left (hiding it sooner would pull the focus back to the field).
            this.dialog.addEventListener('focusout', ({ relatedTarget }) => {
                if (!this.anchored || this.hiding || !(relatedTarget instanceof Node) || this.dialog.contains(relatedTarget)) return;
                setTimeout(() => this.anchored && !this.dialog.contains(document.activeElement) && this.hide(false));
            });
            document.addEventListener('pointerdown', ({ target }) => {
                if (!this.anchored || !(target instanceof Node) || this.dialog.contains(target)) return;
                // A press on the field closes the list; the click that follows must not open it again.
                if (this.control.trigger.contains(target)) this.reopenBlocked = this.control;
                this.hide(false);
            }, true);
            this.dialog.addEventListener('click', event => {
                if (event.target !== this.dialog) {
                    return;
                }
                const rect = this.dialog.getBoundingClientRect();
                if (event.clientX < rect.left || event.clientX > rect.right
                    || event.clientY < rect.top || event.clientY > rect.bottom) {
                    this.hide();
                }
            });
            window.addEventListener('resize', () => {
                if (this.isOpen()) {
                    this.dialog.style.minHeight = '';
                    this.dialog.style.width = '';
                    this.position();
                }
            });
        }

        isOpen() {
            return this.dialog.open || this.dialog.matches(':popover-open');
        }

        // Close the list; focus goes back to the field unless it already moved on (a press or Tab elsewhere).
        hide(restoreFocus = true) {
            this.restoreFocus = restoreFocus;
            this.hiding = true;
            try {
                if (this.dialog.open) {
                    this.dialog.close();
                } else if (this.dialog.matches(':popover-open')) {
                    this.dialog.hidePopover();
                }
            } finally {
                this.hiding = false;
            }
        }

        closed() {
            if (!this.control) return;
            this.anchored = false;
            this.unfollow?.();
            this.unfollow = null;
            this.control.trigger.setAttribute('aria-expanded', 'false');
            if (this.restoreFocus !== false) this.control.trigger.focus({ preventScroll: true });
            this.restoreFocus = true;
            this.control = null;
        }

        open(control) {
            if (this.reopenBlocked === control) {
                this.reopenBlocked = null;
                return;
            }
            this.reopenBlocked = null;
            if (this.isOpen() || this.control) {
                return;
            }

            this.control = control;
            // While a modal dialog is open the rest of the page is inert, so a list anchored to a field in that dialog
            // would show above it but take no press or focus. Such a list opens from inside the dialog instead.
            const host = control.trigger.closest('dialog:modal') ?? document.body;
            if (this.dialog.parentElement !== host) host.append(this.dialog);
            this.title.textContent = control.label;
            this.search.value = '';
            const many = [...control.select.options].filter(isSelectable).length > searchThreshold;
            this.search.hidden = !many;
            this.views.hidden = !control.select.multiple;
            this.searchArea.hidden = !many && !control.select.multiple;
            this.dialog.toggleAttribute('data-plain', this.searchArea.hidden);
            this.searchArea.classList.toggle('grid', control.select.multiple);
            this.searchArea.classList.toggle('gap-1.5', control.select.multiple);
            this.footer.hidden = !control.select.multiple;
            this.view = 'all';
            this.list.setAttribute('aria-multiselectable', String(control.select.multiple));
            this.list.replaceChildren();
            this.rows = [];
            this.groups = [];
            this.active = null;
            for (const node of control.select.children) {
                if (node.tagName === 'OPTGROUP') {
                    const group = element('div', 'grid gap-px');
                    group.setAttribute('role', 'group');
                    group.setAttribute('aria-label', node.label);
                    const heading = element('div', 'px-2 pt-2 pb-1 text-caption font-medium text-muted wrap-anywhere'
                        + ' in-data-[mode=popover]:in-data-plain:px-3', node.label);
                    heading.setAttribute('aria-hidden', 'true');
                    group.append(heading);
                    const rows = [...node.children].filter(child => child.tagName === 'OPTION')
                        .map(option => this.addOption(option, group, node.label));
                    this.groups.push({ group, rows });
                    this.list.append(group);
                } else if (node.tagName === 'OPTION') {
                    this.addOption(node, this.list);
                }
            }

            this.list.scrollTop = 0;
            this.typed = '';
            this.dialog.style.minHeight = '';
            this.dialog.style.width = '';
            this.filter();
            this.position();
            if (this.dialog.dataset.mode === 'popover') {
                this.dialog.popover = 'manual';
                this.dialog.showPopover();
                this.anchored = true;
                // It stays by its field while the page scrolls.
                this.unfollow = window.hyvaAdminUtils?.follow(() => this.isOpen() && this.control && this.position());
            } else {
                this.dialog.removeAttribute('popover');
                this.dialog.showModal();
            }
            this.position();
            // Filtering hides rows; holding the opening size keeps the box (and a picker above its field) still.
            this.dialog.style.minHeight = this.dialog.offsetHeight + 'px';
            if (this.dialog.dataset.mode === 'popover') {
                // offsetWidth rounds down, which would wrap the longest option.
                this.dialog.style.width = Math.ceil(this.dialog.getBoundingClientRect().width) + 'px';
            }
            control.trigger.setAttribute('aria-expanded', 'true');
            if (!this.search.hidden && popover.matches) {
                this.search.focus();
            } else if (this.active) {
                this.active.focus();
            }
        }

        icon(name) {
            const icon = this.icons?.querySelector('[data-picker-icon="' + name + '"]')?.cloneNode(true);
            icon?.classList.add(...iconClasses[name].split(' '));
            return icon;
        }

        // The design system's option row: 36px (44px on touch), 8px in, radius-tile; the check column first, the
        // name, then an optional short value (data-picker-meta) and, in a stepped select, its meter. The selected
        // option has the check and medium weight; the row under the pointer or the keyboard takes bg-muted.
        addOption(option, container, groupLabel = '') {
            const button = element('button', 'group flex min-h-(--size-control) w-full cursor-pointer items-center gap-2'
                + ' rounded-tile px-2 py-1.5 text-start font-normal wrap-anywhere text-ink focus-visible:-outline-offset-2'
                + ' in-data-[mode=popover]:in-data-plain:rounded-none in-data-[mode=popover]:in-data-plain:px-3'
                + ' in-data-[mode=popover]:in-data-plain:first:rounded-t-panel'
                + ' in-data-[mode=popover]:in-data-plain:last:rounded-b-panel'
                + ' focus-visible:bg-muted-surface enabled:hover:bg-muted-surface disabled:cursor-default'
                + ' disabled:text-disabled aria-selected:font-medium');
            // Several of many: a checkbox in the check column (white with a hairline, the action colour when on).
            const check = element('span', this.control.select.multiple
                ? 'grid size-4 shrink-0 place-items-center rounded-check bg-surface text-accent-ink'
                    + ' shadow-[inset_0_0_0_1px_var(--color-line-strong)] group-aria-selected:bg-action'
                    + ' group-aria-selected:shadow-none [&>*]:invisible group-aria-selected:[&>*]:visible'
                : 'invisible grid size-4 shrink-0 place-items-center text-accent-strong group-aria-selected:visible');
            check.setAttribute('aria-hidden', 'true');
            const icon = this.icon('selected');
            if (icon) check.append(icon);
            button.append(check, element('span', 'min-w-0 flex-auto', option.label));
            const meta = option.dataset.pickerMeta;
            if (meta) {
                button.append(element('span', 'sr-only', ', '),
                    element('span', 'shrink-0 text-small font-normal text-muted tabular-nums', meta));
            }
            const meter = stepMeter(this.control.steps, option, 'bg-muted group-aria-selected:bg-accent');
            if (meter) button.append(meter);
            button.setAttribute('role', 'option');
            button.setAttribute('aria-selected', String(option.selected));
            button.disabled = !isSelectable(option);
            button.tabIndex = -1;
            if (option.title) {
                button.title = option.title;
            }
            button.addEventListener('click', () => {
                this.control.choose(option);
                if (this.control.select.multiple) {
                    this.setActive(button);
                    this.refreshSelection();
                } else {
                    this.hide();
                }
            });
            container.append(button);
            const row = { option, button, search: (groupLabel + ' ' + option.label).toLocaleLowerCase() };
            this.rows.push(row);
            return row;
        }

        filter() {
            const query = this.search.hidden ? '' : this.search.value.trim().toLocaleLowerCase();
            const chosen = this.view === 'chosen';
            for (const row of this.rows) {
                row.button.hidden = !row.search.includes(query) || (chosen && !row.option.selected);
            }
            for (const { group, rows } of this.groups) {
                group.hidden = rows.every(row => row.button.hidden);
            }
            this.available = this.rows.filter(({ button }) => !button.hidden && !button.disabled);
            this.empty.hidden = this.available.length > 0;
            this.setActive((this.available.find(({ option }) => option.selected) ?? this.available[0])?.button);
            this.refreshSelection();
        }

        setView(view) {
            this.view = view;
            this.filter();
        }

        // Select all takes the rows shown (the matches while searching); Clear empties what is shown.
        setAll(on) {
            const rows = this.available.filter(({ option }) => option.selected !== on);
            if (!rows.length || this.control.select.disabled) return;
            rows.forEach(({ option }) => { option.selected = on; });
            this.control.select.dispatchEvent(new Event('input', { bubbles: true }));
            this.control.select.dispatchEvent(new Event('change', { bubbles: true }));
            this.control.refresh();
            if (this.view === 'chosen') this.filter();
            else this.refreshSelection();
        }

        refreshSelection() {
            for (const { option, button } of this.rows || []) {
                button.setAttribute('aria-selected', String(option.selected));
            }
            if (!this.control?.select.multiple) return;
            const selectable = this.rows.filter(({ option }) => isSelectable(option));
            const chosen = selectable.filter(({ option }) => option.selected).length;
            this.count.textContent = this.labels.count.replace('%1', chosen).replace('%2', selectable.length);
            const query = !this.search.hidden && this.search.value.trim();
            this.selectAll.textContent = query
                ? this.labels.selectMatches.replace('%1', this.available.length) : this.labels.selectAll;
            this.selectAll.disabled = this.available.every(({ option }) => option.selected);
            this.clear.disabled = this.available.every(({ option }) => !option.selected);
            for (const button of this.viewButtons) {
                const on = button.dataset.view === this.view;
                button.setAttribute('aria-checked', String(on));
                button.tabIndex = on ? 0 : -1;
            }
        }

        setActive(button) {
            if (this.active) {
                this.active.tabIndex = -1;
            }
            this.active = button;
            if (button) {
                button.tabIndex = 0;
            }
        }

        navigate(event) {
            if (event.target !== this.search && !this.list.contains(event.target)) {
                return;
            }
            if (!this.available.length) {
                return;
            }
            if (event.target === this.search && event.key === 'Enter') {
                event.preventDefault();
                this.active.click();
                return;
            }
            const index = this.available.findIndex(({ button }) => button === event.target);
            let next;
            switch (event.key) {
                case 'ArrowDown':
                    next = Math.min(this.available.length - 1, index + 1);
                    break;
                case 'ArrowUp':
                    next = index < 0 ? this.available.length - 1 : Math.max(0, index - 1);
                    break;
                case 'Home':
                case 'End':
                    if (event.target === this.search) {
                        return;
                    }
                    next = event.key === 'Home' ? 0 : this.available.length - 1;
                    break;
                case ' ':
                    if (event.target === this.search || !this.typed) return;
                    // While typing a name, a space belongs to it.
                    next = this.jump(event.key, index);
                    break;
                default:
                    if (event.target === this.search || event.key.length !== 1 || event.ctrlKey || event.metaKey
                        || event.altKey) {
                        return;
                    }
                    next = this.jump(event.key, index);
            }
            if (next < 0) return;
            event.preventDefault();
            this.setActive(this.available[next].button);
            this.active.focus();
        }

        // Type-to-jump: the next option whose name starts with what was typed in the last half second.
        jump(key, index) {
            clearTimeout(this.typing);
            this.typing = setTimeout(() => { this.typed = ''; }, 500);
            const repeat = this.typed === key;
            this.typed = repeat ? key : this.typed + key.toLocaleLowerCase();
            const query = repeat ? key.toLocaleLowerCase() : this.typed;
            const count = this.available.length;
            const start = repeat || this.typed.length === 1 ? index + 1 : Math.max(0, index);
            for (let step = 0; step < count; step++) {
                const candidate = (start + step) % count;
                if (this.available[candidate].option.label.trim().toLocaleLowerCase().startsWith(query)) return candidate;
            }
            return -1;
        }

        position() {
            // A short plain list stays anchored to its field on phones too (design system Select: only more than
            // about eight options open as a bottom drawer there), so it never grows a head.
            const short = this.searchArea.hidden && this.rows.filter(row => !row.option.disabled).length <= 8;
            const mode = popover.matches || short ? 'popover' : 'sheet';
            this.dialog.dataset.mode = mode;
            this.header.hidden = mode === 'popover';
            if (mode !== 'popover') {
                return;
            }
            const trigger = this.control.trigger;
            const rect = trigger.getBoundingClientRect();
            const margin = 12;
            const viewport = document.documentElement;
            // At least the field's width (a search field needs a little more); the options may make it wider.
            const least = Math.min(viewport.clientWidth - margin * 2,
                Math.max(rect.width, this.search.hidden ? 0 : 264, this.footer.hidden ? 0 : 320));
            this.dialog.style.setProperty('--picker-width', least + 'px');
            const width = Math.max(least, this.isOpen() ? this.dialog.getBoundingClientRect().width : 0);
            const rtl = getComputedStyle(trigger).direction === 'rtl';
            const left = Math.min(viewport.clientWidth - width - margin, Math.max(margin, rtl ? rect.right - width : rect.left));
            const below = viewport.clientHeight - rect.bottom - margin;
            const above = rect.top - margin;
            const openDown = below >= 264 || below >= above;
            const gap = 6;
            const top = Math.max(margin, rect.bottom + gap);
            const bottom = Math.max(margin, viewport.clientHeight - rect.top + gap);

            this.dialog.dataset.side = openDown ? 'bottom' : 'top';
            this.dialog.style.setProperty('--picker-left', left + 'px');
            this.dialog.style.setProperty('--picker-edge', (openDown ? top : bottom) + 'px');
            this.dialog.style.setProperty('--picker-height', Math.max(88, (openDown ? below : above) - gap) + 'px');
        }
    }

    let selectId = 0;

    class SelectControl {
        constructor(select, dialog, labels) {
            // The trigger, value, error and label ids are built from the select's own: one without an id (the category
            // Products section's search field and membership selects) gets its own, so two of them never share ids.
            select.id ||= 'hyva-admin-picker-' + (++selectId);
            this.select = select;
            this.dialog = dialog;
            this.labels = labels;
            this.switch = select.hasAttribute('data-config-yesno');
            // A multiselect can show its choices as chips (product categories, as in the design).
            this.chips = select.multiple && select.hasAttribute('data-config-chips');
            this.steps = !select.multiple && !this.switch ? Math.max(0, parseInt(select.dataset.pickerSteps, 10) || 0) : 0;
            // data-picker-empty-choice: the empty option is a chip of its own (""), or it is left out and the chip
            // of the value named shows as chosen while the select is empty (Magento reads the two alike).
            const emptyChoice = select.multiple ? undefined : select.dataset.pickerEmptyChoice;
            this.emptyAs = emptyChoice || '';
            const options = [...select.options].filter(option => !(this.emptyAs && option.value === ''));
            // Two to five short choices show as choice chips: one of them for a select, any of them (toggles) for a
            // multiselect. Longer labels keep the select (Adaptive selection controls); chips wrap when narrow.
            const short = options.every(option => option.label.trim().length <= chipLabelLength)
                && options.reduce((total, option) => total + option.label.trim().length, 0) <= chipsLength;
            const inlineChoices = !this.switch && !this.steps && select.hasAttribute('data-config-choices')
                && options.length >= 2 && options.length <= 5 && short
                && (!this.emptyAs || options.some(option => option.value === this.emptyAs))
                && options.every(option => option.parentElement === select
                    && (option.value || emptyChoice !== undefined) && isSelectable(option));
            const inline = select.classList.contains('ha-input-inline');
            // The page may print the chips already (PickerConfig::choices()), inside the wrapper: then this only
            // attaches to them. Chips that do not match the options (or no chips due) give way to built ones.
            // A Yes/No select's switch is printed the same way (data-picker-switch).
            const printed = select.parentElement?.matches('[data-picker-field]')
                && select.nextElementSibling?.matches('[data-picker-choices], [data-picker-switch]') ? select.nextElementSibling : null;
            const printedSwitch = printed?.matches('[data-picker-switch]') ? printed : null;
            const printedButtons = printed && !printedSwitch ? [...printed.children].filter(child => child.tagName === 'BUTTON') : [];
            const adopt = printedSwitch ? this.switch && Boolean(printedSwitch.querySelector('#' + CSS.escape(select.id + '-picker-value')))
                : Boolean(printed) && inlineChoices && printedButtons.length === options.length
                    && printedButtons.every((button, index) => button.dataset.pickerChoice === options[index].value);
            if (printed && !adopt) {
                if (printed.nextElementSibling?.id === select.id + '-picker-error') printed.nextElementSibling.remove();
                printed.remove();
            }
            const wrapper = adopt ? select.parentElement : element('div', dialog.classes[inline ? 'fieldInline' : 'field']);
            this.wrapper = wrapper;
            this.trigger = adopt ? printed : inlineChoices ? element('div', dialog.classes.chips) : element('button',
                this.switch ? dialog.classes.switchTrigger
                    : dialog.classes.trigger + ' ' + dialog.classes[inline ? 'inline' : 'input']);
            this.trigger.id = select.id + '-trigger';
            // A multiselect shows what is chosen as value tokens on one line, then "+n" (design system Multi-select).
            this.tokens = select.multiple && !inlineChoices;
            this.value = adopt && this.switch ? printedSwitch.querySelector('#' + CSS.escape(select.id + '-picker-value'))
                : element('span', this.chips ? 'flex min-w-0 flex-wrap gap-1.5'
                    : (this.tokens ? 'flex min-w-0 flex-1 items-center gap-1 overflow-hidden' : 'min-w-0 truncate'));
            if (this.chips) this.trigger.classList.add('h-auto', 'min-h-(--size-control)', 'py-1.5');
            // Tokens sit inside the field's own height, so choosing the first value does not make the field taller.
            if (this.tokens && !this.chips) this.trigger.classList.add('ps-1.5', 'py-0', 'h-(--size-field)');
            this.value.id = select.id + '-picker-value';
            this.error = adopt && printed.nextElementSibling?.id === select.id + '-picker-error'
                ? printed.nextElementSibling : element('span', dialog.classes.error + ' mt-1');
            this.error.id = select.id + '-picker-error';

            const fieldLabels = [...select.labels];
            this.fieldLabels = fieldLabels;
            // A label that wraps its select would read out every option: take only the label's own words.
            const ownText = label => {
                const copy = label.cloneNode(true);
                copy.querySelectorAll('select, button, .ha-picker').forEach(node => node.remove());
                return copy.textContent.replace(/\s+/g, ' ').trim();
            };
            this.label = (fieldLabels[0] && ownText(fieldLabels[0])) || labels.choose;
            for (const [index, label] of fieldLabels.entries()) {
                label.id ||= select.id + '-picker-label-' + index;
                label.htmlFor = inlineChoices ? select.id : this.trigger.id;
            }
            const references = fieldLabels.map(label => label.id);
            if (this.switch) {
                this.trigger.setAttribute('role', 'switch');
                this.value.setAttribute('aria-hidden', 'true');
                if (!adopt) {
                    const track = element('span', dialog.classes.track);
                    track.setAttribute('aria-hidden', 'true');
                    this.trigger.append(track);
                }
            } else if (inlineChoices) {
                this.trigger.setAttribute('role', select.multiple ? 'group' : 'radiogroup');
                this.choices = options.map((option, index) => {
                    const button = adopt ? printedButtons[index] : element('button', dialog.classes.chip, option.label);
                    if (!select.multiple) button.setAttribute('role', 'radio');
                    button.addEventListener('click', () => this.choose(option));
                    if (!adopt) this.trigger.append(button);

                    return { option, button };
                });
                if (!select.multiple) this.trigger.addEventListener('keydown', event => this.navigateChoices(event));
            } else {
                this.trigger.setAttribute('aria-haspopup', 'dialog');
                this.trigger.setAttribute('aria-controls', dialog.dialog.id);
                this.trigger.setAttribute('aria-expanded', 'false');
                references.push(this.value.id);
            }
            if (references.length) {
                this.trigger.setAttribute('aria-labelledby', references.join(' '));
            } else {
                this.trigger.setAttribute('aria-label', this.label);
            }
            if (!inlineChoices && !adopt) this.trigger.append(this.value);
            if (!inlineChoices && !this.switch) {
                const chevron = dialog.icon('chevron');
                if (chevron) this.trigger.append(chevron);
            }
            if (!adopt) {
                select.before(wrapper);
                wrapper.append(select, this.trigger, this.error);
            } else if (!this.error.isConnected) {
                this.trigger.after(this.error);
            }
            select.classList.add('ha-picker-source');
            select.tabIndex = -1;
            select.setAttribute('aria-hidden', 'true');

            if (!inlineChoices) this.trigger.addEventListener('click', () => {
                if (this.switch) {
                    const value = select.value === '1' ? '0' : '1';
                    this.choose([...select.options].find(option => option.value === value));
                } else {
                    dialog.open(this);
                }
            });
            select.addEventListener('change', () => this.refresh());
            select.addEventListener('invalid', () => {
                select.setAttribute('aria-invalid', 'true');
                this.refresh();
            });
            select.addEventListener('focus', () => (this.choices?.find(({ button }) => button.tabIndex === 0)?.button
                ?? this.trigger).focus());
            this.events = new AbortController();
            select.form?.addEventListener('reset', () => requestAnimationFrame(() => this.refresh()), {
                signal: this.events.signal,
            });
            this.observer = watchAttributes(select, ['disabled', 'aria-invalid'], () => this.refresh());
            if (this.tokens && typeof ResizeObserver !== 'undefined') {
                this.resized = new ResizeObserver(() => this.tokenFit && queueFit(this.tokenFit, requestAnimationFrame));
                this.resized.observe(this.trigger);
            }

            this.refresh();
        }

        destroy() {
            this.observer.disconnect();
            this.resized?.disconnect();
            this.events.abort();
            if (this.dialog.control === this && this.dialog.isOpen()) {
                this.dialog.hide(false);
            }
        }

        replace(replacement) {
            this.destroy();
            for (const label of this.fieldLabels) {
                label.htmlFor = replacement.id;
            }
            if (this.wrapper.contains(replacement)) {
                this.wrapper.before(replacement);
            }
            this.wrapper.remove();
        }

        // Whether a chip shows as chosen: its option is selected, or the select is empty and stands for it.
        isChosen(option) {
            return option.selected || (this.emptyAs !== '' && option.value === this.emptyAs && this.select.value === '');
        }

        choose(option) {
            if (this.select.disabled || !option || !isSelectable(option) || (!this.select.multiple && this.isChosen(option))) {
                return;
            }
            option.selected = !option.selected;
            this.select.dispatchEvent(new Event('change', { bubbles: true }));
            this.refresh();
        }

        navigateChoices(event) {
            const index = this.choices.findIndex(({ button }) => button === event.target);
            const direction = this.trigger.matches(':dir(rtl)') ? -1 : 1;
            const offsets = { ArrowDown: 1, ArrowUp: -1, ArrowLeft: -direction, ArrowRight: direction };
            if (index < 0 || !Object.hasOwn(offsets, event.key)) return;
            const count = this.choices.length;
            const { option, button } = this.choices[(index + offsets[event.key] + count) % count];
            event.preventDefault();
            this.choose(option);
            button.focus();
        }

        refresh() {
            const labels = [...this.select.selectedOptions].map(option => option.label);
            if (this.steps) {
                this.refreshSteps();
            } else if (this.chips && labels.length) {
                this.value.replaceChildren(...labels.map(label => element('span',
                    'max-w-full truncate rounded-pill border border-line-strong bg-surface px-2 py-0.5 text-caption font-medium'
                        + ' text-ink', label)));
            } else if (this.tokens && labels.length) {
                this.showTokens(labels);
            } else {
                this.value.textContent = labels.join(', ') || (this.select.multiple ? this.labels.none : this.labels.choose);
            }
            if (this.choices) {
                for (const [index, { option, button }] of this.choices.entries()) {
                    // A script may rename an option (category permissions' "Use parent (Allow)"); the chip follows.
                    if (button.textContent !== option.label) button.textContent = option.label;
                    button.disabled = this.select.disabled || !isSelectable(option);
                    if (this.select.multiple) {
                        // Toggles: each is its own stop in the tab order and says whether it is on.
                        button.setAttribute('aria-pressed', String(option.selected));
                        button.tabIndex = 0;
                    } else {
                        const chosen = this.isChosen(option);
                        const none = !this.choices.some(choice => this.isChosen(choice.option));
                        button.setAttribute('aria-checked', String(chosen));
                        button.tabIndex = chosen || (none && index === 0) ? 0 : -1;
                    }
                }
            } else {
                this.trigger.disabled = this.select.disabled;
            }
            if (this.switch) {
                this.trigger.setAttribute('aria-checked', String(this.select.value === '1'));
            }

            const invalid = !this.select.disabled && this.select.getAttribute('aria-invalid') === 'true'
                && !this.select.validity.valid;
            const description = this.select.getAttribute('aria-describedby') || '';
            this.trigger.setAttribute('aria-invalid', String(invalid));
            this.trigger.setAttribute('aria-describedby', invalid ? (description + ' ' + this.error.id).trim() : description);
            this.error.hidden = !invalid;
            this.error.textContent = invalid ? this.select.validationMessage : '';
        }

        // Tokens that fit on the field's line, then "+n" for the rest; the full list is one click away. The labels
        // stay readable as one sentence for assistive technology. A line holds a few dozen tokens at most, so only
        // those are built, however many options are chosen (Allow Countries can hold hundreds).
        showTokens(labels) {
            const tokens = labels.slice(0, maxTokens).map(label => element('span', this.dialog.classes.token, label));
            const more = element('span', this.dialog.classes.tokenMore);
            const spoken = element('span', 'sr-only', labels.join(', '));
            tokens.forEach(token => token.setAttribute('aria-hidden', 'true'));
            more.setAttribute('aria-hidden', 'true');
            this.value.replaceChildren(spoken, ...tokens, more);
            const total = labels.length;
            // Fitting is three steps, so that the pickers of a page read their sizes in one layout (fitTokens):
            // show every token and the widest "+n", read where the tokens end, then hide what does not fit.
            const fit = {
                show: () => {
                    tokens.forEach(token => { token.hidden = false; });
                    more.textContent = '+' + (total - 1);
                    more.hidden = total === 1;
                },
                measure: () => {
                    // A refresh since this fit was queued has replaced its tokens.
                    const room = more.isConnected ? this.value.clientWidth : 0;
                    if (!room) return null;
                    const style = getComputedStyle(this.value);
                    const box = this.value.getBoundingClientRect();
                    const ends = tokens.map(token => {
                        const rect = token.getBoundingClientRect();
                        return style.direction === 'rtl' ? box.right - rect.left : rect.right - box.left;
                    });
                    if (total === tokens.length && ends.at(-1) <= room) return total;
                    const reserve = more.getBoundingClientRect().width + (parseFloat(style.columnGap) || 0);
                    const fitting = ends.filter(end => end + reserve <= room).length;
                    return Math.max(1, Math.min(fitting, tokens.length, total - 1));
                },
                apply: shown => {
                    if (shown === null) return;
                    tokens.forEach((token, index) => { token.hidden = index >= shown; });
                    more.textContent = '+' + (total - shown);
                    more.hidden = shown >= total;
                },
            };
            this.tokenFit = fit;
            queueFit(fit);
        }

        // The field shows the option's short value (data-picker-meta) and its meter before the chevron; the name
        // stays in the accessible value.
        refreshSteps() {
            const option = this.select.selectedOptions[0];
            const meta = option?.dataset.pickerMeta;
            if (meta) {
                this.value.replaceChildren(element('span', 'sr-only', option.label + ', '),
                    element('span', 'tabular-nums', meta));
            } else {
                this.value.textContent = option?.label ?? this.labels.choose;
            }
            this.trigger.querySelector(':scope > [data-picker-meter]')?.remove();
            const meter = stepMeter(this.steps, option, 'bg-hint');
            if (meter) {
                meter.classList.add('ms-auto');
                this.value.after(meter);
            }
        }
    }

    // Default choice (design system DefaultChoice, record inputs I-09): a field-like button that opens a popover
    // with a toggle per option. A select carries data-picker-toggles (FieldPresentationInterface) in one of two shapes:
    // - `values`: a single select whose options are combinations of the `rows` (product Visibility: Catalog, Search);
    //   the toggles pick the option with exactly the switched-on rows.
    // - `default`: a multiselect whose options are the rows, plus the name of a select in the same form that holds the
    //   default (a star per row; the default stays on and at least one row stays on). The default's field is hidden
    //   and its "Use Config Settings" follows the multiselect's; without that select, or when the two inherit
    //   differently, both fields keep their own controls.
    // The selects stay the posted fields; the toggles have no names and live outside the form.
    let togglesId = 0;
    class TogglesControl {
        static prepare(select) {
            const config = window.hyvaAdminUtils.json(select, 'pickerToggles');
            if (!config) return null;
            const options = [...select.options];
            if (config.values && !select.multiple) {
                const known = Object.keys(config.values);
                const keys = new Set((config.rows || []).map(row => row.key));
                return options.length === known.length && options.every(option => known.includes(option.value))
                    && known.every(value => config.values[value].every(key => keys.has(key))) ? { config } : null;
            }
            if (!config.default || !select.multiple || !select.form) {
                return null;
            }
            const preferred = select.form.elements.namedItem(config.default);
            const values = new Set(options.map(option => option.value));
            if (!(preferred instanceof HTMLSelectElement) || preferred.multiple
                || ![...preferred.options].every(option => option.value === '' || values.has(option.value))) {
                return null;
            }
            const flag = name => [...select.form.querySelectorAll('input[type="checkbox"]')]
                .find(input => input.name === 'use_config[' + name + ']') ?? null;
            const flags = [flag(select.name.replace(/\[\]$/, '')), flag(preferred.name)];
            return Boolean(flags[0]) === Boolean(flags[1]) && flags[0]?.checked === flags[1]?.checked
                ? { config, preferred, flags } : null;
        }

        constructor(select, labels, classes, prepared) {
            this.select = select;
            this.labels = labels;
            this.config = prepared.config;
            this.preferred = prepared.preferred ?? null;
            this.flags = prepared.flags ?? [];
            this.events = new AbortController();
            const signal = this.events.signal;
            const id = 'hyva-admin-toggles-' + (++togglesId);

            this.wrapper = element('div', classes.field);
            this.trigger = element('button', classes.trigger + ' ' + classes.input);
            this.trigger.id = (select.id || id) + '-trigger';
            this.value = element('span', 'min-w-0 flex-1 truncate');
            this.value.id = this.trigger.id + '-value';
            this.first = element('span', 'shrink-0 text-small text-muted');
            this.trigger.append(this.value, this.first);
            const chevron = icon('chevron');
            if (chevron) this.trigger.append(chevron);
            this.fieldLabels = [...select.labels];
            for (const [index, label] of this.fieldLabels.entries()) {
                label.id ||= this.trigger.id + '-label-' + index;
                label.htmlFor = this.trigger.id;
            }
            const references = this.fieldLabels.map(label => label.id);
            this.trigger.setAttribute('aria-labelledby', [...references, this.value.id].join(' '));
            this.trigger.setAttribute('aria-haspopup', 'dialog');
            this.trigger.setAttribute('aria-expanded', 'false');

            this.panel = element('div', 'ha-pop fixed inset-auto m-0 w-90 max-w-[calc(100vw-1.5rem)]'
                + ' max-h-[calc(100dvh-1.5rem)] overflow-auto overscroll-contain rounded-panel bg-surface p-1.5 text-ink'
                + ' shadow-(--shadow-float)');
            this.panel.id = id;
            this.panel.popover = 'auto';
            this.panel.setAttribute('role', 'dialog');
            this.trigger.setAttribute('aria-controls', id);
            this.trigger.popoverTargetElement = this.panel;
            const head = element('div', 'mb-1.5 -mx-1.5 -mt-1.5 flex min-h-12 items-center justify-between gap-3'
                + ' border-b border-line ps-4 pe-3');
            const title = element('b', 'text-body font-semibold', this.config.heading || select.labels[0]?.textContent.trim()
                || labels.choose);
            title.id = id + '-title';
            this.panel.setAttribute('aria-labelledby', title.id);
            this.count = element('span', 'text-small text-muted tabular-nums');
            head.append(title, this.count);
            const rows = element('div', 'grid');
            this.rows = this.rowData().map((data, index) => {
                const row = element('div', this.preferred
                    ? 'grid grid-cols-[minmax(0,1fr)_auto_auto] items-start gap-3 p-2.5 [&+&]:border-t [&+&]:border-line'
                    : 'grid grid-cols-[minmax(0,1fr)_auto] items-start gap-3 p-2.5 [&+&]:border-t [&+&]:border-line');
                // A locked toggle (the default, the last one on) stays focusable and says so (aria-readonly).
                const toggle = element('input', classes.switch + ' mt-0.5 aria-readonly:cursor-not-allowed'
                    + ' aria-readonly:opacity-55');
                toggle.type = 'checkbox';
                toggle.setAttribute('role', 'switch');
                toggle.id = id + '-' + index;
                const text = element('label', 'grid min-w-0 cursor-pointer gap-0.5 text-start');
                text.htmlFor = toggle.id;
                const name = element('span', 'text-body font-medium wrap-anywhere text-ink', data.label);
                text.append(name);
                if (data.description) {
                    text.append(element('span', 'text-caption text-muted', data.description));
                }
                row.append(text);
                let star = null;
                if (this.preferred) {
                    star = element('button', 'grid size-6 cursor-pointer place-items-center rounded-control-sm text-hint'
                        + ' hover:bg-control-hover hover:text-secondary aria-pressed:cursor-default aria-pressed:text-accent-strong'
                        + ' aria-pressed:hover:bg-transparent');
                    star.setAttribute('data-admin-tooltip', '');
                    const glyph = icon('star');
                    if (glyph) {
                        glyph.classList.add('size-4', '[[aria-pressed=true]>&]:fill-current');
                        star.append(glyph);
                    }
                    star.addEventListener('click', () => this.choosePreferred(data.key), { signal });
                    row.append(star);
                }
                row.append(toggle);
                toggle.addEventListener('click', event => {
                    if (toggle.getAttribute('aria-readonly') === 'true') event.preventDefault();
                }, { signal });
                toggle.addEventListener('change', () => this.toggle(data.key, toggle.checked), { signal });
                rows.append(row);
                return { ...data, toggle, name, star };
            });
            const note = element('p', 'mt-1 mb-0 flex items-center gap-1.5 border-t border-line px-2.5 pt-2 pb-1 text-caption'
                + ' text-muted', '');
            const noteIcon = icon(this.preferred ? 'star' : 'info');
            if (noteIcon) {
                noteIcon.classList.add('size-3.5', 'flex-none');
                if (this.preferred) noteIcon.classList.add('fill-current', 'text-accent-strong');
                note.append(noteIcon);
            }
            note.append(document.createTextNode(this.config.note || ''));
            this.panel.append(head, rows);
            if (this.config.note) this.panel.append(note);
            document.body.append(this.panel);

            select.before(this.wrapper);
            this.wrapper.append(select, this.trigger);
            select.classList.add('ha-picker-source');
            select.tabIndex = -1;
            select.setAttribute('aria-hidden', 'true');
            if (this.preferred) {
                this.preferredField = this.preferred.closest('[data-scope-field]');
                if (this.preferredField) this.preferredField.hidden = true;
                this.preferred.addEventListener('change', () => this.refresh(), { signal });
                // One "Use Config Settings" for both: the default's follows the list's.
                this.flags[0]?.addEventListener('change', () => {
                    if (this.flags[1] && this.flags[1].checked !== this.flags[0].checked) this.flags[1].click();
                }, { signal });
            }

            // Closing from inside (Escape, a click on the field) puts focus back on the field.
            this.panel.addEventListener('beforetoggle', event => {
                this.refocus = event.newState === 'closed' && this.panel.contains(document.activeElement);
            }, { signal });
            this.panel.addEventListener('toggle', event => {
                const open = event.newState === 'open';
                this.trigger.setAttribute('aria-expanded', String(open));
                const focus = document.activeElement;
                if (!open && this.refocus && (!focus || focus === document.body || this.panel.contains(focus))) {
                    this.trigger.focus({ preventScroll: true });
                }
                if (open) {
                    this.refresh();
                    this.position();
                    this.rows.find(row => !row.toggle.disabled)?.toggle.focus({ preventScroll: true });
                }
            }, { signal });
            this.panel.addEventListener('keydown', event => this.navigate(event), { signal });
            const reposition = () => this.panel.matches(':popover-open') && this.position();
            window.addEventListener('resize', reposition, { signal });
            window.addEventListener('scroll', reposition, { signal, capture: true, passive: true });
            select.addEventListener('change', () => this.refresh(), { signal });
            select.form?.addEventListener('reset', () => requestAnimationFrame(() => this.refresh()), { signal });
            this.observer = watchAttributes(select, ['disabled'], () => this.refresh());
            this.refresh();
        }

        rowData() {
            if (!this.preferred) {
                return this.config.rows.map(row => ({ key: row.key, label: row.label, description: row.description || '' }));
            }
            const descriptions = this.config.descriptions || {};
            return [...this.select.options].filter(option => option.value !== '').map(option => ({
                key: option.value, label: option.label, description: descriptions[option.value] || '',
            }));
        }

        isOn(key) {
            if (!this.preferred) {
                return (this.config.values[this.select.value] || []).includes(key);
            }
            return [...this.select.options].some(option => option.value === key && option.selected);
        }

        toggle(key, on) {
            if (this.select.disabled) return this.refresh();
            if (!this.preferred) {
                const wanted = this.rows.filter(row => (row.key === key ? on : this.isOn(row.key))).map(row => row.key);
                const value = Object.keys(this.config.values).find(candidate => {
                    const keys = this.config.values[candidate];
                    return keys.length === wanted.length && wanted.every(item => keys.includes(item));
                });
                if (value !== undefined && value !== this.select.value) {
                    this.select.value = value;
                    this.changed(this.select);
                }
                return this.refresh();
            }
            const option = [...this.select.options].find(candidate => candidate.value === key);
            const onCount = this.rows.filter(row => this.isOn(row.key)).length;
            if (option && !(!on && (key === this.preferred.value || onCount <= 1))) {
                option.selected = on;
                this.changed(this.select);
            }
            this.refresh();
        }

        choosePreferred(key) {
            if (this.preferred.disabled || this.preferred.value === key) return;
            const option = [...this.select.options].find(candidate => candidate.value === key);
            if (option && !option.selected) {
                option.selected = true;
                this.changed(this.select);
            }
            this.preferred.value = key;
            this.changed(this.preferred);
            this.refresh();
        }

        changed(select) {
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        }

        refresh() {
            const locked = this.select.disabled || Boolean(this.select.closest('fieldset:disabled'));
            if (this.wasLocked && !locked) this.adoptInherited();
            this.wasLocked = locked;
            // While the field uses the configuration (its fieldset is off), show what that gives (config.inherited).
            const inherited = locked && this.config.inherited?.on?.length ? this.config.inherited : null;
            const isOn = key => (inherited ? inherited.on.includes(key) : this.isOn(key));
            const on = this.rows.filter(row => isOn(row.key));
            const preferredKey = inherited ? inherited.default : this.preferred?.value;
            const preferred = this.preferred ? this.rows.find(row => row.key === preferredKey) : null;
            this.value.textContent = on.map(row => row.label).join(', ')
                || (this.preferred ? this.labels.none : this.config.none || this.labels.none);
            this.first.textContent = preferred && this.config.first ? this.config.first.replace('%1', preferred.label) : '';
            this.first.hidden = !this.first.textContent;
            this.count.textContent = this.labels.count.replace('%1', on.length).replace('%2', this.rows.length);
            this.trigger.disabled = this.select.disabled;
            for (const row of this.rows) {
                const active = isOn(row.key);
                const isPreferred = row === preferred;
                row.toggle.checked = active;
                // The default and the last option on stay on.
                row.toggle.disabled = locked;
                row.toggle.setAttribute('aria-readonly',
                    String(Boolean(this.preferred && (isPreferred || (active && on.length <= 1)))));
                row.name.classList.toggle('text-ink', active);
                row.name.classList.toggle('text-secondary', !active);
                if (row.star) {
                    row.star.setAttribute('aria-pressed', String(isPreferred));
                    row.star.setAttribute('aria-label', isPreferred ? this.labels.isDefault : this.labels.makeDefault);
                    row.star.disabled = locked || this.preferred.disabled;
                }
            }
        }

        // Overriding the configuration starts from what it gave, so the default stays on and at least one option
        // stays on (design system DefaultChoice) instead of an empty list.
        adoptInherited() {
            const inherited = this.config.inherited;
            if (!this.preferred || !inherited?.on?.length || this.select.selectedOptions.length) return;
            for (const option of this.select.options) option.selected = inherited.on.includes(option.value);
            this.changed(this.select);
            if (!this.preferred.value && inherited.default) {
                this.preferred.value = inherited.default;
                this.changed(this.preferred);
            }
        }

        position() {
            const rect = this.trigger.getBoundingClientRect();
            const margin = 12;
            const gap = 6;
            const viewport = document.documentElement;
            const width = this.panel.offsetWidth;
            const height = this.panel.offsetHeight;
            const rtl = getComputedStyle(this.trigger).direction === 'rtl';
            const start = rtl ? rect.right - width : rect.left;
            const left = Math.min(viewport.clientWidth - width - margin, Math.max(margin, start));
            const below = viewport.clientHeight - rect.bottom - gap - margin;
            const top = height <= below || below >= rect.top - gap - margin
                ? rect.bottom + gap
                : Math.max(margin, rect.top - gap - height);
            this.panel.style.left = left + 'px';
            this.panel.style.top = top + 'px';
        }

        navigate(event) {
            // Page shortcuts may cancel Escape before the popover's own close request sees it.
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                this.panel.hidePopover();
                return;
            }
            if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
            const items = [...this.panel.querySelectorAll('input, button')].filter(item => !item.disabled
                && item.getAttribute('aria-pressed') !== 'true');
            const index = items.indexOf(document.activeElement);
            if (!items.length) return;
            event.preventDefault();
            const next = { ArrowDown: index + 1, ArrowUp: index - 1, Home: 0, End: items.length - 1 }[event.key];
            items[(next + items.length) % items.length].focus();
        }

        destroy() {
            this.events.abort();
            this.observer.disconnect();
            if (this.panel.matches(':popover-open')) this.panel.hidePopover();
            this.panel.remove();
            if (this.preferredField) this.preferredField.hidden = false;
        }

        replace(replacement) {
            this.destroy();
            for (const label of this.fieldLabels) {
                label.htmlFor = replacement.id;
            }
            if (this.wrapper.contains(replacement)) {
                this.wrapper.before(replacement);
            }
            this.wrapper.remove();
        }
    }

    // Choice cards that drive a select (ui/choice-cards.phtml with `select`): a picked card sets the select, and a
    // select changed elsewhere (a reset, a restored draft, "Use default value") moves and locks the cards.
    const choiceCards = {
        group(select) {
            return select.id ? document.querySelector('[data-choice-cards-select="' + CSS.escape(select.id) + '"]') : null;
        },
        sync(group) {
            const select = document.getElementById(group.dataset.choiceCardsSelect);
            if (!select) return;
            for (const radio of group.querySelectorAll('input[type="radio"]')) {
                radio.checked = radio.value === select.value;
            }
            group.disabled = select.disabled;
        },
        pick(radio) {
            const group = radio.closest('[data-choice-cards-select]');
            const select = group && document.getElementById(group.dataset.choiceCardsSelect);
            if (!select || !radio.checked || select.value === radio.value) return;
            select.value = radio.value;
            select.dispatchEvent(new Event('input', { bubbles: true }));
            select.dispatchEvent(new Event('change', { bubbles: true }));
        },
        mount(container) {
            for (const group of container.querySelectorAll('[data-choice-cards-select]')) {
                const select = document.getElementById(group.dataset.choiceCardsSelect);
                if (!select || group.hyvaAdminChoiceCards) continue;
                group.hyvaAdminChoiceCards = watchAttributes(select, ['disabled'], () => this.sync(group));
                this.sync(group);
            }
        },
    };
    document.addEventListener('change', ({ target }) => {
        if (target instanceof HTMLInputElement && target.type === 'radio') {
            choiceCards.pick(target);
        } else if (target instanceof HTMLSelectElement) {
            const group = choiceCards.group(target);
            if (group) choiceCards.sync(group);
        }
    });
    document.addEventListener('reset', () => requestAnimationFrame(() => {
        document.querySelectorAll('[data-choice-cards-select]').forEach(group => choiceCards.sync(group));
    }), true);
    document.addEventListener('DOMContentLoaded', () => choiceCards.mount(document));
    document.addEventListener('hyva:admin-picker:mounted', ({ target }) => choiceCards.mount(target));
    document.addEventListener('hyva:admin-product:fields-inserted', ({ detail }) => {
        detail?.fields?.forEach(field => choiceCards.mount(field));
    });

    document.addEventListener('DOMContentLoaded', () => {
        const roots = '[data-picker-labels][data-picker-classes]';
        const mountedRoots = document.querySelectorAll(roots);
        const root = mountedRoots[0];
        if (!root || typeof HTMLDialogElement === 'undefined' || !HTMLDialogElement.prototype.showModal) {
            return;
        }
        const labels = window.hyvaAdminUtils.json(root, 'pickerLabels', {});
        const classes = window.hyvaAdminUtils.json(root, 'pickerClasses', {});
        const controls = new Map();
        let dialog;
        const enhance = select => {
            if (select.matches('select[data-config-picker]') && select.options.length && !controls.has(select)) {
                const toggles = select.dataset.pickerToggles ? TogglesControl.prepare(select) : null;
                if (toggles) {
                    controls.set(select, new TogglesControl(select, labels, classes, toggles));
                    return;
                }
                dialog ||= new OptionsDialog(labels, classes);
                controls.set(select, new SelectControl(select, dialog, labels));
            }
        };
        const release = select => {
            controls.get(select)?.destroy();
            controls.delete(select);
        };
        const initialize = container => container.querySelectorAll('select[data-config-picker]').forEach(enhance);
        const unmount = container => container.querySelectorAll('select[data-config-picker]').forEach(release);
        mountedRoots.forEach(initialize);

        root.addEventListener('hyva:admin-picker:mounted', ({ target }) => initialize(target));
        root.addEventListener('hyva:admin-picker:unmounting', ({ target }) => unmount(target));
        // A dialog appended outside the page's root (the product selector) is a root itself and mounts its own selects.
        document.addEventListener('hyva:admin-picker:mounted', ({ target }) => target.matches(roots) && initialize(target));
        document.addEventListener('hyva:admin-picker:unmounting', ({ target }) => target.matches(roots) && unmount(target));
        document.addEventListener('hyva:admin-grid:updated', ({ target, detail: { previous } }) => {
            if (!target.matches(roots)) return;
            if (previous) unmount(previous);
            initialize(target);
        });
        document.addEventListener('hyva:admin-grid:inline-edit-rows', ({ target, detail: { rows, remove } }) => {
            if (!target.matches(roots)) return;
            for (const row of rows) {
                row.querySelectorAll('select[data-config-picker]').forEach(remove ? release : enhance);
            }
        });
        function replaceControl({ detail: { previous, control } }) {
            controls.get(previous)?.replace(control);
            controls.delete(previous);
            enhance(control);
        }

        document.addEventListener('hyva-admin-config-control-replaced', event => {
            if (event.target.closest(roots)) replaceControl(event);
        });
        document.addEventListener('hyva:admin-grid:control-replaced', event => {
            if (event.target.matches(roots)) replaceControl(event);
        });
        root.addEventListener('hyva:admin-product:fields-inserted', ({ detail: { fields } }) => fields.forEach(initialize));
        root.addEventListener('hyva:admin-product-attribute:mounted', ({ target }) => initialize(target));
        root.addEventListener('hyva:admin-product-attribute:unmounting', ({ target }) => unmount(target));
        root.addEventListener('hyva-admin-config-rows-changed', ({ detail: { row, remove } }) => {
            for (const select of row.querySelectorAll('select[data-config-picker]')) {
                if (remove) {
                    release(select);
                } else {
                    enhance(select);
                }
            }
        });
        window.addEventListener('pageshow', () => controls.forEach(control => control.refresh()));
    });
})();
