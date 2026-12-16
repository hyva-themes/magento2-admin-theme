<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Ui;

class ControlClasses
{
    // Hum Backstage buttons: 36px with radius 10 (30/7 small, 42/12 large), weight 560 with -0.003em tracking.
    private const BUTTON_FRAME = 'ha-button inline-flex cursor-pointer items-center justify-center'
        . ' gap-2 border font-[560] tracking-[-.003em] whitespace-nowrap'
        . ' disabled:cursor-not-allowed disabled:opacity-65 aria-disabled:cursor-not-allowed aria-disabled:opacity-65';

    private const BUTTON_SIZE = 'min-h-(--size-control) rounded-control py-1.5 text-body';
    // A default-size text button's inline padding (a named part, so a theme style override reaches every button).
    private const BUTTON_PADDING = 'px-4';
    private const BUTTON_BASE = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' ' . self::BUTTON_PADDING;
    // Secondary: white with a neutral edge and shadow-xs; it follows the surface it sits on (ha-tone-brand).
    private const SECONDARY = 'ha-button-secondary border-line-strong bg-surface text-ink shadow-(--shadow-control) ha-accent-hover'
        . ' hover:border-line-hover';
    // Tertiary: text only, a neutral hover fill.
    private const QUIET = 'ha-button-quiet border-transparent bg-transparent text-ink ha-accent-hover';
    // A quiet action with words reads as a link: accent text, underlined, nothing behind it until hover.
    private const LINK = 'ha-button-link border-transparent bg-transparent text-accent underline underline-offset-3'
        . ' decoration-accent/35 hover:text-accent-strong hover:decoration-current';
    // Disabled, it greys out (muted fill, disabled text, no shadow) rather than fading, as the design's buttons do.
    private const PRIMARY = 'ha-button-primary border-action bg-action text-accent-ink ha-accent-fill'
        . ' disabled:border-transparent disabled:bg-muted-surface disabled:text-disabled disabled:opacity-100 disabled:shadow-none'
        . ' aria-disabled:border-transparent aria-disabled:bg-muted-surface aria-disabled:text-disabled aria-disabled:opacity-100'
        . ' aria-disabled:shadow-none';
    // Destructive: only for the confirm button of an irreversible action, in a dialog or review step.
    private const DESTRUCTIVE = 'ha-button-destructive border-danger-fill bg-danger-fill text-white hover:border-danger'
        . ' hover:bg-danger focus-visible:outline-danger';
    // Direction E secondary: a soft accent tint without a border, for page-level actions next to the primary.
    private const TINTED = 'ha-button-tinted border-transparent bg-accent-subtle text-accent-strong hover:bg-accent-muted';

    private const SIZES = [
        'small' => ['min-h-(--size-control-sm) rounded-control-sm text-small', 'px-3 py-1', 'w-(--size-control-sm)'],
        'default' => [self::BUTTON_SIZE, self::BUTTON_PADDING, 'w-(--size-control)'],
        'large' => ['min-h-(--size-control-lg) rounded-control-lg text-body', 'px-5 py-2', 'w-(--size-control-lg)'],
        'xl' => ['min-h-13 rounded-control-lg text-large', 'px-5 py-2.5', 'w-13'],
    ];

    // Fields: an edge in border-control with shadow-xs; on every focus a 2px accent edge and a 3px halo that ease in;
    // read-only is a quiet grey fill; invalid is the same focus shape in red. 16px text under 768px for iOS.
    private const INPUT_EDGE = 'border border-line-strong bg-surface';
    private const INPUT_BASE = 'ha-input min-w-0 rounded-control ' . self::INPUT_EDGE . ' px-3 py-1.5 text-body'
        . self::INPUT_STATES;
    private const INPUT_STATES = ' text-ink shadow-(--shadow-control) placeholder:text-hint hover:border-line-hover'
        . ' max-md:text-large'
        . ' focus:border-focus focus:shadow-[0_0_0_1px_var(--color-focus),0_0_0_4px_var(--focus-halo)] focus:outline-none'
        . ' motion-safe:transition-[border-color,box-shadow] motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-out)'
        . ' [&[readonly]]:border-line [&[readonly]]:bg-subtle [&[readonly]]:text-secondary [&[readonly]]:shadow-none'
        . ' aria-invalid:border-danger'
        . ' aria-invalid:focus:shadow-[0_0_0_1px_var(--color-danger),0_0_0_4px_var(--focus-halo-error)]'
        . ' disabled:cursor-not-allowed disabled:border-line disabled:bg-muted-surface disabled:text-disabled'
        . ' disabled:shadow-none';

