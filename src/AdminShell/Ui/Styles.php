<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Ui;

use Hyva\AdminFoundation\ViewModel\Styles as Stylesheet;
use Hyva\AdminShell\Model\Styles\Catalog;
use Hyva\AdminShell\Model\Styles\LayoutStyles;
use InvalidArgumentException;
use Magento\Framework\App\Area;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

/**
 * The class list of a named style, as the admin theme sets it.
 *
 * The defaults are the class-string constants (ControlClasses, the AdminCompatibility Ui classes…); an admin theme or
 * a module changes any of them with layout XML in the `hyva_admin_styles` handle (see docs/theme-styles.md).
 * Templates print `$styles->get('section-frame.card')` instead of `SectionFrame::CARD`, and
 * `$styles->button('small', 'primary')` instead of `ControlClasses::button('small', 'primary')`. With no override
 * the result is the constant, byte for byte.
 *
 * Overriding a part reaches every style built from it: `control.primary` changes PRIMARY_BUTTON and every
 * button('…', 'primary'). An item applies to the style it names after its parts: replace (a string), add or remove
 * classes, or go back to the default (xsi:type="null"). Resolved once per request.
 */
class Styles implements ArgumentInterface, ResetAfterRequestInterface
{
    /** @var array<string, list<array>>|null Style name => its operations, in load order. */
    private ?array $operations = null;

    /** @var array<string, true> Styles whose value differs from their constant: overridden, or built from one. */
    private array $affected = [];

    /** @var array<string, string> */
    private array $resolved = [];

    /** @var array<string, string> */
    private array $buttons = [];

    /** @var array<string, true> */
    private array $reported = [];

    private ?string $theme = null;

    public function __construct(
        private readonly Catalog $catalog,
        private readonly LayoutStyles $layoutStyles,
        private readonly ThemeProviderInterface $themes,
        private readonly Stylesheet $stylesheet,
        private readonly State $appState,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * The classes of a named style (`control.input`, `section-frame.card`) or alias (`panel`, `button.primary`).
     *
     * An unknown name throws in developer mode; otherwise it is logged and returns ''.
     */
    public function get(string $name): string
    {
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }
        $canonical = $this->catalog->canonical($name);
        if ($canonical === null) {
            $this->unknown($name);
            return '';
        }

        return $this->resolved[$name] = $this->resolve($canonical);
    }

    /** Whether a style or alias of that name exists. */
    public function has(string $name): bool
    {
        return $this->catalog->canonical($name) !== null;
    }

    /**
     * ControlClasses::button() with the theme's styles: the button frame, the size's height, the variant and the
     * size's padding (or icon width), each overridable on its own.
     *
     * @param string $size small, default, large or xl
     * @param string $variant secondary, primary, quiet (a link, or an icon button with $icon), menu, tinted or destructive
     */
    public function button(string $size = 'default', string $variant = 'secondary', bool $icon = false): string
    {
        $key = $size . '|' . $variant . '|' . (int) $icon;
        if (isset($this->buttons[$key])) {
            return $this->buttons[$key];
        }
        $parts = $this->catalog->button();
        if ($parts === null) {
            return $this->buttons[$key] = ControlClasses::button($size, $variant, $icon);
        }
        [$base, $padding, $width] = $parts['sizes'][$size] ?? $parts['sizes']['default'];
        $style = $variant === 'quiet' && !$icon ? $parts['link'] : ($parts['variants'][$variant] ?? $parts['variants']['secondary']);
        $touch = $size === 'small' ? ' pointer-coarse:min-h-11' : '';
        $padding = $variant === 'quiet' && !$icon ? $parts['linkPadding'] : $padding;

        return $this->buttons[$key] = $this->resolve($parts['frame']) . ' ' . $this->resolve($base) . ' '
            . $this->resolve($style) . $touch
            . ($icon
                ? ' ' . $this->resolve($width) . ' flex-none px-0' . ($touch ? ' pointer-coarse:min-w-11' : '')
                : ' ' . $this->resolve($padding));
    }

    /**
     * Named styles for a script, name => classes. A name ending in `.*` takes every public style with that prefix.
     *
     * @param string[] $names
     * @return array<string, string>
     */
    public function export(array $names): array
    {
        $result = [];
        foreach ($names as $name) {
            $name = (string) $name;
            if (str_ends_with($name, '.*')) {
                $prefix = substr($name, 0, -1);
                foreach ($this->catalog->entries() as $style => $entry) {
                    if ($entry['public'] && str_starts_with($style, $prefix)) {
                        $result[$style] = $this->resolve($style);
                    }
                }
                continue;
            }
            $result[$name] = $this->get($name);
        }

        return $result;
    }

    /**
     * Every style: its default, its value for the theme and where it comes from.
     *
     * @return array<string, array{source: string, public: bool, default: string, value: string, overridden: bool}>
     */
    public function describe(): array
    {
        $this->load();
        $result = [];
        foreach ($this->catalog->entries() as $name => $entry) {
            $result[$name] = [
                'source' => $entry['source'],
                'public' => $entry['public'],
                'default' => $entry['default'],
                'value' => $this->resolve($name),
                'overridden' => isset($this->operations[$name]),
            ];
        }

        return $result;
    }

