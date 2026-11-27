/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

export const style = 'data-hyva-table-style';

export function rewriteAttributes(html, rename) {
    return html.replace(/<!--[\s\S]*?(?:-->|$)|(<[a-z][\w:-]*)(?=[\s/>])((?:[^"'<>]|"[^"]*"|'[^']*')*)>/gi,
        (tag, start, attributes) => start ? start + attributes.replace(
            /([\t\n\f\r ]+)([^\t\n\f\r /"'<>=]+)([\t\n\f\r ]*=[\t\n\f\r ]*(?:"[^"]*"|'[^']*'|[^\t\n\f\r >]+))?/g,
            (attribute, space, name, value = '') => space + rename(name) + value
        ) + '>' : tag);
}

export function parseEditorMarkup(html, original = false) {
    const template = document.createElement('template');
    let reserved = false;
    // Keep authored CSS inert until it is serialized back into the source field.
    template.innerHTML = rewriteAttributes(html, name => {
        const lower = name.toLowerCase();
        if (original && (lower.startsWith('data-hyva-table-') || lower === 'data-hyva-rich-align')) reserved = true;
        return lower === 'style' ? style : name;
    });
    return reserved ? null : template;
}
