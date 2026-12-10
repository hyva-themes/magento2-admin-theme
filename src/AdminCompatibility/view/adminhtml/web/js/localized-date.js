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
            // ICU date and time fields as Magento's PHP form prints them; the value is a wall time read as UTC.
            const period = new Intl.DateTimeFormat(locale, {hour: 'numeric', hour12: true, timeZone: 'UTC'});
            return value => pattern.replace(/y+|M+|d+|H+|h+|m+|s+|a/g, token => {
                // ICU "yy" is the two-digit year; any other length the full year.
                if (token === 'yy') return padded.format(value.getUTCFullYear() % 100);
                if (token[0] === 'y') return year.format(value.getUTCFullYear());
                if (token === 'a') return period.formatToParts(value).find(part => part.type === 'dayPeriod')?.value ?? '';
                const part = {
                    M: value.getUTCMonth() + 1,
                    d: value.getUTCDate(),
                    H: value.getUTCHours(),
                    h: value.getUTCHours() % 12 || 12,
                    m: value.getUTCMinutes(),
                    s: value.getUTCSeconds(),
                }[token[0]];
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
        const parse = value => new Date(value.includes('T') ? value + (value.length === 16 ? ':00Z' : 'Z') : value + 'T00:00:00Z');
        const sync = () => { input.value = control.value ? format(parse(control.value)) : ''; };
        control.disabled = false;
        control.addEventListener('input', sync);
        control.addEventListener('change', sync);
    }
})();
