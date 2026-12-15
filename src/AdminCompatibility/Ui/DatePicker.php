<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;

/**
 * The date picker (Record inputs I-12, design system Date picker): ui-date-picker.js turns every native
 * <input type="date"> in the admin into a text field showing the date written out ("12 Dec 2026"), typable, with a
 * calendar button; a from/to pair that ui-fields.js joined ([data-ui-date-range-control]) becomes one field
 * ("5 – 20 Dec 2026") with a two-month calendar and presets. The native inputs stay in the form with their names,
 * values (YYYY-MM-DD), min, max, required, disabled and read-only state, and are what posts; without the script
 * they are the fields. Date and time fields (datetime-local) stay native. Opt out with data-date-picker="off".
 *
 * templates/ui/date-picker.phtml prints the words and classes once per page. See docs/ui-components.md.
 */
class DatePicker
{
    /** The field: the text input with room for the calendar button at its end. */
    public const FIELD = 'relative grid min-w-0';

    public const INPUT = ControlClasses::INPUT . ' pe-10 tabular-nums';

    public const TOGGLE = 'absolute end-1 top-1/2 -translate-y-1/2 size-8! min-h-8! pointer-coarse:size-10!'
        . ' pointer-coarse:min-h-10!';

    /**
     * Where a scope pill sits at the field's end (product fields at a store view), the button goes after it, in the
     * same overlay, and the text leaves room for both.
     */
    public const TOGGLE_BESIDE = 'size-8! min-h-8! pointer-coarse:size-10! pointer-coarse:min-h-10!';

    public const INPUT_BESIDE = 'pe-46!';

    public const ERROR = ControlClasses::HELP_ERROR . ' mt-1';

    /**
     * The panel: a non-modal dialog in the top layer, 6px under the field; on phones a sheet at the bottom of the
     * screen, the width of the screen.
     */
    public const PANEL = 'ha-pop fixed inset-auto m-0 hidden open:grid w-max max-w-[calc(100vw-1rem)] overflow-hidden'
        . ' rounded-panel border border-line bg-surface p-0 text-ink shadow-(--shadow-overlay)'
        . ' data-[presets]:grid-cols-[auto_auto]'
        . ' max-sm:inset-x-0! max-sm:top-auto! max-sm:bottom-0! max-sm:w-full max-sm:max-w-none'
        . ' max-sm:rounded-b-none max-sm:border-x-0 max-sm:border-b-0 max-sm:data-[presets]:grid-cols-1';

    /** Presets beside the calendar (option rows with a check), Custom range first; chips above it on phones. */
    public const PRESETS = 'row-span-2 grid min-w-44 content-start gap-px overflow-auto p-1.5'
        . ' shadow-[inset_-1px_0_0_var(--color-line)] max-sm:row-span-1 max-sm:flex max-sm:min-w-0 max-sm:gap-1.5'
        . ' max-sm:overflow-x-auto max-sm:px-3 max-sm:pt-3 max-sm:pb-0 max-sm:shadow-none';

    public const PRESET = ControlClasses::VIEW_MENU_ITEM . ' group/item min-h-8 aria-checked:font-medium'
        . ' max-sm:w-auto max-sm:flex-none max-sm:rounded-pill max-sm:border max-sm:border-line max-sm:px-3'
        . ' max-sm:aria-checked:border-accent max-sm:aria-checked:bg-accent-subtle'
        . ' max-sm:aria-checked:text-accent-strong';

    public const PRESET_CHECK = 'ms-auto size-4 flex-none text-accent-strong invisible group-aria-checked/item:visible'
        . ' max-sm:hidden';

    public const MAIN = 'flex justify-center gap-6 p-4 max-sm:px-3';

    public const MONTH = 'grid content-start gap-2';

    public const HEAD = 'flex min-h-8 items-center justify-between gap-2';

    public const TITLE = 'flex flex-1 justify-center';

    public const TITLE_BUTTON = 'h-8 cursor-pointer rounded-control border-0 bg-transparent px-1.5 font-semibold'
        . ' text-ink'
        . ' hover:bg-muted-surface aria-expanded:bg-muted-surface focus-visible:outline-2'
        . ' focus-visible:-outline-offset-2 focus-visible:outline-focus';

    public const GRID = 'grid grid-cols-[repeat(7,2.25rem)] gap-y-0.5 isolate';

    public const WEEKDAY = 'grid h-6 place-items-center text-caption font-medium text-muted';

    /**
     * A day: round, 36px; today semibold with a dot; the chosen day (or a range's ends) filled; the days between on
     * a band; days of the months around it in the hint colour; days that can't be chosen greyed and skipped.
     */
    public const DAY = 'relative grid h-9 cursor-pointer place-items-center rounded-full border-0 bg-transparent p-0'
        . ' text-small/none tabular-nums text-ink hover:bg-muted-surface focus-visible:outline-2'
        . ' focus-visible:-outline-offset-2 focus-visible:outline-focus'
        . ' data-[out]:text-hint'
        . ' data-[today]:font-semibold data-[today]:after:absolute data-[today]:after:bottom-[5px]'
        . ' data-[today]:after:left-1/2 data-[today]:after:size-1 data-[today]:after:-translate-x-1/2'
        . ' data-[today]:after:rounded-full data-[today]:after:bg-accent'
        . ' data-[in]:rounded-none data-[in]:bg-accent-subtle data-[in]:text-accent-strong'
        . ' aria-selected:bg-accent! aria-selected:font-medium aria-selected:text-accent-ink!'
        . ' data-[today]:aria-selected:after:bg-accent-ink'
        . ' data-[start]:before:absolute data-[start]:before:inset-y-0 data-[start]:before:start-1/2'
        . ' data-[start]:before:end-0 data-[start]:before:-z-10 data-[start]:before:bg-accent-subtle'
        . ' data-[end]:before:absolute data-[end]:before:inset-y-0 data-[end]:before:start-0'
        . ' data-[end]:before:end-1/2 data-[end]:before:-z-10 data-[end]:before:bg-accent-subtle'
        . ' disabled:cursor-not-allowed disabled:bg-transparent! disabled:text-disabled';

