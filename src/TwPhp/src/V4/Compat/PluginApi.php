<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\Apply;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\CssFunctions;
use Hyva\TwPhp\V4\CssParser;
use Hyva\TwPhp\V4\CreateVariants;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\SelectorParser;
use Hyva\TwPhp\V4\Utils\Escape;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;
use Hyva\TwPhp\V4\Utils\Segment;
use Hyva\TwPhp\V4\Utils\ToKeyPath;
use Hyva\TwPhp\V4\UtilityHelpers;
use Hyva\TwPhp\V4\Variants;
use Hyva\TwPhp\V4\Walk;
use Hyva\TwPhp\V4\WalkAction;

/**
 * Port of `compat/plugin-api.ts`: the object plugins receive. Build it with {@see PluginApi::buildPluginApi()}.
 *
 * Plugin authors write native PHP plugins as `function (PluginApi $api): void { … }` (see {@see Plugin}). "CSS in JS"
 * values (`CssInJs`) are PHP arrays: `['.btn' => ['padding' => '1rem', '&:hover' => ['color' => 'red']]]`; a value may
 * be a string, a number, a list of strings/arrays, or a nested array. Callbacks (`matchUtilities` value functions,
 * `matchVariant` functions) are PHP callables; a value function is `function (string $value, array $extra): array` with
 * `$extra = ['modifier' => ?string]` (`__BARE_VALUE__` entries receive a {@see \Hyva\TwPhp\V4\UtilityValue}).
 *
 * `undefined` and `null` are both `null`; a JavaScript object is a PHP array (string keys, or empty), an array is a
 * PHP list.
 */
final class PluginApi
{
    private const IS_VALID_UTILITY_NAME = '/^[a-z@][a-zA-Z0-9\/%._-]*$/';

    /** @var DesignSystem */
    private $designSystem;
    /** @var array<int,Node> */
    private $ast;
    /** @var array<string,mixed> */
    private $resolvedConfig;
    /** @var FeaturesRef */
    private $featuresRef;
    /** @var bool */
    private $referenceMode;
    /** @var array<mixed>|null */
    private $src;
    /** @var \Closure */
    private $themeFn;

    /**
     * @param array<int,Node> $ast the stylesheet AST (by reference: `addBase` and `@keyframes` append to it)
     * @param array<string,mixed> $resolvedConfig
     * @param array<mixed>|null $src
     */
    private function __construct(DesignSystem $designSystem, array &$ast, array $resolvedConfig, FeaturesRef $featuresRef, bool $referenceMode, ?array $src)
    {
        $this->designSystem = $designSystem;
        $this->ast = &$ast;
        $this->resolvedConfig = $resolvedConfig;
        $this->featuresRef = $featuresRef;
        $this->referenceMode = $referenceMode;
        $this->src = $src;
        $this->themeFn = PluginFunctions::createThemeFn(
            $designSystem,
            function () {
                return $this->resolvedConfig['theme'] ?? [];
            },
            static function ($value) {
                return $value;
            }
        );
    }

    /**
     * @param array{designSystem:DesignSystem,ast:array,resolvedConfig:array,featuresRef:FeaturesRef,referenceMode:bool,src:?array} $args
     *   `ast` must be passed by reference (`'ast' => &$ast`)
     */
    public static function buildPluginApi(array $args): self
    {
        return new self(
            $args['designSystem'],
            $args['ast'],
            $args['resolvedConfig'],
            $args['featuresRef'],
            $args['referenceMode'],
            $args['src'] ?? null
        );
    }

    /** @param array<string,mixed> $css */
    public function addBase($css): void
    {
        if ($this->referenceMode) {
            return;
        }
        $baseNodes = self::objectToAst($css);
        $this->featuresRef->add(CssFunctions::substituteFunctions($baseNodes, $this->designSystem));
        $rule = AstUtil::atRule('@layer', 'base', $baseNodes);
        $this->setSrc($rule);
        $this->ast[] = $rule;
    }

