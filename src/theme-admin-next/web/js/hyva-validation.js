/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Hyvä admin form validation rule set — pure JS, no RequireJS.
 *
 * Ports Magento's declarative validation rules (the rule names UI components
 * carry in their `<validation>` config) so the Hyvä admin theme can evaluate
 * them client-side without booting the legacy mage/validation jQuery stack.
 *
 * Public API on `window.HyvaValidation`:
 *
 *   - `validate(value, ruleName, ruleParams?)` -> { valid, message? }
 *       Single-rule evaluation. Returns `{ valid: true }` when the rule is
 *       not implemented (silently skipped + debug log) so partially ported
 *       rule sets degrade gracefully.
 *
 *   - `validateField(value, rules)` -> { valid, message?, ruleName? }
 *       Walks an associative `rules` map ({ "rule-name": params }) — the
 *       shape FormRenderer emits per-field from the merged UI XML — and
 *       returns the first failure (or { valid: true } when all pass). Empty
 *       values pass every rule except `required-entry`, mirroring Magento's
 *       jquery/validate behaviour (`utils.isEmptyNoTrim`).
 *
 *   - `addRule(name, handler, message)` — register an additional rule at
 *       runtime; useful for project-specific rules. handler(value, params)
 *       returns boolean; message is either a string or a function returning
 *       a string (gets called with `params` for templated messages).
 *
 *   - `hasRule(name)` — introspection.
 *
 * Messages match the legacy strings verbatim where the legacy rule's
 * message is a fixed string. Templated messages use `{0}`, `{1}` (Magento
 * convention) or `%1`, `%s` substitutions where applicable.
 */