    public const BUTTON = self::BUTTON_BASE . ' ' . self::SECONDARY;
    public const QUIET_BUTTON = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' px-1.5 ' . self::LINK;
    // Entries in menus and lists of sections: plain until hovered, like menu items.
    public const MENU_ITEM = self::BUTTON_BASE . ' ' . self::QUIET;
    // A view's menu, opened beside its tab by a right-click, Shift+F10 or a button (grid views, dashboard views).
    // Hum Backstage Menu: 224px at least, 6px inside, radius-lg. Laid out as a grid only while open, so a closed
    // popover keeps the browser's display: none instead of sitting invisible (and clickable) in the page.
    public const VIEW_MENU = 'ha-pop fixed inset-auto m-0 hidden open:grid min-w-56 max-w-[calc(100vw-1rem)] gap-px'
        . ' rounded-panel border border-line bg-surface p-1.5 text-ink shadow-(--shadow-overlay)';
    // Menu rows: 36px (44px on touch), 8px inside with an 8px gap, radius-tile so they sit concentric in the panel.
    private const MENU_ROW = 'min-h-(--size-control) rounded-tile py-1.5 text-body pointer-coarse:min-h-11';
    public const VIEW_MENU_ITEM = self::BUTTON_FRAME . ' ' . self::MENU_ROW . ' ' . self::QUIET
        . ' w-full justify-start px-2 text-start font-normal';
    public const VIEW_MENU_LABEL = 'px-2 pt-2 pb-1 text-caption font-medium text-muted truncate';
    // A destructive entry (Delete, Cancel order…): red at rest, a red tint on hover and focus; it comes last, after a
    // VIEW_MENU_SEPARATOR. Pair the item's icon with MENU_ICON; the icon takes the item's colour.
    public const VIEW_MENU_ITEM_DESTRUCTIVE = self::BUTTON_FRAME . ' ' . self::MENU_ROW
        . ' ha-button-quiet w-full justify-start border-transparent bg-transparent px-2 text-start font-normal'
        . ' text-danger hover:bg-danger-subtle focus-visible:bg-danger-subtle'
        . ' motion-safe:transition-colors motion-safe:duration-(--duration-fast)';
    // A full-bleed rule between groups of menu items (inside a VIEW_MENU).
    public const VIEW_MENU_SEPARATOR = '-mx-1.5 my-1.5 h-px border-0 bg-line';
    // A menu item's 16px leading icon: tertiary at rest, secondary while its item is hovered or focused.
    public const MENU_ICON = 'size-4 flex-none text-muted group-hover/item:text-secondary group-focus-visible/item:text-secondary';
    public const MENU_ICON_DESTRUCTIVE = 'size-4 flex-none text-current';

