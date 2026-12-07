<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Shortcuts;

use Hyva\AdminShell\Model\Shortcuts\Grammar;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * One keyboard shortcut, declared in layout XML inside a Group of the Keyboard shortcuts dialog. It renders nothing:
 * shortcuts.js dispatches it and the dialog lists it.
 *
 * Arguments:
 * - `id`: lowercase words joined by dots, dashes or underscores; prefix your module's (`vendor.orders.export`).
 * - `label`, `description` (optional), `sort_order`.
 * - `keys`: the default combination, or several separated by spaces or as an array (`Mod+K`, `ArrowUp ArrowDown`).
 *   Mod is ⌘ on macOS and Ctrl elsewhere; see Grammar for the rest.
 * - `action`: what the shortcut does when no script handles it: `click:<selector>` (the first shown, enabled
 *   match), `focus:<selector>` or `event:<name>` (a cancelable CustomEvent on document; cancel it to claim the key).
 *   Without an action the shortcut runs what a script registers with hyvaAdminShortcuts.on(id, handler); with
 *   neither it is listed only, for keys a widget handles itself.
 * - `rebindable` (default true; false for keys a widget owns, such as Escape or the arrows).
 * - `scope`: `global` (default) or `page`, for a shortcut that only works on some pages; `when`: a selector that
 *   must match something shown for it to fire.
 * - `dialogs`: true to fire while a dialog is open (by default an open dialog keeps the page's shortcuts quiet).
 * - `hint`: a selector for elements that do what the shortcut does; they get a matching aria-keyshortcuts.
 */
class Shortcut extends AbstractBlock
{
    public const SCOPES = ['global', 'page'];
    private const ACTION_PATTERN = '/^(?:(?:click|focus):[^<>]{1,300}|event:[a-z][a-z0-9:._-]{0,99})$/Di';

    public function getShortcutId(): string
    {
        return (string) $this->getData('id');
    }

    public function getLabel(): string
    {
        return trim((string) $this->getData('label'));
    }

    public function getDescription(): string
    {
        return trim((string) $this->getData('description'));
    }

    /**
     * The declared combinations as written, before they are checked.
     *
     * @return string[]
     */
    public function getDeclaredKeys(): array
    {
        $keys = $this->getData('keys');
        $keys = is_array($keys) ? array_values($keys) : preg_split('/\s+/', trim((string) $keys));

        return array_values(array_filter(array_map('strval', (array) $keys), static fn (string $key): bool => $key !== ''));
    }

    /**
     * @return string[] The default combinations in their stored form.
     */
    public function getKeys(): array
    {
        return array_values(array_unique(array_filter(array_map([Grammar::class, 'normaliseCombo'], $this->getDeclaredKeys()))));
    }

    public function getAction(): string
    {
        return trim((string) $this->getData('action'));
    }

    public function isRebindable(): bool
    {
        return $this->getFlag('rebindable', true);
    }

    public function getScope(): string
    {
        return (string) ($this->getData('scope') ?: 'global');
    }

    public function getWhen(): string
    {
        return trim((string) $this->getData('when'));
    }

    public function getHint(): string
    {
        return trim((string) $this->getData('hint'));
    }

    public function firesInDialogs(): bool
    {
        return $this->getFlag('dialogs', false);
    }

    /**
     * Why this declaration can't be used, or an empty string when it can.
     */
    public function getProblem(): string
    {
        $declared = $this->getDeclaredKeys();
        $selectors = array_filter([$this->getWhen(), $this->getHint()]);

        return match (true) {
            !Grammar::isId($this->getShortcutId()) => 'the id must be lowercase words joined by dots, dashes or underscores',
            $this->getLabel() === '' => 'it needs a label',
            count($this->getKeys()) !== count(array_unique(array_map('strtolower', $declared))) =>
                sprintf('"%s" isn’t a key combination', implode(' ', $declared)),
            !in_array($this->getScope(), self::SCOPES, true) => 'scope must be global or page',
            $this->getAction() !== '' && !preg_match(self::ACTION_PATTERN, $this->getAction()) =>
                'action must be click:<selector>, focus:<selector> or event:<name>',
            (bool) array_filter($selectors, static fn (string $selector): bool => strlen($selector) > 300 || str_contains($selector, '<')) =>
                'when and hint must be CSS selectors',
            default => '',
        };
    }

    /**
     * What shortcuts.js needs to dispatch and list the shortcut. Optional fields are left out when unset.
     *
     * @return array<string, mixed>
     */
    public function getDefinition(string $group): array
    {
        $definition = [
            'id' => $this->getShortcutId(),
            'label' => $this->getLabel(),
            'group' => $group,
            'keys' => $this->getKeys(),
            'rebindable' => $this->isRebindable(),
            'scope' => $this->getScope(),
        ];
        $optional = [
            'description' => $this->getDescription(),
            'action' => $this->getAction(),
            'when' => $this->getWhen(),
            'hint' => $this->getHint(),
        ];
        foreach ($optional as $name => $value) {
            if ($value !== '') {
                $definition[$name] = $value;
            }
        }
        if ($this->firesInDialogs()) {
            $definition['dialogs'] = true;
        }

        return $definition;
    }

    protected function _toHtml(): string
    {
        return '';
    }

    private function getFlag(string $name, bool $default): bool
    {
        if (!$this->hasData($name)) {
            return $default;
        }
        $value = $this->getData($name);

        return is_string($value) ? in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true) : (bool) $value;
    }
}
