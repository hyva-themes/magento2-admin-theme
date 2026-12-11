/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

// The colour field (Hyva\AdminCompatibility\Ui\ColourField, docs/ui-components.md): every native <input type="color">,
// and every input marked data-colour-field, becomes one field with the swatch inside it, the hex code (typable,
// checked, written out as #RRGGBB) and a chevron. The swatch or the chevron opens a compact picker: a saturation and
// brightness square, a hue slider, the hex code, a pipette where the browser has one and swatches; Escape closes it
// and gives the focus back. A field whose value may be an image (a visual swatch, data-colour-field-image) gets
// Colour and Image in the picker; Image uploads through the field's own endpoint with the shared upload zone.
// The native input stays in the form, visually hidden, with its name; the field writes its value in the input's own
// format (#rrggbb for a colour input, the case it had for text, RRGGBB for "bare" fields) and fires input and change.
(() => {
    'use strict';

    const holder = document.querySelector('[data-colour-field-config]');
    if (!holder || !window.HTMLElement.prototype.hasOwnProperty('popover')) return;
    const { classes, texts, icons } = JSON.parse(holder.dataset.colourFieldConfig);

    const fill = (text, ...values) => values.reduce((result, value, index) => result.replaceAll('%' + (index + 1), value), text);
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const button = (className, label) => {
        const node = element('button', className);
        node.type = 'button';
        if (label) node.setAttribute('aria-label', label);
        return node;
    };
    const clamp = (value, min, max) => Math.min(max, Math.max(min, value));
    let sequence = 0;

    /* ---------- Colours ---------- */

    // "#abc", "abc", "#AABBCC", " aabbcc " → "#AABBCC"; anything else → null.
    const parseHex = text => {
        const match = /^\s*#?([\da-f]{3}|[\da-f]{6})\s*$/i.exec(text || '');
        if (!match) return null;
        const digits = match[1].length === 3 ? [...match[1]].map(digit => digit + digit).join('') : match[1];
        return '#' + digits.toUpperCase();
    };
    const imagePattern = /^\/(?!\/)[^?#]*\.(?:jpe?g|gif|png|webp|avif)$/i;
    const toHsv = hex => {
        const [r, g, b] = [1, 3, 5].map(index => parseInt(hex.slice(index, index + 2), 16) / 255);
        const max = Math.max(r, g, b);
        const delta = max - Math.min(r, g, b);
        let h = 0;
        if (delta) {
            if (max === r) h = ((g - b) / delta) % 6;
            else if (max === g) h = (b - r) / delta + 2;
            else h = (r - g) / delta + 4;
        }
        return { h: Math.round((h * 60 + 360) % 360), s: max ? (delta / max) * 100 : 0, v: max * 100 };
    };
    const toHex = ({ h, s, v }) => {
        const f = n => {
            const k = (n + h / 60) % 6;
            const value = (v / 100) * (1 - (s / 100) * Math.max(0, Math.min(k, 4 - k, 1)));
            return Math.round(value * 255).toString(16).padStart(2, '0');
        };
        return ('#' + f(5) + f(3) + f(1)).toUpperCase();
    };

    /* ---------- One field ---------- */

    const valueProperty = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
    const instances = new Map();

    function labelOf(native) {
        const own = native.getAttribute('aria-label') || native.title;
        if (own) return own;
        const labelled = native.getAttribute('aria-labelledby');
        const label = labelled ? document.getElementById(labelled.split(' ')[0]) : native.labels?.[0];
        // A label wrapped around the input and a description: its first line names it.
        const first = label?.contains(native) ? label.querySelector('span span') || label.querySelector('span') || label : label;
        return (first?.textContent || '').replace(/\s+/g, ' ').trim();
    }

    function create(native, inline) {
        const id = native.id || 'ha-colour-' + (++sequence);
        const isColourInput = native.type === 'color';
        const format = native.dataset.colourFieldFormat === 'bare' ? 'bare' : 'hash';
        const image = (() => {
            try {
                return native.dataset.colourFieldImage ? JSON.parse(native.dataset.colourFieldImage) : null;
            } catch {
                return null;
            }
        })();
        const name = labelOf(native);
        const state = { hsv: { h: 0, s: 0, v: 0 }, mode: 'colour', opener: null, start: '', upload: null };

        const read = () => {
            const raw = valueProperty.get.call(native).trim();
            if (image && imagePattern.test(raw)) return { kind: 'image', path: raw, raw };
            const hex = parseHex(raw);
            if (hex) return { kind: 'colour', hex, raw };
            return { kind: raw ? 'other' : 'empty', raw };
        };
        // The input's own way of writing it: lower case for a colour input or a text value in lower case.
        const formatted = hex => {
            const raw = valueProperty.get.call(native);
            const lower = isColourInput || (/[a-f]/.test(raw) && !/[A-F]/.test(raw));
            const text = format === 'bare' ? hex.slice(1) : hex;
            return lower ? text.toLowerCase() : text;
        };
        const editable = () => !native.disabled && !native.readOnly;
        const emptyAllowed = () => !isColourInput && !native.required;

        /* The field (not for an inline picker). */
        let field = null;
        let swatch = null;
        let text = null;
        let nameNode = null;
        let toggle = null;
        let error = null;
        if (!inline) {
            field = element('div', classes.field);
            field.dataset.colourFieldUi = '';
            swatch = button(classes.swatch, texts.open);
            text = element('input', classes.text);
            text.type = 'text';
            text.id = id + '-text';
            text.spellcheck = false;
            text.autocomplete = 'off';
            if (name) text.setAttribute('aria-label', name);
            if (native.getAttribute('aria-describedby')) text.setAttribute('aria-describedby', native.getAttribute('aria-describedby'));
            nameNode = element('span', classes.name);
            nameNode.setAttribute('aria-hidden', 'true');
            toggle = button(classes.toggle, texts.open);
            toggle.innerHTML = icons.chevron;
            error = element('p', classes.error);
            error.id = id + '-error';
            error.hidden = true;
            for (const opener of [swatch, toggle]) {
                opener.setAttribute('aria-haspopup', 'dialog');
                opener.setAttribute('aria-expanded', 'false');
                opener.setAttribute('aria-controls', id + '-picker');
                opener.dataset.adminTooltip = '';
            }
            swatch.removeAttribute('data-admin-tooltip');
            native.before(field);
            field.append(swatch, text, nameNode, toggle, native);
            field.after(error);
        }
        native.dataset.colourFieldNative = '';
        native.tabIndex = -1;
        native.setAttribute('aria-hidden', 'true');
        native.classList.add('sr-only');

        /* The picker. */
        const panel = element('div', inline ? classes.inline : classes.panel);
        panel.id = id + '-picker';
        if (inline) {
            panel.setAttribute('role', 'group');
            if (name) panel.setAttribute('aria-label', name);
            native.after(panel);
        } else {
            panel.popover = 'auto';
            panel.setAttribute('role', 'dialog');
            panel.setAttribute('aria-label', name ? texts.choose + ': ' + name : texts.choose);
            // In a modal dialog the picker must be inside it, or the dialog makes it inert.
            (native.closest('dialog') || document.body).append(panel);
        }

        const modes = image && !inline ? element('div', classes.modes) : null;
        const colourPane = element('div', classes.pane);
        const imagePane = image ? element('div', classes.pane) : null;
        if (modes) {
            modes.setAttribute('role', 'group');
            modes.setAttribute('aria-label', texts.kind);
            for (const [mode, label] of [['colour', texts.colour], ['image', texts.image]]) {
                const segment = button('', undefined);
                segment.textContent = label;
                segment.dataset.mode = mode;
                segment.setAttribute('aria-pressed', 'false');
                modes.append(segment);
            }
            panel.append(modes);
        }
        panel.append(colourPane);
        if (imagePane) panel.append(imagePane);

        const area = element('div', classes.area);
        area.tabIndex = 0;
        area.setAttribute('role', 'slider');
        area.setAttribute('aria-label', texts.area);
        area.setAttribute('aria-valuemin', '0');
        area.setAttribute('aria-valuemax', '100');
        const knob = element('span', classes.knob);
        area.append(knob);
        const hue = element('input', classes.hue);
        hue.type = 'range';
        hue.min = '0';
        hue.max = '359';
        hue.setAttribute('aria-label', texts.hue);
        colourPane.append(area, hue);

        let hexInput = null;
        let hexDot = null;
        if (native.dataset.colourFieldHex !== 'off') {
            const row = element('div', classes.row);
            const hexBox = element('label', classes.hex);
            hexDot = element('span', classes.hexDot);
            const hash = element('span', '', '#');
            hash.setAttribute('aria-hidden', 'true');
            hexInput = element('input', classes.hexInput);
            hexInput.type = 'text';
            hexInput.maxLength = 7;
            hexInput.spellcheck = false;
            hexInput.autocomplete = 'off';
            hexInput.setAttribute('aria-label', texts.hex);
            hexBox.append(hexDot, hash, hexInput);
            row.append(hexBox);
            if ('EyeDropper' in window) {
                const pipette = button(classes.pipette, texts.pipette);
                pipette.dataset.adminTooltip = '';
                pipette.innerHTML = icons.pipette;
                pipette.addEventListener('click', async () => {
                    try {
                        const result = await new window.EyeDropper().open();
                        const hex = parseHex(result.sRGBHex);
                        if (hex) setColour(hex, true);
                    } catch {
                        // Cancelled.
                    }
                });
                row.append(pipette);
            }
            colourPane.append(row);
        }

        const swatches = element('div', classes.swatches);
        const swatchesLabel = element('p', classes.swatchesLabel);
        swatchesLabel.id = id + '-swatches';
        const dots = element('div', classes.dots);
        dots.setAttribute('role', 'group');
        dots.setAttribute('aria-labelledby', swatchesLabel.id);
        swatches.append(swatchesLabel, dots);
        colourPane.append(swatches);

        /* Image: the shared upload zone (cloned from the page's template, file-field.js draws it), the chosen image as
           an Image row, and what is happening. */
        let fileInput = null;
        let imageRow = null;
        let status = null;
        if (imagePane) {
            imageRow = element('div', classes.imageRow);
            imageRow.hidden = true;
            const template = image.template ? document.getElementById(image.template) : null;
            fileInput = template?.content.querySelector('input[type="file"]')?.cloneNode(true) || null;
            status = element('p', classes.status);
            status.setAttribute('role', 'status');
            status.hidden = true;
            imagePane.append(imageRow);
            if (fileInput) {
                fileInput.removeAttribute('name');
                fileInput.id = id + '-file';
                imagePane.append(fileInput);
            }
            imagePane.append(status);
        }

        /* Showing the value. */
        const showError = message => {
            if (!error) return;
            error.textContent = message;
            error.hidden = !message;
            field.toggleAttribute('data-invalid', Boolean(message));
            if (message) {
                text.setAttribute('aria-invalid', 'true');
                text.setAttribute('aria-errormessage', error.id);
            } else {
                text.removeAttribute('aria-invalid');
                text.removeAttribute('aria-errormessage');
            }
        };
        const paint = (node, hex) => {
            if (hex) node.style.setProperty('--c', hex);
            else node.style.removeProperty('--c');
        };
        const showSwatch = (value, previewHex = null) => {
            if (!swatch) return;
            swatch.replaceChildren();
            const hex = previewHex || (value.kind === 'colour' ? value.hex : null);
            paint(swatch, hex);
            swatch.toggleAttribute('data-empty', !hex && value.kind !== 'image');
            if (value.kind === 'image' && !previewHex) {
                const img = element('img', classes.swatchImage);
                img.alt = '';
                img.src = image.media + value.path;
                swatch.append(img);
            }
        };
        const refresh = () => {
            const value = read();
            if (field) {
                // A read-only input keeps the read-only look even when a script also disables it.
                const readOnly = native.readOnly;
                const disabled = native.disabled && !readOnly;
                field.toggleAttribute('data-disabled', disabled);
                field.toggleAttribute('data-ro', readOnly);
                toggle.hidden = readOnly;
                toggle.disabled = disabled || readOnly;
                swatch.disabled = disabled || readOnly;
                text.disabled = disabled;
                text.readOnly = readOnly || value.kind === 'image';
                text.toggleAttribute('data-image', value.kind === 'image');
                if (value.kind === 'image') text.removeAttribute('maxlength');
                else text.maxLength = 7;
                text.placeholder = emptyAllowed() ? texts.none : '#000000';
                // What is being typed stays until it's written or the form is reset.
                if (!('dirty' in text.dataset)) {
                    text.value = value.kind === 'colour' ? value.hex
                        : value.kind === 'image' ? value.path.split('/').pop() : value.raw;
                    text.title = value.kind === 'image' ? value.path : '';
                    showSwatch(value);
                }
                const label = native.dataset.colourFieldName || '';
                nameNode.textContent = label;
                nameNode.hidden = !label;
                if (disabled) showError('');
            }
            if (!panelOpen() || inline) sync();
        };
        const panelOpen = () => !inline && panel.matches(':popover-open');

        // The picker follows the value; the hue stays where it was for greys, black and white.
        const sync = () => {
            const value = read();
            if (value.kind === 'colour') {
                const next = toHsv(value.hex);
                if (next.s === 0 || next.v === 0) next.h = state.hsv.h;
                if (next.v === 0) next.s = state.hsv.s;
                state.hsv = next;
            }
            if (!panelOpen()) state.mode = value.kind === 'image' ? 'image' : 'colour';
            renderPicker();
        };

        const renderPicker = () => {
            const value = read();
            const hex = value.kind === 'colour' ? toHex(state.hsv) : null;
            const shown = hex || toHex({ ...state.hsv, s: state.hsv.s, v: state.hsv.v });
            panel.style.setProperty('--h', String(state.hsv.h));
            area.style.setProperty('--x', state.hsv.s + '%');
            area.style.setProperty('--y', (100 - state.hsv.v) + '%');
            paint(knob, shown);
            area.setAttribute('aria-valuenow', String(Math.round(state.hsv.s)));
            area.setAttribute('aria-valuetext', fill(texts.areaValue, Math.round(state.hsv.s), Math.round(state.hsv.v)));
            hue.value = String(state.hsv.h);
            hue.setAttribute('aria-valuetext', state.hsv.h + '°');
            const locked = !editable();
            area.setAttribute('aria-disabled', String(locked));
            hue.disabled = locked;
            if (hexInput) {
                paint(hexDot, value.kind === 'colour' ? value.hex : null);
                if (document.activeElement !== hexInput) hexInput.value = value.kind === 'colour' ? value.hex.slice(1) : '';
                hexInput.disabled = locked;
                hexInput.removeAttribute('aria-invalid');
            }
            renderSwatches(value);
            if (modes) {
                for (const segment of modes.children) {
                    segment.setAttribute('aria-pressed', String(segment.dataset.mode === state.mode));
                    segment.disabled = locked;
                }
                colourPane.hidden = state.mode !== 'colour';
                imagePane.hidden = state.mode !== 'image';
                renderImage(value);
            }
        };

        // The other colours on offer: the input's datalist, then the other fields of its group.
        const renderSwatches = value => {
            const list = [];
            for (const option of native.list?.options || []) {
                const hex = parseHex(option.value);
                if (hex) list.push([hex, option.label && option.label !== option.value ? option.label : '']);
            }
            const group = native.dataset.colourFieldGroup;
            if (group) {
                for (const other of document.querySelectorAll('[data-colour-field-group]')) {
                    if (other.dataset.colourFieldGroup !== group || !other.isConnected) continue;
                    const hex = parseHex(valueProperty.get.call(other));
                    if (hex) list.push([hex, other.dataset.colourFieldName || '']);
                }
            }
            const seen = new Set();
            const unique = list.filter(([hex]) => !seen.has(hex) && seen.add(hex));
            swatches.hidden = unique.length === 0;
            swatchesLabel.textContent = native.dataset.colourFieldSwatches || texts.swatches;
            const current = value.kind === 'colour' ? value.hex : '';
            const focused = dots.contains(document.activeElement) ? document.activeElement.dataset.hex : null;
            dots.replaceChildren(...unique.map(([hex, label]) => {
                const dot = button(classes.dot, label ? label + ', ' + hex : hex);
                dot.dataset.hex = hex;
                dot.dataset.adminTooltip = '';
                dot.setAttribute('aria-pressed', String(hex === current));
                dot.disabled = !editable();
                paint(dot, hex);
                return dot;
            }));
            if (focused) dots.querySelector(`[data-hex="${focused}"]`)?.focus();
        };

        const renderImage = value => {
            const has = value.kind === 'image';
            imageRow.hidden = !has;
            fileInput?.closest('[data-file-field-wrapper]')?.toggleAttribute('hidden', has);
            if (fileInput) fileInput.disabled = !editable();
            if (!has) {
                imageRow.replaceChildren();
                return;
            }
            if (imageRow.dataset.path === value.path) return;
            imageRow.dataset.path = value.path;
            const thumb = element('span', classes.imageThumb);
            const img = element('img', classes.swatchImage);
            img.alt = '';
            img.src = image.media + value.path;
            thumb.append(img);
            const words = element('span', classes.imageText);
            const fileName = element('span', classes.imageName, value.path.split('/').pop());
            fileName.title = value.path;
            words.append(fileName, element('span', classes.imageMeta, texts.imageMeta));
            const actions = element('span', classes.imageActions);
            if (editable()) {
                if (fileInput) {
                    const replace = button(classes.replace);
                    replace.textContent = texts.replace;
                    replace.addEventListener('click', () => fileInput.click());
                    actions.append(replace);
                }
                const remove = button(classes.remove, texts.removeImage);
                remove.dataset.adminTooltip = '';
                remove.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
                    + ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true">'
                    + '<path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
                remove.addEventListener('click', () => {
                    announce('');
                    write('', true);
                    (fileInput?.closest('[data-file-field-wrapper]')?.querySelector('input[type="file"]') || modes.firstElementChild).focus();
                });
                actions.append(remove);
            }
            imageRow.replaceChildren(thumb, words, actions);
        };

        /* Writing the value. */
        const write = (value, final) => {
            if (!editable()) return;
            const changed = valueProperty.get.call(native) !== value;
            if (changed) {
                valueProperty.set.call(native, value);
                native.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (final && valueProperty.get.call(native) !== state.start) {
                native.dispatchEvent(new Event('change', { bubbles: true }));
                state.start = valueProperty.get.call(native);
            }
            if (text) delete text.dataset.dirty;
            showError('');
            refresh();
            renderPicker();
        };
        const setColour = (hex, final) => {
            state.hsv = (() => {
                const next = toHsv(hex);
                if (next.s === 0 || next.v === 0) next.h = state.hsv.h;
                return next;
            })();
            write(formatted(hex), final);
        };
        const setHsv = (next, final) => {
            state.hsv = { h: clamp(next.h, 0, 359), s: clamp(next.s, 0, 100), v: clamp(next.v, 0, 100) };
            write(formatted(toHex(state.hsv)), final);
        };
        const commitChange = () => {
            if (valueProperty.get.call(native) !== state.start) {
                native.dispatchEvent(new Event('change', { bubbles: true }));
                state.start = valueProperty.get.call(native);
            }
        };

        /* The square: drag, or arrows (Shift for 10), Page Up/Down for brightness, Home/End for saturation. */
        const fromPoint = event => {
            const rect = area.getBoundingClientRect();
            setHsv({
                h: state.hsv.h,
                s: ((event.clientX - rect.left) / rect.width) * 100,
                v: 100 - ((event.clientY - rect.top) / rect.height) * 100,
            }, false);
        };
        area.addEventListener('pointerdown', event => {
            if (!editable() || event.button !== 0) return;
            event.preventDefault();
            area.focus({ preventScroll: true });
            area.setPointerCapture(event.pointerId);
            fromPoint(event);
        });
        area.addEventListener('pointermove', event => {
            if (area.hasPointerCapture(event.pointerId)) fromPoint(event);
        });
        area.addEventListener('pointerup', event => {
            if (!area.hasPointerCapture(event.pointerId)) return;
            area.releasePointerCapture(event.pointerId);
            commitChange();
        });
        area.addEventListener('keydown', event => {
            if (!editable()) return;
            const step = event.shiftKey ? 10 : 1;
            const rtl = getComputedStyle(area).direction === 'rtl';
            const moves = {
                ArrowLeft: { s: rtl ? step : -step },
                ArrowRight: { s: rtl ? -step : step },
                ArrowUp: { v: step },
                ArrowDown: { v: -step },
                PageUp: { v: 10 },
                PageDown: { v: -10 },
                Home: { s: -100 },
                End: { s: 100 },
            };
            const move = moves[event.key];
            if (!move) return;
            event.preventDefault();
            setHsv({ h: state.hsv.h, s: state.hsv.s + (move.s || 0), v: state.hsv.v + (move.v || 0) }, false);
        });
        area.addEventListener('keyup', event => {
            if (/^(Arrow|Page|Home|End)/.test(event.key)) commitChange();
        });
        hue.addEventListener('input', () => setHsv({ ...state.hsv, h: Number(hue.value) }, false));
        hue.addEventListener('change', commitChange);

        /* The picker's hex code: written as soon as it is a colour; Enter or leaving it tidies it. */
        if (hexInput) {
            hexInput.addEventListener('input', () => {
                const hex = parseHex(hexInput.value);
                hexInput.toggleAttribute('aria-invalid', !hex && hexInput.value.trim() !== '');
                if (hex && hexInput.value.replace('#', '').trim().length === 6) setColour(hex, false);
            });
            const tidy = () => {
                const hex = parseHex(hexInput.value);
                if (hex) setColour(hex, true);
                else renderPicker();
            };
            hexInput.addEventListener('blur', tidy);
            hexInput.addEventListener('keydown', event => {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    tidy();
                    hexInput.select();
                }
            });
        }
        dots.addEventListener('click', event => {
            const dot = event.target.closest('button[data-hex]');
            if (dot) setColour(dot.dataset.hex, true);
        });
        modes?.addEventListener('click', event => {
            const segment = event.target.closest('button[data-mode]');
            if (!segment || segment.disabled) return;
            state.mode = segment.dataset.mode;
            announce('');
            renderPicker();
            place();
        });

        /* Uploading an image: the file goes to the field's endpoint (Magento's swatch upload), the path it returns is
           the value. */
        const announce = (message, isError = false) => {
            if (!status) return;
            status.textContent = message;
            status.hidden = !message;
            status.toggleAttribute('data-error', isError);
        };
        const finishUpload = () => {
            state.upload?.abort();
            state.upload = null;
            native.removeAttribute('data-colour-field-uploading');
            field?.removeAttribute('aria-busy');
        };
        fileInput?.addEventListener('change', async () => {
            const file = fileInput.files?.[0];
            if (!file || !editable()) return;
            finishUpload();
            const upload = new AbortController();
            state.upload = upload;
            const data = new FormData();
            const formKey = native.form?.elements.namedItem('form_key')?.value || window.FORM_KEY || '';
            data.set('form_key', formKey);
            data.set(image.param || 'datafile', file);
            native.setAttribute('data-colour-field-uploading', '');
            field?.setAttribute('aria-busy', 'true');
            announce(fill(texts.uploading, file.name));
            try {
                const response = await fetch(image.upload, {
                    method: 'POST',
                    body: data,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                    mode: 'same-origin',
                    redirect: 'error',
                    signal: AbortSignal.any([upload.signal, AbortSignal.timeout(30000)]),
                });
                const result = response.ok ? await response.json() : null;
                if (state.upload !== upload) return;
                finishUpload();
                if (!imagePattern.test(result?.file_path ?? '')) {
                    announce(result?.error || texts.uploadError, true);
                    return;
                }
                announce(fill(texts.chosen, file.name));
                write(result.file_path, true);
                imageRow.querySelector('button')?.focus();
            } catch {
                if (state.upload !== upload) return;
                finishUpload();
                announce(texts.uploadError, true);
            } finally {
                // The zone is ready for another file.
                if (state.upload === null) {
                    try {
                        fileInput.value = '';
                    } catch {
                        // Some browsers keep the list; it is replaced on the next choice.
                    }
                }
            }
        });

        /* The field's hex code: checked and written when it is left or Enter is pressed. */
        const commitTyped = () => {
            if (!text || !('dirty' in text.dataset)) return true;
            const typed = text.value.trim();
            if (!typed) {
                if (emptyAllowed()) {
                    write('', true);
                    return true;
                }
                showError(texts.required);
                return false;
            }
            const hex = parseHex(typed);
            if (!hex) {
                showError(fill(texts.invalid, '#1A1A1A'));
                return false;
            }
            state.hsv = toHsv(hex);
            write(formatted(hex), true);
            return true;
        };
        if (text) {
            text.addEventListener('input', () => {
                text.dataset.dirty = '';
                const hex = parseHex(text.value);
                showSwatch(read(), hex);
            });
            text.addEventListener('blur', () => {
                state.start = valueProperty.get.call(native);
                if (commitTyped()) refresh();
            });
            text.addEventListener('keydown', event => {
                if (event.key === 'Enter' && 'dirty' in text.dataset) {
                    // Enter writes what was typed; it doesn't submit the form with the old colour.
                    event.preventDefault();
                    state.start = valueProperty.get.call(native);
                    if (commitTyped()) refresh();
                } else if (event.key === 'Escape' && 'dirty' in text.dataset) {
                    event.preventDefault();
                    delete text.dataset.dirty;
                    showError('');
                    refresh();
                } else if (event.key === 'ArrowDown' && !toggle.disabled) {
                    event.preventDefault();
                    state.opener = text;
                    panel.showPopover();
                }
            });
            native.addEventListener('focus', () => {
                if (!text.disabled) text.focus();
            });
            native.addEventListener('invalid', event => {
                event.preventDefault();
                showError(native.validationMessage || texts.required);
                if (!text.disabled) text.focus();
            });
        }

        /* Opening and closing. */
        const place = () => {
            if (inline || !panelOpen()) return;
            if (matchMedia('(max-width: 39.999rem)').matches) {
                panel.style.left = '';
                panel.style.top = '';
                panel.style.width = '';
                return;
            }
            const rect = field.getBoundingClientRect();
            panel.style.width = clamp(rect.width, 264, 320) + 'px';
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const rtl = getComputedStyle(field).direction === 'rtl';
            const left = rtl ? rect.right - width : rect.left;
            panel.style.left = Math.max(8, Math.min(left, innerWidth - width - 8)) + 'px';
            const below = rect.bottom + 6;
            panel.style.top = (below + height <= innerHeight - 8 || rect.top - height - 6 < 8
                ? Math.max(8, Math.min(below, innerHeight - height - 8))
                : rect.top - height - 6) + 'px';
        };
        if (!inline) {
            for (const opener of [swatch, toggle]) {
                opener.popoverTargetElement = panel;
                opener.addEventListener('click', () => { state.opener = opener; });
            }
            panel.addEventListener('beforetoggle', event => {
                if (event.newState !== 'open') return;
                if (toggle.disabled) {
                    event.preventDefault();
                    return;
                }
                commitTyped();
                state.start = valueProperty.get.call(native);
                const value = read();
                state.mode = value.kind === 'image' ? 'image' : 'colour';
                sync();
            });
            panel.addEventListener('toggle', event => {
                const opened = event.newState === 'open';
                field.toggleAttribute('data-open', opened);
                swatch.setAttribute('aria-expanded', String(opened));
                toggle.setAttribute('aria-expanded', String(opened));
                if (opened) {
                    place();
                    (state.mode === 'image'
                        ? imageRow.querySelector('button') || imagePane.querySelector('input[type="file"]')
                        : area).focus({ preventScroll: true });
                    return;
                }
                commitChange();
                if (panel.contains(document.activeElement) || document.activeElement === document.body) {
                    (state.opener?.isConnected && !state.opener.disabled && !state.opener.hidden ? state.opener : text)
                        .focus({ preventScroll: true });
                }
                state.opener = null;
            });
            addEventListener('resize', place);
            addEventListener('scroll', event => {
                if (panelOpen() && !panel.contains(event.target)) place();
            }, true);
        }

        /* Whoever changes the input (a script setting .value, a reset, disabling it) is followed. */
        Object.defineProperty(native, 'value', {
            configurable: true,
            get() {
                return valueProperty.get.call(this);
            },
            set(value) {
                valueProperty.set.call(this, value);
                if (text) delete text.dataset.dirty;
                refresh();
            },
        });
        native.addEventListener('input', event => {
            if (event.isTrusted) refresh();
        });
        new MutationObserver(refresh).observe(native, {
            attributes: true,
            attributeFilter: ['disabled', 'readonly', 'required', 'value', 'data-colour-field-name'],
        });
        native.form?.addEventListener('reset', event => setTimeout(() => {
            if (event.defaultPrevented) return;
            if (text) delete text.dataset.dirty;
            showError('');
            refresh();
        }));

        state.start = valueProperty.get.call(native);
        refresh();
        sync();
        return { native, field, panel, error, refresh };
    }

    /* ---------- Every colour input on the page, now and later ---------- */

    const selector = 'input[type="color"], input[data-colour-field]';
    function enhance(native) {
        const mode = native.dataset.colourField;
        if (instances.has(native) || mode === 'off' || native.closest('[data-colour-field-skip], template')) return;
        if (native.type !== 'color' && mode === undefined) return;
        instances.set(native, create(native, mode === 'inline'));
    }
    // Other fields of a group show this one's colour among their swatches.
    document.addEventListener('change', event => {
        const group = event.target.dataset?.colourFieldGroup;
        if (!group) return;
        for (const [native, instance] of instances) {
            if (native !== event.target && native.dataset.colourFieldGroup === group) instance.refresh();
        }
    });

    function scan() {
        for (const [native, instance] of instances) {
            if (!native.isConnected) {
                instance.panel.remove();
                instances.delete(native);
            }
        }
        document.querySelectorAll(selector).forEach(enhance);
    }

    scan();
    let queued = 0;
    new MutationObserver(() => {
        cancelAnimationFrame(queued);
        queued = requestAnimationFrame(scan);
    }).observe(document.body, { childList: true, subtree: true });
})();