    /**
     * @param string $name
     * @param string|list<string>|array<string,mixed> $variant
     */
    public function addVariant(string $name, $variant): void
    {
        if (!preg_match(Variants::IS_VALID_VARIANT_NAME, $name)) {
            throw new \Exception("`addVariant('" . $name . "')` defines an invalid variant name. Variants should only contain alphanumeric, dashes, or underscore characters and start with a lowercase letter or number.");
        }

        $designSystem = $this->designSystem;

        // Ignore variants emitting v3 `:merge(…)` rules. In v4, the `group-*` and `peer-*` variants compound
        // automatically.
        if (is_string($variant)) {
            if (strpos($variant, ':merge(') !== false) {
                return;
            }
        } elseif (is_array($variant) && self::isList($variant)) {
            foreach ($variant as $v) {
                if (strpos((string) $v, ':merge(') !== false) {
                    return;
                }
            }
        } elseif (is_array($variant)) {
            if (self::keyIncludes($variant, ':merge(')) {
                return;
            }
        }

        // Single selector or multiple parallel selectors
        if (is_string($variant) || (is_array($variant) && self::isList($variant))) {
            $list = is_string($variant) ? [$variant] : $variant;
            $designSystem->variants->static(
                $name,
                static function ($r) use ($variant) {
                    $r->nodes = self::parseVariantValue($variant, $r->nodes);
                    return null;
                },
                ['compounds' => Variants::compoundsForSelectors($list)]
            );
        }

        // CSS-in-JS object
        elseif (is_array($variant)) {
            $designSystem->variants->fromAst($name, self::objectToAst($variant), $designSystem);
        }
    }

    /**
     * @param callable(mixed,array):(string|list<string>) $fn `function ($value, array $extra['modifier' => ?string])`
     * @param array{values?:array<string,mixed>,sort?:callable}|null $options
     */
    public function matchVariant(string $name, callable $fn, ?array $options = null): void
    {
        $designSystem = $this->designSystem;
        $resolveVariantValue = static function ($value, $modifier, array $nodes) use ($fn): array {
            $resolved = $fn($value, ['modifier' => $modifier === null ? null : $modifier->value]);
            return self::parseVariantValue($resolved, $nodes);
        };

        try {
            // Sample variant value and ignore variants emitting v3 `:merge` rules. In v4, the `group-*` and `peer-*`
            // variants compound automatically.
            $sample = $fn('a', ['modifier' => null]);
            if (is_string($sample) && strpos($sample, ':merge(') !== false) {
                return;
            } elseif (is_array($sample) && self::isList($sample)) {
                foreach ($sample as $r) {
                    if (strpos((string) $r, ':merge(') !== false) {
                        return;
                    }
                }
            }
        } catch (\Throwable $e) {
        }

        $values = isset($options['values']) && is_array($options['values']) ? $options['values'] : null;
        $defaultOptionKeys = array_map('strval', array_keys($values ?? []));

        $designSystem->variants->group(
            static function () use ($designSystem, $name, $values, $resolveVariantValue): void {
                $designSystem->variants->functional($name, static function ($ruleNodes, $variant) use ($values, $resolveVariantValue) {
                    if ($variant->value === null) {
                        if ($values !== null && array_key_exists('DEFAULT', $values)) {
                            $ruleNodes->nodes = $resolveVariantValue($values['DEFAULT'], $variant->modifier, $ruleNodes->nodes);
                            return null;
                        }
                        return false;
                    }

                    if ($variant->value->kind === 'arbitrary') {
                        $ruleNodes->nodes = $resolveVariantValue($variant->value->value, $variant->modifier, $ruleNodes->nodes);
                    } elseif ($variant->value->kind === 'named' && $values !== null) {
                        $defaultValue = $values[$variant->value->value] ?? null;
                        if (!is_string($defaultValue)) {
                            return false;
                        }

                        $ruleNodes->nodes = $resolveVariantValue($defaultValue, $variant->modifier, $ruleNodes->nodes);
                    } else {
                        return false;
                    }
                    return null;
                });
            },
            static function ($a, $z) use ($values, $options, $defaultOptionKeys): int {
                // Since we only define a functional variant in the group, the `kind` has to be `functional`.
                if ($a->kind !== 'functional' || $z->kind !== 'functional') {
                    return 0;
                }

                $aValueKey = $a->value !== null ? $a->value->value : 'DEFAULT';
                $zValueKey = $z->value !== null ? $z->value->value : 'DEFAULT';

                $aValue = ($values[$aValueKey] ?? null) ?? $aValueKey;
                $zValue = ($values[$zValueKey] ?? null) ?? $zValueKey;

                if (isset($options['sort']) && Plugin::isFunctionValue($options['sort'])) {
                    $r = $options['sort'](
                        ['value' => $aValue, 'modifier' => $a->modifier !== null ? $a->modifier->value : null],
                        ['value' => $zValue, 'modifier' => $z->modifier !== null ? $z->modifier->value : null]
                    );
                    return $r < 0 ? -1 : ($r > 0 ? 1 : 0);
                }

                $aOrder = array_search((string) $aValueKey, $defaultOptionKeys, true);
                $zOrder = array_search((string) $zValueKey, $defaultOptionKeys, true);

                // Sort arbitrary values after configured values
                $aOrder = $aOrder === false ? count($defaultOptionKeys) : $aOrder;
                $zOrder = $zOrder === false ? count($defaultOptionKeys) : $zOrder;

                if ($aOrder !== $zOrder) {
                    return $aOrder - $zOrder;
                }

                // SAFETY: The values don't need to be checked for equality as they are guaranteed to be unique since
                // we sort a list of de-duped variants and different (valid) variants cannot produce the same AST.
                if ((is_int($aValue) || is_float($aValue)) && (is_int($zValue) || is_float($zValue))) {
                    return $aValue < $zValue ? -1 : 1;
                }
                return strcmp(self::jsString($aValue), self::jsString($zValue)) < 0 ? -1 : 1;
            }
        );

        $designSystem->variants->suggest($name, static function () use ($defaultOptionKeys): array {
            return array_values(array_filter($defaultOptionKeys, static function ($v): bool {
                return $v !== 'DEFAULT';
            }));
        });
    }

