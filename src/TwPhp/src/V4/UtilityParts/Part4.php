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
use Hyva\TwPhp\V4\Utils\JsString;
use Hyva\TwPhp\V4\Utils\ReplaceShadowColors;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * Port of utilities.ts `createUtilities` from the `transition` block (after `backdrop-opacity`) to the end:
 * transition/duration/ease, will-change, content, contain, leading, tracking, font-variant-numeric, outline, opacity,
 * underline-offset, text, text-shadow, shadow/inset-shadow/ring/inset-ring/ring-offset and `@container`.
 * Also owns `alphaReplacedShadowProperties` / `alphaReplacedDropShadowProperties` (used by Part3's drop-shadow too).
 */
final class Part4
{
    private static function decl(string $property, ?string $value): Declaration
    {
        return AstUtil::decl($property, $value);
    }

    /** JavaScript truthiness of a `string | null` value. */
    private static function truthy(?string $v): bool
    {
        return $v !== null && $v !== '';
    }

    /** `Array.from({ length: 21 }, (_, index) => `${index * 5}`)` */
    private static function steps(): array
    {
        $out = [];
        for ($i = 0; $i < 21; $i++) {
            $out[] = (string) ($i * 5);
        }
        return $out;
    }

    /** The `alpha` computed from a candidate's modifier in the shadow utilities (null = `undefined`). */
    private static function shadowAlpha(Candidate $candidate): ?string
    {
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
        return $alpha;
    }

    /**
     * @param callable(string):string $varInjector
     * @return list<Node>
     */
    public static function alphaReplacedShadowProperties(string $property, string $value, ?string $alpha, callable $varInjector, string $prefix = ''): array
    {
        $requiresFallback = false;
        $replacedValue = ReplaceShadowColors::replaceShadowColors($value, static function (string $color) use ($alpha, $varInjector, &$requiresFallback): string {
            if ($alpha === null) {
                return $varInjector($color);
            }

            // When the input is currentcolor, we use our existing `color-mix(…)` approach to increase browser
            // support. Note that the fallback of this is handled more generically in post-processing.
            if (strncmp($color, 'current', 7) === 0) {
                return $varInjector(UtilityHelpers::withAlpha($color, $alpha));
            }

            // If any dynamic values are needed for the relative color syntax, we need to insert a replacement as
            // lightningcss won't be able to resolve them statically.
            if (strncmp($color, 'var(', 4) === 0 || strncmp($alpha, 'var(', 4) === 0) {
                $requiresFallback = true;
            }

            return $varInjector(UtilityHelpers::replaceAlpha($color, $alpha));
        });

        $applyPrefix = static function (string $x) use ($prefix): string {
            if ($prefix === '') {
                return $x;
            }
            $parts = [];
            foreach (Segment::segment($x, ',') as $v) {
                $parts[] = JsString::trim($prefix) . ' ' . JsString::trim($v);
            }
            return implode(', ', $parts);
        };

        if ($requiresFallback) {
            return [
                self::decl($property, $applyPrefix(ReplaceShadowColors::replaceShadowColors($value, $varInjector))),
                AstUtil::rule('@supports (color: lab(from red l a b))', [self::decl($property, $applyPrefix($replacedValue))]),
            ];
        }
        return [self::decl($property, $applyPrefix($replacedValue))];
    }

    /**
     * @param callable(string):string $varInjector
     * @return list<Node>
     */
    public static function alphaReplacedDropShadowProperties(string $property, string $value, ?string $alpha, callable $varInjector, string $prefix = ''): array
    {
        $requiresFallback = false;

        $parts = [];
        foreach (Segment::segment($value, ',') as $v) {
            $parts[] = 'drop-shadow(' . ReplaceShadowColors::replaceShadowColors($v, static function (string $color) use ($alpha, $varInjector, &$requiresFallback): string {
                if ($alpha === null) {
                    return $varInjector($color);
                }

                if (strncmp($color, 'current', 7) === 0) {
                    return $varInjector(UtilityHelpers::withAlpha($color, $alpha));
                }

                if (strncmp($color, 'var(', 4) === 0 || strncmp($alpha, 'var(', 4) === 0) {
                    $requiresFallback = true;
                }

                return $varInjector(UtilityHelpers::replaceAlpha($color, $alpha));
            }) . ')';
        }
        $replacedValue = implode(' ', $parts);

        if ($requiresFallback) {
            $fallbackParts = [];
            foreach (Segment::segment($value, ',') as $v) {
                $fallbackParts[] = 'drop-shadow(' . ReplaceShadowColors::replaceShadowColors($v, $varInjector) . ')';
            }
            return [
                self::decl($property, $prefix . implode(' ', $fallbackParts)),
                AstUtil::rule('@supports (color: lab(from red l a b))', [self::decl($property, $prefix . $replacedValue)]),
            ];
        }
        return [self::decl($property, $prefix . $replacedValue)];
    }

    /**
     * The `text` utility's `line-height` modifier (same code appears twice in the TS).
     * Returns the modifier string or null/'' when none; sets $fail when the TS does `return null`.
     */
    private static function leadingModifier(\Hyva\TwPhp\V4\CandidateModifier $m, \Hyva\TwPhp\V4\Theme $theme, bool &$fail): ?string
    {
        $modifier = $m->kind === 'arbitrary'
            ? $m->value
            : $theme->resolve($m->value, ['--leading']);

        if (!self::truthy($modifier) && InferDataType::isValidSpacingMultiplier($m->value)) {
            $multiplier = $theme->resolve(null, ['--spacing']);
            if (!self::truthy($multiplier)) {
                $fail = true;
                return null;
            }
            $modifier = '--spacing(' . $m->value . ')';
        }

        // Shorthand for `leading-none`
        if (!self::truthy($modifier) && $m->value === 'none') {
            $modifier = '1';
        }

        return $modifier;
    }

    public static function register(UtilityBuilder $b): void
    {
        $theme = $b->theme;
        $utilities = $b->utilities;
        $suggest = [$b, 'suggest'];
        $staticUtility = [$b, 'staticUtility'];
        $functionalUtility = [$b, 'functionalUtility'];
        $spacingUtility = [$b, 'spacingUtility'];

        {
            $defaultTimingFunction = 'var(--tw-ease, ' . ($theme->resolve(null, ['--default-transition-timing-function']) ?? 'ease') . ')';
            $defaultDuration = 'var(--tw-duration, ' . ($theme->resolve(null, ['--default-transition-duration']) ?? '0s') . ')';

            $functionalUtility('transition', [
                'defaultValue' => 'color, background-color, border-color, outline-color, text-decoration-color, fill, stroke, --tw-gradient-from, --tw-gradient-via, --tw-gradient-to, opacity, box-shadow, transform, translate, scale, rotate, filter, -webkit-backdrop-filter, backdrop-filter, display, content-visibility, overlay, pointer-events',
                'themeKeys' => ['--transition-property'],
                'handle' => static function (string $value) use ($defaultTimingFunction, $defaultDuration): array {
                    return [
                        self::decl('transition-property', $value),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ];
                },
                'staticValues' => [
                    'none' => [self::decl('transition-property', 'none')],
                    'all' => [
                        self::decl('transition-property', 'all'),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ],
                    'colors' => [
                        self::decl(
                            'transition-property',
                            'color, background-color, border-color, outline-color, text-decoration-color, fill, stroke, --tw-gradient-from, --tw-gradient-via, --tw-gradient-to'
                        ),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ],
                    'opacity' => [
                        self::decl('transition-property', 'opacity'),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ],
                    'shadow' => [
                        self::decl('transition-property', 'box-shadow'),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ],
                    'transform' => [
                        self::decl('transition-property', 'transform, translate, scale, rotate'),
                        self::decl('transition-timing-function', $defaultTimingFunction),
                        self::decl('transition-duration', $defaultDuration),
                    ],
                ],
            ]);

            $staticUtility('transition-discrete', [['transition-behavior', 'allow-discrete']]);
            $staticUtility('transition-normal', [['transition-behavior', 'normal']]);

            $functionalUtility('delay', [
                'handleBareValue' => static function (UtilityValue $v): ?string {
                    if (!InferDataType::isPositiveInteger($v->value)) {
                        return null;
                    }
                    return $v->value . 'ms';
                },
                'themeKeys' => ['--transition-delay'],
                'handle' => static function (string $value): array {
                    return [self::decl('transition-delay', $value)];
                },
            ]);

            {
                $transitionDurationProperty = static function (): Node {
                    return AstUtil::atRoot([UtilityHelpers::property('--tw-duration')]);
                };

                $staticUtility('duration-initial', [$transitionDurationProperty, ['--tw-duration', 'initial']]);

                $utilities->functional('duration', static function (Candidate $candidate) use ($theme, $transitionDurationProperty) {
                    // This utility doesn't support modifiers.
                    if ($candidate->modifier !== null) {
                        return null;
                    }

                    // This utility doesn't support `DEFAULT` values.
                    if ($candidate->value === null) {
                        return null;
                    }

                    // Find the actual CSS value that the candidate value maps to.
                    $value = null;

                    if ($candidate->value->kind === 'arbitrary') {
                        $value = $candidate->value->value;
                    } else {
                        $value = $theme->resolve($candidate->value->fraction ?? $candidate->value->value, [
                            '--transition-duration',
                        ]);

                        if ($value === null && InferDataType::isPositiveInteger($candidate->value->value)) {
                            $value = $candidate->value->value . 'ms';
                        }
                    }

                    // If the candidate value (like the `sm` in `max-w-sm`) doesn't resolve to an actual value, don't
                    // generate any rules.
                    if ($value === null) {
                        return null;
                    }

                    return [
                        $transitionDurationProperty(),
                        self::decl('--tw-duration', $value),
                        self::decl('transition-duration', $value),
                    ];
                });
            }

            $suggest('delay', static function (): array {
                return [[
                    'values' => ['75', '100', '150', '200', '300', '500', '700', '1000'],
                    'valueThemeKeys' => ['--transition-delay'],
                ]];
            });

            $suggest('duration', static function (): array {
                return [[
                    'values' => ['75', '100', '150', '200', '300', '500', '700', '1000'],
                    'valueThemeKeys' => ['--transition-duration'],
                ]];
            });
        }

        {
            $transitionTimingFunctionProperty = static function (): Node {
                return AstUtil::atRoot([UtilityHelpers::property('--tw-ease')]);
            };

            $functionalUtility('ease', [
                'themeKeys' => ['--ease'],
                'handle' => static function (string $value) use ($transitionTimingFunctionProperty): array {
                    return [
                        $transitionTimingFunctionProperty(),
                        self::decl('--tw-ease', $value),
                        self::decl('transition-timing-function', $value),
                    ];
                },
                'staticValues' => [
                    'initial' => [$transitionTimingFunctionProperty(), self::decl('--tw-ease', 'initial')],
                    'linear' => [
                        $transitionTimingFunctionProperty(),
                        self::decl('--tw-ease', 'linear'),
                        self::decl('transition-timing-function', 'linear'),
                    ],
                ],
            ]);
        }

        $staticUtility('will-change-auto', [['will-change', 'auto']]);
        $staticUtility('will-change-scroll', [['will-change', 'scroll-position']]);
        $staticUtility('will-change-contents', [['will-change', 'contents']]);
        $staticUtility('will-change-transform', [['will-change', 'transform']]);
        $functionalUtility('will-change', [
            'themeKeys' => [],
            'handle' => static function (string $value): array {
                return [self::decl('will-change', $value)];
            },
        ]);

        $staticUtility('content-none', [
            ['--tw-content', 'none'],
            ['content', 'none'],
        ]);
        $functionalUtility('content', [
            // BC: We only read from the `--content` theme key for compatibility reasons. It's recommended to use the
            // utility with arbitrary values instead.
            'themeKeys' => ['--content'],
            'handle' => static function (string $value): array {
                return [
                    AstUtil::atRoot([UtilityHelpers::property('--tw-content', '""')]),
                    self::decl('--tw-content', $value),
                    self::decl('content', 'var(--tw-content)'),
                ];
            },
        ]);

        {
            $cssContainValue = 'var(--tw-contain-size,) var(--tw-contain-layout,) var(--tw-contain-paint,) var(--tw-contain-style,)';
            $cssContainProperties = static function (): Node {
                return AstUtil::atRoot([
                    UtilityHelpers::property('--tw-contain-size'),
                    UtilityHelpers::property('--tw-contain-layout'),
                    UtilityHelpers::property('--tw-contain-paint'),
                    UtilityHelpers::property('--tw-contain-style'),
                ]);
            };

            $staticUtility('contain-none', [['contain', 'none']]);
            $staticUtility('contain-content', [['contain', 'content']]);
            $staticUtility('contain-strict', [['contain', 'strict']]);

            $staticUtility('contain-size', [
                $cssContainProperties,
                ['--tw-contain-size', 'size'],
                ['contain', $cssContainValue],
            ]);

            $staticUtility('contain-inline-size', [
                $cssContainProperties,
                ['--tw-contain-size', 'inline-size'],
                ['contain', $cssContainValue],
            ]);

            $staticUtility('contain-layout', [
                $cssContainProperties,
                ['--tw-contain-layout', 'layout'],
                ['contain', $cssContainValue],
            ]);

            $staticUtility('contain-paint', [
                $cssContainProperties,
                ['--tw-contain-paint', 'paint'],
                ['contain', $cssContainValue],
            ]);

            $staticUtility('contain-style', [
                $cssContainProperties,
                ['--tw-contain-style', 'style'],
                ['contain', $cssContainValue],
            ]);

            $functionalUtility('contain', [
                'themeKeys' => [],
                'handle' => static function (string $value): array {
                    return [self::decl('contain', $value)];
                },
            ]);
        }

        $staticUtility('forced-color-adjust-none', [['forced-color-adjust', 'none']]);
        $staticUtility('forced-color-adjust-auto', [['forced-color-adjust', 'auto']]);

        $spacingUtility(
            'leading',
            ['--leading', '--spacing'],
            static function (string $value): array {
                return [
                    AstUtil::atRoot([UtilityHelpers::property('--tw-leading')]),
                    self::decl('--tw-leading', $value),
                    self::decl('line-height', $value),
                ];
            },
            [
                'staticValues' => [
                    'none' => [
                        AstUtil::atRoot([UtilityHelpers::property('--tw-leading')]),
                        self::decl('--tw-leading', '1'),
                        self::decl('line-height', '1'),
                    ],
                ],
            ]
        );

        $functionalUtility('tracking', [
            'supportsNegative' => true,
            'themeKeys' => ['--tracking'],
            'handle' => static function (string $value): array {
                return [
                    AstUtil::atRoot([UtilityHelpers::property('--tw-tracking')]),
                    self::decl('--tw-tracking', $value),
                    self::decl('letter-spacing', $value),
                ];
            },
        ]);

        $staticUtility('antialiased', [
            ['-webkit-font-smoothing', 'antialiased'],
            ['-moz-osx-font-smoothing', 'grayscale'],
        ]);

        $staticUtility('subpixel-antialiased', [
            ['-webkit-font-smoothing', 'auto'],
            ['-moz-osx-font-smoothing', 'auto'],
        ]);

        {
            $cssFontVariantNumericValue = 'var(--tw-ordinal,) var(--tw-slashed-zero,) var(--tw-numeric-figure,) var(--tw-numeric-spacing,) var(--tw-numeric-fraction,)';
            $fontVariantNumericProperties = static function (): Node {
                return AstUtil::atRoot([
                    UtilityHelpers::property('--tw-ordinal'),
                    UtilityHelpers::property('--tw-slashed-zero'),
                    UtilityHelpers::property('--tw-numeric-figure'),
                    UtilityHelpers::property('--tw-numeric-spacing'),
                    UtilityHelpers::property('--tw-numeric-fraction'),
                ]);
            };

            $staticUtility('normal-nums', [['font-variant-numeric', 'normal']]);

            $staticUtility('ordinal', [
                $fontVariantNumericProperties,
                ['--tw-ordinal', 'ordinal'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('slashed-zero', [
                $fontVariantNumericProperties,
                ['--tw-slashed-zero', 'slashed-zero'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('lining-nums', [
                $fontVariantNumericProperties,
                ['--tw-numeric-figure', 'lining-nums'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('oldstyle-nums', [
                $fontVariantNumericProperties,
                ['--tw-numeric-figure', 'oldstyle-nums'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('proportional-nums', [
                $fontVariantNumericProperties,
                ['--tw-numeric-spacing', 'proportional-nums'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('tabular-nums', [
                $fontVariantNumericProperties,
                ['--tw-numeric-spacing', 'tabular-nums'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('diagonal-fractions', [
                $fontVariantNumericProperties,
                ['--tw-numeric-fraction', 'diagonal-fractions'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);

            $staticUtility('stacked-fractions', [
                $fontVariantNumericProperties,
                ['--tw-numeric-fraction', 'stacked-fractions'],
                ['font-variant-numeric', $cssFontVariantNumericValue],
            ]);
        }

        {
            $outlineProperties = static function (): Node {
                return AstUtil::atRoot([UtilityHelpers::property('--tw-outline-style', 'solid')]);
            };

            $utilities->static('outline-hidden', static function (): array {
                return [
                    self::decl('--tw-outline-style', 'none'),
                    self::decl('outline-style', 'none'),
                    AstUtil::atRule('@media', '(forced-colors: active)', [
                        self::decl('outline', '2px solid transparent'),
                        self::decl('outline-offset', '2px'),
                    ]),
                ];
            });

            /** @css `outline-style` */
            $staticUtility('outline-none', [
                ['--tw-outline-style', 'none'],
                ['outline-style', 'none'],
            ]);
            $staticUtility('outline-solid', [
                ['--tw-outline-style', 'solid'],
                ['outline-style', 'solid'],
            ]);
            $staticUtility('outline-dashed', [
                ['--tw-outline-style', 'dashed'],
                ['outline-style', 'dashed'],
            ]);
            $staticUtility('outline-dotted', [
                ['--tw-outline-style', 'dotted'],
                ['outline-style', 'dotted'],
            ]);
            $staticUtility('outline-double', [
                ['--tw-outline-style', 'double'],
                ['outline-style', 'double'],
            ]);

            $utilities->functional('outline', static function (Candidate $candidate) use ($theme, $outlineProperties) {
                if ($candidate->value === null) {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->get(['--default-outline-width']) ?? '1px';
                    return [
                        $outlineProperties(),
                        self::decl('outline-style', 'var(--tw-outline-style)'),
                        self::decl('outline-width', $value),
                    ];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType
                        ?? InferDataType::inferDataType($value, ['color', 'length', 'number', 'percentage']);

                    switch ($type) {
                        case 'length':
                        case 'number':
                        case 'percentage':
                            if ($candidate->modifier !== null) {
                                return null;
                            }
                            return [
                                $outlineProperties(),
                                self::decl('outline-style', 'var(--tw-outline-style)'),
                                self::decl('outline-width', $value),
                            ];
                        default:
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }

                            return [self::decl('outline-color', $value)];
                    }
                }

                // `outline-color` property
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--outline-color', '--color']);
                    if (self::truthy($value)) {
                        return [self::decl('outline-color', $value)];
                    }
                }

                // `outline-width` property
                {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->resolve($candidate->value->value, ['--outline-width']);
                    if (self::truthy($value)) {
                        return [
                            $outlineProperties(),
                            self::decl('outline-style', 'var(--tw-outline-style)'),
                            self::decl('outline-width', $value),
                        ];
                    } elseif (InferDataType::isPositiveInteger($candidate->value->value)) {
                        return [
                            $outlineProperties(),
                            self::decl('outline-style', 'var(--tw-outline-style)'),
                            self::decl('outline-width', $candidate->value->value . 'px'),
                        ];
                    }
                }

                return null;
            });

            $suggest('outline', static function (): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--outline-color', '--color'],
                        'modifiers' => self::steps(),
                        'hasDefaultValue' => true,
                    ],
                    [
                        'values' => ['0', '1', '2', '4', '8'],
                        'valueThemeKeys' => ['--outline-width'],
                    ],
                ];
            });

            $functionalUtility('outline-offset', [
                'supportsNegative' => true,
                'themeKeys' => ['--outline-offset'],
                'handleBareValue' => static function (UtilityValue $v): ?string {
                    if (!InferDataType::isPositiveInteger($v->value)) {
                        return null;
                    }
                    return $v->value . 'px';
                },
                'handle' => static function (string $value): array {
                    return [self::decl('outline-offset', $value)];
                },
            ]);

            $suggest('outline-offset', static function (): array {
                return [[
                    'supportsNegative' => true,
                    'values' => ['0', '1', '2', '4', '8'],
                    'valueThemeKeys' => ['--outline-offset'],
                ]];
            });
        }

        $functionalUtility('opacity', [
            'themeKeys' => ['--opacity'],
            'handleBareValue' => static function (UtilityValue $v): ?string {
                if (!InferDataType::isValidOpacityValue($v->value)) {
                    return null;
                }
                return $v->value . '%';
            },
            'handle' => static function (string $value): array {
                return [self::decl('opacity', $value)];
            },
        ]);

        $suggest('opacity', static function (): array {
            return [[
                'values' => self::steps(),
                'valueThemeKeys' => ['--opacity'],
            ]];
        });

        $functionalUtility('underline-offset', [
            'supportsNegative' => true,
            'themeKeys' => ['--text-underline-offset'],
            'handleBareValue' => static function (UtilityValue $v): ?string {
                if (!InferDataType::isPositiveInteger($v->value)) {
                    return null;
                }
                return $v->value . 'px';
            },
            'handle' => static function (string $value): array {
                return [self::decl('text-underline-offset', $value)];
            },
            'staticValues' => [
                'auto' => [self::decl('text-underline-offset', 'auto')],
            ],
        ]);

        $suggest('underline-offset', static function (): array {
            return [[
                'supportsNegative' => true,
                'values' => ['0', '1', '2', '4', '8'],
                'valueThemeKeys' => ['--text-underline-offset'],
            ]];
        });

        $utilities->functional('text', static function (Candidate $candidate) use ($theme) {
            if ($candidate->value === null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType
                    ?? InferDataType::inferDataType($value, ['color', 'length', 'percentage', 'absolute-size', 'relative-size']);

                switch ($type) {
                    case 'size':
                    case 'length':
                    case 'percentage':
                    case 'absolute-size':
                    case 'relative-size':
                        if ($candidate->modifier !== null) {
                            $fail = false;
                            $modifier = self::leadingModifier($candidate->modifier, $theme, $fail);
                            if ($fail) {
                                return false;
                            }

                            if (self::truthy($modifier)) {
                                return [self::decl('font-size', $value), self::decl('line-height', $modifier)];
                            }

                            return false;
                        }

                        return [self::decl('font-size', $value)];
                    default:
                        $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                        if ($value === null) {
                            return null;
                        }

                        return [self::decl('color', $value)];
                }
            }

            // `color` property
            {
                $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--text-color', '--color']);
                if (self::truthy($value)) {
                    return [self::decl('color', $value)];
                }
            }

            // `font-size` property
            {
                $value = $theme->resolveWith(
                    $candidate->value->value,
                    ['--text'],
                    ['--line-height', '--letter-spacing', '--font-weight']
                );
                if ($value !== null) {
                    $fontSize = $value[0];
                    $options = $value[1];

                    if ($candidate->modifier !== null) {
                        $fail = false;
                        $modifier = self::leadingModifier($candidate->modifier, $theme, $fail);
                        if ($fail) {
                            return false;
                        }

                        if (!self::truthy($modifier)) {
                            return false;
                        }

                        return [self::decl('font-size', $fontSize), self::decl('line-height', $modifier)];
                    }

                    // (`typeof options === 'string'` cannot happen: `Theme::resolveWith` always returns an array)

                    return [
                        self::decl('font-size', $fontSize),
                        self::decl(
                            'line-height',
                            self::truthy($options['--line-height'] ?? null) ? 'var(--tw-leading, ' . $options['--line-height'] . ')' : null
                        ),
                        self::decl(
                            'letter-spacing',
                            self::truthy($options['--letter-spacing'] ?? null) ? 'var(--tw-tracking, ' . $options['--letter-spacing'] . ')' : null
                        ),
                        self::decl(
                            'font-weight',
                            self::truthy($options['--font-weight'] ?? null) ? 'var(--tw-font-weight, ' . $options['--font-weight'] . ')' : null
                        ),
                    ];
                }
            }

            return null;
        });

        $suggest('text', static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--text-color', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => [],
                    'valueThemeKeys' => ['--text'],
                    'modifiers' => [],
                    'modifierThemeKeys' => ['--leading'],
                ],
            ];
        });

        $textShadowProperties = static function (): Node {
            return AstUtil::atRoot([
                UtilityHelpers::property('--tw-text-shadow-color'),
                UtilityHelpers::property('--tw-text-shadow-alpha', '100%', '<percentage>'),
            ]);
        };

        $staticUtility('text-shadow-initial', [
            $textShadowProperties,
            ['--tw-text-shadow-color', 'initial'],
        ]);

        $utilities->functional('text-shadow', static function (Candidate $candidate) use ($theme, $textShadowProperties) {
            $alpha = self::shadowAlpha($candidate);
            $injector = static function (string $color): string {
                return 'var(--tw-text-shadow-color, ' . $color . ')';
            };

            if ($candidate->value === null) {
                $value = $theme->get(['--text-shadow']);
                if ($value === null) {
                    return null;
                }

                return array_merge(
                    [
                        $textShadowProperties(),
                        self::decl('--tw-text-shadow-alpha', $alpha),
                    ],
                    self::alphaReplacedShadowProperties('text-shadow', $value, $alpha, $injector)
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
                            $textShadowProperties(),
                            self::decl('--tw-text-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-text-shadow-alpha)')),
                        ];
                    default:
                        return array_merge(
                            [
                                $textShadowProperties(),
                                self::decl('--tw-text-shadow-alpha', $alpha),
                            ],
                            self::alphaReplacedShadowProperties('text-shadow', $value, $alpha, $injector)
                        );
                }
            }

            switch ($candidate->value->value) {
                case 'none':
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [$textShadowProperties(), self::decl('text-shadow', 'none')];

                case 'inherit':
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [$textShadowProperties(), self::decl('--tw-text-shadow-color', 'inherit')];
            }

            // Shadow size
            {
                $value = $theme->get(['--text-shadow-' . $candidate->value->value]);
                if (self::truthy($value)) {
                    return array_merge(
                        [
                            $textShadowProperties(),
                            self::decl('--tw-text-shadow-alpha', $alpha),
                        ],
                        self::alphaReplacedShadowProperties('text-shadow', $value, $alpha, $injector)
                    );
                }
            }

            // Shadow color
            {
                $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--text-shadow-color', '--color']);
                if (self::truthy($value)) {
                    return [
                        $textShadowProperties(),
                        self::decl('--tw-text-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-text-shadow-alpha)')),
                    ];
                }
            }

            return null;
        });

        $suggest('text-shadow', static function () use ($theme): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--text-shadow-color', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => ['none'],
                ],
                [
                    'valueThemeKeys' => ['--text-shadow'],
                    'modifiers' => self::steps(),
                    'hasDefaultValue' => $theme->get(['--text-shadow']) !== null,
                ],
            ];
        });

        {
            $cssBoxShadowValue = implode(', ', [
                'var(--tw-inset-shadow)',
                'var(--tw-inset-ring-shadow)',
                'var(--tw-ring-offset-shadow)',
                'var(--tw-ring-shadow)',
                'var(--tw-shadow)',
            ]);
            $nullShadow = '0 0 #0000';

            $boxShadowProperties = static function () use ($nullShadow): Node {
                return AstUtil::atRoot([
                    UtilityHelpers::property('--tw-shadow', $nullShadow),
                    UtilityHelpers::property('--tw-shadow-color'),
                    UtilityHelpers::property('--tw-shadow-alpha', '100%', '<percentage>'),
                    UtilityHelpers::property('--tw-inset-shadow', $nullShadow),
                    UtilityHelpers::property('--tw-inset-shadow-color'),
                    UtilityHelpers::property('--tw-inset-shadow-alpha', '100%', '<percentage>'),
                    UtilityHelpers::property('--tw-ring-color'),
                    UtilityHelpers::property('--tw-ring-shadow', $nullShadow),
                    UtilityHelpers::property('--tw-inset-ring-color'),
                    UtilityHelpers::property('--tw-inset-ring-shadow', $nullShadow),

                    // Legacy
                    UtilityHelpers::property('--tw-ring-inset'),
                    UtilityHelpers::property('--tw-ring-offset-width', '0px', '<length>'),
                    UtilityHelpers::property('--tw-ring-offset-color', '#fff'),
                    UtilityHelpers::property('--tw-ring-offset-shadow', $nullShadow),
                ]);
            };

            $staticUtility('shadow-initial', [$boxShadowProperties, ['--tw-shadow-color', 'initial']]);

            $utilities->functional('shadow', static function (Candidate $candidate) use ($theme, $boxShadowProperties, $cssBoxShadowValue, $nullShadow) {
                $alpha = self::shadowAlpha($candidate);
                $injector = static function (string $color): string {
                    return 'var(--tw-shadow-color, ' . $color . ')';
                };

                if ($candidate->value === null) {
                    $value = $theme->get(['--shadow']);
                    if ($value === null) {
                        return null;
                    }

                    return array_merge(
                        [
                            $boxShadowProperties(),
                            self::decl('--tw-shadow-alpha', $alpha),
                        ],
                        self::alphaReplacedShadowProperties('--tw-shadow', $value, $alpha, $injector),
                        [self::decl('box-shadow', $cssBoxShadowValue)]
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
                                $boxShadowProperties(),
                                self::decl('--tw-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-shadow-alpha)')),
                            ];
                        default:
                            return array_merge(
                                [
                                    $boxShadowProperties(),
                                    self::decl('--tw-shadow-alpha', $alpha),
                                ],
                                self::alphaReplacedShadowProperties('--tw-shadow', $value, $alpha, $injector),
                                [self::decl('box-shadow', $cssBoxShadowValue)]
                            );
                    }
                }

                switch ($candidate->value->value) {
                    case 'none':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-shadow', $nullShadow),
                            self::decl('box-shadow', $cssBoxShadowValue),
                        ];

                    case 'inherit':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [$boxShadowProperties(), self::decl('--tw-shadow-color', 'inherit')];
                }

                // Shadow size
                {
                    $value = $theme->get(['--shadow-' . $candidate->value->value]);
                    if (self::truthy($value)) {
                        return array_merge(
                            [
                                $boxShadowProperties(),
                                self::decl('--tw-shadow-alpha', $alpha),
                            ],
                            self::alphaReplacedShadowProperties('--tw-shadow', $value, $alpha, $injector),
                            [self::decl('box-shadow', $cssBoxShadowValue)]
                        );
                    }
                }

                // Shadow color
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--box-shadow-color', '--color']);
                    if (self::truthy($value)) {
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-shadow-alpha)')),
                        ];
                    }
                }

                return null;
            });

            $suggest('shadow', static function () use ($theme): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--box-shadow-color', '--color'],
                        'modifiers' => self::steps(),
                    ],
                    [
                        'values' => ['none'],
                    ],
                    [
                        'valueThemeKeys' => ['--shadow'],
                        'modifiers' => self::steps(),
                        'hasDefaultValue' => $theme->get(['--shadow']) !== null,
                    ],
                ];
            });

            $staticUtility('inset-shadow-initial', [
                $boxShadowProperties,
                ['--tw-inset-shadow-color', 'initial'],
            ]);

            $utilities->functional('inset-shadow', static function (Candidate $candidate) use ($theme, $boxShadowProperties, $cssBoxShadowValue, $nullShadow) {
                $alpha = self::shadowAlpha($candidate);
                $injector = static function (string $color): string {
                    return 'var(--tw-inset-shadow-color, ' . $color . ')';
                };

                if ($candidate->value === null) {
                    $value = $theme->get(['--inset-shadow']);
                    if ($value === null) {
                        return null;
                    }

                    return array_merge(
                        [
                            $boxShadowProperties(),
                            self::decl('--tw-inset-shadow-alpha', $alpha),
                        ],
                        self::alphaReplacedShadowProperties('--tw-inset-shadow', $value, $alpha, $injector),
                        [self::decl('box-shadow', $cssBoxShadowValue)]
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
                                $boxShadowProperties(),
                                self::decl('--tw-inset-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-inset-shadow-alpha)')),
                            ];
                        default:
                            return array_merge(
                                [
                                    $boxShadowProperties(),
                                    self::decl('--tw-inset-shadow-alpha', $alpha),
                                ],
                                self::alphaReplacedShadowProperties('--tw-inset-shadow', $value, $alpha, $injector, 'inset'),
                                [self::decl('box-shadow', $cssBoxShadowValue)]
                            );
                    }
                }

                switch ($candidate->value->value) {
                    case 'none':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-inset-shadow', 'inset ' . $nullShadow),
                            self::decl('box-shadow', $cssBoxShadowValue),
                        ];

                    case 'inherit':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [$boxShadowProperties(), self::decl('--tw-inset-shadow-color', 'inherit')];
                }

                // Shadow size
                {
                    $value = $theme->get(['--inset-shadow-' . $candidate->value->value]);

                    if (self::truthy($value)) {
                        return array_merge(
                            [
                                $boxShadowProperties(),
                                self::decl('--tw-inset-shadow-alpha', $alpha),
                            ],
                            self::alphaReplacedShadowProperties('--tw-inset-shadow', $value, $alpha, $injector),
                            [self::decl('box-shadow', $cssBoxShadowValue)]
                        );
                    }
                }

                // Shadow color
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--box-shadow-color', '--color']);
                    if (self::truthy($value)) {
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-inset-shadow-color', UtilityHelpers::withAlpha($value, 'var(--tw-inset-shadow-alpha)')),
                        ];
                    }
                }

                return null;
            });

            $suggest('inset-shadow', static function () use ($theme): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--box-shadow-color', '--color'],
                        'modifiers' => self::steps(),
                    ],
                    [
                        'values' => ['none'],
                    ],
                    [
                        'valueThemeKeys' => ['--inset-shadow'],
                        'modifiers' => self::steps(),
                        'hasDefaultValue' => $theme->get(['--inset-shadow']) !== null,
                    ],
                ];
            });

            $staticUtility('ring-inset', [$boxShadowProperties, ['--tw-ring-inset', 'inset']]);

            $defaultRingColor = $theme->get(['--default-ring-color']) ?? 'currentcolor';
            $ringShadowValue = static function (string $value) use ($defaultRingColor): string {
                return 'var(--tw-ring-inset,) 0 0 0 calc(' . $value . ' + var(--tw-ring-offset-width)) var(--tw-ring-color, ' . $defaultRingColor . ')';
            };
            $utilities->functional('ring', static function (Candidate $candidate) use ($theme, $boxShadowProperties, $cssBoxShadowValue, $ringShadowValue) {
                if ($candidate->value === null) {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->get(['--default-ring-width']) ?? '1px';
                    return [
                        $boxShadowProperties(),
                        self::decl('--tw-ring-shadow', $ringShadowValue($value)),
                        self::decl('box-shadow', $cssBoxShadowValue),
                    ];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'length']);

                    switch ($type) {
                        case 'length':
                            if ($candidate->modifier !== null) {
                                return null;
                            }
                            return [
                                $boxShadowProperties(),
                                self::decl('--tw-ring-shadow', $ringShadowValue($value)),
                                self::decl('box-shadow', $cssBoxShadowValue),
                            ];
                        default:
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }

                            return [self::decl('--tw-ring-color', $value)];
                    }
                }

                // Ring color
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--ring-color', '--color']);
                    if (self::truthy($value)) {
                        return [self::decl('--tw-ring-color', $value)];
                    }
                }

                // Ring width
                {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->resolve($candidate->value->value, ['--ring-width']);
                    if ($value === null && InferDataType::isPositiveInteger($candidate->value->value)) {
                        $value = $candidate->value->value . 'px';
                    }
                    if (self::truthy($value)) {
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-ring-shadow', $ringShadowValue($value)),
                            self::decl('box-shadow', $cssBoxShadowValue),
                        ];
                    }
                }

                return null;
            });

            $suggest('ring', static function (): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--ring-color', '--color'],
                        'modifiers' => self::steps(),
                    ],
                    [
                        'values' => ['0', '1', '2', '4', '8'],
                        'valueThemeKeys' => ['--ring-width'],
                        'hasDefaultValue' => true,
                    ],
                ];
            });

            $insetRingShadowValue = static function (string $value): string {
                return 'inset 0 0 0 ' . $value . ' var(--tw-inset-ring-color, currentcolor)';
            };
            $utilities->functional('inset-ring', static function (Candidate $candidate) use ($theme, $boxShadowProperties, $cssBoxShadowValue, $insetRingShadowValue) {
                if ($candidate->value === null) {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [
                        $boxShadowProperties(),
                        self::decl('--tw-inset-ring-shadow', $insetRingShadowValue('1px')),
                        self::decl('box-shadow', $cssBoxShadowValue),
                    ];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'length']);

                    switch ($type) {
                        case 'length':
                            if ($candidate->modifier !== null) {
                                return null;
                            }
                            return [
                                $boxShadowProperties(),
                                self::decl('--tw-inset-ring-shadow', $insetRingShadowValue($value)),
                                self::decl('box-shadow', $cssBoxShadowValue),
                            ];
                        default:
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }

                            return [self::decl('--tw-inset-ring-color', $value)];
                    }
                }

                // Ring color
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--ring-color', '--color']);
                    if (self::truthy($value)) {
                        return [self::decl('--tw-inset-ring-color', $value)];
                    }
                }

                // Ring width
                {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->resolve($candidate->value->value, ['--ring-width']);
                    if ($value === null && InferDataType::isPositiveInteger($candidate->value->value)) {
                        $value = $candidate->value->value . 'px';
                    }
                    if (self::truthy($value)) {
                        return [
                            $boxShadowProperties(),
                            self::decl('--tw-inset-ring-shadow', $insetRingShadowValue($value)),
                            self::decl('box-shadow', $cssBoxShadowValue),
                        ];
                    }
                }

                return null;
            });

            $suggest('inset-ring', static function (): array {
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--ring-color', '--color'],
                        'modifiers' => self::steps(),
                    ],
                    [
                        'values' => ['0', '1', '2', '4', '8'],
                        'valueThemeKeys' => ['--ring-width'],
                        'hasDefaultValue' => true,
                    ],
                ];
            });

            $ringOffsetShadowValue = 'var(--tw-ring-inset,) 0 0 0 var(--tw-ring-offset-width) var(--tw-ring-offset-color)';
            $utilities->functional('ring-offset', static function (Candidate $candidate) use ($theme, $ringOffsetShadowValue) {
                if ($candidate->value === null) {
                    return null;
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'length']);

                    switch ($type) {
                        case 'length':
                            if ($candidate->modifier !== null) {
                                return null;
                            }
                            return [
                                self::decl('--tw-ring-offset-width', $value),
                                self::decl('--tw-ring-offset-shadow', $ringOffsetShadowValue),
                            ];
                        default:
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }

                            return [self::decl('--tw-ring-offset-color', $value)];
                    }
                }

                // `--tw-ring-offset-width` property
                {
                    $value = $theme->resolve($candidate->value->value, ['--ring-offset-width']);
                    if (self::truthy($value)) {
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [
                            self::decl('--tw-ring-offset-width', $value),
                            self::decl('--tw-ring-offset-shadow', $ringOffsetShadowValue),
                        ];
                    } elseif (InferDataType::isPositiveInteger($candidate->value->value)) {
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return [
                            self::decl('--tw-ring-offset-width', $candidate->value->value . 'px'),
                            self::decl('--tw-ring-offset-shadow', $ringOffsetShadowValue),
                        ];
                    }
                }

                // `--tw-ring-offset-color` property
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--ring-offset-color', '--color']);
                    if (self::truthy($value)) {
                        return [self::decl('--tw-ring-offset-color', $value)];
                    }
                }

                return null;
            });
        }

        $suggest('ring-offset', static function (): array {
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--ring-offset-color', '--color'],
                    'modifiers' => self::steps(),
                ],
                [
                    'values' => ['0', '1', '2', '4', '8'],
                    'valueThemeKeys' => ['--ring-offset-width'],
                ],
            ];
        });

        // `enableContainerSizeUtility` of feature-flags.ts: `process.env.FEATURES_ENV !== 'stable'`
        $enableContainerSizeUtility = getenv('FEATURES_ENV') !== 'stable';

        $utilities->functional('@container', static function (Candidate $candidate) use ($enableContainerSizeUtility) {
            $value = null;
            if ($candidate->value === null) {
                $value = 'inline-size';
            } elseif ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
            } elseif ($candidate->value->kind === 'named' && $candidate->value->value === 'normal') {
                $value = 'normal';
            } elseif (
                $enableContainerSizeUtility
                && $candidate->value->kind === 'named'
                && $candidate->value->value === 'size'
            ) {
                $value = 'size';
            }

            if ($value === null) {
                return null;
            }

            if ($candidate->modifier !== null) {
                return [self::decl('container-type', $value), self::decl('container-name', $candidate->modifier->value)];
            }

            return [self::decl('container-type', $value)];
        });

        $suggest('@container', static function (): array {
            return [[
                'values' => ['normal'],
                'valueThemeKeys' => [],
                'hasDefaultValue' => true,
            ]];
        });
    }
}
