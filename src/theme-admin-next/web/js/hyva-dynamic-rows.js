/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 *
 * Alpine x-data factory for the `dynamicRows` UI-component primitive
 * (issue #04 of the product-form-parity initiative).
 *
 * Inputs (passed by `dynamic-rows.phtml` from the resolver-emitted entry):
 *   - rows:      initial rows (list of row state objects, keyed by column code)
 *   - emptyRow:  row-shaped object cloned for new rows (defaults seeded
 *                from each column's `default`)
 *   - dataScope: parent collection key under the outer form's input-name
 *                scope (e.g. `tier_price`)
 *
 * Public API consumed by the template:
 *   - addRow()              — append a fresh row (clone of emptyRow)
 *   - removeRow(index)      — drop the row at index
 *   - moveUp(index) / moveDown(index) — reorder
 *
 * Save serialisation (`<parent>[<dataScope>][<index>][<column>]`) is
 * driven by the cell input `name` attributes the template generates via
 * `x-bind:name`, so the legacy controller receives the same POST shape it
 * does from the legacy admin. Once issue #03 (FormSerialiser) lands, this
 * native-form path is supplemented by its FormData builder; the binding
 * here stays correct either way.
 */
(function (global) {
    'use strict';

    function deepClone(value) {
        // Cells hold scalars or short arrays (e.g. multiselect ids). JSON
        // round-trip is cheap, predictable, and avoids carrying references
        // between row instances.
        try {
            return JSON.parse(JSON.stringify(value));
        } catch (e) {
            return Object.assign({}, value);
        }
    }

    global.hyvaDynamicRows = function (config) {
        config = config || {};
        var emptyRow = config.emptyRow || {};

        return {
            rows: Array.isArray(config.rows) ? config.rows.slice() : [],
            emptyRow: emptyRow,
            dataScope: config.dataScope || '',

            addRow: function () {
                this.rows.push(deepClone(this.emptyRow));
            },

            removeRow: function (index) {
                if (index < 0 || index >= this.rows.length) {
                    return;
                }
                this.rows.splice(index, 1);
            },

            moveUp: function (index) {
                if (index <= 0 || index >= this.rows.length) {
                    return;
                }
                var swap = this.rows[index - 1];
                this.rows[index - 1] = this.rows[index];
                this.rows[index] = swap;
                // Mutating array elements in-place can elude Alpine's
                // reactivity in some browsers; reassign to a fresh array so
                // the `<template x-for>` re-renders cleanly.
                this.rows = this.rows.slice();
            },

            moveDown: function (index) {
                if (index < 0 || index >= this.rows.length - 1) {
                    return;
                }
                var swap = this.rows[index + 1];
                this.rows[index + 1] = this.rows[index];
                this.rows[index] = swap;
                this.rows = this.rows.slice();
            }
        };
    };
})(window);
