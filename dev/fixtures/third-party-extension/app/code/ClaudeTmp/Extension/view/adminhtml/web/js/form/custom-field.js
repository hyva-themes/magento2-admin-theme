define(['Magento_Ui/js/form/element/abstract'], function (Abstract) {
    'use strict';

    return Abstract.extend({
        defaults: {elementTmpl: 'ui/form/element/input', throwOnLoad: false},

        initialize: function () {
            this._super();
            if (this.throwOnLoad) {
                throw new Error('Claude Tmp custom field failed on purpose');
            }
            this.notice = 'Custom component loaded';
            return this;
        }
    });
});
