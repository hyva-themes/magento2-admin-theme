/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

define(['jquery', 'mage/adminhtml/wysiwyg/widget', 'mage/adminhtml/tools'], function ($) {
    'use strict';

    return function (config, target) {
        const widgetTools = window.widgetTools;
        const send = (type, directive) => window.parent.postMessage({ type, directive }, window.location.origin);
        let inserted = false;

        $(target).on('change', function () {
            const directive = target.value.trim();
            if (/^\{\{widget\s[\s\S]+\}\}$/.test(directive)) {
                inserted = true;
                send('hyva-admin:widget-insert', directive);
            }
        });
        widgetTools.openDialog(config.url);
        widgetTools.dialogWindow.on('modalclosed', function () {
            setTimeout(() => {
                if (!inserted) {
                    send('hyva-admin:widget-close');
                }
            }, 0);
        });
    };
});
