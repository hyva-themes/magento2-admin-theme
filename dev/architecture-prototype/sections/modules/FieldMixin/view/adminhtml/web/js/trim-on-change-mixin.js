define([], function () {
    'use strict';

    // Changes every stock input without touching UI component XML, so PHP sees the same field before and after.
    return function (target) {
        return target.extend({
            onUpdate: function () {
                if (typeof this.value() === 'string') {
                    this.value(this.value().trim());
                }
                return this._super();
            }
        });
    };
});
