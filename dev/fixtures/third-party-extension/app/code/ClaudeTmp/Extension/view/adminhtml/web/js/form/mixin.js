define([], function () {
    'use strict';

    return function (Target) {
        return Target.extend({
            initialize: function () {
                this._super();
                this.notice = 'Mixin applied';
                return this;
            }
        });
    };
});