    /** The tooltip (tooltips.js): the white Float surface shared by menus and popovers, a few words, never links. */
    public const TOOLTIP = 'ha-tooltip pointer-events-none fixed inset-auto z-100 m-0 w-max rounded-control border-0 bg-surface'
        . ' px-2.5 py-1.5 text-xs/[inherit] font-medium wrap-anywhere text-ink shadow-(--shadow-float)';
    // The row "⋯" trigger: a 30px icon button on a white plate that shows while its row (group/row) is hovered, has
    // focus inside or its menu is open, while the grid is used from the keyboard (data-grid-keys on an ancestor), and
    // always on touch screens, where it drops the plate.
    public const ROW_MORE = 'ha-row-more inline-grid size-(--size-control-sm) flex-none cursor-pointer place-items-center'
        . ' rounded-control-sm border-0 bg-surface p-0 text-secondary shadow-[0_0_0_1px_var(--color-line),var(--shadow-control)]'
        . ' hover:text-ink active:scale-94 aria-expanded:text-ink'
        . ' opacity-0 group-hover/row:opacity-100 group-focus-within/row:opacity-100 focus-visible:opacity-100'
        . ' aria-expanded:opacity-100 in-data-grid-keys:opacity-100'
        . ' motion-safe:transition-[opacity,scale] motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-out)'
        . ' pointer-coarse:size-11 pointer-coarse:bg-transparent pointer-coarse:text-muted pointer-coarse:opacity-100'
        . ' pointer-coarse:shadow-none';
    public const PRIMARY_BUTTON = self::BUTTON_BASE . ' ' . self::PRIMARY;
    public const ICON_BUTTON = self::BUTTON_FRAME . ' ' . self::BUTTON_SIZE . ' ' . self::QUIET
        . ' w-(--size-control) flex-none px-0';
    // Fields follow the density (32px in Compact); buttons keep 36px in either density.
    public const INPUT = self::INPUT_BASE . ' min-h-(--size-field) w-full';
    // The design system's input-sm for dense places (wizard steps, a quantity in a list row): 30px, 13px text, the
    // small radius. Touch screens get the full field height.
    public const SMALL_INPUT = 'ha-input min-w-0 rounded-control-sm ' . self::INPUT_EDGE . ' px-3 py-1 text-small'
        . self::INPUT_STATES . ' min-h-(--size-control-sm) w-full pointer-coarse:min-h-(--size-field)';
    public const INLINE_INPUT = self::INPUT_BASE . ' ha-input-inline min-h-(--size-field) w-auto max-w-full';
    public const TEXTAREA = self::INPUT_BASE . ' min-h-24 w-full resize-y';
    public const MULTISELECT = self::INPUT_BASE . ' min-h-24 w-full';
    public const COLOR_INPUT = 'ha-input h-8 w-9.5 flex-none cursor-pointer rounded-control border border-line-strong bg-surface p-0.75';
    // Checkboxes and radios (choice.css draws every state): the same classes for both, so a script may flip the type.
    public const CHECK = 'ha-check mt-[.15em] size-4 flex-none';
    public const CHOICE = 'ha-choice inline-flex min-h-7 cursor-pointer items-start gap-2';
    // Switches (switch.css draws every state, Switch icons included): an <input type="checkbox" role="switch"> with
    // SWITCH on its own, or a SWITCH_LABEL wrapping a SWITCH_INPUT followed by <span class="SWITCH_TRACK">.
    public const SWITCH = 'ha-switch';
    public const SWITCH_LABEL = 'ha-picker-switch relative w-fit';
    public const SWITCH_INPUT = 'peer absolute inset-0 z-1 m-0 size-full cursor-pointer opacity-0 disabled:cursor-not-allowed';
    public const SWITCH_TRACK = 'ha-picker-track';
    public const HELP ='ha-help text-small text-muted';
    public const HELP_ERROR = 'ha-help ha-help-error text-small text-danger';
    public const LABEL = 'ha-label text-small font-medium text-secondary';
    // A record field's label (product/field.phtml): above its control, in the default text colour; an optional field
    // ends it with OPTIONAL_MARK "(optional)", a required one carries no marker.
    public const FIELD_LABEL = 'ha-label text-small font-medium text-ink';
    public const OPTIONAL_MARK = 'font-normal text-muted';
    public const FIELD = 'ha-field grid min-w-0 gap-1.5';
    // Input group: a unit or currency joined to its input (€ before a price, kg after a weight, the storefront
    // address before a URL key). The input keeps its own ring on top (INPUT_IN_GROUP), so focus shows on every side;
    // the input drops the corners it shares with ADDON_BEFORE (rounded-s-none) or ADDON_AFTER (rounded-e-none).
    // An addon offers the text cursor (a click puts the caret in the input, ui-fields.js) only while its input can
    // take one: with the input disabled, on its own or by a disabled fieldset, it shows the input's not-allowed.
    public const INPUT_GROUP = 'group/input-group flex min-w-0 items-stretch';
    public const INPUT_IN_GROUP = 'relative z-1 grid min-w-0 flex-1';
    private const ADDON = 'flex max-w-[45%] shrink-0 cursor-text items-center border border-line-strong bg-subtle px-3'
        . ' text-body whitespace-nowrap text-muted select-none max-md:text-large [&>span]:truncate'
        . ' group-has-[.ha-input:disabled]/input-group:cursor-not-allowed';
    public const ADDON_BEFORE = self::ADDON . ' -me-px rounded-s-control';
    public const ADDON_AFTER = self::ADDON . ' -ms-px rounded-e-control';
    // A hint line with a counter at its end ("43 of 60"): the hint on the left, the count in tabular figures; the
    // count turns to the warning tone past the recommended length (data-over), but never blocks saving.
    public const FIELD_COUNT = 'ha-help flex justify-between gap-3 text-small text-muted';
    public const COUNT = 'ms-auto flex-none tabular-nums data-over:text-warning';
    // Code (layout XML…): the textarea in the mono font, no counter.
    public const CODE_TEXTAREA = 'font-mono text-small';
    public const FIELD_GROUP = 'grid min-w-0 grid-cols-1 items-start gap-4';
    public const FIELDSET = 'ha-fieldset grid min-w-0 gap-3 [&>legend]:font-semibold [&>legend]:text-ink';
    // Cards separate by tone, not borders: bg-subtle on the white Stage, radius 14, inset-card 20 (16 on phones).
    public const PANEL = 'ha-panel min-w-0 rounded-panel bg-subtle p-5 text-ink max-sm:p-4';
    // A <details> summary without the browser's marker; it leads with Icons chevron-down in DISCLOSURE_CHEVRON, which
    // points along the reading direction while closed and turns down while its own details is open.
    public const DISCLOSURE = 'flex cursor-pointer list-none items-center gap-2 [&::-webkit-details-marker]:hidden';
    public const DISCLOSURE_CHEVRON = 'size-4 shrink-0 -rotate-90 text-muted motion-safe:transition-transform rtl:rotate-90'
        . ' [[open]>summary>&]:rotate-0';

