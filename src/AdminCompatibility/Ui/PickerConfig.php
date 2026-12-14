<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Ui;

use Hyva\AdminShell\Ui\ControlClasses as Classes;
use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\View\Element\Template;

class PickerConfig
{
    /** Choice chips (design system Chips): 2–5 short options in a row, 6px apart; they wrap when narrow. */
    public const CHIPS = 'flex min-w-0 flex-wrap items-center gap-1.5';

    /** One chip: a small control's height, a hairline that turns accent with a tint when chosen or switched on. */
    public const CHIP = 'inline-flex h-(--size-control-sm) cursor-pointer items-center gap-1.5 rounded-control-sm'
        . ' bg-surface px-3 text-small leading-none font-medium text-ink'
        . ' shadow-[inset_0_0_0_1px_var(--color-line-strong)] transition-shadow'
        . ' enabled:hover:shadow-[inset_0_0_0_1px_var(--color-line-hover)] focus-visible:outline-2'
        . ' focus-visible:outline-offset-2 disabled:cursor-not-allowed disabled:opacity-60'
        . ' aria-checked:bg-accent-subtle aria-checked:text-accent-strong'
        . ' aria-checked:shadow-[inset_0_0_0_1px_var(--color-accent)]'
        . ' aria-pressed:bg-accent-subtle aria-pressed:text-accent-strong'
        . ' aria-pressed:shadow-[inset_0_0_0_1px_var(--color-accent)]';

    /** A value token in a Multi-select's field: filled, on one line. */
    public const TOKEN = 'inline-block h-6 max-w-40 flex-none truncate rounded-sm bg-muted-surface px-2'
        . ' text-small leading-6 font-medium text-ink';

    /** The "+n" token for the chosen values that do not fit. */
    public const TOKEN_MORE = 'inline-flex h-6 flex-none items-center rounded-sm bg-accent-subtle px-2 text-small'
        . ' font-medium text-accent-strong tabular-nums';

    /** All or Chosen above a Multi-select's list. */
    public const SEGMENTS = 'grid grid-cols-2 gap-0.5 rounded-control bg-muted-surface p-0.5';

    public const SEGMENT = 'h-7 cursor-pointer rounded-control-sm px-3 text-small font-medium text-secondary'
        . ' hover:text-ink focus-visible:outline-2 focus-visible:-outline-offset-2 aria-checked:bg-surface'
        . ' aria-checked:text-ink aria-checked:shadow-[inset_0_0_0_1px_var(--color-line)]';

    /** The wrapper picker.js puts around a select it enhances, and the one for an inline (borderless) select. */
    public const FIELD = 'ha-picker relative grid min-w-0';

    public const FIELD_INLINE = 'ha-picker ha-picker-inline relative grid min-w-[min(11rem,100%)]';

    /** The button that opens the list; the input classes follow it. While its list is open it keeps the focus ring. */
    public const TRIGGER = 'flex cursor-pointer items-center justify-between gap-2.5 text-start'
        . ' aria-expanded:border-focus aria-expanded:shadow-[0_0_0_1px_var(--color-focus),0_0_0_4px_var(--focus-halo)]';

    /** The trigger of a yes/no select shown as a switch. */
    public const SWITCH_TRIGGER = 'ha-picker-switch group';

    /**
     * The options list: a sheet with its head on small or touch screens, and anchored to its field (popover) the
     * design system's listbox: no head, the float shadow, as wide as the field and up to 320px tall. A plain list
     * (no search, one choice) runs its options edge to edge; one with a search or a multi-select keeps a 6px inset.
     */
    public const DIALOG = 'ha-picker-dialog fixed m-0 w-full max-w-none overflow-hidden rounded-t-panel border'
        . ' border-line bg-surface text-ink shadow-(--shadow-overlay) [inset:auto_0_0] max-h-[min(75dvh,36rem)]'
        . ' flex-col open:flex backdrop:bg-overlay data-[mode=popover]:rounded-panel data-[mode=popover]:border-0'
        . ' data-[mode=popover]:shadow-(--shadow-float)'
        . ' data-[mode=popover]:[inset:var(--picker-edge)_auto_auto_var(--picker-left)]'
        . ' data-[mode=popover]:w-max data-[mode=popover]:min-w-(--picker-width)'
        . ' data-[mode=popover]:max-w-[min(calc(100vw-1.5rem),max(var(--picker-width),24rem))]'
        . ' data-[mode=popover]:max-h-[min(20rem,var(--picker-height))]'
        . ' data-[mode=popover]:backdrop:bg-transparent'
        . ' data-[mode=popover]:data-[side=top]:[inset-block:auto_var(--picker-edge)]';

