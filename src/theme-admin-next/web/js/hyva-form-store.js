/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Phase 2 of the FormRenderer UI-component primitives effort. Wires the
 * `hyva:ui-action` CustomEvent dispatched by `<button>` primitives (Phase 1)
 * into an Alpine store that drives `<modal>` + `<insertForm>` primitives.
 *
 * Key flat-store shape: modals[name] / inserts[name]. Vendor XML's dotted
 * targetName paths (e.g. `${ $.parentName }.customer_address_update_modal`)
 * are normalised to their last `.`-segment so the runtime stays decoupled
 * from where the primitive was declared in the layout tree.
 */
(function (global) {
    'use strict';

    function lastSegment(targetName) {
        if (typeof targetName !== 'string' || targetName === '') {
            return '';
        }
        var parts = targetName.split('.');
        return parts[parts.length - 1] || '';
    }

    function safeBase64Json(encoded) {
        if (!encoded) {
            return null;
        }
        try {
            return JSON.parse(global.atob(encoded));
        } catch (e) {
            return null;
        }
    }

    /**
     * Alpine x-data factory used by `insert-form.phtml`. Keeps the inner
     * form's reactive state isolated from the outer customer form's
     * `formState`, registers itself in `$store.hyvaForm.inserts[name]` so
     * the runtime can populate / clear / submit it.
     */
    global.hyvaInsertForm = function (name, ns, initialState) {
        return {
            insertName: name,
            insertNs: ns,
            formState: Object.assign({}, initialState || {}),
            initialState: Object.assign({}, initialState || {}),
            loading: false,
            banner: { visible: false, message: '', messages: [] },

            init: function () {
                var self = this;
                var store = global.Alpine && global.Alpine.store ? global.Alpine.store('hyvaForm') : null;
                if (store && typeof store.registerInsert === 'function') {
                    store.registerInsert(name, {
                        populate: function (data, ids) { self.populate(data, ids); },
                        clear:    function () { self.clear(); },
                        getEl:    function () { return self.$el; }
                    });
                }
                this.initRegionData();
            },

            /**
             * A field is considered multiline when the rendered form contains
             * an `<input name="<code>[0]">` — that's how `multiline.phtml`
             * names its line inputs. Detection via DOM keeps `populate()`
             * generic across any future multiline fields without hardcoding
             * field codes here.
             */
            isMultilineField: function (code) {
                if (!this.$el || !code) { return false; }
                return !!this.$el.querySelector('input[name="' + code + '[0]"]');
            },

            initRegionData: function () {
                var encoded = this.$el && this.$el.dataset ? this.$el.dataset.regionData : '';
                this.regionData = safeBase64Json(encoded) || {};
                // Defer first cascade so other field components have mounted.
                var self = this;
                global.queueMicrotask
                    ? global.queueMicrotask(function () { self.applyRegionCascade(true); })
                    : global.setTimeout(function () { self.applyRegionCascade(true); }, 0);
            },

            populate: function (data, ids) {
                var ns = (data && typeof data === 'object') ? data : {};
                var keys = Object.keys(ns);
                for (var i = 0; i < keys.length; i++) {
                    var k = keys[i];
                    var v = ns[k];
                    // `street` is a multiline field — Magento serves it either as
                    // an array of lines or as a newline-joined string depending
                    // on which DataProvider produced the payload. Normalize to
                    // an array, then fan out into `formState['<k>.<idx>']` so
                    // `multiline.phtml`'s `x-model="formState['street.0']"`
                    // bindings reflect the address on open.
                    if (this.isMultilineField(k)) {
                        var lines = Array.isArray(v)
                            ? v
                            : (typeof v === 'string' && v !== '' ? v.split('\n') : []);
                        this.formState[k] = lines;
                        for (var j = 0; j < lines.length; j++) {
                            this.formState[k + '.' + j] = lines[j];
                        }
                        // Clear any stale lines beyond what the new value carries.
                        for (var n = lines.length; n < 10; n++) {
                            if ((k + '.' + n) in this.formState) {
                                this.formState[k + '.' + n] = '';
                            }
                        }
                        continue;
                    }
                    this.formState[k] = (v === null || v === undefined) ? '' : v;
                }
                if (ids && typeof ids === 'object') {
                    if (ids.entityId !== undefined) { this.formState['entity_id'] = ids.entityId; }
                    if (ids.parentId !== undefined) { this.formState['parent_id'] = ids.parentId; }
                }
                if (!this.formState['parent_id'] && this.initialState['parent_id']) {
                    this.formState['parent_id'] = this.initialState['parent_id'];
                }
                this.banner = { visible: false, message: '', messages: [] };
                var self = this;
                global.queueMicrotask
                    ? global.queueMicrotask(function () { self.applyRegionCascade(false); })
                    : global.setTimeout(function () { self.applyRegionCascade(false); }, 0);
            },

            clear: function () {
                this.formState = Object.assign({}, this.initialState);
                this.formState['entity_id'] = '';
                this.banner = { visible: false, message: '', messages: [] };
                this.loading = false;
            },

            applyRegionCascade: function (isInitial) {
                var countryId = String(this.formState['country_id'] || '');
                var regions = this.regionData && this.regionData[countryId];
                var regionSelect = this.$el.querySelector('[data-cascade-target="region_id"]');
                var regionInput = this.$el.querySelector('[data-cascade-target="region"]');
                var hasRegions = regions && typeof regions === 'object' && Object.keys(regions).length > 0;

                if (regionSelect) {
                    if (hasRegions) {
                        regionSelect.style.display = '';
                        regionSelect.disabled = false;
                        // Rebuild options
                        var existingValue = String(this.formState['region_id'] || '');
                        regionSelect.innerHTML = '';
                        var emptyOpt = global.document.createElement('option');
                        emptyOpt.value = '';
                        emptyOpt.textContent = '';
                        regionSelect.appendChild(emptyOpt);
                        var ids = Object.keys(regions);
                        var foundExisting = false;
                        for (var i = 0; i < ids.length; i++) {
                            var rid = ids[i];
                            var info = regions[rid];
                            var opt = global.document.createElement('option');
                            opt.value = rid;
                            opt.textContent = info && info.name ? info.name : rid;
                            if (rid === existingValue) {
                                opt.selected = true;
                                foundExisting = true;
                            }
                            regionSelect.appendChild(opt);
                        }
                        if (!foundExisting && !isInitial) {
                            this.formState['region_id'] = '';
                        }
                    } else {
                        regionSelect.style.display = 'none';
                        regionSelect.disabled = true;
                        if (!isInitial) {
                            this.formState['region_id'] = '';
                        }
                    }
                }
                if (regionInput) {
                    if (hasRegions) {
                        regionInput.style.display = 'none';
                        regionInput.disabled = true;
                    } else {
                        regionInput.style.display = '';
                        regionInput.disabled = false;
                    }
                }
            },

            cancel: function () {
                var store = global.Alpine && global.Alpine.store ? global.Alpine.store('hyvaForm') : null;
                if (store && typeof store.closeOwningModal === 'function') {
                    store.closeOwningModal(this.$el);
                }
            },

            submit: function () {
                if (this.loading) {
                    return;
                }
                var self = this;
                var store = global.Alpine && global.Alpine.store ? global.Alpine.store('hyvaForm') : null;
                if (!store || typeof store.submitAddressForm !== 'function') {
                    return;
                }
                this.loading = true;
                this.banner = { visible: false, message: '', messages: [] };
                store.submitAddressForm(this.$el, {
                    validateUrl: this.$el.dataset.validateUrl,
                    saveUrl: this.$el.dataset.saveUrl
                }).then(function (result) {
                    self.loading = false;
                    if (result && result.ok) {
                        store.closeOwningModal(self.$el);
                        global.location.reload();
                        return;
                    }
                    self.banner = {
                        visible: true,
                        message: (result && result.error) || 'Could not save address.',
                        messages: (result && result.messages) || []
                    };
                }).catch(function (err) {
                    self.loading = false;
                    self.banner = {
                        visible: true,
                        message: (err && err.message) || 'Network error while saving address.',
                        messages: []
                    };
                });
            }
        };
    };

    function registerStore() {
        if (!global.Alpine || typeof global.Alpine.store !== 'function') {
            return;
        }
        global.Alpine.store('hyvaForm', {
            modals: {},
            inserts: {},

            registerModal: function (name, def) {
                this.modals[name] = Object.assign({ open: false, title: '' }, def || {}, this.modals[name] || {});
            },

            registerInsert: function (name, hooks) {
                this.inserts[name] = Object.assign({}, hooks || {});
            },

            openModal: function (name) {
                var m = this.modals[name];
                if (m) { m.open = true; }
            },

            closeModal: function (name) {
                var m = this.modals[name];
                if (m) { m.open = false; }
            },

            destroyInserted: function (name) {
                var insert = this.inserts[name];
                if (insert && typeof insert.clear === 'function') {
                    insert.clear();
                }
            },

            render: function (name, params) {
                var insert = this.inserts[name];
                if (!insert) {
                    return;
                }
                if (typeof insert.populate === 'function') {
                    var data = (params && params.entity) ? params.entity : null;
                    var ids = {
                        entityId: params && params.entityId !== undefined ? params.entityId : '',
                        parentId: params && params.parentId !== undefined ? params.parentId : undefined
                    };
                    insert.populate(data, ids);
                }
            },

            runActions: function (payload) {
                if (!payload || !Array.isArray(payload.actions)) {
                    return;
                }
                var imports = (payload && payload.imports) || {};
                for (var i = 0; i < payload.actions.length; i++) {
                    var action = payload.actions[i];
                    if (!action) { continue; }
                    var target = lastSegment(action.targetName || '');
                    var verb = action.actionName || '';
                    var params = Object.assign({}, imports, action.params || {});
                    if (typeof this[verb] === 'function') {
                        try { this[verb](target, params); }
                        catch (e) { /* swallow per-action failure; remaining actions still run */ }
                    }
                }
            },

            /**
             * Find the modal that owns the given DOM node (typically the
             * insert-form's `<form>`) by walking up to the nearest
             * `[data-modal-name]` ancestor and closing it.
             */
            closeOwningModal: function (el) {
                if (!el) { return; }
                var node = el;
                while (node && node !== global.document) {
                    if (node.dataset && node.dataset.modalName) {
                        this.closeModal(node.dataset.modalName);
                        return;
                    }
                    node = node.parentNode;
                }
            },

            submitAddressForm: function (formEl, urls) {
                var formData = new global.FormData(formEl);
                var headers = { 'X-Requested-With': 'XMLHttpRequest' };
                var validateUrl = appendIsAjax(urls.validateUrl);
                var saveUrl = appendIsAjax(urls.saveUrl);

                return global.fetch(validateUrl, { method: 'POST', body: formData, headers: headers, credentials: 'same-origin' })
                    .then(parseJson)
                    .then(function (validateResult) {
                        if (validateResult && validateResult.error) {
                            return { ok: false, error: 'Please correct the errors below.', messages: toMessageList(validateResult.messages) };
                        }
                        return global.fetch(saveUrl, { method: 'POST', body: formData, headers: headers, credentials: 'same-origin' })
                            .then(parseJson)
                            .then(function (saveResult) {
                                if (saveResult && saveResult.error) {
                                    return { ok: false, error: 'Could not save address.', messages: toMessageList(saveResult.messages) };
                                }
                                return { ok: true };
                            });
                    });
            }
        });
    }

    function appendIsAjax(url) {
        if (!url) { return ''; }
        return url + (url.indexOf('?') === -1 ? '?' : '&') + 'isAjax=true';
    }

    function parseJson(response) {
        return response.text().then(function (body) {
            if (!body) { return {}; }
            try { return JSON.parse(body); } catch (e) { return { error: true, messages: [body] }; }
        });
    }

    function toMessageList(messages) {
        if (!messages) { return []; }
        if (Array.isArray(messages)) {
            return messages.map(function (m) { return String(m); });
        }
        if (typeof messages === 'string') {
            return [messages];
        }
        return [];
    }

    global.document.addEventListener('alpine:init', registerStore);

    global.window.addEventListener('hyva:ui-action', function (event) {
        var detail = event && event.detail ? event.detail : null;
        if (!detail) { return; }
        var alpine = global.Alpine;
        var store = alpine && typeof alpine.store === 'function' ? alpine.store('hyvaForm') : null;
        if (store && typeof store.runActions === 'function') {
            store.runActions(detail);
        }
    });

    /**
     * Intercept grid row action anchors emitted with `href="#"` and a
     * `callback` array (vendor's `Listing\Address\Column\Actions` shape).
     * Translates the vendor `{provider, target, params}` form to the hyva
     * `{targetName, actionName, params}` shape and dispatches into the
     * store, surfacing the row's full data as `imports.entity` so the
     * insertForm's populate() can pre-fill the modal.
     *
     * Lives in the store rather than the grid template so the grid
     * remains form-agnostic per the don't-do list.
     */
    global.document.addEventListener('click', function (event) {
        var alpine = global.Alpine;
        if (!alpine || typeof alpine.$data !== 'function' || typeof alpine.store !== 'function') {
            return;
        }
        var anchor = event.target && event.target.closest ? event.target.closest('a[href="#"]') : null;
        if (!anchor) { return; }

        var ctx = null;
        try { ctx = alpine.$data(anchor); } catch (e) { return; }
        var entry = ctx && ctx.entry;
        var action = entry && entry.action;
        if (!action || !Array.isArray(action.callback) || action.callback.length === 0) {
            return;
        }

        event.preventDefault();

        var translated = action.callback.map(function (cb) {
            return {
                targetName: (cb && cb.provider) || '',
                actionName: (cb && cb.target) || '',
                params: (cb && cb.params) || {}
            };
        });

        // The row item lives on the same Alpine scope as `entry` (both come
        // from the grid's row x-for + nested actions x-for).
        var rowItem = (ctx && ctx.item) ? ctx.item : null;
        var imports = rowItem ? {
            entityId: rowItem.entity_id,
            parentId: rowItem.parent_id,
            entity:   rowItem
        } : {};

        var store = alpine.store('hyvaForm');
        if (store && typeof store.runActions === 'function') {
            store.runActions({ name: 'grid:row:' + (entry.key || 'action'), actions: translated, imports: imports });
        }
    });
})(window);