    // Dialog parts: a head (title 20/28, description, round close), a body that scrolls on its own and a foot on
    // bg-subtle under a hairline, buttons at the end. With a size tier (ha-dialog-confirm, -form, -picker, -wide)
    // on the dialog, the head and foot stay put and only the body scrolls.
    public const DIALOG = 'ha-dialog m-auto overflow-hidden bg-surface p-0 text-ink backdrop:bg-overlay flex-col open:flex';
    public const DIALOG_HEAD = 'flex shrink-0 items-start gap-4 ps-6 pe-5 pt-6 pb-4 max-sm:px-5 max-sm:pt-3';
    public const DIALOG_TITLE = 'm-0 min-w-0 flex-1 text-title-md font-semibold tracking-[-.005em] wrap-anywhere text-ink';
    public const DIALOG_DESC = 'mt-1 text-body text-secondary';
    public const DIALOG_BODY = 'grid min-h-0 flex-1 content-start gap-4 overflow-y-auto overscroll-contain px-6 pb-6'
        . ' text-body text-secondary max-sm:px-5 max-sm:pb-5';
    public const DIALOG_FOOT = 'flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-line bg-subtle px-6 py-4'
        . ' max-sm:px-5 max-sm:pb-[max(1rem,calc(env(safe-area-inset-bottom)+.75rem))]';
    public const DIALOG_CLOSE = 'ha-button ha-button-quiet -mt-1 inline-grid size-8 flex-none cursor-pointer place-items-center'
        . ' rounded-full border-0 bg-transparent text-muted hover:bg-control-hover hover:text-ink pointer-coarse:size-11';

