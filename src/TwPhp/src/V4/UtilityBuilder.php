<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\MathOperators;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * The registration helpers that live inside `createUtilities` in utilities.ts (`suggest`, `staticUtility`,
 * `functionalUtility`, `colorUtility`, `spacingUtility`). The utility definitions are PHP closures that receive this
 * builder (see {@see CreateUtilities}).
 *
 * Compile functions return a node list, `null` (JavaScript `undefined`: no match) or `false` (JavaScript `null`).
 */
final class UtilityBuilder
{
    private const DEFAULT_SPACING_SUGGESTIONS = [
        '0', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12', '14', '16', '20',
        '24', '28', '32', '36', '40', '44', '48', '52', '56', '60', '64', '72', '80', '96',
    ];

    private const SUGGESTED_FRACTIONS = [
        '1/2', '1/3', '2/3', '1/4', '2/4', '3/4', '1/5', '2/5', '3/5', '4/5', '1/6', '2/6', '3/6', '4/6', '5/6',
        '1/12', '2/12', '3/12', '4/12', '5/12', '6/12', '7/12', '8/12', '9/12', '10/12', '11/12',
    ];

    /** @var Theme */
    public $theme;
    /** @var Utilities */
    public $utilities;

    public function __construct(Theme $theme, Utilities $utilities)
    {
        $this->theme = $theme;
        $this->utilities = $utilities;
    }

    /**
     * Register a list of suggestions for a class.
     *
     * @param callable():list<string|array<string,mixed>> $defns suggestion definitions: a string or
     *   ['supportsNegative'=>?bool,'supportsFractions'=>?bool,'values'=>list,'modifiers'=>list,'valueThemeKeys'=>list,
     *    'modifierThemeKeys'=>list,'hasDefaultValue'=>?bool]
     */
    public function suggest(string $classRoot, callable $defns): void
    {
        $theme = $this->theme;
        $resolve = static function (array $themeKeys) use ($theme): array {
            $out = [];
            foreach ($theme->keysInNamespaces($themeKeys) as $value) {
                $out[] = preg_replace('/(\d+)_(\d+)/', '$1.$2', $value);
            }
            return $out;
        };
        $this->utilities->suggest($classRoot, static function () use ($defns, $resolve): array {
            $groups = [];
            foreach ($defns() as $defn) {
                if (is_string($defn)) {
                    $groups[] = ['values' => [$defn], 'modifiers' => []];
                    continue;
                }
                $values = array_merge($defn['values'] ?? [], $resolve($defn['valueThemeKeys'] ?? []));
                $modifiers = array_merge($defn['modifiers'] ?? [], $resolve($defn['modifierThemeKeys'] ?? []));
                if (!empty($defn['supportsFractions'])) {
                    $values = array_merge($values, self::SUGGESTED_FRACTIONS);
                }
                if (!empty($defn['hasDefaultValue'])) {
                    array_unshift($values, null);
                }
                $groups[] = ['supportsNegative' => $defn['supportsNegative'] ?? null, 'values' => $values, 'modifiers' => $modifiers];
            }
            return $groups;
        });
    }

    /**
     * Register a static utility class like `justify-center`.
     *
     * @param list<array{0:string,1:string}|callable():Node> $declarations
     */
    public function staticUtility(string $className, array $declarations): void
    {
        $this->utilities->static($className, static function () use ($declarations): array {
            $out = [];
            foreach ($declarations as $node) {
                $out[] = $node instanceof \Closure ? $node() : new Declaration($node[0], $node[1]);
            }
            return $out;
        });
    }

    /**
     * Register a functional utility class like `max-w-*` that maps to tokens in the user's theme.
     *
     * @param array{supportsNegative?:bool,supportsFractions?:bool,themeKeys?:list<string>,defaultValue?:?string,
     *   staticValues?:array<string,list<Node>>,handleBareValue?:callable(UtilityValue):?string,
     *   handleNegativeBareValue?:callable(UtilityValue):?string,handle:callable(string,?string):?array} $desc
     *   `defaultValue` must be omitted (not null) where the TS leaves it undefined
     */
    public function functionalUtility(string $classRoot, array $desc): void
    {
        $theme = $this->theme;
        $themeKeys = $desc['themeKeys'] ?? [];
        $handleFunctional = static function (bool $negative) use ($desc, $theme, $themeKeys): callable {
            return static function (Candidate $candidate) use ($negative, $desc, $theme, $themeKeys) {
                $value = null;
                $dataType = null;
                $cv = $candidate->value;

                if ($cv === null) {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    // no value segment (like `rounded`): use the `defaultValue` (like `grow`) or a bare theme value
                    // (like `--radius` for `rounded`). No utility supports both.
                    $value = array_key_exists('defaultValue', $desc) ? $desc['defaultValue'] : $theme->resolve(null, $themeKeys);
                } elseif ($cv->kind === 'arbitrary') {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $cv->value;
                    $dataType = $cv->dataType;
                } else {
                    $value = $theme->resolve($cv->fraction ?? $cv->value, $themeKeys);

                    // automatically handle things like `w-1/2` without requiring `1/2` to exist as a theme value
                    if ($value === null && !empty($desc['supportsFractions']) && $cv->fraction !== null) {
                        $parts = Segment::segment($cv->fraction, '/');
                        if (!InferDataType::isPositiveInteger($parts[0]) || !InferDataType::isPositiveInteger($parts[1] ?? '')) {
                            return null;
                        }
                        $value = 'calc(' . $parts[0] . ' / ' . $parts[1] . ' * 100%)';
                    }

                    // no value but the utility supports bare values: use the bare candidate value
                    if ($value === null && $negative && isset($desc['handleNegativeBareValue'])) {
                        $value = ($desc['handleNegativeBareValue'])($cv);
                        if (($value === null || strpos($value, '/') === false) && $candidate->modifier !== null) {
                            return null;
                        }
                        if ($value !== null) {
                            return ($desc['handle'])($value, null);
                        }
                    }

                    if ($value === null && isset($desc['handleBareValue'])) {
                        $value = ($desc['handleBareValue'])($cv);
                        if (($value === null || strpos($value, '/') === false) && $candidate->modifier !== null) {
                            return null;
                        }
                    }

                    if ($value === null && !$negative && isset($desc['staticValues']) && $candidate->modifier === null) {
                        $fallback = $desc['staticValues'][$cv->value] ?? null;
                        if ($fallback !== null) {
                            return array_map(static function (Node $n): Node {
                                return clone $n;
                            }, $fallback);
                        }
                    }
                }

                // no value: don't generate any rules
                if ($value === null) {
                    return null;
                }

                // negate the value if the candidate has a negative prefix
                return ($desc['handle'])($negative ? MathOperators::addWhitespaceAroundMathOperators('calc(' . $value . ' * -1)') : $value, $dataType);
            };
        };

        if (!empty($desc['supportsNegative'])) {
            $this->utilities->functional('-' . $classRoot, $handleFunctional(true));
        }
        $this->utilities->functional($classRoot, $handleFunctional(false));

        $this->suggest($classRoot, static function () use ($desc, $themeKeys): array {
            return [[
                'supportsNegative' => $desc['supportsNegative'] ?? null,
                'valueThemeKeys' => $themeKeys,
                'hasDefaultValue' => array_key_exists('defaultValue', $desc) && $desc['defaultValue'] !== null,
                'supportsFractions' => $desc['supportsFractions'] ?? null,
            ]];
        });

        // also suggest any staticValues automatically (`auto`, `none`, `full`, …)
        if (!empty($desc['staticValues'])) {
            $values = array_map('strval', array_keys($desc['staticValues']));
            $this->suggest($classRoot, static function () use ($values): array {
                return [['values' => $values]];
            });
        }
    }

