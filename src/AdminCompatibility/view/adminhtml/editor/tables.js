/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

import { Extension } from '@tiptap/core';
import { Table, TableKit } from '@tiptap/extension-table';
import { parseEditorMarkup as parseTableMarkup, rewriteAttributes, style } from './markup.js';

export { parseTableMarkup };

const attrs = 'data-hyva-table-attributes';
const structure = 'data-hyva-table-structure';
const part = 'data-hyva-table-section';
const inline = 'data-hyva-table-inline';
const sections = ['thead', 'tbody', 'tfoot'];
const structuralMarkup = 'table, tr, th, td';
const blockMarkup = 'p, h1, h2, h3, h4, h5, h6, blockquote, pre, ul, ol, img, hr';

export const AdminTables = Extension.create({
    name: 'adminTables',
    addExtensions() {
        return [
            TableKit.configure({ table: false }),
            Table.configure({ View: null }).extend({ renderHTML: ({ HTMLAttributes }) => ['table', HTMLAttributes, ['tbody', 0]] }),
        ];
    },
    addGlobalAttributes() {
        const attribute = name => ({
            default: null,
            parseHTML: element => element.getAttribute(name),
            renderHTML: values => values[name] ? { [name]: values[name] } : {},
        });
        return [
            { types: ['table', 'tableRow', 'tableCell', 'tableHeader'], attributes: { [attrs]: attribute(attrs) } },
            { types: ['table'], attributes: { [structure]: attribute(structure) } },
            { types: ['tableRow'], attributes: { [part]: attribute(part) } },
            { types: ['tableCell', 'tableHeader'], attributes: { [inline]: attribute(inline) } },
        ];
    },
});

function hasOnly(element, selector) {
    return [...element.childNodes].every(node => node.nodeType === Node.TEXT_NODE
        ? !node.textContent.trim() : node instanceof Element && node.matches(selector));
}

function attributes(element) {
    return [...element.attributes].map(attribute => [attribute.name, attribute.value]);
}

function remember(metadata, value) {
    const key = String(metadata.size);
    metadata.set(key, value);
    return key;
}

function preserveAttributes(element, metadata) {
    const preserved = attributes(element).filter(([name]) => !['colspan', 'rowspan', structure, part, inline].includes(name));
    for (const [name] of preserved) element.removeAttribute(name);
    if (preserved.length) element.setAttribute(attrs, remember(metadata, preserved));
}

function normalizeCell(cell) {
    for (const name of ['colspan', 'rowspan']) {
        if (cell.getAttribute(name) === '1') cell.removeAttribute(name);
    }
    const contents = [...cell.childNodes];
    const hasBlocks = contents.some(node => node instanceof Element && node.matches(blockMarkup));
    if (!hasBlocks) cell.setAttribute(inline, '1');
    if (hasOnly(cell, 'br') && contents.filter(node => node instanceof Element).length <= 1) {
        cell.replaceChildren(cell.ownerDocument.createElement('p'));
        return;
    }
    let paragraph;
    for (const node of contents) {
        if (node instanceof Element && node.matches(blockMarkup)) {
            paragraph = null;
            continue;
        }
        if (!paragraph && hasBlocks && node.nodeType === Node.TEXT_NODE && !node.textContent.trim()) {
            node.remove();
            continue;
        }
        if (!paragraph) {
            paragraph = cell.ownerDocument.createElement('p');
            node.before(paragraph);
        }
        paragraph.append(node);
    }
}

function columns(group) {
    if (!group) return [];
    if (group.attributes.length || !group.children.length || !hasOnly(group, 'col')) return null;
    const widths = [...group.children].map(column => column.attributes.length === 1
        ? /^\s*width\s*:\s*(\d+(?:\.\d+)?)%\s*;?\s*$/i.exec(column.getAttribute(style))?.[1]
        : undefined);
    return widths[0] && widths.every(width => width === widths[0]) ? [...group.children].map(attributes) : null;
}