    /**
     * The picker's translated texts, for its script.
     *
     * @return array<string,string>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function labels(): array
    {
        return [
            'search' => (string) __('Search options'),
            'empty' => (string) __('No matching options.'),
            'close' => (string) __('Close'),
            'done' => (string) __('Done'),
            'choose' => (string) __('Choose an option'),
            'none' => (string) __('None selected'),
            'makeDefault' => (string) __('Make default'),
            'isDefault' => (string) __('Default: shown first'),
            'count' => (string) __('%1 of %2'),
            'show' => (string) __('Show'),
            'all' => (string) __('All'),
            'chosen' => (string) __('Chosen'),
            'selectAll' => (string) __('Select all'),
            'selectMatches' => (string) __('Select all %1 matches'),
            'clear' => (string) __('Clear'),
        ];
    }

    /**
     * The picker's classes, for `data-picker-classes`.
     *
     * @param Styles|null $styles the theme's styles (`$viewModels->require(Styles::class)`). Always pass them:
     *     calling without them is deprecated and prints the default classes, which a theme's overrides cannot reach
     * @return array<string, string>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function classes(?Styles $styles = null): array
    {
        $get = static fn (string $name, string $default): string => $styles?->get($name) ?? $default;
        $button = static fn (string $size, string $variant, bool $icon = false): string
            => $styles?->button($size, $variant, $icon) ?? Classes::button($size, $variant, $icon);

        return [
            'quiet' => $get('control.quiet-button', Classes::QUIET_BUTTON),
            'icon' => $button('small', 'quiet', true),
            'primary' => $get('control.primary-button', Classes::PRIMARY_BUTTON),
            'input' => $get('control.input', Classes::INPUT),
            'inline' => $get('control.inline-input', Classes::INLINE_INPUT),
            'help' => $get('control.help', Classes::HELP),
            'error' => $get('control.help-error', Classes::HELP_ERROR),
            'switch' => $get('control.switch', Classes::SWITCH),
            'small' => $button('small', 'quiet'),
            'chips' => $get('picker.chips', self::CHIPS),
            'chip' => $get('picker.chip', self::CHIP),
            'token' => $get('picker.token', self::TOKEN),
            'tokenMore' => $get('picker.token-more', self::TOKEN_MORE),
            'segments' => $get('picker.segments', self::SEGMENTS),
            'segment' => $get('picker.segment', self::SEGMENT),
            'field' => $get('picker.field', self::FIELD),
            'fieldInline' => $get('picker.field-inline', self::FIELD_INLINE),
            'trigger' => $get('picker.trigger', self::TRIGGER),
            'switchTrigger' => $get('picker.switch-trigger', self::SWITCH_TRIGGER),
            'track' => $get('control.switch-track', Classes::SWITCH_TRACK),
            'dialog' => $get('picker.dialog', self::DIALOG),
        ];
    }

    /** Choice chips for at most this many characters per label and in all (picker.js reads the same numbers). */
    private const CHIP_LABEL_LENGTH = 18;

    private const CHIPS_LENGTH = 48;

