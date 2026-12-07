<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\UtilityParts;

use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;
use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\Candidate;
use Hyva\TwPhp\V4\UtilityBuilder;
use Hyva\TwPhp\V4\UtilityHelpers;
use Hyva\TwPhp\V4\UtilityValue;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\JsNumber;
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Part 3 of `createUtilities` (utilities.ts): from the `@css mask-image gradients` block up to (excluding) the
 * `transition` block.
 */
final class Part3
{
    /** JavaScript truthiness of a string|null ('' and null are falsy, '0' is truthy). */
    private static function t(?string $s): bool
    {
        return $s !== null && $s !== '';
    }

    private static function d(string $property, ?string $value): Declaration
    {
        return AstUtil::decl($property, $value);
    }

    /** @param list<Node> $nodes */
    private static function atRoot(array $nodes): Node
    {
        return AstUtil::atRoot($nodes);
    }

    private static function property(string $ident, ?string $initial = null, ?string $syntax = null): Node
    {
        return UtilityHelpers::property($ident, $initial, $syntax);
    }

    /** @return list<string> `${i * 5}` for i in 0..20, with an optional suffix */
    private static function steps(string $suffix = ''): array
    {
        $out = [];
        for ($i = 0; $i < 21; $i++) {
            $out[] = ($i * 5) . $suffix;
        }
        return $out;
    }

    public static function maskPropertiesGradient(): Node
    {
        return self::atRoot([
            self::property('--tw-mask-linear', 'linear-gradient(#fff, #fff)'),
            self::property('--tw-mask-radial', 'linear-gradient(#fff, #fff)'),
            self::property('--tw-mask-conic', 'linear-gradient(#fff, #fff)'),
        ]);
    }

    public static function maskPropertiesEdge(): Node
    {
        return self::atRoot([
            self::property('--tw-mask-left', 'linear-gradient(#fff, #fff)'),
            self::property('--tw-mask-right', 'linear-gradient(#fff, #fff)'),
            self::property('--tw-mask-bottom', 'linear-gradient(#fff, #fff)'),
            self::property('--tw-mask-top', 'linear-gradient(#fff, #fff)'),
        ]);
    }

    public static function maskPropertiesLinear(): Node
    {
        return self::atRoot([
            self::property('--tw-mask-linear-position', '0deg'),
            self::property('--tw-mask-linear-from-position', '0%'),
            self::property('--tw-mask-linear-to-position', '100%'),
            self::property('--tw-mask-linear-from-color', 'black'),
            self::property('--tw-mask-linear-to-color', 'transparent'),
        ]);
    }

    public static function maskPropertiesRadial(): Node
    {
        return self::atRoot([
            self::property('--tw-mask-radial-from-position', '0%'),
            self::property('--tw-mask-radial-to-position', '100%'),
            self::property('--tw-mask-radial-from-color', 'black'),
            self::property('--tw-mask-radial-to-color', 'transparent'),
            self::property('--tw-mask-radial-shape', 'ellipse'),
            self::property('--tw-mask-radial-size', 'farthest-corner'),
            self::property('--tw-mask-radial-position', 'center'),
        ]);
    }

    public static function maskPropertiesConic(): Node
    {
        return self::atRoot([
            self::property('--tw-mask-conic-position', '0deg'),
            self::property('--tw-mask-conic-from-position', '0%'),
            self::property('--tw-mask-conic-to-position', '100%'),
            self::property('--tw-mask-conic-from-color', 'black'),
            self::property('--tw-mask-conic-to-color', 'transparent'),
        ]);
    }

    /**
     * Nodes shared by the linear/radial/conic mask stop utilities.
     *
     * @return list<Node>
     */
    private static function maskGradientStop(string $kind, string $lastProperty, string $value): array
    {
        if ($kind === 'linear') {
            $props = self::maskPropertiesLinear();
            $stops = 'var(--tw-mask-linear-position), var(--tw-mask-linear-from-color) var(--tw-mask-linear-from-position), var(--tw-mask-linear-to-color) var(--tw-mask-linear-to-position)';
        } elseif ($kind === 'radial') {
            $props = self::maskPropertiesRadial();
            $stops = 'var(--tw-mask-radial-shape) var(--tw-mask-radial-size) at var(--tw-mask-radial-position), var(--tw-mask-radial-from-color) var(--tw-mask-radial-from-position), var(--tw-mask-radial-to-color) var(--tw-mask-radial-to-position)';
        } else {
            $props = self::maskPropertiesConic();
            $stops = 'from var(--tw-mask-conic-position), var(--tw-mask-conic-from-color) var(--tw-mask-conic-from-position), var(--tw-mask-conic-to-color) var(--tw-mask-conic-to-position)';
        }
        return [
            self::maskPropertiesGradient(),
            $props,
            self::d('mask-image', 'var(--tw-mask-linear), var(--tw-mask-radial), var(--tw-mask-conic)'),
            self::d('mask-composite', 'intersect'),
            self::d('--tw-mask-' . $kind . '-stops', $stops),
            self::d('--tw-mask-' . $kind, $kind . '-gradient(var(--tw-mask-' . $kind . '-stops))'),
            self::d($lastProperty, $value),
        ];
    }

