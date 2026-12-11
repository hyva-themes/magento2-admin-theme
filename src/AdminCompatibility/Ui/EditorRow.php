<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Magento\Framework\Escaper;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Template;

/**
 * Editor row (design system EditorRow, record inputs I-15 and I-16): content that is edited somewhere else (Hyvä CMS,
 * Page Builder). The editor's name and state, its date, the button that opens the editor, "⋯" for the rest, and an
 * optional strip under it: what shoppers see (info) or an offer to move to another editor (brand).
 *
 * Print it with render(); the class constants are for markup a script builds. See docs/ui-components.md.
 */
class EditorRow
{
    /** The row and its strip. */
    public const ROOT = 'grid min-w-0';

    /** The main part: a white box with a hairline; it gives up its bottom corners to a strip that is not hidden. */
    public const MAIN = 'flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 rounded-control border border-line bg-surface p-3'
        . ' [&:has(+:not([hidden]))]:rounded-b-none';

    /** A dashed main part: a draft that is not live yet (the live row stays above it). */
    public const MAIN_PENDING = 'border-dashed bg-subtle';

    /** The 32px icon tile; TILE_BRAND tints it for Hyvä CMS. */
    public const TILE = 'grid size-8 flex-none place-items-center rounded-control-sm bg-subtle text-secondary';

    public const TILE_BRAND = 'grid size-8 flex-none place-items-center rounded-control-sm bg-accent-subtle text-accent-strong';

    public const TILE_ICON = 'size-3.5';

    /** Name, state badge and the date (META on its own line). */
    public const TEXT = 'flex min-w-36 flex-1 basis-0 flex-wrap items-center gap-x-2';

    public const NAME = 'text-body font-medium text-ink';

    public const META = 'basis-full text-small text-secondary';

    /** The state badge: a small StatusPill. */
    public const BADGE = 'min-h-4.5 px-1.5 py-0 text-[.6875rem]/4';

    /** Edit and "⋯", on the row's line (under the name, at the end, when the row is narrow). */
    public const ACTIONS = 'ms-auto flex flex-none items-center gap-1';

    /** The strip under the main part: what shoppers see (STRIP_INFO) or an upgrade offer (STRIP_BRAND). */
    public const STRIP = '-mt-px flex min-w-0 flex-wrap items-start gap-x-2 gap-y-2.5 rounded-b-control border p-3 text-small';

    public const STRIP_INFO = 'border-line bg-subtle text-secondary';

    public const STRIP_BRAND = 'border-accent-line bg-accent-subtle text-secondary';

    public const STRIP_ICON = 'mt-0.75 size-3.5 flex-none text-muted';

    public const STRIP_ICON_BRAND = 'mt-0.75 size-3.5 flex-none text-accent-strong';

    public const STRIP_TEXT = 'grid min-w-[min(14rem,100%)] flex-1 basis-0 gap-0.5';

    public const STRIP_TITLE = 'font-semibold text-accent-strong';

    /** The strip's own action (Use Hyvä CMS…), on its line. */
    public const STRIP_ACTION = 'ms-auto -my-1 flex flex-none items-center gap-2';

    /** A menu item with a second line that says what happens ("Shoppers see … again; nothing is deleted"). */
    public const MENU_ITEM_TWO_LINES = 'h-auto items-start py-2';

    public const MENU_ITEM_TEXT = 'grid min-w-0 gap-0.5 whitespace-normal';

    public const MENU_ITEM_NOTE = 'text-small text-secondary';

    /** The text of a row without an editor of its own (plain text, a folded fallback): under the main part. */
    public const BELOW = 'mt-2 grid min-w-0 gap-2';

    /**
     * @param array{
     *     id: string,
     *     name: Phrase|string,
     *     icon?: string,
     *     brand?: bool,
     *     pending?: bool,
     *     badge?: array{label: Phrase|string, tone?: string}|null,
     *     meta?: Phrase|string|null,
     *     action?: array<string, mixed>|null,
     *     menu?: list<array<string, mixed>>,
     *     menuLabel?: Phrase|string,
     *     strip?: array<string, mixed>|null,
     *     after?: string,
     *     data?: array<string, Phrase|string|int|null>,
     *     hidden?: bool
     * } $row
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer called from templates, like StatusPill::render().
    public static function render(Template $block, array $row): string
    {
        $block->assign('hyvaAdminEditorRow', $row);
        try {
            return $block->fetchView($block->getTemplateFile('Hyva_AdminCompatibility::ui/editor-row.phtml'));
        } finally {
            $block->assign('hyvaAdminEditorRow', null);
        }
    }

    /**
     * data-* attributes as HTML (leading space, values escaped for a double-quoted attribute). Plain names only: an
     * escaped value is not safe as an attribute name, so any other key is dropped; null or true prints the bare name,
     * false prints nothing.
     *
     * @param array<string, Phrase|string|int|bool|null> $data
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure helper for the template.
    public static function dataHtml(Escaper $escaper, array $data): string
    {
        $html = '';
        foreach ($data as $name => $value) {
            $name = strtolower((string) $name);
            if ($value === false || !preg_match('/\A[a-z][a-z0-9_-]*\z/', $name)) {
                continue;
            }
            $html .= ' data-' . $name;
            if ($value !== null && $value !== true) {
                $html .= '="' . $escaper->escapeHtmlAttr((string) $value) . '"';
            }
        }
        return $html;
    }
}
