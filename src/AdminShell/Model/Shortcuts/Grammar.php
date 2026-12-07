<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Shortcuts;

/**
 * Shortcut ids and key combinations, as declared in layout XML and stored in the `shortcuts` user setting.
 * shortcuts.js keeps the same grammar.
 *
 * A combination is platform neutral: modifiers in the order Mod, Ctrl, Alt, Shift, Meta, then one key, joined
 * with "+" (`Mod+K`, `Alt+Shift+F`, `Shift+/`). Mod is ⌘ on macOS and Ctrl elsewhere; Ctrl is the Control key
 * (⌃) on macOS and Meta the Windows or Super key elsewhere, so each only adds something on its own platform.
 * A key is a letter A-Z, a digit, F1-F24, a named key (Enter, Escape, Space, Tab, Backspace, Delete, Insert,
 * Home, End, PageUp, PageDown, ArrowUp, ArrowDown, ArrowLeft, ArrowRight, ContextMenu) or one of / \ , . ; ' [ ] - = `.
 */
class Grammar
{
    public const MODIFIERS = ['Mod', 'Ctrl', 'Alt', 'Shift', 'Meta'];

    public const NAMED_KEYS = [
        'Enter', 'Escape', 'Space', 'Tab', 'Backspace', 'Delete', 'Insert', 'Home', 'End', 'PageUp', 'PageDown',
        'ArrowUp', 'ArrowDown', 'ArrowLeft', 'ArrowRight', 'ContextMenu',
    ];

    public const COMBO_PATTERN = '/^(?:Mod\+)?(?:Ctrl\+)?(?:Alt\+)?(?:Shift\+)?(?:Meta\+)?'
        . '(?:[A-Z0-9]|F(?:[1-9]|1[0-9]|2[0-4])|Enter|Escape|Space|Tab|Backspace|Delete|Insert|Home|End|PageUp|PageDown'
        . '|ArrowUp|ArrowDown|ArrowLeft|ArrowRight|ContextMenu|[\/\\\\,.;\'\[\]\-=`])$/D';

    // Lowercase words separated by dots, dashes or underscores: `global.search`, `vendor_module.export-orders`.
    public const ID_PATTERN = '/^[a-z][a-z0-9]*(?:[._-][a-z0-9]+){0,7}$/D';
    public const ID_MAX_LENGTH = 64;

    private const MODIFIER_ALIASES = [
        'mod' => 'Mod', 'ctrl' => 'Ctrl', 'control' => 'Ctrl', 'alt' => 'Alt', 'option' => 'Alt',
        'shift' => 'Shift', 'meta' => 'Meta',
    ];

    private const KEY_ALIASES = ['esc' => 'Escape', 'del' => 'Delete', 'up' => 'ArrowUp', 'down' => 'ArrowDown',
        'left' => 'ArrowLeft', 'right' => 'ArrowRight', 'return' => 'Enter', 'menu' => 'ContextMenu'];

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared shortcut syntax helpers.
    public static function isId(string $id): bool
    {
        return strlen($id) <= self::ID_MAX_LENGTH && preg_match(self::ID_PATTERN, $id) === 1;
    }

    /**
     * Whether a combination is written exactly as it is stored: canonical order and spelling.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared shortcut syntax helpers.
    public static function isCombo(string $combo): bool
    {
        return preg_match(self::COMBO_PATTERN, $combo) === 1;
    }

    /**
     * A combination written loosely (`shift+mod+k`, `Control+Esc`) in its stored form, or null when it isn't one.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared shortcut syntax helpers.
    public static function normaliseCombo(string $combo): ?string
    {
        $combo = trim($combo);
        if ($combo === '' || strlen($combo) > 64) {
            return null;
        }
        $parts = explode('+', $combo);
        $key = (string) array_pop($parts);
        $modifiers = [];
        foreach ($parts as $part) {
            $modifier = self::MODIFIER_ALIASES[strtolower(trim($part))] ?? null;
            if ($modifier === null || isset($modifiers[$modifier])) {
                return null;
            }
            $modifiers[$modifier] = true;
        }
        $key = trim($key);
        $lower = strtolower($key);
        if (strlen($key) === 1) {
            $key = strtoupper($key);
        } elseif (isset(self::KEY_ALIASES[$lower])) {
            $key = self::KEY_ALIASES[$lower];
        } elseif (preg_match('/^f([1-9][0-9]?)$/D', $lower, $match)) {
            $key = 'F' . $match[1];
        } else {
            foreach (self::NAMED_KEYS as $named) {
                if (strtolower($named) === $lower) {
                    $key = $named;
                }
            }
        }
        $ordered = array_values(array_filter(self::MODIFIERS, static fn (string $name): bool => isset($modifiers[$name])));
        $normalised = implode('+', [...$ordered, $key]);

        return self::isCombo($normalised) ? $normalised : null;
    }
}