    /**
     * @param array{color:callable(string):?array,position:callable(string):?array} $desc
     */
    private static function maskStopUtility(UtilityBuilder $b, string $classRoot, array $desc): void
    {
        $theme = $b->theme;
        $b->utilities->functional($classRoot, static function (Candidate $candidate) use ($desc, $theme) {
            if ($candidate->value === null) {
                return null;
            }

            // Arbitrary values
            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['length', 'percentage', 'color']);

                switch ($type) {
                    case 'color':
                        $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                        if ($value === null) {
                            return null;
                        }
                        return ($desc['color'])($value);
                    case 'percentage':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        if (!InferDataType::isPositiveInteger(JsString::slice($value, 0, -1))) {
                            return null;
                        }
                        return ($desc['position'])($value);
                    default:
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return ($desc['position'])($value);
                }
            }

            // Known values: Color Stops
            $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--background-color', '--color']);
            if (self::t($value)) {
                return ($desc['color'])($value);
            }

            // Known values: Positions
            if ($candidate->modifier !== null) {
                return null;
            }

            $type = InferDataType::inferDataType($candidate->value->value, ['number', 'percentage']);
            if (!self::t($type)) {
                return null;
            }

            switch ($type) {
                case 'number':
                    $multiplier = $theme->resolve(null, ['--spacing']);
                    if (!self::t($multiplier)) {
                        return null;
                    }
                    if (!InferDataType::isValidSpacingMultiplier($candidate->value->value)) {
                        return null;
                    }
                    return ($desc['position'])('--spacing(' . $candidate->value->value . ')');
                case 'percentage':
                    if (!InferDataType::isPositiveInteger(JsString::slice($candidate->value->value, 0, -1))) {
                        return null;
                    }
                    return ($desc['position'])($candidate->value->value);
                default:
                    return null;
            }
        });

        $b->suggest($classRoot, static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--background-color', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => self::steps('%'),
                    'valueThemeKeys' => ['--gradient-color-stop-positions'],
                ],
            ];
        });

        $spacingSuggestions = [
            '0', '0.5', '1', '1.5', '2', '2.5', '3', '3.5', '4', '5', '6', '7', '8', '9', '10', '11', '12', '14', '16', '20',
            '24', '28', '32', '36', '40', '44', '48', '52', '56', '60', '64', '72', '80', '96',
        ];
        $b->suggest($classRoot, static function () use ($theme, $spacingSuggestions): array {
            return [
                // Percentages
                ['values' => self::steps('%')],
                // Spacing Scale
                ['values' => self::t($theme->get(['--spacing'])) ? $spacingSuggestions : []],
                // Colors
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--background-color', '--color'],
                    'modifiers' => self::steps(),
                ],
            ];
        });
    }

    /**
     * @param array<string,bool> $edges
     */
    private static function maskEdgeUtility(UtilityBuilder $b, string $name, string $stop, array $edges): void
    {
        $build = static function (string $suffix) use ($stop, $edges): callable {
            return static function (string $value) use ($stop, $edges, $suffix): array {
                $nodes = [
                    // Common @property declarations
                    self::maskPropertiesGradient(),
                    self::maskPropertiesEdge(),

                    // Common properties to all edge utilities
                    self::d('mask-image', 'var(--tw-mask-linear), var(--tw-mask-radial), var(--tw-mask-conic)'),
                    self::d('mask-composite', 'intersect'),
                    self::d('--tw-mask-linear', 'var(--tw-mask-left), var(--tw-mask-right), var(--tw-mask-bottom), var(--tw-mask-top)'),
                ];

                foreach (['top', 'right', 'bottom', 'left'] as $edge) {
                    if (empty($edges[$edge])) {
                        continue;
                    }

                    $nodes[] = self::d(
                        '--tw-mask-' . $edge,
                        'linear-gradient(to ' . $edge . ', var(--tw-mask-' . $edge . '-from-color) var(--tw-mask-' . $edge . '-from-position), var(--tw-mask-' . $edge . '-to-color) var(--tw-mask-' . $edge . '-to-position))'
                    );

                    $nodes[] = self::atRoot([
                        self::property('--tw-mask-' . $edge . '-from-position', '0%'),
                        self::property('--tw-mask-' . $edge . '-to-position', '100%'),
                        self::property('--tw-mask-' . $edge . '-from-color', 'black'),
                        self::property('--tw-mask-' . $edge . '-to-color', 'transparent'),
                    ]);

                    $nodes[] = self::d('--tw-mask-' . $edge . '-' . $stop . '-' . $suffix, $value);
                }

                return $nodes;
            };
        };

        self::maskStopUtility($b, $name, [
            'color' => $build('color'),
            'position' => $build('position'),
        ]);
    }

    public static function register(UtilityBuilder $b): void
    {
        $theme = $b->theme;
        $utilities = $b->utilities;
        $d = static function (string $p, ?string $v): Declaration {
            return AstUtil::decl($p, $v);
        };

        /* @css `mask-image` gradients */

        self::maskEdgeUtility($b, 'mask-x-from', 'from', ['top' => false, 'right' => true, 'bottom' => false, 'left' => true]);
        self::maskEdgeUtility($b, 'mask-x-to', 'to', ['top' => false, 'right' => true, 'bottom' => false, 'left' => true]);
        self::maskEdgeUtility($b, 'mask-y-from', 'from', ['top' => true, 'right' => false, 'bottom' => true, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-y-to', 'to', ['top' => true, 'right' => false, 'bottom' => true, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-t-from', 'from', ['top' => true, 'right' => false, 'bottom' => false, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-t-to', 'to', ['top' => true, 'right' => false, 'bottom' => false, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-r-from', 'from', ['top' => false, 'right' => true, 'bottom' => false, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-r-to', 'to', ['top' => false, 'right' => true, 'bottom' => false, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-b-from', 'from', ['top' => false, 'right' => false, 'bottom' => true, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-b-to', 'to', ['top' => false, 'right' => false, 'bottom' => true, 'left' => false]);
        self::maskEdgeUtility($b, 'mask-l-from', 'from', ['top' => false, 'right' => false, 'bottom' => false, 'left' => true]);
        self::maskEdgeUtility($b, 'mask-l-to', 'to', ['top' => false, 'right' => false, 'bottom' => false, 'left' => true]);

        /* Linear Masks */

        $b->functionalUtility('mask-linear', [
            'defaultValue' => null,
            'supportsNegative' => true,
            'supportsFractions' => false,
            'handleBareValue' => static function (UtilityValue $value): ?string {
                if (!InferDataType::isPositiveInteger($value->value)) {
                    return null;
                }
                $n = (float) $value->value;
                if ($n == 0.0) {
                    return '0deg';
                }
                if ($n == 1.0) {
                    return '1deg';
                }
                return 'calc(1deg * ' . $value->value . ')';
            },
            'handleNegativeBareValue' => static function (UtilityValue $value): ?string {
                if (!InferDataType::isPositiveInteger($value->value)) {
                    return null;
                }
                $n = (float) $value->value;
                if ($n == 0.0) {
                    return '0deg';
                }
                if ($n == 1.0) {
                    return '-1deg';
                }
                return 'calc(1deg * -' . $value->value . ')';
            },
            'handle' => static function (string $value): array {
                return [
                    self::maskPropertiesGradient(),
                    self::maskPropertiesLinear(),
                    self::d('mask-image', 'var(--tw-mask-linear), var(--tw-mask-radial), var(--tw-mask-conic)'),
                    self::d('mask-composite', 'intersect'),
                    self::d('--tw-mask-linear', 'linear-gradient(var(--tw-mask-linear-stops, var(--tw-mask-linear-position)))'),
                    self::d('--tw-mask-linear-position', $value),
                ];
            },
        ]);

        $b->suggest('mask-linear', static function (): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => ['0', '1', '2', '3', '6', '12', '45', '90', '180'],
                ],
            ];
        });

        self::maskStopUtility($b, 'mask-linear-from', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('linear', '--tw-mask-linear-from-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('linear', '--tw-mask-linear-from-position', $value);
            },
        ]);

        self::maskStopUtility($b, 'mask-linear-to', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('linear', '--tw-mask-linear-to-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('linear', '--tw-mask-linear-to-position', $value);
            },
        ]);

        /* Radial masks */

        $b->staticUtility('mask-circle', [['--tw-mask-radial-shape', 'circle']]);
        $b->staticUtility('mask-ellipse', [['--tw-mask-radial-shape', 'ellipse']]);
        $b->staticUtility('mask-radial-closest-side', [['--tw-mask-radial-size', 'closest-side']]);
        $b->staticUtility('mask-radial-farthest-side', [['--tw-mask-radial-size', 'farthest-side']]);
        $b->staticUtility('mask-radial-closest-corner', [['--tw-mask-radial-size', 'closest-corner']]);
        $b->staticUtility('mask-radial-farthest-corner', [['--tw-mask-radial-size', 'farthest-corner']]);
        $b->staticUtility('mask-radial-at-top', [['--tw-mask-radial-position', 'top']]);
        $b->staticUtility('mask-radial-at-top-left', [['--tw-mask-radial-position', 'top left']]);
        $b->staticUtility('mask-radial-at-top-right', [['--tw-mask-radial-position', 'top right']]);
        $b->staticUtility('mask-radial-at-bottom', [['--tw-mask-radial-position', 'bottom']]);
        $b->staticUtility('mask-radial-at-bottom-left', [['--tw-mask-radial-position', 'bottom left']]);
        $b->staticUtility('mask-radial-at-bottom-right', [['--tw-mask-radial-position', 'bottom right']]);
        $b->staticUtility('mask-radial-at-left', [['--tw-mask-radial-position', 'left']]);
        $b->staticUtility('mask-radial-at-right', [['--tw-mask-radial-position', 'right']]);
        $b->staticUtility('mask-radial-at-center', [['--tw-mask-radial-position', 'center']]);
        $b->functionalUtility('mask-radial-at', [
            'defaultValue' => null,
            'supportsNegative' => false,
            'supportsFractions' => false,
            'handle' => static function (string $value): array {
                return [self::d('--tw-mask-radial-position', $value)];
            },
        ]);

        /*
         * This can be used to set just the size in conjunction with `mask-radial-from-*` et al,
         * or can set the whole gradient if it's the only utility you use.
         */
        $b->functionalUtility('mask-radial', [
            'defaultValue' => null,
            'supportsNegative' => false,
            'supportsFractions' => false,
            'handle' => static function (string $value): array {
                return [
                    self::maskPropertiesGradient(),
                    self::maskPropertiesRadial(),
                    self::d('mask-image', 'var(--tw-mask-linear), var(--tw-mask-radial), var(--tw-mask-conic)'),
                    self::d('mask-composite', 'intersect'),
                    self::d('--tw-mask-radial', 'radial-gradient(var(--tw-mask-radial-stops, var(--tw-mask-radial-size)))'),
                    self::d('--tw-mask-radial-size', $value),
                ];
            },
        ]);

        self::maskStopUtility($b, 'mask-radial-from', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('radial', '--tw-mask-radial-from-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('radial', '--tw-mask-radial-from-position', $value);
            },
        ]);

        self::maskStopUtility($b, 'mask-radial-to', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('radial', '--tw-mask-radial-to-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('radial', '--tw-mask-radial-to-position', $value);
            },
        ]);

        /* Conic masks */

        $b->functionalUtility('mask-conic', [
            'defaultValue' => null,
            'supportsNegative' => true,
            'supportsFractions' => false,
            'handleBareValue' => static function (UtilityValue $value): ?string {
                if (!InferDataType::isPositiveInteger($value->value)) {
                    return null;
                }
                $n = (float) $value->value;
                if ($n == 0.0) {
                    return '0deg';
                }
                if ($n == 1.0) {
                    return '1deg';
                }
                return 'calc(1deg * ' . $value->value . ')';
            },
            'handleNegativeBareValue' => static function (UtilityValue $value): ?string {
                if (!InferDataType::isPositiveInteger($value->value)) {
                    return null;
                }
                $n = (float) $value->value;
                if ($n == 0.0) {
                    return '0deg';
                }
                if ($n == 1.0) {
                    return '-1deg';
                }
                return 'calc(1deg * -' . $value->value . ')';
            },
            'handle' => static function (string $value): array {
                return [
                    self::maskPropertiesGradient(),
                    self::maskPropertiesConic(),
                    self::d('mask-image', 'var(--tw-mask-linear), var(--tw-mask-radial), var(--tw-mask-conic)'),
                    self::d('mask-composite', 'intersect'),
                    self::d('--tw-mask-conic', 'conic-gradient(var(--tw-mask-conic-stops, var(--tw-mask-conic-position)))'),
                    self::d('--tw-mask-conic-position', $value),
                ];
            },
        ]);

        $b->suggest('mask-conic', static function (): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => ['0', '1', '2', '3', '6', '12', '45', '90', '180'],
                ],
            ];
        });

        self::maskStopUtility($b, 'mask-conic-from', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('conic', '--tw-mask-conic-from-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('conic', '--tw-mask-conic-from-position', $value);
            },
        ]);

        self::maskStopUtility($b, 'mask-conic-to', [
            'color' => static function (string $value): array {
                return self::maskGradientStop('conic', '--tw-mask-conic-to-color', $value);
            },
            'position' => static function (string $value): array {
                return self::maskGradientStop('conic', '--tw-mask-conic-to-position', $value);
            },
        ]);

        /* @css `box-decoration-break` */
        $b->staticUtility('box-decoration-slice', [
            ['-webkit-box-decoration-break', 'slice'],
            ['box-decoration-break', 'slice'],
        ]);
        $b->staticUtility('box-decoration-clone', [
            ['-webkit-box-decoration-break', 'clone'],
            ['box-decoration-break', 'clone'],
        ]);

        /* @css `background-clip` */
        $b->staticUtility('bg-clip-text', [['background-clip', 'text']]);
        $b->staticUtility('bg-clip-border', [['background-clip', 'border-box']]);
        $b->staticUtility('bg-clip-padding', [['background-clip', 'padding-box']]);
        $b->staticUtility('bg-clip-content', [['background-clip', 'content-box']]);

        $b->staticUtility('bg-origin-border', [['background-origin', 'border-box']]);
        $b->staticUtility('bg-origin-padding', [['background-origin', 'padding-box']]);
        $b->staticUtility('bg-origin-content', [['background-origin', 'content-box']]);

        foreach ([
            'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light',
            'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity',
        ] as $value) {
            $b->staticUtility('bg-blend-' . $value, [['background-blend-mode', $value]]);
            $b->staticUtility('mix-blend-' . $value, [['mix-blend-mode', $value]]);
        }

        $b->staticUtility('mix-blend-plus-darker', [['mix-blend-mode', 'plus-darker']]);
        $b->staticUtility('mix-blend-plus-lighter', [['mix-blend-mode', 'plus-lighter']]);

        $b->staticUtility('fill-none', [['fill', 'none']]);
        $utilities->functional('fill', static function (Candidate $candidate) use ($theme, $d) {
            if ($candidate->value === null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                $value = UtilityHelpers::asColor($candidate->value->value, $candidate->modifier, $theme);
                if ($value === null) {
                    return null;
                }
                return [$d('fill', $value)];
            }

            $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--fill', '--color']);
            if (self::t($value)) {
                return [$d('fill', $value)];
            }
            return null;
        });

        $b->suggest('fill', static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--fill', '--color'],
                    'modifiers' => self::steps(),
                ],
            ];
        });

        $b->staticUtility('stroke-none', [['stroke', 'none']]);
        $utilities->functional('stroke', static function (Candidate $candidate) use ($theme, $d) {
            if ($candidate->value === null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType
                    ?? InferDataType::inferDataType($value, ['color', 'number', 'length', 'percentage']);

                switch ($type) {
                    case 'number':
                    case 'length':
                    case 'percentage':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [$d('stroke-width', $value)];
                    default:
                        $value = UtilityHelpers::asColor($candidate->value->value, $candidate->modifier, $theme);
                        if ($value === null) {
                            return null;
                        }
                        return [$d('stroke', $value)];
                }
            }

            $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--stroke', '--color']);
            if (self::t($value)) {
                return [$d('stroke', $value)];
            }

            $value = $theme->resolve($candidate->value->value, ['--stroke-width']);
            if (self::t($value)) {
                return [$d('stroke-width', $value)];
            } elseif (InferDataType::isPositiveInteger($candidate->value->value)) {
                return [$d('stroke-width', $candidate->value->value)];
            }
            return null;
        });

        $b->suggest('stroke', static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--stroke', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => ['0', '1', '2', '3'],
                    'valueThemeKeys' => ['--stroke-width'],
                ],
            ];
        });

        $b->staticUtility('object-contain', [['object-fit', 'contain']]);
        $b->staticUtility('object-cover', [['object-fit', 'cover']]);
        $b->staticUtility('object-fill', [['object-fit', 'fill']]);
        $b->staticUtility('object-none', [['object-fit', 'none']]);
        $b->staticUtility('object-scale-down', [['object-fit', 'scale-down']]);

        $b->functionalUtility('object', [
            'themeKeys' => ['--object-position'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('object-position', $value)];
            },
            'staticValues' => [
                'top' => [$d('object-position', 'top')],
                'top-left' => [$d('object-position', 'left top')],
                'top-right' => [$d('object-position', 'right top')],
                'bottom' => [$d('object-position', 'bottom')],
                'bottom-left' => [$d('object-position', 'left bottom')],
                'bottom-right' => [$d('object-position', 'right bottom')],
                'left' => [$d('object-position', 'left')],
                'right' => [$d('object-position', 'right')],
                'center' => [$d('object-position', 'center')],
            ],
        ]);

        foreach ([
            ['p', 'padding'],
            ['px', 'padding-inline'],
            ['py', 'padding-block'],
            ['ps', 'padding-inline-start'],
            ['pe', 'padding-inline-end'],
            ['pbs', 'padding-block-start'],
            ['pbe', 'padding-block-end'],
            ['pt', 'padding-top'],
            ['pr', 'padding-right'],
            ['pb', 'padding-bottom'],
            ['pl', 'padding-left'],
        ] as [$name, $property]) {
            $b->spacingUtility($name, ['--padding', '--spacing'], static function (string $value) use ($d, $property): array {
                return [$d($property, $value)];
            });
        }

        $b->staticUtility('text-left', [['text-align', 'left']]);
        $b->staticUtility('text-center', [['text-align', 'center']]);
        $b->staticUtility('text-right', [['text-align', 'right']]);
        $b->staticUtility('text-justify', [['text-align', 'justify']]);
        $b->staticUtility('text-start', [['text-align', 'start']]);
        $b->staticUtility('text-end', [['text-align', 'end']]);

        $b->spacingUtility(
            'indent',
            ['--text-indent', '--spacing'],
            static function (string $value) use ($d): array {
                return [$d('text-indent', $value)];
            },
            ['supportsNegative' => true]
        );

        $b->staticUtility('align-baseline', [['vertical-align', 'baseline']]);
        $b->staticUtility('align-top', [['vertical-align', 'top']]);
        $b->staticUtility('align-middle', [['vertical-align', 'middle']]);
        $b->staticUtility('align-bottom', [['vertical-align', 'bottom']]);
        $b->staticUtility('align-text-top', [['vertical-align', 'text-top']]);
        $b->staticUtility('align-text-bottom', [['vertical-align', 'text-bottom']]);
        $b->staticUtility('align-sub', [['vertical-align', 'sub']]);
        $b->staticUtility('align-super', [['vertical-align', 'super']]);

        $b->functionalUtility('align', [
            'themeKeys' => [],
            'handle' => static function (string $value) use ($d): array {
                return [$d('vertical-align', $value)];
            },
        ]);

        $utilities->functional('font', static function (Candidate $candidate) use ($theme, $d) {
            if ($candidate->value === null || $candidate->modifier !== null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType
                    ?? InferDataType::inferDataType($value, ['number', 'generic-name', 'family-name']);

                switch ($type) {
                    case 'generic-name':
                    case 'family-name':
                        return [$d('font-family', $value)];
                    default:
                        return [
                            self::atRoot([self::property('--tw-font-weight')]),
                            $d('--tw-font-weight', $value),
                            $d('font-weight', $value),
                        ];
                }
            }

            $value = $theme->resolveWith(
                $candidate->value->value,
                ['--font'],
                ['--font-feature-settings', '--font-variation-settings']
            );
            if ($value !== null) {
                $families = $value[0];
                $options = $value[1];

                return [
                    $d('font-family', $families),
                    $d('font-feature-settings', $options['--font-feature-settings'] ?? null),
                    $d('font-variation-settings', $options['--font-variation-settings'] ?? null),
                ];
            }

            $value = $theme->resolve($candidate->value->value, ['--font-weight']);
            if (self::t($value)) {
                return [
                    self::atRoot([self::property('--tw-font-weight')]),
                    $d('--tw-font-weight', $value),
                    $d('font-weight', $value),
                ];
            }
            return null;
        });

        $b->suggest('font', static function (): array {
            return [
                [
                    'values' => [],
                    'valueThemeKeys' => ['--font'],
                ],
                [
                    'values' => [],
                    'valueThemeKeys' => ['--font-weight'],
                ],
            ];
        });

        /** @css `font-feature-settings` */
        $b->functionalUtility('font-features', [
            'themeKeys' => [],
            'handle' => static function (string $value) use ($d): array {
                return [$d('font-feature-settings', $value)];
            },
        ]);

        $b->staticUtility('uppercase', [['text-transform', 'uppercase']]);
        $b->staticUtility('lowercase', [['text-transform', 'lowercase']]);
        $b->staticUtility('capitalize', [['text-transform', 'capitalize']]);
        $b->staticUtility('normal-case', [['text-transform', 'none']]);

        $b->staticUtility('italic', [['font-style', 'italic']]);
        $b->staticUtility('not-italic', [['font-style', 'normal']]);
        $b->staticUtility('underline', [['text-decoration-line', 'underline']]);
        $b->staticUtility('overline', [['text-decoration-line', 'overline']]);
        $b->staticUtility('line-through', [['text-decoration-line', 'line-through']]);
        $b->staticUtility('no-underline', [['text-decoration-line', 'none']]);

        $b->staticUtility('font-stretch-normal', [['font-stretch', 'normal']]);
        $b->staticUtility('font-stretch-ultra-condensed', [['font-stretch', 'ultra-condensed']]);
        $b->staticUtility('font-stretch-extra-condensed', [['font-stretch', 'extra-condensed']]);
        $b->staticUtility('font-stretch-condensed', [['font-stretch', 'condensed']]);
        $b->staticUtility('font-stretch-semi-condensed', [['font-stretch', 'semi-condensed']]);
        $b->staticUtility('font-stretch-semi-expanded', [['font-stretch', 'semi-expanded']]);
        $b->staticUtility('font-stretch-expanded', [['font-stretch', 'expanded']]);
        $b->staticUtility('font-stretch-extra-expanded', [['font-stretch', 'extra-expanded']]);
        $b->staticUtility('font-stretch-ultra-expanded', [['font-stretch', 'ultra-expanded']]);
        $b->functionalUtility('font-stretch', [
            'handleBareValue' => static function (UtilityValue $v): ?string {
                $value = $v->value;
                if (substr($value, -1) !== '%') {
                    return null;
                }
                $num = JsNumber::parse(JsString::slice($value, 0, -1));
                // NaN is not a positive integer
                if ($num === null || !InferDataType::isPositiveInteger($num)) {
                    return null;
                }
                // Only 50-200% (inclusive) are valid:
                // https://developer.mozilla.org/en-US/docs/Web/CSS/font-stretch#percentage
                if ($num < 50 || $num > 200) {
                    return null;
                }
                return $value;
            },
            'handle' => static function (string $value) use ($d): array {
                return [$d('font-stretch', $value)];
            },
        ]);
        $b->suggest('font-stretch', static function (): array {
            return [
                [
                    'values' => ['50%', '75%', '90%', '95%', '100%', '105%', '110%', '125%', '150%', '200%'],
                ],
            ];
        });

        $b->colorUtility('placeholder', [
            'themeKeys' => ['--placeholder-color', '--color'],
            'handle' => static function (string $value) use ($d): array {
                return [
                    AstUtil::styleRule('&::placeholder', [$d('--tw-sort', 'placeholder-color'), $d('color', $value)]),
                ];
            },
        ]);

        /* @css `text-decoration-style` */
        $b->staticUtility('decoration-solid', [['text-decoration-style', 'solid']]);
        $b->staticUtility('decoration-double', [['text-decoration-style', 'double']]);
        $b->staticUtility('decoration-dotted', [['text-decoration-style', 'dotted']]);
        $b->staticUtility('decoration-dashed', [['text-decoration-style', 'dashed']]);
        $b->staticUtility('decoration-wavy', [['text-decoration-style', 'wavy']]);

        /* @css `text-decoration-thickness` */
        $b->staticUtility('decoration-auto', [['text-decoration-thickness', 'auto']]);
        $b->staticUtility('decoration-from-font', [['text-decoration-thickness', 'from-font']]);

        $utilities->functional('decoration', static function (Candidate $candidate) use ($theme, $d) {
            if ($candidate->value === null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'length', 'percentage']);

                switch ($type) {
                    case 'length':
                    case 'percentage':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [$d('text-decoration-thickness', $value)];
                    default:
                        $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                        if ($value === null) {
                            return null;
                        }
                        return [$d('text-decoration-color', $value)];
                }
            }

            // `text-decoration-thickness` property
            $value = $theme->resolve($candidate->value->value, ['--text-decoration-thickness']);
            if (self::t($value)) {
                if ($candidate->modifier !== null) {
                    return null;
                }
                return [$d('text-decoration-thickness', $value)];
            }

            if (InferDataType::isPositiveInteger($candidate->value->value)) {
                if ($candidate->modifier !== null) {
                    return null;
                }
                return [$d('text-decoration-thickness', $candidate->value->value . 'px')];
            }

            // `text-decoration-color` property
            $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--text-decoration-color', '--color']);
            if (self::t($value)) {
                return [$d('text-decoration-color', $value)];
            }
            return null;
        });

        $b->suggest('decoration', static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--text-decoration-color', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => ['0', '1', '2'],
                    'valueThemeKeys' => ['--text-decoration-thickness'],
                ],
            ];
        });

        $b->functionalUtility('animate', [
            'themeKeys' => ['--animate'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('animation', $value)];
            },
            'staticValues' => [
                'none' => [$d('animation', 'none')],
            ],
        ]);

        {
            $cssFilterValue = implode(' ', [
                'var(--tw-blur,)',
                'var(--tw-brightness,)',
                'var(--tw-contrast,)',
                'var(--tw-grayscale,)',
                'var(--tw-hue-rotate,)',
                'var(--tw-invert,)',
                'var(--tw-saturate,)',
                'var(--tw-sepia,)',
                'var(--tw-drop-shadow,)',
            ]);

            $cssBackdropFilterValue = implode(' ', [
                'var(--tw-backdrop-blur,)',
                'var(--tw-backdrop-brightness,)',
                'var(--tw-backdrop-contrast,)',
                'var(--tw-backdrop-grayscale,)',
                'var(--tw-backdrop-hue-rotate,)',
                'var(--tw-backdrop-invert,)',
                'var(--tw-backdrop-opacity,)',
                'var(--tw-backdrop-saturate,)',
                'var(--tw-backdrop-sepia,)',
            ]);

            $filterProperties = static function (): Node {
                return self::atRoot([
                    self::property('--tw-blur'),
                    self::property('--tw-brightness'),
                    self::property('--tw-contrast'),
                    self::property('--tw-grayscale'),
                    self::property('--tw-hue-rotate'),
                    self::property('--tw-invert'),
                    self::property('--tw-opacity'),
                    self::property('--tw-saturate'),
                    self::property('--tw-sepia'),
                    self::property('--tw-drop-shadow'),
                    self::property('--tw-drop-shadow-color'),
                    self::property('--tw-drop-shadow-alpha', '100%', '<percentage>'),
                    self::property('--tw-drop-shadow-size'),
                ]);
            };

            $backdropFilterProperties = static function (): Node {
                return self::atRoot([
                    self::property('--tw-backdrop-blur'),
                    self::property('--tw-backdrop-brightness'),
                    self::property('--tw-backdrop-contrast'),
                    self::property('--tw-backdrop-grayscale'),
                    self::property('--tw-backdrop-hue-rotate'),
                    self::property('--tw-backdrop-invert'),
                    self::property('--tw-backdrop-opacity'),
                    self::property('--tw-backdrop-saturate'),
                    self::property('--tw-backdrop-sepia'),
                ]);
            };

            $utilities->functional('filter', static function (Candidate $candidate) use ($filterProperties, $cssFilterValue, $d) {
                if ($candidate->modifier !== null) {
                    return null;
                }

                if ($candidate->value === null) {
                    return [$filterProperties(), $d('filter', $cssFilterValue)];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    return [$d('filter', $candidate->value->value)];
                }

                switch ($candidate->value->value) {
                    case 'none':
                        return [$d('filter', 'none')];
                }
                return null;
            });

            $utilities->functional('backdrop-filter', static function (Candidate $candidate) use ($backdropFilterProperties, $cssBackdropFilterValue, $d) {
                if ($candidate->modifier !== null) {
                    return null;
                }

                if ($candidate->value === null) {
                    return [
                        $backdropFilterProperties(),
                        $d('-webkit-backdrop-filter', $cssBackdropFilterValue),
                        $d('backdrop-filter', $cssBackdropFilterValue),
                    ];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    return [
                        $d('-webkit-backdrop-filter', $candidate->value->value),
                        $d('backdrop-filter', $candidate->value->value),
                    ];
                }

                switch ($candidate->value->value) {
                    case 'none':
                        return [$d('-webkit-backdrop-filter', 'none'), $d('backdrop-filter', 'none')];
                }
                return null;
            });

            $b->functionalUtility('blur', [
                'themeKeys' => ['--blur'],
                'handle' => static function (string $value) use ($filterProperties, $cssFilterValue, $d): array {
                    return [
                        $filterProperties(),
                        $d('--tw-blur', 'blur(' . $value . ')'),
                        $d('filter', $cssFilterValue),
                    ];
                },
                'staticValues' => [
                    'none' => [$filterProperties(), $d('--tw-blur', ' '), $d('filter', $cssFilterValue)],
                ],
            ]);

            $b->functionalUtility('backdrop-blur', [
                'themeKeys' => ['--backdrop-blur', '--blur'],
                'handle' => static function (string $value) use ($backdropFilterProperties, $cssBackdropFilterValue, $d): array {
                    return [
                        $backdropFilterProperties(),
                        $d('--tw-backdrop-blur', 'blur(' . $value . ')'),
                        $d('-webkit-backdrop-filter', $cssBackdropFilterValue),
                        $d('backdrop-filter', $cssBackdropFilterValue),
                    ];
                },
                'staticValues' => [
                    'none' => [
                        $backdropFilterProperties(),
                        $d('--tw-backdrop-blur', ' '),
                        $d('-webkit-backdrop-filter', $cssBackdropFilterValue),
                        $d('backdrop-filter', $cssBackdropFilterValue),
                    ],
                ],
            ]);

            // The remaining simple filters come as a (filter, backdrop-filter) pair.
            $bareInt = static function (string $suffix): callable {
                return static function (UtilityValue $v) use ($suffix): ?string {
                    if (!InferDataType::isPositiveInteger($v->value)) {
                        return null;
                    }
                    return $v->value . $suffix;
                };
            };
            $filterHandle = static function (string $var, string $fn) use ($filterProperties, $cssFilterValue, $d): callable {
                return static function (string $value) use ($var, $fn, $filterProperties, $cssFilterValue, $d): array {
                    return [
                        $filterProperties(),
                        $d($var, $fn . '(' . $value . ')'),
                        $d('filter', $cssFilterValue),
                    ];
                };
            };
            $backdropHandle = static function (string $var, string $fn) use ($backdropFilterProperties, $cssBackdropFilterValue, $d): callable {
                return static function (string $value) use ($var, $fn, $backdropFilterProperties, $cssBackdropFilterValue, $d): array {
                    return [
                        $backdropFilterProperties(),
                        $d($var, $fn . '(' . $value . ')'),
                        $d('-webkit-backdrop-filter', $cssBackdropFilterValue),
                        $d('backdrop-filter', $cssBackdropFilterValue),
                    ];
                };
            };

            // brightness
            $b->functionalUtility('brightness', [
                'themeKeys' => ['--brightness'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $filterHandle('--tw-brightness', 'brightness'),
            ]);
            $b->functionalUtility('backdrop-brightness', [
                'themeKeys' => ['--backdrop-brightness', '--brightness'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $backdropHandle('--tw-backdrop-brightness', 'brightness'),
            ]);
            $b->suggest('brightness', static function (): array {
                return [[
                    'values' => ['0', '50', '75', '90', '95', '100', '105', '110', '125', '150', '200'],
                    'valueThemeKeys' => ['--brightness'],
                ]];
            });
            $b->suggest('backdrop-brightness', static function (): array {
                return [[
                    'values' => ['0', '50', '75', '90', '95', '100', '105', '110', '125', '150', '200'],
                    'valueThemeKeys' => ['--backdrop-brightness', '--brightness'],
                ]];
            });

            // contrast
            $b->functionalUtility('contrast', [
                'themeKeys' => ['--contrast'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $filterHandle('--tw-contrast', 'contrast'),
            ]);
            $b->functionalUtility('backdrop-contrast', [
                'themeKeys' => ['--backdrop-contrast', '--contrast'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $backdropHandle('--tw-backdrop-contrast', 'contrast'),
            ]);
            $b->suggest('contrast', static function (): array {
                return [[
                    'values' => ['0', '50', '75', '100', '125', '150', '200'],
                    'valueThemeKeys' => ['--contrast'],
                ]];
            });
            $b->suggest('backdrop-contrast', static function (): array {
                return [[
                    'values' => ['0', '50', '75', '100', '125', '150', '200'],
                    'valueThemeKeys' => ['--backdrop-contrast', '--contrast'],
                ]];
            });

            // grayscale
            $b->functionalUtility('grayscale', [
                'themeKeys' => ['--grayscale'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $filterHandle('--tw-grayscale', 'grayscale'),
            ]);
            $b->functionalUtility('backdrop-grayscale', [
                'themeKeys' => ['--backdrop-grayscale', '--grayscale'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $backdropHandle('--tw-backdrop-grayscale', 'grayscale'),
            ]);
            $b->suggest('grayscale', static function (): array {
                return [[
                    'values' => ['0', '25', '50', '75', '100'],
                    'valueThemeKeys' => ['--grayscale'],
                    'hasDefaultValue' => true,
                ]];
            });
            $b->suggest('backdrop-grayscale', static function (): array {
                return [[
                    'values' => ['0', '25', '50', '75', '100'],
                    'valueThemeKeys' => ['--backdrop-grayscale', '--grayscale'],
                    'hasDefaultValue' => true,
                ]];
            });

            // hue-rotate
            $b->functionalUtility('hue-rotate', [
                'supportsNegative' => true,
                'themeKeys' => ['--hue-rotate'],
                'handleBareValue' => $bareInt('deg'),
                'handle' => $filterHandle('--tw-hue-rotate', 'hue-rotate'),
            ]);
            $b->functionalUtility('backdrop-hue-rotate', [
                'supportsNegative' => true,
                'themeKeys' => ['--backdrop-hue-rotate', '--hue-rotate'],
                'handleBareValue' => $bareInt('deg'),
                'handle' => $backdropHandle('--tw-backdrop-hue-rotate', 'hue-rotate'),
            ]);
            $b->suggest('hue-rotate', static function (): array {
                return [[
                    'values' => ['0', '15', '30', '60', '90', '180'],
                    'valueThemeKeys' => ['--hue-rotate'],
                ]];
            });
            $b->suggest('backdrop-hue-rotate', static function (): array {
                return [[
                    'values' => ['0', '15', '30', '60', '90', '180'],
                    'valueThemeKeys' => ['--backdrop-hue-rotate', '--hue-rotate'],
                ]];
            });

            // invert
            $b->functionalUtility('invert', [
                'themeKeys' => ['--invert'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $filterHandle('--tw-invert', 'invert'),
            ]);
            $b->functionalUtility('backdrop-invert', [
                'themeKeys' => ['--backdrop-invert', '--invert'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $backdropHandle('--tw-backdrop-invert', 'invert'),
            ]);
            $b->suggest('invert', static function (): array {
                return [[
                    'values' => ['0', '25', '50', '75', '100'],
                    'valueThemeKeys' => ['--invert'],
                    'hasDefaultValue' => true,
                ]];
            });
            $b->suggest('backdrop-invert', static function (): array {
                return [[
                    'values' => ['0', '25', '50', '75', '100'],
                    'valueThemeKeys' => ['--backdrop-invert', '--invert'],
                    'hasDefaultValue' => true,
                ]];
            });

            // saturate
            $b->functionalUtility('saturate', [
                'themeKeys' => ['--saturate'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $filterHandle('--tw-saturate', 'saturate'),
            ]);
            $b->functionalUtility('backdrop-saturate', [
                'themeKeys' => ['--backdrop-saturate', '--saturate'],
                'handleBareValue' => $bareInt('%'),
                'handle' => $backdropHandle('--tw-backdrop-saturate', 'saturate'),
            ]);
            $b->suggest('saturate', static function (): array {
                return [[
                    'values' => ['0', '50', '100', '150', '200'],
                    'valueThemeKeys' => ['--saturate'],
                ]];
            });
            $b->suggest('backdrop-saturate', static function (): array {
                return [[
                    'values' => ['0', '50', '100', '150', '200'],
                    'valueThemeKeys' => ['--backdrop-saturate', '--saturate'],
                ]];
            });

            // sepia
            $b->functionalUtility('sepia', [
                'themeKeys' => ['--sepia'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $filterHandle('--tw-sepia', 'sepia'),
            ]);
            $b->functionalUtility('backdrop-sepia', [
                'themeKeys' => ['--backdrop-sepia', '--sepia'],
                'handleBareValue' => $bareInt('%'),
                'defaultValue' => '100%',
                'handle' => $backdropHandle('--tw-backdrop-sepia', 'sepia'),
            ]);
            $b->suggest('sepia', static function (): array {
                return [[
                    'values' => ['0', '50', '100'],
                    'valueThemeKeys' => ['--sepia'],
                    'hasDefaultValue' => true,
                ]];
            });
            $b->suggest('backdrop-sepia', static function (): array {
                return [[
                    'values' => ['0', '50', '100'],
                    'valueThemeKeys' => ['--backdrop-sepia', '--sepia'],
                    'hasDefaultValue' => true,
                ]];
            });

            $b->staticUtility('drop-shadow-none', [
                $filterProperties,
                ['--tw-drop-shadow', ' '],
                ['filter', $cssFilterValue],
            ]);

            $injector = static function (string $color): string {
                return 'var(--tw-drop-shadow-color, ' . $color . ')';
            };
            $shadowParts = static function (string $resolved): string {
                $out = [];
                foreach (Segment::segment($resolved, ',') as $part) {
                    $out[] = 'drop-shadow(' . $part . ')';
                }
                return implode(' ', $out);
            };

            $utilities->functional('drop-shadow', static function (Candidate $candidate) use ($theme, $d, $filterProperties, $cssFilterValue, $injector, $shadowParts) {
                $alpha = null;

                if ($candidate->modifier !== null) {
                    if ($candidate->modifier->kind === 'arbitrary') {
                        $alpha = $candidate->modifier->value;
                    } else {
                        if (InferDataType::isValidOpacityValue($candidate->modifier->value)) {
                            $alpha = $candidate->modifier->value . '%';
                        }
                    }
                }

                if ($candidate->value === null) {
                    $value = $theme->get(['--drop-shadow']);
                    $resolved = $theme->resolve(null, ['--drop-shadow']);
                    if ($value === null || $resolved === null) {
                        return null;
                    }

                    return array_merge(
                        [
                            $filterProperties(),
                            $d('--tw-drop-shadow-alpha', $alpha),
                        ],
                        UtilityHelpers::alphaReplacedDropShadowProperties('--tw-drop-shadow-size', $value, $alpha, $injector),
                        [
                            $d('--tw-drop-shadow', $shadowParts($resolved)),
                            $d('filter', $cssFilterValue),
                        ]
                    );
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color']);

                    switch ($type) {
                        case 'color':
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }
                            return [
                                $filterProperties(),
                                $d('--tw-drop-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-drop-shadow-alpha)')),
                                $d('--tw-drop-shadow', 'var(--tw-drop-shadow-size)'),
                            ];
                        default:
                            if ($candidate->modifier !== null && !self::t($alpha)) {
                                return null;
                            }

                            return array_merge(
                                [
                                    $filterProperties(),
                                    $d('--tw-drop-shadow-alpha', $alpha),
                                ],
                                UtilityHelpers::alphaReplacedDropShadowProperties('--tw-drop-shadow-size', $value, $alpha, $injector),
                                [
                                    $d('--tw-drop-shadow', 'var(--tw-drop-shadow-size)'),
                                    $d('filter', $cssFilterValue),
                                ]
                            );
                    }
                }

                // Shadow size
                $value = $theme->get(['--drop-shadow-' . $candidate->value->value]);
                $resolved = $theme->resolve($candidate->value->value, ['--drop-shadow']);
                if (self::t($value) && self::t($resolved)) {
                    if ($candidate->modifier !== null && !self::t($alpha)) {
                        return null;
                    }

                    if (self::t($alpha)) {
                        return array_merge(
                            [
                                $filterProperties(),
                                $d('--tw-drop-shadow-alpha', $alpha),
                            ],
                            UtilityHelpers::alphaReplacedDropShadowProperties('--tw-drop-shadow-size', $value, $alpha, $injector),
                            [
                                $d('--tw-drop-shadow', 'var(--tw-drop-shadow-size)'),
                                $d('filter', $cssFilterValue),
                            ]
                        );
                    }

                    return array_merge(
                        [
                            $filterProperties(),
                            $d('--tw-drop-shadow-alpha', $alpha),
                        ],
                        UtilityHelpers::alphaReplacedDropShadowProperties('--tw-drop-shadow-size', $value, $alpha, $injector),
                        [
                            $d('--tw-drop-shadow', $shadowParts($resolved)),
                            $d('filter', $cssFilterValue),
                        ]
                    );
                }

                // Shadow color
                $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--drop-shadow-color', '--color']);
                if (self::t($value)) {
                    if ($value === 'inherit') {
                        return [
                            $filterProperties(),
                            $d('--tw-drop-shadow-color', 'inherit'),
                            $d('--tw-drop-shadow', 'var(--tw-drop-shadow-size)'),
                        ];
                    }

                    return [
                        $filterProperties(),
                        $d('--tw-drop-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-drop-shadow-alpha)')),
                        $d('--tw-drop-shadow', 'var(--tw-drop-shadow-size)'),
                    ];
                }
                return null;
            });

            $b->suggest('drop-shadow', static function (): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--drop-shadow-color', '--color'],
                        'modifiers' => self::steps(),
                    ],
                    [
                        'valueThemeKeys' => ['--drop-shadow'],
                    ],
                ];
            });

            $b->functionalUtility('backdrop-opacity', [
                'themeKeys' => ['--backdrop-opacity', '--opacity'],
                'handleBareValue' => static function (UtilityValue $v): ?string {
                    if (!InferDataType::isValidOpacityValue($v->value)) {
                        return null;
                    }
                    return $v->value . '%';
                },
                'handle' => $backdropHandle('--tw-backdrop-opacity', 'opacity'),
            ]);

            $b->suggest('backdrop-opacity', static function (): array {
                return [
                    [
                        'values' => self::steps(),
                        'valueThemeKeys' => ['--backdrop-opacity', '--opacity'],
                    ],
                ];
            });
        }

        // NEXT PART STARTS AT:   {   (utilities.ts line 4540; its next line is `let defaultTimingFunction = `var(--tw-ease, ...`)
    }
}
