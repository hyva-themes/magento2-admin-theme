<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Features;
use Hyva\TwPhp\V4\Utils\JsNumber;
use Hyva\TwPhp\V4\Utils\Segment;
use Hyva\TwPhp\V4\Walk;
use Hyva\TwPhp\V4\WalkAction;

/**
 * Port of `compat/apply-compat-hooks.ts` (`@plugin` / `@config` support).
 *
 * `loadModule(string $id, string $base, string $hint): array{path:string,base:string,module:mixed}` is supplied by the host;
 * `module` is a plugin (see {@see Plugin}: a callable `function (PluginApi $api)`, a `['handler' => …, 'config' => …]`
 * array or a {@see Plugin::withOptions()} object) for `@plugin`, and a config array (see {@see ResolveConfig}) for `@config`.
 */
final class ApplyCompatHooks
{
    private const IS_VALID_PREFIX = '/^[a-z]+$/';

    /**
     * @param array{designSystem:DesignSystem,base:string,ast:array,loadModule:callable,sources:array} $args
     *   `ast` and `sources` must be passed by reference
     * @return int Features flags
     */
    public static function apply(array $args): int
    {
        /** @var DesignSystem $designSystem */
        $designSystem = $args['designSystem'];
        $base = $args['base'];
        $ast = &$args['ast'];
        $loadModule = $args['loadModule'];
        $sources = &$args['sources'];

        $features = Features::NONE;
        /** @var list<array{0:array,1:?array}> $pluginPaths */
        $pluginPaths = [];
        /** @var list<array> $configPaths */
        $configPaths = [];

        Walk::walk($ast, static function ($node, $_ctx) use (&$features, &$pluginPaths, &$configPaths) {
            if ($node->kind() !== 'at-rule') {
                return null;
            }
            $ctx = AstUtil::cssContext($_ctx);

            // Collect paths from `@plugin` at-rules
            if ($node->name === '@plugin') {
                if ($ctx->parent() !== null) {
                    throw new \Exception('`@plugin` cannot be nested.');
                }

                $pluginPath = (string) substr($node->params, 1, -1);
                if ($pluginPath === '') {
                    throw new \Exception('`@plugin` must have a path.');
                }

                $options = [];

                foreach ($node->nodes as $decl) {
                    if ($decl->kind() !== 'declaration') {
                        throw new \Exception("Unexpected `@plugin` option:\n\n" . AstUtil::toCss([$decl]) . "\n\n`@plugin` options must be a flat list of declarations.");
                    }

                    if ($decl->value === null) {
                        continue;
                    }

                    // Parse the declaration value as a primitive type. These are the same primitive values supported by JSON
                    $value = $decl->value;

                    $parts = [];
                    foreach (Segment::segment($value, ',') as $part) {
                        $part = trim($part);

                        if ($part === 'null') {
                            $parts[] = null;
                        } elseif ($part === 'true') {
                            $parts[] = true;
                        } elseif ($part === 'false') {
                            $parts[] = false;
                        } elseif (($n = JsNumber::parse($part)) !== null) {
                            $parts[] = floor($n) === $n && abs($n) < 1e15 ? (int) $n : $n;
                        } elseif (
                            $part !== '' && (($part[0] === '"' && $part[strlen($part) - 1] === '"') || ($part[0] === "'" && $part[strlen($part) - 1] === "'"))
                        ) {
                            $parts[] = (string) substr($part, 1, -1);
                        } elseif ($part !== '' && $part[0] === '{' && $part[strlen($part) - 1] === '}') {
                            throw new \Exception('Unexpected `@plugin` option: Value of declaration `' . trim(AstUtil::toCss([$decl])) . "` is not supported.\n\nUsing an object as a plugin option is currently only supported in JavaScript configuration files.");
                        } else {
                            $parts[] = $part;
                        }
                    }

                    $options[$decl->property] = count($parts) === 1 ? $parts[0] : $parts;
                }

                $c = $ctx->context();
                $pluginPaths[] = [
                    [
                        'id' => $pluginPath,
                        'base' => $c['base'] ?? null,
                        'reference' => !empty($c['reference']),
                        'src' => $node->src,
                    ],
                    count($options) > 0 ? $options : null,
                ];

                $features |= Features::JS_PLUGIN_COMPAT;
                return WalkAction::replace([]);
            }

            // Collect paths from `@config` at-rules
            if ($node->name === '@config') {
                if (count($node->nodes) > 0) {
                    throw new \Exception('`@config` cannot have a body.');
                }

                if ($ctx->parent() !== null) {
                    throw new \Exception('`@config` cannot be nested.');
                }

                $c = $ctx->context();
                $configPaths[] = [
                    'id' => (string) substr($node->params, 1, -1),
                    'base' => $c['base'] ?? null,
                    'reference' => !empty($c['reference']),
                    'src' => $node->src,
                ];
                $features |= Features::JS_PLUGIN_COMPAT;
                return WalkAction::replace([]);
            }

            return null;
        });

        LegacyUtilities::registerLegacyUtilities($designSystem);

        // Override `resolveThemeValue` with a version that is backwards compatible with dot notation paths like
        // `colors.red.500`. We could do this by default in `resolveThemeValue` but handling it here keeps all backwards
        // compatibility concerns localized to our compatibility layer.
        $designSystem->resolveThemeValueHook = static function (string $path, bool $forceInline = true) use ($designSystem, $base, &$ast, &$sources, &$features): ?string {
            if (strncmp($path, '--', 2) === 0) {
                return $designSystem->resolveThemeVariableValue($path, $forceInline);
            }

            // If the theme value is not found in the simple resolver, we upgrade to the full backward compatibility
            // support implementation of the `resolveThemeValue` function.
            $features |= self::upgradeToFullPluginSupport($designSystem, $base, $ast, $sources, [], []);
            return $designSystem->resolveThemeValue($path, $forceInline);
        };

        // If there are no plugins or configs registered, we don't need to register any additional backwards
        // compatibility hooks.
        if (count($pluginPaths) === 0 && count($configPaths) === 0) {
            return Features::NONE;
        }

        $configs = [];
        foreach ($configPaths as $c) {
            $loaded = $loadModule($c['id'], (string) $c['base'], 'config');
            // a JavaScript function used as a config has no config keys of its own (only the properties assigned to it)
            $module = $loaded['module'];
            if ($module instanceof CallableWithProps) {
                $module = $module->props;
            } elseif ($module instanceof \Closure) {
                $module = [];
            }
            $configs[] = [
                'path' => $c['id'],
                'base' => $loaded['base'],
                'config' => $module,
                'reference' => $c['reference'],
                'src' => $c['src'],
            ];
        }

        $pluginDetails = [];
        foreach ($pluginPaths as [$c, $pluginOptions]) {
            $loaded = $loadModule($c['id'], (string) $c['base'], 'plugin');
            $pluginDetails[] = [
                'path' => $c['id'],
                'base' => $loaded['base'],
                'plugin' => $loaded['module'],
                'options' => $pluginOptions,
                'reference' => $c['reference'],
                'src' => $c['src'],
            ];
        }

        $features |= self::upgradeToFullPluginSupport($designSystem, $base, $ast, $sources, $configs, $pluginDetails);

        return $features;
    }