    /** The month and year grids the header's buttons open: 3 × 4. */
    public const PICKS = 'grid w-63 min-h-63 grid-cols-3 content-evenly gap-x-2 gap-y-1';

    public const PICK = 'h-10 cursor-pointer rounded-full border-0 bg-transparent p-0 text-small tabular-nums text-ink'
        . ' hover:bg-muted-surface focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-focus'
        . ' data-[now]:font-semibold aria-selected:bg-accent! aria-selected:font-medium aria-selected:text-accent-ink'
        . ' disabled:cursor-not-allowed disabled:bg-transparent! disabled:text-disabled';

    public const FOOT = 'col-start-[-2] flex flex-wrap items-center justify-between gap-3 px-4 py-3'
        . ' shadow-[inset_0_1px_0_var(--color-line)] max-sm:col-start-1'
        . ' max-sm:pb-[max(.75rem,env(safe-area-inset-bottom))]';

    public const SUMMARY = 'text-small text-secondary tabular-nums';

    public const FOOT_BUTTONS = 'ms-auto flex gap-2';

    /**
     * The words and classes ui-date-picker.js uses, for templates/ui/date-picker.phtml.
     *
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return array<string, array<string, string>>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A class helper for templates, like ControlClasses.
    public static function config(?Styles $styles = null): array
    {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        $button = static fn (string $size = 'default', string $variant = 'secondary', bool $icon = false): string
            => $styles?->button($size, $variant, $icon) ?? ControlClasses::button($size, $variant, $icon);

        return [
            'classes' => [
                'field' => $get('date-picker.field', self::FIELD),
                'input' => $get('date-picker.input', self::INPUT),
                'toggle' => $button('small', 'quiet', true) . ' ' . $get('date-picker.toggle', self::TOGGLE),
                'toggleBeside' => $button('small', 'quiet', true) . ' '
                    . $get('date-picker.toggle-beside', self::TOGGLE_BESIDE),
                'inputBeside' => $get('date-picker.input-beside', self::INPUT_BESIDE),
                'error' => $get('date-picker.error', self::ERROR),
                'panel' => $get('date-picker.panel', self::PANEL),
                'presets' => $get('date-picker.presets', self::PRESETS),
                'preset' => $get('date-picker.preset', self::PRESET),
                'presetCheck' => $get('date-picker.preset-check', self::PRESET_CHECK),
                'main' => $get('date-picker.main', self::MAIN),
                'month' => $get('date-picker.month', self::MONTH),
                'head' => $get('date-picker.head', self::HEAD),
                'title' => $get('date-picker.title', self::TITLE),
                'titleButton' => $get('date-picker.title-button', self::TITLE_BUTTON),
                'arrow' => $button('small', 'quiet', true),
                'grid' => $get('date-picker.grid', self::GRID),
                'weekday' => $get('date-picker.weekday', self::WEEKDAY),
                'day' => $get('date-picker.day', self::DAY),
                'picks' => $get('date-picker.picks', self::PICKS),
                'pick' => $get('date-picker.pick', self::PICK),
                'foot' => $get('date-picker.foot', self::FOOT),
                'summary' => $get('date-picker.summary', self::SUMMARY),
                'footButtons' => $get('date-picker.foot-buttons', self::FOOT_BUTTONS),
                'button' => $button('small'),
                'quiet' => $button('small', 'menu'),
                'primary' => $button('small', 'primary'),
            ],
            'texts' => [
                'choose' => (string) __('Choose a date'),
                'chooseRange' => (string) __('Choose dates'),
                'previous' => (string) __('Previous month'),
                'next' => (string) __('Next month'),
                'previousYears' => (string) __('Earlier years'),
                'nextYears' => (string) __('Later years'),
                'chooseMonth' => (string) __('Choose a month, now %1'),
                'chooseYear' => (string) __('Choose a year, now %1'),
                'presets' => (string) __('Presets'),
                'custom' => (string) __('Custom range'),
                'today' => (string) __('Today'),
                'tomorrow' => (string) __('Tomorrow'),
                'next7' => (string) __('Next 7 days'),
                'next30' => (string) __('Next 30 days'),
                'thisMonth' => (string) __('This month'),
                'nextMonth' => (string) __('Next month'),
                'thisYear' => (string) __('This year'),
                'clear' => (string) __('Clear'),
                'cancel' => (string) __('Cancel'),
                'apply' => (string) __('Apply'),
                'day' => (string) __('1 day'),
                'days' => (string) __('%1 days'),
                'pickEnd' => (string) __('Now pick the last day'),
                'from' => (string) __('From %1'),
                'until' => (string) __('Until %1'),
                'noDate' => (string) __('There’s no %1.'),
                'unknown' => (string) __('Type a date like %1.'),
                'min' => (string) __('Choose %1 or later.'),
                'max' => (string) __('Choose %1 or earlier.'),
                'order' => (string) __('The last day comes before the first.'),
                'chosen' => (string) __('%1 chosen.'),
            ],
        ];
    }
}
