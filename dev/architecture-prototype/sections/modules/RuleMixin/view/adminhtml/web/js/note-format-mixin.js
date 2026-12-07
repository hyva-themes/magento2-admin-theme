define(['jquery', 'mage/translate'], function ($) {
    'use strict';

    return function (validator) {
        validator.addRule(
            'prototype-note-format',
            function (value) {
                return !value || /^[A-Za-z ]{3,32}$/.test(value);
            },
            $.mage.__('Use 3 to 32 letters or spaces.')
        );
        return validator;
    };
});