    /**
     * @param array<string,mixed>|list<array<string,mixed>> $utilities
     * @param array<string,mixed>|null $options
     */
    public function addUtilities($utilities, ?array $options = null): void
    {
        $designSystem = $this->designSystem;
        $utilities = self::isList($utilities) ? $utilities : [$utilities];

        $entries = [];
        foreach ($utilities as $u) {
            foreach ((array) $u as $name => $css) {
                $entries[] = [(string) $name, $css];
            }
        }

        // Split multi-selector utilities into individual utilities
        $split = [];
        foreach ($entries as [$name, $css]) {
            foreach (Segment::segment($name, ',') as $selector) {
                $split[] = [trim($selector), $css];
            }
        }

        // Merge entries for the same class
        /** @var array<string,list<Node>> $utils */
        $utils = [];

        foreach ($split as [$name, $css]) {
            if (strncmp($name, '@keyframes ', 11) === 0) {
                if (!$this->referenceMode) {
                    $keyframes = AstUtil::rule($name, self::objectToAst($css));
                    $this->setSrc($keyframes);
                    $this->ast[] = $keyframes;
                }
                continue;
            }

            $selectorAst = SelectorParser::parse($name);
            $foundValidUtility = false;

            Walk::walk($selectorAst, static function (&$node) use (&$selectorAst, &$foundValidUtility, &$utils, $css) {
                if (
                    $node['kind'] === 'selector'
                    && $node['value'] !== '' && $node['value'][0] === '.'
                    && preg_match(self::IS_VALID_UTILITY_NAME, (string) substr($node['value'], 1))
                ) {
                    $value = $node['value'];
                    $node['value'] = '&';
                    $selector = SelectorParser::toCss($selectorAst);

                    $className = (string) substr($value, 1);
                    $contents = $selector === '&' ? self::objectToAst($css) : [AstUtil::rule($selector, self::objectToAst($css))];
                    foreach ($contents as $c) {
                        $utils[$className][] = $c;
                    }
                    $foundValidUtility = true;

                    $node['value'] = $value;
                    return null;
                }

                // A class inside `:nth-child(… of <selector>)` is part of the condition, not a utility being defined.
                if ($node['kind'] === 'function' && ($node['value'] === ':not' || $node['value'] === ':nth-child' || $node['value'] === ':nth-last-child')) {
                    return WalkAction::skip();
                }
                return null;
            });

            if (!$foundValidUtility) {
                throw new \Exception("`addUtilities({ '" . $name . "' : … })` defines an invalid utility selector. Utilities must be a single class name and start with a lowercase letter, eg. `.scrollbar-none`.");
            }
        }

        foreach ($utils as $className => $ast) {
            $className = (string) $className;
            // Prefix all class selector with the configured theme prefix
            $prefix = $designSystem->theme->prefix;
            if ($prefix !== null && $prefix !== '') {
                Walk::walk($ast, static function ($node) use ($prefix) {
                    if ($node->kind() === 'rule') {
                        $selectorAst = SelectorParser::parse($node->selector);
                        Walk::walk($selectorAst, static function (&$n) use ($prefix) {
                            if ($n['kind'] === 'selector' && $n['value'] !== '' && $n['value'][0] === '.') {
                                $n['value'] = '.' . $prefix . '\\:' . substr($n['value'], 1);
                            }
                            return null;
                        });
                        $node->selector = SelectorParser::toCss($selectorAst);
                    }
                    return null;
                });
            }

            $featuresRef = $this->featuresRef;
            $designSystem->utilities->static($className, static function ($candidate) use ($ast, $className, $featuresRef, $designSystem) {
                $clonedAst = array_map([AstUtil::class, 'cloneAstNode'], $ast);
                self::replaceNestedClassNameReferences($clonedAst, $className, $candidate->raw);
                $featuresRef->add(Apply::substituteAtApply($clonedAst, $designSystem));
                return $clonedAst;
            });
        }
    }

