/**
 * Global-compat shims for the legacy Magento admin helpers that core button
 * providers reference from `on_click` strings (e.g. deleteConfirm / setLocation
 * / confirmSetLocation). The base Hyva admin reset theme strips RequireJS, so
 * Magento's `Magento_Backend/mage/adminhtml/globals.js` is never evaluated and
 * these names end up undefined. This file restores the minimum surface.
 *
 * Confirmation UI is rendered through the fylgja/alpinejs-dialog plugin wired
 * to a global Alpine store (`$store.adminConfirm`) and the single <dialog>
 * element mounted in root.phtml. When Alpine/the store is not yet available
 * (edge case: click before hydration completes), we fall back to native
 * `window.confirm()` so buttons never become unresponsive.
 */
(function (global) {
    'use strict';

    if (typeof global.setLocation !== 'function') {
        global.setLocation = function (url) {
            global.location.href = url;
        };
    }

    function postDataForm(url, postData) {
        var form = global.document.createElement('form');
        form.method = 'POST';
        form.action = url;
        Object.keys(postData).forEach(function (key) {
            var input = global.document.createElement('input');
            input.type = 'hidden';
            input.name = key;
            input.value = postData[key];
            form.appendChild(input);
        });
        global.document.body.appendChild(form);
        form.submit();
    }

    function askConfirm(message) {
        var alpine = global.Alpine;
        if (alpine && typeof alpine.store === 'function') {
            var store = alpine.store('adminConfirm');
            if (store && typeof store.ask === 'function') {
                return store.ask(message);
            }
        }
        return Promise.resolve(global.confirm(message));
    }

    if (typeof global.deleteConfirm !== 'function') {
        global.deleteConfirm = function (message, url, postData) {
            askConfirm(message).then(function (confirmed) {
                if (!confirmed) {
                    return;
                }
                if (postData && typeof postData === 'object') {
                    postDataForm(url, postData);
                } else {
                    global.setLocation(url);
                }
            });
            return false;
        };
    }

    if (typeof global.confirmSetLocation !== 'function') {
        global.confirmSetLocation = global.deleteConfirm;
    }

    // Register the Alpine store that backs the confirmation dialog. The store
    // exposes `ask(message)` returning a Promise<boolean>; `handleClose(rv)` is
    // invoked by the <dialog>'s native `close` event carrying the submitted
    // button's `value` ('ok' | 'cancel' | '').
    global.document.addEventListener('alpine:init', function () {
        if (!global.Alpine || typeof global.Alpine.store !== 'function') {
            return;
        }
        global.Alpine.store('adminConfirm', {
            open: false,
            message: '',
            resolver: null,
            ask: function (message) {
                var self = this;
                return new Promise(function (resolve) {
                    self.message = String(message == null ? '' : message);
                    self.resolver = resolve;
                    self.open = true;
                });
            },
            handleClose: function (returnValue) {
                this.open = false;
                var resolver = this.resolver;
                this.resolver = null;
                if (resolver) {
                    resolver(returnValue === 'ok');
                }
            }
        });
    });
})(window);
