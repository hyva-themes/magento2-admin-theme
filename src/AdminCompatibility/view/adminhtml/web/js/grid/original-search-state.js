/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

define([], function () {
    'use strict';

    return function (Search) {
        return Search.extend({
            initialize: function (options) {
                this.restoringHyvaSearch = options && options.hyvaRequestApplied;
                this._super();
                this.restoringHyvaSearch = false;
                return this;
            },

            apply: function (value) {
                return this.restoringHyvaSearch ? this : this._super(value);
            }
        });
    };
});