    /**
     * @param array<string,callable> $utilities name => `function (value, ['modifier' => ?string]): CssInJs`
     * @param array{type?:string|list<string>,supportsNegativeValues?:bool,values?:array<string,mixed>,modifiers?:string|array<string,string>}|null $options
     */
    public function matchUtilities(array $utilities, ?array $options = null): void
    {
        $designSystem = $this->designSystem;
        $featuresRef = $this->featuresRef;

        $typeOpt = $options['type'] ?? null;
        $types = self::truthy($typeOpt) ? (is_array($typeOpt) ? array_values($typeOpt) : [$typeOpt]) : ['any'];

        foreach ($utilities as $name => $fn) {
            $name = (string) $name;
            if (!preg_match(self::IS_VALID_UTILITY_NAME, $name)) {
                throw new \Exception("`matchUtilities({ '" . $name . "' : … })` defines an invalid utility name. Utilities should be alphanumeric and start with a lowercase letter, eg. `scrollbar`.");
            }

            $compileFn = static function (bool $negative) use ($name, $fn, $options, $types, $designSystem, $featuresRef): \Closure {
                return static function ($candidate) use ($negative, $name, $fn, $options, $types, $designSystem, $featuresRef) {
                    // Throw out any candidate whose value is not a supported type
                    if (
                        $candidate->value !== null && $candidate->value->kind === 'arbitrary'
                        && count($types) > 0 && !in_array('any', $types, true)
                    ) {
                        // The candidate has an explicit data type but it's not in the list of supported types by this
                        // utility. For example, a `scrollbar` utility that is only used to change the scrollbar color
                        // but is used with a `length` value: `scrollbar-[length:var(--whatever)]`
                        if (self::truthy($candidate->value->dataType) && !in_array($candidate->value->dataType, $types, true)) {
                            return null;
                        }

                        // The candidate does not have an explicit data type and the value cannot be inferred as one of
                        // the supported types. For example, a `scrollbar` utility that is only used to change the
                        // scrollbar color but is used with a `length` value: `scrollbar-[33px]`
                        if (!self::truthy($candidate->value->dataType) && InferDataType::inferDataType($candidate->value->value, $types) === null) {
                            return null;
                        }
                    }

                    $isColor = in_array('color', $types, true);

                    // Resolve the candidate value
                    $value = null;
                    $ignoreModifier = false;

                    {
                        $values = isset($options['values']) && is_array($options['values']) ? $options['values'] : [];

                        if ($isColor) {
                            // Color utilities implicitly support `inherit`, `transparent`, and `currentcolor` for
                            // backwards compatibility but still allow them to be overridden
                            $merged = ['inherit' => 'inherit', 'transparent' => 'transparent', 'current' => 'currentcolor'];
                            foreach ($values as $k => $v) {
                                $merged[$k] = $v;
                            }
                            $values = $merged;
                        }

                        $cv = $candidate->value;
                        if ($cv === null) {
                            $value = $values['DEFAULT'] ?? null;
                        } elseif ($cv->kind === 'arbitrary') {
                            $value = $cv->value;
                        } elseif (self::truthy($cv->fraction) && self::truthy($values[$cv->fraction] ?? null)) {
                            $value = $values[$cv->fraction];
                            $ignoreModifier = true;
                        } elseif (self::truthy($values[$cv->value] ?? null)) {
                            $value = $values[$cv->value];
                        } elseif (self::truthy($values['__BARE_VALUE__'] ?? null) && Plugin::isFunctionValue($values['__BARE_VALUE__'])) {
                            // (a function value only: a string from a JSON config is data, never a callable name)
                            $value = $values['__BARE_VALUE__']($cv);
                            $ignoreModifier = $cv->fraction !== null && is_string($value) && strpos($value, '/') !== false;
                        }
                    }

                    if ($value === null) {
                        return null;
                    }

                    // Resolve the modifier value
                    $modifier = null;

                    {
                        $modifiers = $options['modifiers'] ?? null;
                        $cm = $candidate->modifier;

                        if ($cm === null) {
                            $modifier = null;
                        } elseif ($modifiers === 'any' || $cm->kind === 'arbitrary') {
                            $modifier = $cm->value;
                        } elseif (is_array($modifiers) && self::truthy($modifiers[$cm->value] ?? null)) {
                            $modifier = $modifiers[$cm->value];
                        } elseif ($isColor && JsNumber::parse($cm->value) !== null) {
                            $modifier = $cm->value . '%';
                        } else {
                            $modifier = null;
                        }
                    }

                    // A modifier was provided but is invalid
                    if ($candidate->modifier !== null && $modifier === null && !$ignoreModifier) {
                        // For arbitrary values, return `null` to avoid falling through to the next utility
                        return $candidate->value !== null && $candidate->value->kind === 'arbitrary' ? false : null;
                    }

                    if ($isColor && $modifier !== null) {
                        $value = UtilityHelpers::withAlpha(self::jsString($value), self::jsString($modifier));
                    }

                    if ($negative) {
                        $value = 'calc(' . self::jsString($value) . ' * -1)';
                    }

                    $ast = self::objectToAst($fn($value, ['modifier' => $modifier]));
                    self::replaceNestedClassNameReferences($ast, $name, $candidate->raw);
                    $featuresRef->add(Apply::substituteAtApply($ast, $designSystem));
                    return $ast;
                };
            };

            if (self::truthy($options['supportsNegativeValues'] ?? null)) {
                $designSystem->utilities->functional('-' . $name, $compileFn(true), ['types' => $types]);
            }
            $designSystem->utilities->functional($name, $compileFn(false), ['types' => $types]);

            $designSystem->utilities->suggest($name, static function () use ($options): array {
                $values = isset($options['values']) && is_array($options['values']) ? $options['values'] : [];
                $valueKeys = array_map('strval', array_keys($values));

                // The `__BARE_VALUE__` key is a special key used to ensure bare values work even with legacy configs
                // and plugins. The `__CSS_VALUES__` key is a special key used by the theme function to transport
                // `@theme` metadata about values from CSS
                $valueKeys = array_values(array_filter($valueKeys, static function (string $k): bool {
                    return $k !== '__BARE_VALUE__' && $k !== '__CSS_VALUES__';
                }));

                // The `DEFAULT` key is represented as `null` in the utility API
                $hasDefault = in_array('DEFAULT', $valueKeys, true);
                if ($hasDefault) {
                    $valueKeys = array_values(array_filter($valueKeys, static function (string $k): bool {
                        return $k !== 'DEFAULT';
                    }));
                    $valueKeys[] = null;
                }

                $modifiers = $options['modifiers'] ?? [];
                $modifierKeys = $modifiers === 'any' || !is_array($modifiers) ? [] : array_map('strval', array_keys($modifiers));

                return [
                    [
                        'supportsNegative' => self::truthy($options['supportsNegativeValues'] ?? null),
                        'values' => $valueKeys,
                        'modifiers' => $modifierKeys,
                    ],
                ];
            });
        }
    }

