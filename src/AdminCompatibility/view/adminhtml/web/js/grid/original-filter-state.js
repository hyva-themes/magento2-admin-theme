/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

define([], function () {
    'use strict';

    return function (UrlFilterApplier) {
        return UrlFilterApplier.extend({
            apply: function () {
                const filters = this.filterComponent();
                if (!filters || !filters.hyvaRequestApplied) {
                    return this._super();
                }
            }
        });
    };
});
