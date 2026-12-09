/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

define(['jquery', 'mage/backend/tabs'], function ($) {
    'use strict';

    // Only pages Hyvä Admin opens: the compatibility shell, and the Original Magento page it links to.
    // Everywhere else Magento's own widget stays as it is.
    if (!document.body?.classList.contains('ha-compatibility-shell')
        && new URLSearchParams(window.location.search).get('hyva_admin_legacy') !== '1'
        && !window.location.pathname.includes('/hyva_admin_legacy/1/')
    ) {
        return $.mage.tabs;
    }

    // Magento's tabs template gives each tab item and its link the same id. The widget resolves the requested
    // active tab (active_tab) by id and finds the item first, so the original page always opened the first tab.
    $.widget('mage.tabs', $.mage.tabs, {
        _getTabIndex: function (id) {
            var anchors = this.anchors ? this.anchors : this._getList().find('> li > a[href]');

            return anchors.index(anchors.filter(function () {
                return this.id === id;
            }).first());
        }
    });

    return $.mage.tabs;
});