export function prepareTables(root, metadata) {
    for (const table of root.querySelectorAll('table')) {
        if (table.parentElement?.closest('table, [data-content-type]') || !hasOnly(table, 'colgroup, thead, tbody, tfoot')) return false;
        const children = [...table.children];
        const tags = children.map(element => element.localName);
        const expected = ['colgroup', ...sections].filter(tag => tags.includes(tag));
        if (tags.join() !== expected.join() || !tags.some(tag => sections.includes(tag))) return false;
        const widths = columns(table.querySelector(':scope > colgroup'));
        if (!widths) return false;
        const groups = children.filter(element => sections.includes(element.localName));
        const nodes = [table, ...table.querySelectorAll('thead, tbody, tfoot, tr, th, td')];
        if (nodes.some(element => [...element.attributes].some(({name}) => name.startsWith('on')))) {
            return false;
        }
        const rows = table.ownerDocument.createElement('tbody');
        const properties = { groups: {}, columns: widths };
        for (const group of groups) {
            const name = group.localName;
            if (!hasOnly(group, 'tr')) return false;
            properties.groups[name] = attributes(group);
            for (const row of group.children) {
                if (!hasOnly(row, 'th, td') || !row.children.length) return false;
                row.replaceChildren(...row.children);
                for (const cell of row.children) normalizeCell(cell);
                row.setAttribute(part, name);
            }
            rows.append(...group.children);
        }
        if (!rows.children.length) return false;
        table.replaceChildren(rows);
        table.setAttribute(structure, remember(metadata, properties));
        for (const element of [table, ...table.querySelectorAll('tr, th, td')]) preserveAttributes(element, metadata);
    }
    return true;
}

export function compareTableMarkup(html) {
    const template = parseTableMarkup(html);
    for (const node of template.content.querySelectorAll(structuralMarkup)) {
        const ordered = attributes(node).sort(([first], [second]) => first.localeCompare(second));
        for (const [name] of ordered) node.removeAttribute(name);
        for (const [name, value] of ordered) node.setAttribute(name, value);
    }
    return template.innerHTML;
}

function restoreAttributes(element, pairs) {
    for (const [name, value] of pairs ?? []) element.setAttribute(name, value);
}

export function restoreTables(html, metadata) {
    const template = parseTableMarkup(html);
    for (const table of template.content.querySelectorAll(`table[${structure}]`)) {
        const properties = metadata.get(table.getAttribute(structure));
        table.removeAttribute(structure);
        if (!properties?.groups) continue;
        const rows = [...table.rows];
        const sectionOf = row => sections.includes(row.getAttribute(part)) ? row.getAttribute(part) : null;
        let section = rows.map(sectionOf).find(Boolean) ?? 'tbody';
        let group;
        table.replaceChildren();
        if (properties.columns.length && rows.length) {
            const count = [...rows[0].cells].reduce((total, cell) => total + cell.colSpan, 0);
            const columns = table.ownerDocument.createElement('colgroup');
            for (let index = 0; index < count; index++) {
                const column = table.ownerDocument.createElement('col');
                restoreAttributes(column, count === properties.columns.length
                    ? properties.columns[index] : [[style, `width: ${100 / count}%;`]]);
                columns.append(column);
            }
            table.append(columns);
        }
        for (const row of rows) {
            section = sectionOf(row) ?? section;
            if (group?.localName !== section) {
                group = table.ownerDocument.createElement(section);
                restoreAttributes(group, properties.groups[section]);
                table.append(group);
            }
            row.removeAttribute(part);
            group.append(row);
        }
    }
    for (const row of template.content.querySelectorAll(`[${part}]`)) row.removeAttribute(part);
    for (const cell of template.content.querySelectorAll(`td[${inline}], th[${inline}]`)) {
        const paragraph = cell.firstElementChild;
        cell.removeAttribute(inline);
        if (cell.childNodes.length === 1 && paragraph?.localName === 'p' && !paragraph.attributes.length) {
            cell.replaceChildren(...(paragraph.childNodes.length ? paragraph.childNodes : ['\u00a0']));
        }
    }
    for (const element of template.content.querySelectorAll(`[${attrs}]`)) {
        const preserved = metadata.get(element.getAttribute(attrs));
        element.removeAttribute(attrs);
        if (Array.isArray(preserved)) restoreAttributes(element, preserved);
    }
    return rewriteAttributes(template.innerHTML, name => name === style ? 'style' : name);
}