    /**
     * @param array<string,mixed>|list<array<string,mixed>> $components
     * @param array<string,mixed>|null $options
     */
    public function addComponents($components, ?array $options = null): void
    {
        $this->addUtilities($components, $options);
    }

    /**
     * @param array<string,callable> $components
     * @param array<string,mixed>|null $options
     */
    public function matchComponents(array $components, ?array $options = null): void
    {
        $this->matchUtilities($components, $options);
    }

    /**
     * @param mixed $defaultValue
     * @return mixed
     */
    public function theme(string $path, $defaultValue = null)
    {
        return ($this->themeFn)($path, $defaultValue);
    }

    public function prefix(string $className): string
    {
        return $className;
    }

    /**
     * @param mixed $defaultValue
     * @return mixed
     */
    public function config(?string $path = null, $defaultValue = null)
    {
        $obj = $this->resolvedConfig;

        if ($path === null || $path === '') {
            return $obj;
        }

        foreach (ToKeyPath::toKeyPath($path) as $key) {
            if (!is_array($obj) || !array_key_exists($key, $obj)) {
                return $defaultValue;
            }

            $obj = $obj[$key];
        }

        return $obj ?? $defaultValue;
    }

    /**
     * The API as a map of closures, the shape handed to plugins written in another language (the JavaScript test
     * harness turns it into the JavaScript `api` object).
     *
     * @return array<string,\Closure>
     */
    public function toClosures(): array
    {
        return [
            'addBase' => function ($css = []) {
                $this->addBase($css);
            },
            'addVariant' => function ($name, $variant) {
                $this->addVariant((string) $name, $variant);
            },
            'matchVariant' => function ($name, $fn, $options = null) {
                $this->matchVariant((string) $name, $fn, $options);
            },
            'addUtilities' => function ($utilities, $options = null) {
                $this->addUtilities($utilities, $options);
            },
            'matchUtilities' => function ($utilities, $options = null) {
                $this->matchUtilities($utilities, $options);
            },
            'addComponents' => function ($components, $options = null) {
                $this->addComponents($components, $options);
            },
            'matchComponents' => function ($components, $options = null) {
                $this->matchComponents($components, $options);
            },
            'theme' => function ($path, $defaultValue = null) {
                return $this->theme((string) $path, $defaultValue);
            },
            'config' => function ($path = null, $defaultValue = null) {
                return $this->config($path === null ? null : (string) $path, $defaultValue);
            },
            'prefix' => function ($className) {
                return $this->prefix((string) $className);
            },
        ];
    }

