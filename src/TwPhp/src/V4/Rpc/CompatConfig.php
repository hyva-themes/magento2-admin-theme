<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Compat\ApplyConfigToTheme;
use Hyva\TwPhp\V4\Compat\ApplyKeyframesToTheme;
use Hyva\TwPhp\V4\Compat\FlattenColorPalette;
use Hyva\TwPhp\V4\Compat\ResolveConfig;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Theme;

/**
 * JSON adapter for the config modules (`resolve-config`, `apply-config-to-theme`, `apply-keyframes-to-theme`,
 * `flatten-color-palette`) and for the `Theme` / design system objects their tests create. Configs travel as JSON;
 * JavaScript callbacks inside them travel as function handles (see {@see Marshal}).
 */
final class CompatConfig
{
    /** @var array<int,Theme> */
    private static $themes = [];
    /** @var array<int,DesignSystem> */
    private static $designSystems = [];
    /** @var int */
    private static $next = 1;

    public static function newTheme(): int
    {
        $id = self::$next++;
        self::$themes[$id] = new Theme();
        return $id;
    }

    public static function buildDesignSystem(int $themeId): int
    {
        $id = self::$next++;
        self::$designSystems[$id] = DesignSystem::build(self::$themes[$themeId]);
        return $id;
    }

    /**
     * @param list<mixed> $args
     * @return mixed
     */
    public static function theme(int $id, string $method, array $args)
    {
        $theme = self::$themes[$id];
        switch ($method) {
            case 'add':
                $theme->add((string) $args[0], (string) $args[1], (int) ($args[2] ?? 0), $args[3] ?? null);
                return null;
            case 'get':
                return $theme->get(array_map('strval', $args[0]));
            case 'hasDefault':
                return $theme->hasDefault((string) $args[0]);
            case 'resolve':
                return $theme->resolve($args[0] === null ? null : (string) $args[0], array_map('strval', $args[1]), (int) ($args[2] ?? 0));
            case 'resolveWith':
                return $theme->resolveWith((string) $args[0], array_map('strval', $args[1]), array_map('strval', $args[2] ?? []));
            case 'namespace':
                // a Map in JS: list of [key, value] pairs, `null` is the key of the namespace itself
                $pairs = [];
                foreach ($theme->namespace((string) $args[0]) as $k => $v) {
                    $pairs[] = [$k === Theme::NULL_KEY ? null : (string) $k, $v];
                }
                return $pairs;
            case 'entries':
                $pairs = [];
                foreach ($theme->entries() as $k => $e) {
                    $pairs[] = [(string) $k, ['value' => $e->value, 'options' => $e->options, 'src' => $e->src]];
                }
                return $pairs;
            case 'addKeyframes':
                $theme->addKeyframes(Node::fromArray($args[0]));
                return null;
            case 'getKeyframes':
                return Node::listToArray($theme->getKeyframes());
            case 'clearNamespace':
                $theme->clearNamespace((string) $args[0], (int) $args[1]);
                return null;
        }
        throw new \BadMethodCallException("Theme::$method is not available over RPC");
    }

    /**
     * @param list<array<string,mixed>> $files
     * @return array{resolvedConfig:array<string,mixed>,replacedThemeKeys:list<string>}
     */
    public static function resolveConfig(int $designSystemId, array $files): array
    {
        $r = ResolveConfig::resolveConfig(self::$designSystems[$designSystemId], Marshal::fromJs($files));
        return Marshal::toJs($r);
    }

    /**
     * @param array<string,mixed> $resolvedConfig
     * @param list<string> $replacedThemeKeys
     * @return array<string,mixed>
     */
    public static function applyConfigToTheme(int $designSystemId, array $resolvedConfig, array $replacedThemeKeys): array
    {
        return Marshal::toJs(ApplyConfigToTheme::applyConfigToTheme(self::$designSystems[$designSystemId], Marshal::fromJs($resolvedConfig), $replacedThemeKeys));
    }

    /** @param list<string> $path */
    public static function keyPathToCssProperty(array $path): ?string
    {
        return ApplyConfigToTheme::keyPathToCssProperty(array_map('strval', $path));
    }

    /** @param array<string,mixed> $resolvedConfig */
    public static function applyKeyframesToTheme(int $designSystemId, array $resolvedConfig): void
    {
        ApplyKeyframesToTheme::applyKeyframesToTheme(self::$designSystems[$designSystemId], Marshal::fromJs($resolvedConfig));
    }

    /**
     * @param array<string,mixed> $colors
     * @return array<string,string>
     */
    public static function flattenColorPalette(array $colors): array
    {
        return FlattenColorPalette::flattenColorPalette($colors);
    }
}
