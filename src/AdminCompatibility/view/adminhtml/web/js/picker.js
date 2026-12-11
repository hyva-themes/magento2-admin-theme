/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    const searchThreshold = 6;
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
            // The column direction must not hang on [open]: the closing fade keeps the box displayed after `open` goes.
            // Anchored to its field (popover) it is the design system's listbox: no head, a 6px inset, the float
            // shadow (its own hairline, so no border), at least as wide as the field and up to 320px tall. As a sheet
            // on small or touch screens it keeps its head, whose close button is the only visible way out.
            this.dialog = element('dialog', 'ha-picker-dialog fixed m-0 w-full max-w-none overflow-hidden rounded-t-panel border'
                + ' border-line bg-surface text-ink shadow-(--shadow-overlay) [inset:auto_0_0] max-h-[min(75dvh,36rem)]'
                + ' flex-col open:flex backdrop:bg-overlay data-[mode=popover]:rounded-panel data-[mode=popover]:border-0'
                + ' data-[mode=popover]:shadow-(--shadow-float)'
                + ' data-[mode=popover]:[inset:var(--picker-edge)_auto_auto_var(--picker-left)]'
                + ' data-[mode=popover]:w-max data-[mode=popover]:min-w-(--picker-width)'
                + ' data-[mode=popover]:max-w-[min(calc(100vw-1.5rem),max(var(--picker-width),24rem))]'
                + ' data-[mode=popover]:max-h-[min(20rem,var(--picker-height))]'
                + ' data-[mode=popover]:backdrop:bg-transparent'
                + ' data-[mode=popover]:data-[side=top]:[inset-block:auto_var(--picker-edge)]');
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
            this.list = element('div', 'grid min-h-0 grow content-start gap-px overflow-auto overscroll-contain px-4 pt-3 pb-4'
                + ' [scrollbar-width:thin] in-data-[mode=popover]:p-1.5');
            this.list.setAttribute('role', 'listbox');
            this.list.setAttribute('aria-labelledby', this.title.id);
            this.empty = element('p', classes.help + ' p-2', labels.empty);
            this.empty.setAttribute('role', 'status');

            this.done = element('button', classes.primary, labels.done);
            const footer = element('footer', 'flex shrink-0 items-center justify-end gap-3 border-t border-line px-5 py-3');
            footer.append(this.done);
            this.dialog.append(header, this.searchArea, this.list, this.empty, footer);
            document.body.append(this.dialog);

            close.addEventListener('click', () => this.dialog.close());
            this.done.addEventListener('click', () => this.dialog.close());
            this.search.addEventListener('input', () => this.filter());
            this.dialog.addEventListener('keydown', event => this.navigate(event));
            this.dialog.addEventListener('close', () => {
                this.control.trigger.setAttribute('aria-expanded', 'false');
                this.control.trigger.focus({ preventScroll: true });
                this.control = null;
            });
            this.dialog.addEventListener('click', event => {
                if (event.target !== this.dialog) {
                    return;
                }
                const rect = this.dialog.getBoundingClientRect();
                if (event.clientX < rect.left || event.clientX > rect.right
                    || event.clientY < rect.top || event.clientY > rect.bottom) {
                    this.dialog.close();
                }
            });
            window.addEventListener('resize', () => {
                if (this.dialog.open) {
                    this.dialog.style.minHeight = '';
                    this.dialog.style.width = '';
                    this.position();
                }
            });
        }

        open(control) {
            if (this.dialog.open || this.control) {
                return;
            }

            this.control = control;
            this.title.textContent = control.label;
            this.search.value = '';
            this.searchArea.hidden = [...control.select.options].filter(isSelectable).length <= searchThreshold;
            this.done.parentElement.hidden = !control.select.multiple;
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
                    const heading = element('div', 'px-2 pt-2 pb-1 text-caption font-medium text-muted wrap-anywhere', node.label);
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
            this.dialog.style.minHeight = '';
            this.dialog.style.width = '';
            this.filter();
            this.position();
            this.dialog.showModal();
            this.position();
            // Filtering hides rows; holding the opening size keeps the box (and a picker above its field) still.
            this.dialog.style.minHeight = this.dialog.offsetHeight + 'px';
            if (this.dialog.dataset.mode === 'popover') {
                // offsetWidth rounds down, which would wrap the longest option.
                this.dialog.style.width = Math.ceil(this.dialog.getBoundingClientRect().width) + 'px';
            }
            control.trigger.setAttribute('aria-expanded', 'true');
            if (!this.searchArea.hidden && popover.matches) {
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
                + ' focus-visible:bg-muted-surface enabled:hover:bg-muted-surface disabled:cursor-default'
                + ' disabled:text-disabled aria-selected:font-medium');
            const check = element('span', 'invisible grid size-4 shrink-0 place-items-center text-accent-strong'
                + ' group-aria-selected:visible');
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
                    button.setAttribute('aria-selected', String(option.selected));
                } else {
                    this.dialog.close();
                }
            });
            container.append(button);
            const row = { option, button, search: (groupLabel + ' ' + option.label).toLocaleLowerCase() };
            this.rows.push(row);
            return row;
        }

        filter() {
            const query = this.search.value.trim().toLocaleLowerCase();
            for (const row of this.rows) {
                row.button.hidden = !row.search.includes(query);
            }
            for (const { group, rows } of this.groups) {
                group.hidden = rows.every(row => row.button.hidden);
            }
            this.available = this.rows.filter(({ button }) => !button.hidden && !button.disabled);
            this.empty.hidden = this.available.length > 0;
            this.setActive((this.available.find(({ option }) => option.selected) ?? this.available[0])?.button);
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
                default:
                    return;
            }
            event.preventDefault();
            this.setActive(this.available[next].button);
            this.active.focus();
        }

        position() {
            const mode = popover.matches ? 'popover' : 'sheet';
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
                Math.max(rect.width, this.searchArea.hidden ? 0 : 264));
            this.dialog.style.setProperty('--picker-width', least + 'px');
            const width = Math.max(least, this.dialog.open ? this.dialog.getBoundingClientRect().width : 0);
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

    class SelectControl {
        constructor(select, dialog, labels) {
            this.select = select;
            this.dialog = dialog;
            this.labels = labels;
            this.switch = select.hasAttribute('data-config-yesno');
            // A multiselect can show its choices as chips (product categories, as in the design).
            this.chips = select.multiple && select.hasAttribute('data-config-chips');
            this.steps = !select.multiple && !this.switch ? Math.max(0, parseInt(select.dataset.pickerSteps, 10) || 0) : 0;
            const options = [...select.options];
            // Two or three choices show as buttons: one of them for a select, any of them (toggles) for a multiselect.
            const inlineChoices = !this.switch && !this.steps && select.hasAttribute('data-config-choices')
                && options.length >= 2 && options.length <= 3
                && options.every(option => option.parentElement === select && option.value && isSelectable(option));
            const inline = select.classList.contains('ha-input-inline');
            const wrapper = element('div', inline ? 'ha-picker ha-picker-inline relative grid min-w-[min(11rem,100%)]'
                : 'ha-picker relative grid min-w-0');
            this.wrapper = wrapper;
            this.trigger = inlineChoices ? element('div', 'flex min-w-0 flex-wrap gap-1.5') : element('button',
                this.switch ? 'ha-picker-switch group' : 'flex cursor-pointer items-center justify-between gap-2.5 text-start'
                    // While its list is open the field keeps the focus ring.
                    + ' aria-expanded:border-focus aria-expanded:shadow-[0_0_0_1px_var(--color-focus),0_0_0_4px_var(--focus-halo)] '
                    + dialog.classes[inline ? 'inline' : 'input']);
            this.trigger.id = select.id + '-trigger';
            this.value = element('span', this.chips ? 'flex min-w-0 flex-wrap gap-1.5' : 'min-w-0 truncate');
            if (this.chips) this.trigger.classList.add('h-auto', 'min-h-(--size-control)', 'py-1.5');
            this.value.id = select.id + '-picker-value';
            this.error = element('span', dialog.classes.error + ' mt-1');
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
                const track = element('span', 'ha-picker-track');
                track.setAttribute('aria-hidden', 'true');
                this.trigger.append(track);
            } else if (inlineChoices) {
                this.trigger.setAttribute('role', select.multiple ? 'group' : 'radiogroup');
                this.choices = options.map(option => {
                    const button = element('button', 'min-h-(--size-control) cursor-pointer rounded-control border border-line'
                        + ' bg-surface px-2.5 py-1.5 text-sm text-ink hover:bg-control-hover disabled:cursor-not-allowed'
                        + ' disabled:opacity-65 aria-checked:border-action aria-checked:bg-accent-subtle'
                        + ' aria-checked:font-semibold aria-pressed:border-action aria-pressed:bg-accent-subtle'
                        + ' aria-pressed:font-semibold', option.label);
                    if (!select.multiple) button.setAttribute('role', 'radio');
                    button.addEventListener('click', () => this.choose(option));
                    this.trigger.append(button);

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
            if (!inlineChoices) this.trigger.append(this.value);
            if (!inlineChoices && !this.switch) {
                const chevron = dialog.icon('chevron');
                if (chevron) this.trigger.append(chevron);
            }
            select.before(wrapper);
            wrapper.append(select, this.trigger, this.error);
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
            this.observer = new MutationObserver(() => this.refresh());
            this.observer.observe(select, {
                attributes: true,
                attributeFilter: ['disabled', 'aria-invalid'],
            });

            this.refresh();
        }

        destroy() {
            this.observer.disconnect();
            this.events.abort();
            if (this.dialog.control === this && this.dialog.dialog.open) {
                this.dialog.dialog.close();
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

        choose(option) {
            if (this.select.disabled || !option || !isSelectable(option) || (!this.select.multiple && option.selected)) {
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
            } else {
                this.value.textContent = labels.join(', ') || (this.select.multiple ? this.labels.none : this.labels.choose);
            }
            if (this.choices) {
                for (const [index, { option, button }] of this.choices.entries()) {
                    button.disabled = this.select.disabled || !isSelectable(option);
                    if (this.select.multiple) {
                        // Toggles: each is its own stop in the tab order and says whether it is on.
                        button.setAttribute('aria-pressed', String(option.selected));
                        button.tabIndex = 0;
                    } else {
                        button.setAttribute('aria-checked', String(option.selected));
                        button.tabIndex = option.selected || (this.select.selectedIndex < 0 && index === 0) ? 0 : -1;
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
                group.hyvaAdminChoiceCards = new MutationObserver(() => this.sync(group));
                group.hyvaAdminChoiceCards.observe(select, { attributes: true, attributeFilter: ['disabled'] });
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
        const labels = JSON.parse(root.dataset.pickerLabels);
        const classes = JSON.parse(root.dataset.pickerClasses);
        const controls = new Map();
        let dialog;
        const enhance = select => {
            if (select.matches('select[data-config-picker]') && select.options.length && !controls.has(select)) {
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