    // ---------------------------------------------------------------------------------------------------------------

    /**
     * Port of `objectToAst`: CSS-in-JS to AST nodes.
     *
     * @param array<mixed> $rules
     * @return list<Node>
     */
    public static function objectToAst($rules): array
    {
        $ast = [];

        $rules = is_array($rules) && self::isList($rules) ? $rules : [$rules];

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            foreach ($rule as $name => $value) {
                $name = (string) $name;
                if ($value === null || $value === false) {
                    continue;
                }

                if (!is_array($value)) {
                    if (strncmp($name, '--', 2) !== 0) {
                        if ($value === '@slot') {
                            $ast[] = AstUtil::rule($name, [AstUtil::atRule('@slot')]);
                            continue;
                        }

                        // Convert camelCase to kebab-case:
                        // https://github.com/postcss/postcss-js/blob/b3db658b932b42f6ac14ca0b1d50f50c4569805b/parser.js#L30-L35
                        $name = strtolower((string) preg_replace('/([A-Z])/', '-$1', $name));
                    }

                    $ast[] = AstUtil::decl($name, self::jsString($value));
                } elseif ($value !== [] && self::isList($value)) {
                    foreach ($value as $item) {
                        if (is_string($item)) {
                            $ast[] = AstUtil::decl($name, $item);
                        } else {
                            $ast[] = AstUtil::rule($name, is_array($item) ? self::objectToAst($item) : []);
                        }
                    }
                } else {
                    $ast[] = AstUtil::rule($name, self::objectToAst($value));
                }
            }
        }