    /**
     * Classes for a button of the given size and variant, square when it holds only an icon.
     *
     * @param string $size default, small or another key of SIZES.
     * @param string $variant primary, secondary, quiet, menu, tinted or destructive.
     * @param bool $icon
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the class helper API shared by Admin Shell and compatibility templates.
    public static function button(string $size = 'default', string $variant = 'secondary', bool $icon = false): string
    {
        [$base, $padding, $width] = self::SIZES[$size] ?? self::SIZES['default'];
        $style = match ($variant) {
            'primary' => self::PRIMARY,
            'quiet' => $icon ? self::QUIET : self::LINK,
            'menu' => self::QUIET,
            'tinted' => self::TINTED,
            'destructive' => self::DESTRUCTIVE,
            default => self::SECONDARY,
        };
        $touch = $size === 'small' ? ' pointer-coarse:min-h-11' : '';

        $padding = $variant === 'quiet' && !$icon ? 'px-1.5 py-1' : $padding;

        return self::BUTTON_FRAME . ' ' . $base . ' ' . $style . $touch
            . ($icon ? ' ' . $width . ' flex-none px-0' . ($touch ? ' pointer-coarse:min-w-11' : '') : ' ' . $padding);
    }

    // Rows in the sidebar's account menu; the icon takes the row's hover colour.
    public const SIDE_MENU_ITEM = 'group/menu-item flex min-h-8 w-full cursor-pointer items-center gap-2.5 rounded-control'
        . ' border-0 bg-transparent px-2 py-1.5 text-start text-small/4.5 font-normal text-ink no-underline'
        . ' hover:bg-accent-subtle hover:text-accent-strong';
    public const SIDE_MENU_ICON = 'size-4 flex-none text-muted group-hover/menu-item:text-current';

    // Sidebar row parts: icon, label and shortcut. The compact sidebar shows only the icon.
    public const SIDE_ICON = 'size-4.5 flex-none text-navigation-muted';
    public const SIDE_LABEL = 'min-w-0 flex-1 overflow-hidden text-ellipsis group-data-[sidebar-compact=true]/shell:hidden';
    public const SIDE_KBD = 'flex-none rounded-[.375rem] border border-navigation-line px-1.5 py-[.0625rem] font-sans'
        . ' text-[.6875rem]/4 font-medium text-navigation-muted group-data-[sidebar-compact=true]/shell:hidden';

    // An admin's avatar: their picture over their initials (AdminAvatar::renderHtml()); callers add a size and
    // text size.
    public const AVATAR = 'relative grid flex-none place-items-center overflow-hidden rounded-full bg-surface font-semibold'
        . ' leading-none text-ink not-italic ring-1 ring-hairline select-none';
    public const AVATAR_IMAGE = 'absolute inset-0 size-full object-cover';

    // Panels that open beside the sidebar. The class stays for shell.js and the unlayered phone and desktop
    // placement rules in navigation.css, which must beat these utilities.
    private const SIDE_POP_BASE = 'ha-side-pop fixed inset-auto start-(--side-pop-x,.75rem) top-(--side-pop-y,auto) z-40 m-0'
        . ' grid max-h-[min(70dvh,34rem)] overflow-auto overscroll-contain rounded-panel border border-line bg-surface'
        . ' text-start text-small font-normal whitespace-normal text-ink shadow-(--shadow-overlay) not-open:hidden';
    public const SIDE_POP = self::SIDE_POP_BASE . ' w-[min(22rem,calc(100vw-1.5rem))] p-0';
    public const ACCOUNT_POP = self::SIDE_POP_BASE . ' w-[min(16rem,calc(100vw-1.5rem))] p-1.5';

    // Page heading: 28/36 bold, 24/32 on phones. ha-heading tells the shell the page has a heading of its own.
    public const HEADING = 'ha-heading m-0 text-display font-bold tracking-[-.01em] wrap-anywhere text-ink max-sm:text-title-lg';
    public const BACK_LINK = 'inline-flex w-max items-center gap-1.5 rounded-control text-[.8125rem] font-medium text-muted'
        . ' hover:text-ink';
    // Metric: label, a figure (28/36 bold, tabular) and a meta line, on the card tone.
    public const KPI = 'grid min-w-0 content-start gap-1 rounded-panel bg-subtle px-5 py-4 text-ink max-sm:px-4'
        . ' hover:bg-muted-surface';
    // Direction E tabs: small pills; hover is neutral and only the current tab takes the brand tint.
    public const TABS = 'flex min-w-0 gap-1 overflow-x-auto py-3 [scrollbar-width:none]';
    public const TAB = 'group relative inline-flex h-7.5 shrink-0 items-center gap-1.5 rounded-lg px-3 text-[.8125rem]'
        . ' font-medium whitespace-nowrap text-muted hover:bg-control-hover hover:text-ink'
        . ' aria-[current=page]:bg-accent-subtle aria-[current=page]:text-accent-strong'
        . ' motion-safe:transition-colors motion-safe:duration-(--duration-fast) motion-safe:ease-(--ease-out)'
        // TABS scrolls sideways and would clip a ring outside the first and last tab, so the ring sits inside.
        . ' focus-visible:-outline-offset-2';
    public const TAB_COUNT = 'inline-grid h-4.5 min-w-4.5 place-items-center rounded-pill bg-control-hover px-1.5 text-micro'
        . ' font-semibold text-secondary tabular-nums';

    /** A form that is a dialog's content: it fills the dialog between head and foot, so its body scrolls. */
    public const DIALOG_FORM = 'flex min-h-0 flex-1 flex-col';

    /** A live status line under a form or list (role="status"): muted, and only for screen readers while empty. */
    public const STATUS_TEXT = 'm-0 text-sm text-muted empty:sr-only';

    /** A link in running text or beside a heading. */
    public const TEXT_LINK = 'text-sm text-accent underline-offset-4 hover:underline';

    /** A label that wraps its control: the words above the field. */
    public const LABEL_STACK = 'grid min-w-0 gap-1.5 text-sm font-medium';
}
