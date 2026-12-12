<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Styles;

use Hyva\AdminShell\Ui\ControlClasses;
use InvalidArgumentException;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\State;
use ReflectionClass;
use ReflectionClassConstant;

/**
 * Every named style: one per string constant of the registered class-string holders (ControlClasses, the
 * AdminCompatibility Ui classes, a module's own), the parts of ControlClasses::button(), and the friendly aliases.
 *
 * A name is the holder's prefix and the constant in kebab case: SectionFrame::CARD_HEAD is `section-frame.card-head`.
 * Private constants are named too: they are the parts other constants are built from (`control.button-frame`).
 * A constant written as a concatenation of literals and other constants keeps that recipe, so an override of a part
 * reaches every style built from it. The catalog depends only on code, so it is cached with the configuration.
 */
class Catalog
{
    private const CACHE_KEY = 'hyva_admin_style_catalog_';
    private const VERSION = 2;

    /** A holder's string constant whose docblock carries this tag is not a style (an icon name, an id). */
    public const NOT_A_STYLE = '@not-a-style';

    /** Literals of ControlClasses::button() that no constant holds; StylesTest checks them against button(). */
    public const LINK_PADDING = 'px-1.5 py-1';

    /** @var array{entries: array<string, array>, aliases: array<string, string>, dependents: array<string, list<string>>, button: array}|null */
    private ?array $data = null;

