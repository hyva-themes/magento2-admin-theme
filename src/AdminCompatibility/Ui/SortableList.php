<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Magento\Framework\Escaper;

/**
 * Rows the merchant reorders by dragging a grip or from the keyboard (sortable-list.js, which every native page loads once it has a sortable list).
 * Put attribute() on the list; each row is a [data-sortable-item="Name"] child holding a [data-sortable-handle] button,
 * and optionally a [data-sortable-position] number and a [data-sortable-order] input that posts the position.
 *
 * The class constants draw the data grid's frame: FRAME (grey, the column headings sit on it) around LIST (the white
 * block), whose rows take ITEM and the row's own grid; HANDLE and POSITION start a row.
 */
class SortableList
{
    public const FRAME = 'min-w-0 rounded-panel bg-subtle px-1 pb-1';
    public const HEAD = 'min-h-10 items-center gap-x-3 ps-2.5 pe-4 text-small font-medium whitespace-nowrap text-muted';
    public const LIST = 'm-0 grid min-w-0 list-none rounded-[calc(var(--radius-panel)-.25rem)] bg-surface p-1'
        . ' shadow-[inset_0_0_0_1px_var(--color-line),var(--shadow-control)] data-[sortable-dragging]:select-none';
    // A row is a card on hover, lifted while held; the hairlines beside a hovered, held or picked-up row fade out.
    public const ITEM = 'group/sortable relative min-h-11 rounded-[calc(var(--radius-panel)-.5rem)] bg-surface py-1'
        . ' ps-1.5'
        . ' pe-3 motion-safe:transition-[background-color,box-shadow] motion-safe:duration-(--duration-fast)'
        . ' hover:bg-muted-surface before:pointer-events-none before:absolute before:inset-x-3 before:top-0 before:h-px'
        . " before:bg-line before:content-[''] first:before:hidden hover:before:opacity-0 [:hover+&]:before:opacity-0"
        . ' [[data-sortable-dragging]>&]:before:opacity-0 data-[sortable-lifted]:before:opacity-0'
        . ' [[data-sortable-lifted]+&]:before:opacity-0 data-[sortable-held]:z-3 data-[sortable-held]:bg-surface'
        . ' data-[sortable-held]:shadow-(--shadow-lifted) data-[sortable-lifted]:z-3'
        . ' data-[sortable-lifted]:bg-accent-subtle';
    public const HANDLE = 'inline-grid h-8 w-6 shrink-0 cursor-grab touch-none place-items-center rounded-tile'
        . ' text-hint'
        . ' hover:bg-control-hover hover:text-secondary group-hover/sortable:text-secondary'
        . ' group-data-[sortable-held]/sortable:cursor-grabbing group-data-[sortable-held]/sortable:text-ink'
        . ' group-data-[sortable-lifted]/sortable:text-ink disabled:cursor-not-allowed disabled:text-disabled'
        . ' disabled:hover:bg-transparent';
    public const POSITION = 'ms-1 inline-block min-w-6 text-small text-muted tabular-nums';

    /**
     * The data-sortable-list attribute, carrying the screen reader announcements for moving items.
     *
     * @param Escaper $escaper
     * @param array<string,string> $labels Replacements for the announcements below (%1 name, %2 position, %3 count).
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function attribute(Escaper $escaper, array $labels = []): string
    {
        $labels += [
            'handle' => (string) __('Move %1, position %2'),
            'lifted' => (string) __(
                '%1 picked up, position %2 of %3. Arrow keys move it, Space drops it, Escape cancels.'
            ),
            'position' => (string) __('%1, position %2 of %3'),
            'dropped' => (string) __('%1 dropped at position %2 of %3'),
            'moved' => (string) __('Moved %1 to position %2 of %3'),
            'cancelled' => (string) __('Cancelled. %1 is back at position %2 of %3'),
        ];

        return ' data-sortable-list="' . $escaper->escapeHtmlAttr(json_encode($labels, JSON_THROW_ON_ERROR)) . '"';
    }

    /**
     * The handle's name before the script renumbers it, for markup that must read well before it runs.
     *
     * @param string $name
     * @param int $position
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function handleLabel(string $name, int $position): string
    {
        return (string) __('Move %1, position %2', $name, $position);
    }
}