    /**
     * The choice chips picker.js shows for a single select with `data-config-choices`, or null when it keeps the
     * select's list: two to five short, selectable options, none in a group. A template prints them with
     * renderChoices(), so the page paints the field in its final shape and the script only attaches to it.
     *
     * @param array $options the select's options in order, each with `value`, `label` and optional `disabled`, all
     *     of them in the '' heading of optionGroups(); any other heading means no chips
     * @param string[] $selected the selected values (a single select takes the first that is an option)
     * @param string|null $emptyChoice the select's `data-picker-empty-choice`, null without that attribute
     * @return list<array{value: string, label: string, chosen: bool, disabled: bool, tabindex: int}>|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure helper for templates, like optionGroups().
    public static function choices(array $options, array $selected, ?string $emptyChoice = null, bool $disabled = false): ?array
    {
        $emptyAs = (string) $emptyChoice;
        $all = [];
        foreach ($options as $option) {
            if (!is_array($option) || !isset($option['value']) || !is_scalar($option['value'])) {
                return null;
            }
            $all[] = [
                'value' => (string) $option['value'],
                // An option's label as the browser reads it: trimmed, inner white space collapsed.
                'label' => trim((string) preg_replace('/\s+/u', ' ', (string) ($option['label'] ?? ''))),
                'disabled' => !empty($option['disabled']),
            ];
        }
        // The value a single select shows: its first selected option, else its first enabled one.
        $current = null;
        foreach ($all as $option) {
            if (in_array($option['value'], $selected, true)) {
                $current = $option['value'];
                break;
            }
        }
        if ($current === null) {
            foreach ($all as $option) {
                if (!$option['disabled']) {
                    $current = $option['value'];
                    break;
                }
            }
        }
        $chips = array_values(array_filter($all, static fn (array $option): bool
            => !($emptyAs !== '' && $option['value'] === '')));
        $length = 0;
        foreach ($chips as $chip) {
            $characters = mb_strlen($chip['label']);
            $length += $characters;
            if ($characters > self::CHIP_LABEL_LENGTH || $chip['disabled']
                || ($chip['value'] === '' && $emptyChoice === null)) {
                return null;
            }
        }
        if (count($chips) < 2 || count($chips) > 5 || $length > self::CHIPS_LENGTH
            || ($emptyAs !== '' && !in_array($emptyAs, array_column($chips, 'value'), true))) {
            return null;
        }
        foreach ($chips as $index => $chip) {
            $chips[$index]['chosen'] = $chip['value'] === $current
                || ($emptyAs !== '' && $chip['value'] === $emptyAs && $current === '');
            $chips[$index]['disabled'] = $disabled;
        }
        $none = !in_array(true, array_column($chips, 'chosen'), true);
        foreach ($chips as $index => $chip) {
            $chips[$index]['tabindex'] = $chip['chosen'] || ($none && $index === 0) ? 0 : -1;
        }

        return $chips;
    }

    /**
     * The switch picker.js makes of a Yes/No select (two options, "1" and "0"), as it first shows it: on when the
     * select's value is "1", and the chosen option's label beside the track.
     *
     * @param array<int, array{value: mixed, label: mixed, disabled?: bool}> $options The select's options
     * @param string[] $selected The selected values
     * @param bool $disabled Whether the select is disabled
     * @return array{checked: bool, label: string, disabled: bool}
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Template data helper, like choices().
    public static function switchChoice(array $options, array $selected, bool $disabled = false): array
    {
        $options = array_values(array_filter($options, 'is_array'));
        $current = null;
        foreach ($options as $option) {
            if (in_array((string) ($option['value'] ?? ''), $selected, true)) {
                $current = $option;
                break;
            }
        }
        $current ??= $options[0] ?? ['value' => '', 'label' => ''];
        return [
            'checked' => (string) $current['value'] === '1',
            'label' => (string) $current['label'],
            'disabled' => $disabled,
        ];
    }

    /**
     * Print the choice chips of a select (see choices()) and its error line, right after the select, inside a
     * `picker.field` wrapper the template prints around both. The select itself takes sourceAttributes() and the
     * `ha-picker-source` class.
     *
     * @param Template $block The template printing the select
     * @param array{id: string, chips: array, switch?: ?array, labelledby?: string, describedby?: string} $data
     *        `id` is the select's id; `switch` (switchChoice()) prints a Yes/No select's switch instead of chips
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer helper for templates, like ChoiceCards::render().
    public static function renderChoices(Template $block, array $data): string
    {
        return Partial::render($block, 'Hyva_AdminCompatibility::ui/picker-choices.phtml', 'hyvaAdminPickerChoices', $data);
    }

    /**
     * The attributes of a select whose chips the page prints: picker.js gives the same to every select it enhances.
     *
     * @return string
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A renderer helper for templates, like renderChoices().
    public static function sourceAttributes(): string
    {
        return ' tabindex="-1" aria-hidden="true"';
    }

    /**
     * A field's options by group heading, nested groups flattened to "Parent › Child" headings.
     *
     * Options without a group are under the empty heading; a disabled group disables its options.
     *
     * @param array $options Options as Magento's source models give them, or value => label pairs.
     * @param string $parent The heading of the group being read.
     * @param bool $disabled Whether the group being read is disabled.
     * @return array<string,array> Options by heading.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Preserve the helper API used by compatibility templates and adapters.
    public static function optionGroups(array $options, string $parent = '', bool $disabled = false): array
    {
        $groups = [];
        foreach ($options as $key => $option) {
            if (!is_array($option)) {
                $option = ['value' => $key, 'label' => $option];
            }
            $option['disabled'] = $disabled || !empty($option['disabled']) || !empty($option['attributes']['disabled']);
            if (is_array($option['value'] ?? null)) {
                $label = trim((string) ($option['label'] ?? ''));
                $heading = $parent === '' ? $label : $parent . ' › ' . $label;
                foreach (self::optionGroups($option['value'], $heading, $option['disabled']) as $group => $children) {
                    $groups[$group] = [...($groups[$group] ?? []), ...$children];
                }
            } else {
                $groups[$parent][] = $option;
            }
        }

        return $groups;
    }
}