    /**
     * Takes the cache, the application mode, the constant recipe reader, and the registered holders and aliases.
     *
     * @param CacheInterface $cache
     * @param State $appState
     * @param ConstantRecipes $recipes
     * @param array<string,class-string> $holders Prefix => class whose string constants are named styles.
     * @param array<string,string> $aliases Friendly name => style name.
     */
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly State $appState,
        private readonly ConstantRecipes $recipes,
        private readonly array $holders = [],
        private readonly array $aliases = []
    ) {
    }

    /**
     * Every named style by name: its source constant, visibility, default classes and the parts it is built from.
     *
     * @return array<string, array{source: string, public: bool, default: string, parts: list<string|array{0: string}>|null, part?: string}>
     */
    public function entries(): array
    {
        return $this->data()['entries'];
    }

    /**
     * The friendly aliases, each mapped to the style name it stands for.
     *
     * @return array<string, string>
     */
    public function aliases(): array
    {
        return $this->data()['aliases'];
    }

    /**
     * The style name for a name or alias, or null when neither exists.
     *
     * @param string $name
     * @return string|null
     */
    public function canonical(string $name): ?string
    {
        $data = $this->data();
        if (isset($data['entries'][$name])) {
            return $name;
        }

        return $data['aliases'][$name] ?? null;
    }

    /**
     * For each style name, the styles built directly from it.
     *
     * @return array<string, list<string>>
     */
    public function dependents(): array
    {
        return $this->data()['dependents'];
    }

    /**
     * The names ControlClasses::button() is built from, or null when ControlClasses is not registered.
     *
     * @return array{frame: string, sizes: array<string, array{0: string, 1: string, 2: string}>, variants: array<string, string>, link: string, linkPadding: string}|null
     */
    public function button(): ?array
    {
        return $this->data()['button'];
    }

    /**
     * The catalog's entries, aliases, dependents and button parts, built once and cached with the configuration.
     *
     * @return array<string, array|null>
     */
    private function data(): array
    {
        if ($this->data !== null) {
            return $this->data;
        }
        $key = self::CACHE_KEY
            . hash('sha256', json_encode([self::VERSION, $this->holders, $this->aliases, $this->stamp()]));
        $cached = $this->cache->load($key);
        $data = is_string($cached) ? json_decode($cached, true) : null;
        if (!is_array($data)) {
            $data = $this->build();
            $this->cache->save((string) json_encode($data), $key, [ConfigCache::CACHE_TAG]);
        }

        return $this->data = $data;
    }

    /**
     * The holder files' modification times for the cache key, so developer mode picks up an edit on the next request.
     *
     * @return int[] Empty outside developer mode.
     */
    private function stamp(): array
    {
        if ($this->appState->getMode() !== State::MODE_DEVELOPER) {
            return [];
        }
        $stamp = [];
        foreach ($this->holders as $class) {
            $file = class_exists($class) ? (new ReflectionClass($class))->getFileName() : false;
            // phpcs:ignore Magento2.Functions.DiscouragedFunction -- A cache key from the holder file's modification time.
            $stamp[] = $file && is_file($file) ? filemtime($file) : 0;
        }

        return $stamp;
    }

    /**
     * Reads every holder's string constants and recipes into entries, with button parts, aliases and dependents.
     *
     * @return array<string, array|null>
     */
    private function build(): array
    {
        $names = [];
        foreach ($this->holders as $prefix => $class) {
            if (!preg_match('/^[a-z][a-z0-9-]*$/D', (string) $prefix)) {
                throw new InvalidArgumentException(
                    'A style holder prefix is lowercase words joined by hyphens: ' . $prefix
                );
            }
            if (!class_exists($class)) {
                throw new InvalidArgumentException('Unknown style holder class ' . $class);
            }
            if (isset($names[ltrim($class, '\\')])) {
                throw new InvalidArgumentException(sprintf(
                    'Style holder %s is registered twice, as "%s" and "%s": give each class one prefix',
                    $class,
                    $names[ltrim($class, '\\')],
                    $prefix
                ));
            }
            $names[ltrim($class, '\\')] = $prefix;
        }

        $entries = [];
        $recipes = [];
        foreach ($names as $class => $prefix) {
            $classRecipes = $this->recipes->read($class);
            foreach ((new ReflectionClass($class))->getReflectionConstants() as $constant) {
                if ($constant->getDeclaringClass()->getName() !== $class || !is_string($constant->getValue())
                    || str_contains((string) $constant->getDocComment(), self::NOT_A_STYLE)
                ) {
                    continue;
                }
                $name = $prefix . '.' . self::kebab($constant->getName());
                $entries[$name] = [
                    'source' => $class . '::' . $constant->getName(),
                    'public' => $constant->isPublic(),
                    'default' => $constant->getValue(),
                    'parts' => null,
                ];
                $recipes[$name] = $classRecipes[$constant->getName()] ?? null;
            }
        }

        // A recipe refers to holder constants by style name; other constants are inlined as text.
        foreach ($recipes as $name => $recipe) {
            // A lone literal is the constant itself; a lone reference (X = Other::Y) is a part like any other.
            if ($recipe === null || (count($recipe) < 2 && !is_array($recipe[0] ?? null))) {
                continue;
            }
            $parts = [];
            foreach ($recipe as $part) {
                if (is_string($part)) {
                    $parts[] = $part;
                    continue;
                }
                [, $owner, $const] = $part;
                $target = isset($names[$owner]) ? $names[$owner] . '.' . self::kebab($const) : null;
                if ($target !== null && isset($entries[$target])) {
                    $parts[] = [$target];
                } else {
                    $value = defined($owner . '::' . $const)
                        ? (new ReflectionClassConstant($owner, $const))->getValue() : null;
                    if (!is_string($value)) {
                        continue 2;
                    }
                    $parts[] = $value;
                }
            }
            // Use the recipe only when it rebuilds the constant exactly.
            if ($this->compose($parts, $entries) === $entries[$name]['default']) {
                $entries[$name]['parts'] = $parts;
            }
        }

        $button = $this->buttonParts($names, $entries);

        $aliases = [];
        foreach ($this->aliases as $alias => $target) {
            if (!isset($entries[$target])) {
                throw new InvalidArgumentException(
                    sprintf('Style alias %s names an unknown style %s', $alias, $target)
                );
            }
            if (isset($entries[$alias])) {
                throw new InvalidArgumentException('Style alias ' . $alias . ' would hide a style of that name');
            }
            $aliases[$alias] = $target;
        }

        $dependents = [];
        foreach ($entries as $name => $entry) {
            foreach ($entry['parts'] ?? [] as $part) {
                if (is_array($part)) {
                    $dependents[$part[0]][] = $name;
                }
            }
        }
        foreach ($dependents as $name => $list) {
            $dependents[$name] = array_values(array_unique($list));
        }
        ksort($entries);
        ksort($aliases);

        return ['entries' => $entries, 'aliases' => $aliases, 'dependents' => $dependents, 'button' => $button];
    }

    /**
     * Name the parts of ControlClasses::button() that no constant holds.
     *
     * Each size's height, padding and icon width (from ControlClasses::SIZES) and a text button's padding.
     *
     * @param array<string,string> $names Holder class => prefix.
     * @param array<string,array> $entries The entries so far; the button parts are added to them.
     * @return array<string, mixed>|null The names button() is built from, or null without ControlClasses.
     */
    private function buttonParts(array $names, array &$entries): ?array
    {
        $prefix = $names[ControlClasses::class] ?? null;
        if ($prefix === null) {
            return null;
        }
        $sizes = (new ReflectionClassConstant(ControlClasses::class, 'SIZES'))->getValue();
        $source = ControlClasses::class . '::SIZES';
        $parts = [];
        foreach ($sizes as $size => [$base, $padding, $width]) {
            $suffix = $size === 'default' ? '' : '-' . $size;
            $sizeParts = [];
            foreach (['size' => $base, 'padding' => $padding, 'width' => $width] as $part => $value) {
                $name = $prefix . '.button-' . $part . $suffix;
                if (!isset($entries[$name])) {
                    $entries[$name] = ['source' => $source, 'public' => false, 'default' => $value, 'parts' => null];
                }
                $sizeParts[] = $name;
            }
            $parts[$size] = $sizeParts;
        }
        $entries[$prefix . '.button-padding-link'] = [
            'source' => ControlClasses::class . '::button()',
            'public' => false,
            'default' => self::LINK_PADDING,
            'parts' => null,
        ];

        return [
            'frame' => $prefix . '.button-frame',
            'sizes' => $parts,
            'variants' => [
                'primary' => $prefix . '.primary',
                'quiet' => $prefix . '.quiet',
                'menu' => $prefix . '.quiet',
                'tinted' => $prefix . '.tinted',
                'destructive' => $prefix . '.destructive',
                'secondary' => $prefix . '.secondary',
            ],
            'link' => $prefix . '.link',
            'linkPadding' => $prefix . '.button-padding-link',
        ];
    }

    /**
     * The classes a recipe produces, with each referenced style replaced by its default.
     *
     * @param list<string|array{0:string}> $parts
     * @param array<string,array> $entries
     * @return string
     */
    private function compose(array $parts, array $entries): string
    {
        $value = '';
        foreach ($parts as $part) {
            $value .= is_string($part) ? $part : $entries[$part[0]]['default'];
        }

        return $value;
    }

    // phpcs:disable Magento2.Functions.StaticFunction -- A pure naming rule shared with the codemod and the tests.
    /**
     * The style name part for a constant name: CARD_HEAD is card-head.
     *
     * @param string $constant
     * @return string
     */
    public static function kebab(string $constant): string
    {
        return strtolower(str_replace('_', '-', $constant));
    }
    // phpcs:enable Magento2.Functions.StaticFunction
}