        return $ast;
    }

    /**
     * @param string|list<string> $resolved
     * @param list<Node> $nodes
     * @return list<Node>
     */
    private static function parseVariantValue($resolved, array $nodes): array
    {
        $resolvedArray = is_string($resolved) ? [$resolved] : array_values((array) $resolved);
        $out = [];
        foreach ($resolvedArray as $r) {
            $r = (string) $r;
            if (substr(rtrim($r), -1) === '}') {
                $pos = strpos($r, '}');
                $updatedCSS = substr($r, 0, $pos) . '{@slot}}' . substr($r, $pos + 1);
                $ast = CssParser::parse($updatedCSS);
                CreateVariants::substituteAtSlot($ast, $nodes);
                foreach ($ast as $n) {
                    $out[] = $n;
                }
            } else {
                $out[] = AstUtil::rule($r, $nodes);
            }
        }
        return $out;
    }

    /** @param list<Node> $ast */
    private static function replaceNestedClassNameReferences(array &$ast, string $utilityName, string $rawCandidate): void
    {
        // Replace nested rules using the utility name in the selector
        Walk::walk($ast, static function ($node) use ($utilityName, $rawCandidate) {
            if ($node->kind() === 'rule') {
                $selectorAst = SelectorParser::parse($node->selector);
                Walk::walk($selectorAst, static function (&$n) use ($utilityName, $rawCandidate) {
                    if ($n['kind'] === 'selector' && $n['value'] === '.' . $utilityName) {
                        $n['value'] = '.' . Escape::escape($rawCandidate);
                    }
                    return null;
                });
                $node->selector = SelectorParser::toCss($selectorAst);
            }
            return null;
        });
    }

    /** @param array<mixed> $object */
    private static function keyIncludes(array $object, string $search): bool
    {
        foreach ($object as $key => $value) {
            if (strpos((string) $key, $search) !== false || (is_array($value) && self::keyIncludes($value, $search))) {
                return true;
            }
        }
        return false;
    }

    private function setSrc(Node $root): void
    {
        $src = $this->src;
        $list = [$root];
        Walk::walk($list, static function ($node) use ($src) {
            $node->src = $src;
            return null;
        });
    }

    /** Non-empty list. */
    private static function isList($x): bool
    {
        return is_array($x) && $x !== [] && array_is_list($x);
    }

    /** JavaScript truthiness of a value. */
    public static function truthy($v): bool
    {
        return $v !== null && $v !== false && $v !== '' && $v !== 0 && $v !== 0.0;
    }

    /** `String(value)` / template literal interpolation. */
    private static function jsString($v): string
    {
        if (is_string($v)) {
            return $v;
        }
        if (is_int($v)) {
            return (string) $v;
        }
        if (is_float($v)) {
            return JsNumber::toString($v);
        }
        if (is_bool($v)) {
            return $v ? 'true' : 'false';
        }
        if ($v === null) {
            return 'null';
        }
        return '[object Object]';
    }
}