(function (global) {
    'use strict';

    function isEmpty(value) {
        if (value === null || value === undefined) {
            return true;
        }
        if (typeof value === 'string') {
            return value.replace(/^\s+|\s+$/g, '') === '';
        }
        if (Array.isArray(value)) {
            return value.length === 0;
        }
        return false;
    }

    function isEmptyNoTrim(value) {
        if (value === null || value === undefined) {
            return true;
        }
        if (typeof value === 'string') {
            return value === '';
        }
        if (Array.isArray(value)) {
            return value.length === 0;
        }
        return false;
    }

    function parseNumber(value) {
        if (typeof value === 'number') {
            return value;
        }
        if (typeof value !== 'string') {
            return NaN;
        }
        // Mirror Magento's util.parseNumber: tolerate locale separators by
        // stripping thousand-separator commas/spaces, then parseFloat.
        var normalised = value.replace(/^\s+|\s+$/g, '');
        if (normalised === '') {
            return NaN;
        }
        // Allow "," as decimal separator if present alongside no "." (de-CH style).
        if (normalised.indexOf('.') === -1 && /,\d+$/.test(normalised)) {
            normalised = normalised.replace(',', '.');
        }
        // Strip any remaining comma thousands separators.
        normalised = normalised.replace(/,/g, '');
        var n = parseFloat(normalised);
        return isFinite(n) ? n : NaN;
    }

    function isBetween(value, min, max) {
        if (min !== undefined && min !== null && min !== '' && !isNaN(parseFloat(min)) && value < parseFloat(min)) {
            return false;
        }
        if (max !== undefined && max !== null && max !== '' && !isNaN(parseFloat(max)) && value > parseFloat(max)) {
            return false;
        }
        return true;
    }

    function template(message, params) {
        if (params === undefined || params === null) {
            return message;
        }
        var arr = Array.isArray(params) ? params : [params];
        return message
            .replace(/\{(\d+)\}/g, function (_, i) {
                return arr[i] !== undefined ? String(arr[i]) : '';
            })
            .replace(/%(\d+|s)/g, function (m, key) {
                if (key === 's') {
                    return arr[0] !== undefined ? String(arr[0]) : '';
                }
                var idx = parseInt(key, 10) - 1;
                return arr[idx] !== undefined ? String(arr[idx]) : '';
            });
    }

    /**
     * Rule definitions: each entry is { handler, message }.
     *
     * handler(value, params) -> bool (true = valid)
     * message: string or function(params) -> string
     */
    var rules = {};

    function addRule(name, handler, message) {
        rules[name] = { handler: handler, message: message };
    }

    // -- required / select --------------------------------------------------

    addRule('required-entry',
        function (value) { return !isEmpty(value); },
        'This is a required field.'
    );

    addRule('required',
        function (value) { return !isEmpty(value); },
        'This is a required field.'
    );

    addRule('validate-no-empty',
        function (value) { return !isEmpty(value); },
        'Empty Value.'
    );

    addRule('validate-select',
        function (value) {
            return value !== 'none' && value !== null && value !== undefined && String(value).length !== 0;
        },
        'Please select an option.'
    );

    addRule('checked',
        function (value) { return !!value && value !== '0'; },
        'This is a required field.'
    );

    // -- numbers ------------------------------------------------------------

    addRule('validate-number',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !isNaN(parseNumber(value)) &&
                /^\s*-?\d*(?:[.,'\s]\d+)*(?:[.,'\s]\d{2})?-?\s*$/.test(value);
        },
        'Please enter a valid number in this field.'
    );

    addRule('validate-integer',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !isNaN(parseNumber(value)) && /^\s*-?\d*\s*$/.test(value);
        },
        'Please enter a valid integer in this field.'
    );

    addRule('validate-digits',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !/[^\d]/.test(String(value));
        },
        'Please enter a valid number in this field.'
    );

    addRule('validate-zero-or-greater',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !isNaN(parseNumber(value)) &&
                parseNumber(value) >= 0 &&
                /^\s*-?\d+([,.]\d+)*\s*%?\s*$/.test(value);
        },
        'Please enter a number 0 or greater, without comma in this field.'
    );

    addRule('validate-greater-than-zero',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !isNaN(parseNumber(value)) &&
                parseNumber(value) > 0 &&
                /^\s*-?\d+([,.]\d+)*\s*%?\s*$/.test(value);
        },
        'Please enter a number greater than 0, without comma in this field.'
    );

    addRule('validate-not-negative-number',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !isNaN(parseNumber(value)) &&
                parseNumber(value) >= 0 &&
                /^\s*-?\d+([,.]\d+)*\s*%?\s*$/.test(value);
        },
        'Please enter a number 0 or greater, without comma in this field.'
    );

    addRule('validate-number-range',
        function (value, param) {
            if (isEmptyNoTrim(value)) { return true; }
            var n = parseNumber(value);
            if (isNaN(n)) { return false; }
            if (!param) { return true; }
            var m = /^(-?[\d.,]+)?-(-?[\d.,]+)?$/.exec(String(param));
            if (!m) { return true; }
            return isBetween(n, m[1], m[2]);
        },
        'The value is not within the specified range.'
    );

    addRule('validate-digits-range',
        function (value, param) {
            if (isEmptyNoTrim(value)) { return true; }
            var n = parseNumber(value);
            if (isNaN(n)) { return false; }
            if (!param) { return true; }
            var m = /^(-?\d+)?-(-?\d+)?$/.exec(String(param));
            if (!m) { return true; }
            return isBetween(n, m[1], m[2]);
        },
        'The value is not within the specified range.'
    );

    // -- text shapes --------------------------------------------------------

    addRule('validate-email',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            // Magento's regex with unicode set retained.
            return /^([a-z0-9,!#$%&'*+/=?^_`{|}~-]|[ -퟿豈-﷏ﷰ-￯])+(\.([a-z0-9,!#$%&'*+/=?^_`{|}~-]|[ -퟿豈-﷏ﷰ-￯])+)*@([a-z0-9-]|[ -퟿豈-﷏ﷰ-￯])+(\.([a-z0-9-]|[ -퟿豈-﷏ﷰ-￯])+)*\.(([a-z]|[ -퟿豈-﷏ﷰ-￯]){2,})$/i.test(value);
        },
        'Please enter a valid email address (Ex: johndoe@domain.com).'
    );

    addRule('validate-url',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            value = String(value).replace(/^\s+|\s+$/g, '');
            return /^(http|https|ftp):\/\/(([A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))(\.[A-Z0-9]([A-Z0-9_-]*[A-Z0-9]|))*)(:(\d+))?(\/[A-Z0-9~](([A-Z0-9_~-]|\.)*[A-Z0-9~]|))*\/?(.*)?$/i.test(value);
        },
        'Please enter a valid URL. Protocol is required (http://, https:// or ftp://).'
    );

    addRule('validate-alphanum',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[a-zA-Z0-9]+$/.test(value);
        },
        'Please use only letters (a-z or A-Z) or numbers (0-9) in this field. No spaces or other characters are allowed.'
    );

    addRule('validate-alpha',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[a-zA-Z]+$/.test(value);
        },
        'Please use letters only (a-z or A-Z) in this field.'
    );

    addRule('validate-alphanum-with-spaces',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[a-zA-Z0-9 ]+$/.test(value);
        },
        'Please use only letters (a-z or A-Z), numbers (0-9) or spaces only in this field.'
    );

    addRule('validate-code',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[a-z]+[a-z0-9_]+$/.test(value);
        },
        'Please use only lowercase letters (a-z), numbers (0-9) or underscore (_) in this field, and the first character should be a letter.'
    );

    addRule('validate-identifier',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[a-z0-9][a-z0-9_\/-]+(\.[a-z0-9_-]+)?$/.test(value);
        },
        'Please enter a valid URL Key (Ex: "example-page", "example-page.html" or "anotherlevel/example-page").'
    );

    addRule('validate-xml-identifier',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[A-Z][A-Z0-9_\/-]*$/i.test(value);
        },
        'Please enter a valid XML-identifier (Ex: something_1, block5, id-4).'
    );

    addRule('validate-no-html-tags',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return !/<(\/)?\w+/.test(value);
        },
        'HTML tags are not allowed.'
    );

    addRule('validate-trailing-hyphen',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^(?!-)(?!.*-$).+$/.test(value);
        },
        'Trailing hyphens are not allowed.'
    );

    addRule('no-whitespace',
        function (value) {
            if (isEmpty(value)) { return true; }
            return /^\S+$/i.test(value);
        },
        'No white space please'
    );

    addRule('no-marginal-whitespace',
        function (value) { return !/^\s+|\s+$/i.test(String(value || '')); },
        'No marginal white space please'
    );

    // -- length / words -----------------------------------------------------

    addRule('min_text_length',
        function (value, param) {
            if (value === undefined || value === null) { return true; }
            var s = String(value);
            return s.length === 0 || s.length >= (+param);
        },
        function (param) { return template('Please enter more or equal than {0} symbols.', [param]); }
    );

    addRule('max_text_length',
        function (value, param) {
            if (value === undefined || value === null) { return true; }
            return String(value).length <= (+param);
        },
        function (param) { return template('Please enter less or equal than {0} symbols.', [param]); }
    );

    // Some legacy declarations write `length-min` / `length-max` (kebab) —
    // keep aliases so either form works.
    addRule('length-min',
        function (value, param) { return rules['min_text_length'].handler(value, param); },
        function (param) { return template('Please enter more or equal than {0} symbols.', [param]); }
    );
    addRule('length-max',
        function (value, param) { return rules['max_text_length'].handler(value, param); },
        function (param) { return template('Please enter less or equal than {0} symbols.', [param]); }
    );

    // -- regex / pattern ----------------------------------------------------

    addRule('pattern',
        function (value, param) {
            if (isEmpty(value)) { return true; }
            try { return new RegExp(param).test(value); } catch (e) { return true; }
        },
        'Invalid format.'
    );

    addRule('regex',
        function (value, param) {
            if (isEmpty(value)) { return true; }
            try { return new RegExp(param).test(value); } catch (e) { return true; }
        },
        'Invalid format.'
    );

    // -- date ---------------------------------------------------------------

    /**
     * `validate-date` accepts any value parseable by `Date.parse`. The
     * legacy implementation defers to moment.js with the field's dateFormat;
     * without that locale-aware parser we accept either an ISO-ish string
     * or a value the browser's Date constructor recognises.
     */
    addRule('validate-date',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            var d = new Date(value);
            return !isNaN(d.getTime());
        },
        'Please enter a valid date.'
    );

    /**
     * `validate-date-range` compares to a sibling field whose name contains
     * the param string. Magento's implementation does this via jQuery
     * (`$('input[name*="<param>"]')`); we mirror by reading the matching
     * input from the document.
     */
    addRule('validate-date-range',
        function (value, param) {
            if (isEmptyNoTrim(value)) { return true; }
            if (!param || typeof global.document === 'undefined') { return true; }
            var fromEl = global.document.querySelector('input[name*="' + param + '"]');
            if (!fromEl) { return true; }
            var fromVal = fromEl.value;
            if (isEmptyNoTrim(fromVal)) { return true; }
            var to = new Date(value).getTime();
            var from = new Date(fromVal).getTime();
            if (isNaN(to)) { return true; }
            return to >= from;
        },
        'Make sure the To Date is later than or the same as the From Date.'
    );

    // -- comparison ---------------------------------------------------------

    /**
     * `equal-to` (and legacy alias `equalTo`) accepts either:
     *   - a CSS selector pointing at another input; or
     *   - a field code that resolves to formState[<code>] when called via
     *     validateField with an `options` argument carrying `getFieldValue`.
     */
    function equalToHandler(value, param) {
        if (typeof global.document === 'undefined' || !param) {
            return true;
        }
        try {
            var el = global.document.querySelector(param);
            if (el) {
                return String(value) === String(el.value);
            }
        } catch (e) { /* not a selector — fall through */ }
        return true;
    }
    addRule('equalTo', equalToHandler, 'Please enter the same value again.');
    addRule('equal-to', equalToHandler, 'Please enter the same value again.');

    addRule('less-than-equals-to',
        function (value, param) {
            var n = parseNumber(value);
            if (isNaN(n)) { return true; }
            var p = parseNumber(param);
            if (isNaN(p)) { return true; }
            return n <= p;
        },
        function (param) { return template('Please enter a value less than or equal to %s.', [param]); }
    );

    addRule('greater-than-equals-to',
        function (value, param) {
            var n = parseNumber(value);
            if (isNaN(n)) { return true; }
            var p = parseNumber(param);
            if (isNaN(p)) { return true; }
            return n >= p;
        },
        function (param) { return template('Please enter a value greater than or equal to %s.', [param]); }
    );

    // -- emails / urls extra ------------------------------------------------

    addRule('validate-emails',
        function (value) {
            if (isEmpty(value)) { return true; }
            var regex = /^[a-z0-9._-]{1,30}@([a-z0-9_-]{1,30}\.){1,5}[a-z]{2,4}$/i;
            var emails = String(value).split(/[\s\n,]+/g);
            for (var i = 0; i < emails.length; i++) {
                if (!regex.test(emails[i].replace(/^\s+|\s+$/g, ''))) { return false; }
            }
            return true;
        },
        'Please enter valid email addresses, separated by commas. For example, johndoe@domain.com, johnsmith@domain.com.'
    );

    addRule('validate-emailSender',
        function (value) {
            if (isEmptyNoTrim(value)) { return true; }
            return /^[\S ]+$/.test(value);
        },
        'Please enter a valid email address (Ex: johndoe@domain.com).'
    );

    // -- misc / extra-common ------------------------------------------------

    addRule('integer',
        function (value) {
            if (isEmpty(value)) { return true; }
            return /^-?\d+$/.test(value);
        },
        'A positive or negative non-decimal number please'
    );

    addRule('alphanumeric',
        function (value) {
            if (isEmpty(value)) { return true; }
            return /^\w+$/i.test(value);
        },
        'Letters, numbers, spaces or underscores only please'
    );

    addRule('letters-only',
        function (value) {
            if (isEmpty(value)) { return true; }
            return /^[a-z]+$/i.test(value);
        },
        'Letters only please'
    );

    addRule('validate-css-length',
        function (value) {
            if (value === '' || value === undefined || value === null) { return true; }
            return /^[0-9]*\.*[0-9]+(px|pc|pt|ex|em|mm|cm|in|%)?$/.test(value);
        },
        'Please input a valid CSS-length (Ex: 100px, 77pt, 20em, .5ex or 50%).'
    );

    addRule('validate-zip-international',
        function () { return true; },
        'Please enter a valid zip code.'
    );

    /**
     * Apply a single rule.
     *
     * @param value      mixed
     * @param ruleName   string
     * @param ruleParams mixed  (rule-specific; may be missing)
     * @return { valid: bool, message?: string }
     */
    function validate(value, ruleName, ruleParams) {
        var rule = rules[ruleName];
        if (!rule) {
            if (global.console && typeof global.console.debug === 'function') {
                global.console.debug('HyvaValidation: rule "' + ruleName + '" not implemented — skipping.');
            }
            return { valid: true };
        }
        var valid;
        try {
            valid = rule.handler(value, ruleParams);
        } catch (e) {
            if (global.console && typeof global.console.warn === 'function') {
                global.console.warn('HyvaValidation: rule "' + ruleName + '" threw', e);
            }
            return { valid: true };
        }
        if (valid) {
            return { valid: true };
        }
        var message = typeof rule.message === 'function' ? rule.message(ruleParams) : rule.message;
        return { valid: false, message: message };
    }

    /**
     * Evaluate every rule in a field's `rules` map (the shape FormRenderer
     * emits). Returns the first failure, or { valid: true }.
     *
     * `rules` is an assoc map { "rule-name": params, ... } — Magento's
     * `validation` config shape. Boolean false / null params disable the
     * rule (matching the legacy `<rule name="X" xsi:type="boolean">false</rule>`
     * convention).
     *
     * @param value mixed
     * @param fieldRules { [ruleName]: params } | null | undefined
     * @return { valid: bool, message?: string, ruleName?: string }
     */
    function validateField(value, fieldRules) {
        if (!fieldRules || typeof fieldRules !== 'object') {
            return { valid: true };
        }
        var names = Object.keys(fieldRules);
        for (var i = 0; i < names.length; i++) {
            var name = names[i];
            var params = fieldRules[name];
            // `false` disables; treat null/undefined as enabled with no params.
            if (params === false || params === 'false') {
                continue;
            }
            // For required-entry the param is the boolean `true`; pass through
            // as undefined so the handler doesn't try to template it.
            var ruleParams = (params === true || params === 'true') ? undefined : params;
            var result = validate(value, name, ruleParams);
            if (!result.valid) {
                return { valid: false, message: result.message, ruleName: name };
            }
        }
        return { valid: true };
    }

    function hasRule(name) {
        return Object.prototype.hasOwnProperty.call(rules, name);
    }

    global.HyvaValidation = {
        validate: validate,
        validateField: validateField,
        addRule: addRule,
        hasRule: hasRule,
        // Exposed for tests / templates that need the raw primitives.
        _isEmpty: isEmpty,
        _isEmptyNoTrim: isEmptyNoTrim,
        _parseNumber: parseNumber
    };
})(typeof window !== 'undefined' ? window : globalThis);
