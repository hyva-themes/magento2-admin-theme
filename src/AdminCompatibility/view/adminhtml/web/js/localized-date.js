/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

(() => {
    function formatter(locale, pattern) {
        const numbers = [1, 2, 4].map(width =>
            new Intl.NumberFormat(locale, {useGrouping: false, minimumIntegerDigits: width})
        );
        const [number, padded, year] = numbers;
        if (pattern) {
            return value => pattern.replace(/y+|M+|d+/g, token => {
                if (token[0] === 'y') return year.format(value.getUTCFullYear());
                const part = token[0] === 'M' ? value.getUTCMonth() + 1 : value.getUTCDate();
                return (token.length === 2 ? padded : number).format(part);
            });
        }
        const date = new Intl.DateTimeFormat(locale, {dateStyle: 'short', timeZone: 'UTC', calendar: 'gregory'});
        return value => date.formatToParts(value).map(part =>
            part.type === 'year' ? year.format(value.getUTCFullYear()) : part.value
        ).join('');
    }

    for (const input of document.querySelectorAll('[data-localized-date]:not([disabled])')) {
        const control = document.getElementById(input.dataset.localizedDate);
        if (!control || !control.form || control.form !== input.form) continue;
        const format = formatter(input.dataset.dateLocale, input.dataset.datePattern);
        const sync = () => { input.value = control.value ? format(new Date(control.value + 'T00:00:00Z')) : ''; };
        control.disabled = false;
        control.addEventListener('input', sync);
        control.addEventListener('change', sync);
    }
})();