    /**
     * Register a functional utility that represents a colour; such utilities gain opacity-modifier support.
     *
     * @param array{themeKeys:list<string>,handle:callable(string):?array} $desc
     */
    public function colorUtility(string $classRoot, array $desc): void
    {
        $theme = $this->theme;
        $this->utilities->functional($classRoot, static function (Candidate $candidate) use ($desc, $theme) {
            // colour utilities have to have a value, like the `red-500` in `bg-red-500`
            if ($candidate->value === null) {
                return null;
            }
            if ($candidate->value->kind === 'arbitrary') {
                $value = UtilityHelpers::asColor($candidate->value->value, $candidate->modifier, $theme);
            } else {
                $value = UtilityHelpers::resolveThemeColor($candidate, $theme, $desc['themeKeys']);
            }
            if ($value === null) {
                return null;
            }
            return ($desc['handle'])($value);
        });

        $themeKeys = $desc['themeKeys'];
        $this->suggest($classRoot, static function () use ($themeKeys): array {
            $modifiers = [];
            for ($i = 0; $i < 21; $i++) {
                $modifiers[] = (string) ($i * 5);
            }
            return [[
                'values' => ['current', 'inherit', 'transparent'],
                'valueThemeKeys' => $themeKeys,
                'modifierThemeKeys' => ['--opacity'],
                'modifiers' => $modifiers,
            ]];
        });
    }

    /**
     * @param list<string> $themeKeys
     * @param callable(string):?array $handle
     * @param array{supportsNegative?:bool,supportsFractions?:bool,staticValues?:array<string,list<Node>>} $options
     */
    public function spacingUtility(string $name, array $themeKeys, callable $handle, array $options = []): void
    {
        $theme = $this->theme;
        $supportsNegative = !empty($options['supportsNegative']);
        $supportsFractions = !empty($options['supportsFractions']);
        $staticValues = $options['staticValues'] ?? null;

        if ($supportsNegative) {
            $this->utilities->static('-' . $name . '-px', static function () use ($handle) {
                return $handle('-1px');
            });
        }
        $this->utilities->static($name . '-px', static function () use ($handle) {
            return $handle('1px');
        });
        $desc = [
            'themeKeys' => $themeKeys,
            'supportsFractions' => $supportsFractions,
            'supportsNegative' => $supportsNegative,
            'defaultValue' => null,
            'handleBareValue' => static function (UtilityValue $v) use ($theme): ?string {
                $multiplier = $theme->resolve(null, ['--spacing']);
                if ($multiplier === null || $multiplier === '') {
                    return null;
                }
                if (!InferDataType::isValidSpacingMultiplier($v->value)) {
                    return null;
                }
                return '--spacing(' . $v->value . ')';
            },
            'handleNegativeBareValue' => static function (UtilityValue $v) use ($theme): ?string {
                $multiplier = $theme->resolve(null, ['--spacing']);
                if ($multiplier === null || $multiplier === '') {
                    return null;
                }
                if (!InferDataType::isValidSpacingMultiplier($v->value)) {
                    return null;
                }
                return '--spacing(-' . $v->value . ')';
            },
            'handle' => $handle,
        ];
        if ($staticValues !== null) {
            $desc['staticValues'] = $staticValues;
        }
        $this->functionalUtility($name, $desc);

        $this->suggest($name, static function () use ($theme, $supportsNegative, $supportsFractions, $themeKeys): array {
            return [[
                'values' => $theme->get(['--spacing']) !== null ? self::DEFAULT_SPACING_SUGGESTIONS : [],
                'supportsNegative' => $supportsNegative,
                'supportsFractions' => $supportsFractions,
                'valueThemeKeys' => $themeKeys,
            ]];
        });
    }
}
