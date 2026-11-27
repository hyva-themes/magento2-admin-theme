/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

import { Extension } from '@tiptap/core';
import { parseEditorMarkup, rewriteAttributes, style } from './markup.js';

const marker = 'data-hyva-rich-align';
const types = ['paragraph', 'heading'];
const values = ['left', 'center', 'right', 'justify'];
const blocks = 'p, h1, h2, h3, h4, h5, h6';

export const AdminTextAlignment = Extension.create({
    name: 'adminTextAlignment',
    addGlobalAttributes() {
        return [{
            types,
            attributes: {
                textAlignment: {
                    default: null,
                    parseHTML: element => element.getAttribute(marker),
                    renderHTML: ({ textAlignment }) => values.includes(textAlignment) ? { [marker]: textAlignment } : {},
                },
            },
        }];
    },
    addCommands() {
        return {
            setAdminTextAlignment: value => ({ commands }) => {
                if (value !== null && !values.includes(value)) return false;
                const results = types.map(type => commands.updateAttributes(type, { textAlignment: value }));
                return results.some(Boolean);
            },
        };
    },
});

export function prepareTextAlignment(fragment) {
    let aligned = false;
    for (const element of fragment.querySelectorAll(blocks)) {
        const value = /^\s*text-align\s*:\s*(left|center|right|justify)\s*;?\s*$/i.exec(element.getAttribute(style))?.[1];
        if (!value) continue;
        element.removeAttribute(style);
        element.setAttribute(marker, value.toLowerCase());
        aligned = true;
    }
    const children = [...fragment.childNodes];
    if (aligned && children.every(node => node instanceof Element ? node.matches(blocks)
        : node.nodeType === Node.TEXT_NODE && !node.textContent.trim())) {
        children.filter(node => node.nodeType === Node.TEXT_NODE).forEach(node => node.remove());
    }
}

export function restoreTextAlignment(html) {
    if (!html.includes(marker)) return html;
    const template = parseEditorMarkup(html);
    for (const element of template.content.querySelectorAll(`[${marker}]`)) {
        const alignment = element.getAttribute(marker);
        element.removeAttribute(marker);
        if (values.includes(alignment)) element.setAttribute(style, `text-align: ${alignment};`);
    }
    return rewriteAttributes(template.innerHTML, name => name === style ? 'style' : name);
}