    /**
     * @param array<int,\Hyva\TwPhp\V4\Ast\Node> $ast
     * @param array $sources
     * @param list<array<string,mixed>> $configs
     * @param list<array<string,mixed>> $pluginDetails
     */
    private static function upgradeToFullPluginSupport(DesignSystem $designSystem, string $base, array &$ast, array &$sources, array $configs, array $pluginDetails): int
    {
        $features = Features::NONE;
        $pluginConfigs = [];
        foreach ($pluginDetails as $detail) {
            if ($detail['options'] === null) {
                $pluginConfigs[] = [
                    'config' => ['plugins' => [$detail['plugin']]],
                    'base' => $detail['base'],
                    'reference' => $detail['reference'],
                    'src' => $detail['src'],
                ];
                continue;
            }

            if (Plugin::isOptionsFunction($detail['plugin'])) {
                $pluginConfigs[] = [
                    'config' => ['plugins' => [($detail['plugin'])($detail['options'])]],
                    'base' => $detail['base'],
                    'reference' => $detail['reference'],
                    'src' => $detail['src'],
                ];
                continue;
            }

            throw new \Exception('The plugin "' . $detail['path'] . '" does not accept options');
        }

        $userConfig = array_merge($pluginConfigs, $configs);

        $resolved = ResolveConfig::resolveConfig($designSystem, array_merge(
            [['config' => CreateCompatConfig::createCompatConfig($designSystem->theme), 'base' => $base, 'reference' => true, 'src' => null]],
            $userConfig,
            [['config' => ['plugins' => [\Closure::fromCallable([DarkMode::class, 'darkModePlugin'])]], 'base' => $base, 'reference' => true, 'src' => null]]
        ));
        $resolvedConfig = $resolved['resolvedConfig'];
        $resolvedUser = ResolveConfig::resolveConfig($designSystem, $userConfig);
        $resolvedUserConfig = $resolvedUser['resolvedConfig'];
        $replacedThemeKeys = $resolvedUser['replacedThemeKeys'];

        $featuresRef = new FeaturesRef();

        $sharedPluginApi = PluginApi::buildPluginApi([
            'designSystem' => $designSystem,
            'ast' => &$ast,
            'resolvedConfig' => $resolvedConfig,
            'featuresRef' => $featuresRef,
            'referenceMode' => false,
            'src' => null,
        ]);

        // Replace `resolveThemeValue` with a version that is backwards compatible with dot-notation but also aware of
        // any JS theme configurations registered by plugins or JS config files. This is significantly slower than just
        // upgrading dot-notation keys so we only use this version if plugins or config files are actually being used.
        $defaultResolveThemeValue = $designSystem->resolveThemeValueHook;
        $designSystem->resolveThemeValueHook = static function (string $path, bool $forceInline = true) use ($designSystem, $defaultResolveThemeValue, $sharedPluginApi): ?string {
            if (strncmp($path, '--', 2) === 0) {
                return $defaultResolveThemeValue !== null
                    ? $defaultResolveThemeValue($path, $forceInline)
                    : $designSystem->resolveThemeVariableValue($path, $forceInline);
            }

            $resolvedValue = $sharedPluginApi->theme($path, null);

            // When a tuple is returned, return the first element
            if (Js::isArray($resolvedValue) && count($resolvedValue) === 2) {
                return self::str($resolvedValue[0]);
            }

            // Arrays get serialized into a comma-separated lists
            elseif (Js::isArray($resolvedValue)) {
                return implode(', ', array_map([self::class, 'str'], $resolvedValue));
            }

            // If we're dealing with an object that has the `DEFAULT` key, return the default value
            elseif (is_array($resolvedValue) && array_key_exists('DEFAULT', $resolvedValue)) {
                return self::str($resolvedValue['DEFAULT']);
            }

            // Otherwise only allow string values here, objects (and namespace maps) are treated as non-resolved values
            // for the CSS `theme()` function.
            elseif (is_string($resolvedValue)) {
                return $resolvedValue;
            }

            return null;
        };

        foreach ($resolvedConfig['plugins'] as $plugin) {
            // Each plugin gets its own instance of the plugin API because nodes added to the AST may need to point to
            // the `@config` or `@plugin` that they originated from
            $api = PluginApi::buildPluginApi([
                'designSystem' => $designSystem,
                'ast' => &$ast,
                'resolvedConfig' => $resolvedConfig,
                'featuresRef' => $featuresRef,
                'referenceMode' => !empty($plugin['reference']),
                'src' => $plugin['src'] ?? null,
            ]);

            ($plugin['handler'])($api);
        }

        // Merge the user-configured theme keys into the design system. The compat config would otherwise expand into
        // namespaces like `background-color` which core utilities already read from.
        ApplyConfigToTheme::applyConfigToTheme($designSystem, $resolvedUserConfig, $replacedThemeKeys);
        ApplyKeyframesToTheme::applyKeyframesToTheme($designSystem, $resolvedUserConfig);

        ThemeVariants::registerThemeVariantOverrides($resolvedUserConfig, $designSystem);
        ScreensConfig::registerScreensConfig($resolvedUserConfig, $designSystem);
        Container::registerContainerCompat($resolvedUserConfig, $designSystem);

        // If a prefix has already been set in CSS don't override it
        $prefix = $resolvedConfig['prefix'] ?? '';
        if (($designSystem->theme->prefix === null || $designSystem->theme->prefix === '') && $prefix !== '' && $prefix !== null) {
            if (substr($prefix, -1) === '-') {
                $prefix = substr($prefix, 0, -1);

                \Hyva\TwPhp\V4\CssUtility::warn('The prefix "' . $prefix . '" is invalid. Prefixes must be lowercase ASCII letters (a-z) only and is written as a variant before all utilities. We have fixed up the prefix for you. Remove the trailing `-` to silence this warning.');
            }

            if (!preg_match(self::IS_VALID_PREFIX, $prefix)) {
                throw new \Exception('The prefix "' . $prefix . '" is invalid. Prefixes must be lowercase ASCII letters (a-z) only.');
            }

            $designSystem->theme->prefix = $prefix;
        }

        $important = $resolvedConfig['important'] ?? false;

        // If an important strategy has already been set in CSS don't override it
        if (!$designSystem->important && $important === true) {
            $designSystem->important = true;
        }

        if (is_string($important)) {
            $wrappingSelector = $important;

            Walk::walk($ast, static function ($node, $_ctx) use ($wrappingSelector) {
                if ($node->kind() !== 'at-rule') {
                    return null;
                }
                if ($node->name !== '@tailwind' || $node->params !== 'utilities') {
                    return null;
                }

                $ctx = AstUtil::cssContext($_ctx);

                // The AST node was already manually wrapped so there's nothing to do
                $parent = $ctx->parent();
                if ($parent !== null && $parent->kind() === 'rule' && $parent->selector === $wrappingSelector) {
                    return WalkAction::stop();
                }

                return WalkAction::replaceStop(AstUtil::styleRule($wrappingSelector, [$node]));
            });
        }

        foreach ($resolvedConfig['blocklist'] ?? [] as $candidate) {
            $designSystem->invalidCandidates[(string) $candidate] = true;
        }

        foreach ($resolvedConfig['content']['files'] ?? [] as $file) {
            if (array_key_exists('raw', $file)) {
                throw new \Exception("Error in the config file/plugin/preset. The `content` key contains a `raw` entry:\n\n" . self::jsonStringify($file) . "\n\nThis feature is not currently supported.");
            }

            $negated = false;
            $pattern = (string) $file['pattern'];
            if ($pattern !== '' && $pattern[0] === '!') {
                $negated = true;
                $pattern = (string) substr($pattern, 1);
            }
            $file['pattern'] = $pattern;
            $file['negated'] = $negated;
            $sources[] = $file;
        }

        return $features | $featuresRef->current;
    }

    /** @param mixed $v */
    private static function str($v): ?string
    {
        if ($v === null) {
            return null;
        }
        return is_string($v) ? $v : Js::toStr($v);
    }

    /** `JSON.stringify(value, null, 2)` */
    private static function jsonStringify($value): string
    {
        $json = (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        return (string) preg_replace_callback('/^( {4})+/m', static function (array $m): string {
            return str_repeat('  ', intdiv(strlen($m[0]), 4));
        }, $json);
    }
}