    /** @return array<string, string> Friendly name => style name. */
    public function aliases(): array
    {
        return $this->catalog->aliases();
    }

    /** @return list<string> Names in the theme's overrides that are neither a style nor an alias. */
    public function unknownOverrides(): array
    {
        $unknown = [];
        foreach ($this->themeOperations() as $operation) {
            if ($this->catalog->canonical($operation['name']) === null) {
                $unknown[] = $operation['name'];
            }
        }

        return array_values(array_unique($unknown));
    }

    /** The admin theme whose overrides apply: the theme of the page's stylesheet, unless one was chosen. */
    public function getThemeCode(): string
    {
        return $this->theme ?? $this->stylesheet->getThemeCode();
    }

    /** A copy for another admin theme (Vendor/theme), for the console and tests. */
    public function forTheme(string $code): self
    {
        $copy = clone $this;
        $copy->_resetState();
        $copy->theme = $code;

        return $copy;
    }

    public function _resetState(): void
    {
        $this->operations = null;
        $this->affected = [];
        $this->resolved = [];
        $this->buttons = [];
        $this->reported = [];
    }

    private function resolve(string $name): string
    {
        $this->load();
        if (!isset($this->affected[$name])) {
            return $this->catalog->entries()[$name]['default'];
        }
        if (isset($this->resolved[$name])) {
            return $this->resolved[$name];
        }
        $entry = $this->catalog->entries()[$name];
        $composed = $entry['default'];
        if ($entry['parts'] !== null) {
            $composed = '';
            foreach ($entry['parts'] as $part) {
                $composed .= is_string($part) ? $part : $this->resolve($part[0]);
            }
        }

        return $this->resolved[$name] = self::apply($composed, $this->operations[$name] ?? []);
    }

    /**
     * Apply operations in order: a reset goes back to the default, then set replaces, remove drops classes (`*`
     * matches any characters) and add appends the classes not yet present.
     *
     * @param list<array{set?: string, add?: list<string>, remove?: list<string>, reset?: true}> $operations
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- A pure helper, unit tested on its own.
    public static function apply(string $default, array $operations): string
    {
        $value = $default;
        foreach ($operations as $operation) {
            if (!empty($operation['reset'])) {
                $value = $default;
                continue;
            }
            if (isset($operation['set'])) {
                $value = $operation['set'];
            }
            if (empty($operation['add']) && empty($operation['remove'])) {
                continue;
            }
            $tokens = LayoutStyles::tokens($value);
            foreach ($operation['remove'] ?? [] as $pattern) {
                $tokens = array_filter(
                    $tokens,
                    static fn (string $token) => str_contains($pattern, '*')
                        ? !fnmatch($pattern, $token, FNM_NOESCAPE) : $token !== $pattern
                );
            }
            foreach ($operation['add'] ?? [] as $token) {
                if (!in_array($token, $tokens, true)) {
                    $tokens[] = $token;
                }
            }
            $value = implode(' ', $tokens);
        }

        return $value;
    }

    private function load(): void
    {
        if ($this->operations !== null) {
            return;
        }
        $this->operations = [];
        foreach ($this->themeOperations() as $operation) {
            $name = $this->catalog->canonical($operation['name']);
            if ($name === null) {
                $this->report('Hyvä Admin style override for an unknown style ignored: ' . $operation['name']);
                continue;
            }
            $this->operations[$name][] = $operation;
        }

        // Every style built, directly or not, from an overridden one is rebuilt; the rest are their constants.
        $dependents = $this->catalog->dependents();
        $queue = array_keys($this->operations);
        while ($queue) {
            $name = array_pop($queue);
            if (isset($this->affected[$name])) {
                continue;
            }
            $this->affected[$name] = true;
            foreach ($dependents[$name] ?? [] as $dependent) {
                $queue[] = $dependent;
            }
        }
        // Results memoised before this point (none in practice) would be stale.
        $this->resolved = [];
        $this->buttons = [];
    }

    private function themeOperations(): array
    {
        $theme = $this->themes->getThemeByFullPath(Area::AREA_ADMINHTML . '/' . $this->getThemeCode());
        if (!$theme || !$theme->getId()) {
            return [];
        }
        try {
            return $this->layoutStyles->operations($theme);
        } catch (\Throwable $exception) {
            if ($this->appState->getMode() === State::MODE_DEVELOPER) {
                throw $exception;
            }
            $this->report('Hyvä Admin style overrides could not be read: ' . $exception->getMessage());
            return [];
        }
    }

    private function unknown(string $name): void
    {
        $message = 'Unknown Hyvä Admin style "' . $name . '". Run bin/magento hyva:admin:styles:list for the names.';
        if ($this->appState->getMode() === State::MODE_DEVELOPER) {
            throw new InvalidArgumentException($message);
        }
        $this->report($message . ' It renders no classes.');
    }

    private function report(string $message): void
    {
        if (!isset($this->reported[$message])) {
            $this->reported[$message] = true;
            $this->logger->warning($message);
        }
    }
}
