<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\UtilityParts;

use Hyva\TwPhp\Util\V8Sort;
use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Candidate;
use Hyva\TwPhp\V4\UtilityBuilder;
use Hyva\TwPhp\V4\UtilityHelpers;
use Hyva\TwPhp\V4\UtilityValue;
use Hyva\TwPhp\V4\Utils\CompareBreakpoints;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\Segment;

/**
 * utilities.ts of `createUtilities`: from `sr-only` through the `scroll-margin` utilities.
 */
final class Part1
{
    public static function register(UtilityBuilder $b): void
    {
        $theme = $b->theme;
        $utilities = $b->utilities;

        /** `decl(prop, value)` */
        $d = static function (string $prop, string $value): Declaration {
            return new Declaration($prop, $value);
        };
        /** `Array.from({ length: n }, (_, i) => `${i + 1}`)` */
        $range = static function (int $n): array {
            $out = [];
            for ($i = 0; $i < $n; $i++) {
                $out[] = (string) ($i + 1);
            }
            return $out;
        };
        /** the `handleBareValue` shared by many utilities: `({ value }) => isPositiveInteger(value) ? value : null` */
        $bareInt = static function (UtilityValue $v): ?string {
            if (!InferDataType::isPositiveInteger($v->value)) {
                return null;
            }
            return $v->value;
        };

        /**
         * ----------------
         * Utility matchers
         * ----------------
         */

        $b->staticUtility('sr-only', [
            ['position', 'absolute'],
            ['width', '1px'],
            ['height', '1px'],
            ['padding', '0'],
            ['margin', '-1px'],
            ['overflow', 'hidden'],
            ['clip-path', 'inset(50%)'],
            ['white-space', 'nowrap'],
            ['border-width', '0'],
        ]);
        $b->staticUtility('not-sr-only', [
            ['position', 'static'],
            ['width', 'auto'],
            ['height', 'auto'],
            ['padding', '0'],
            ['margin', '0'],
            ['overflow', 'visible'],
            ['clip-path', 'none'],
            ['white-space', 'normal'],
        ]);

        /** @css `pointer-events` */
        $b->staticUtility('pointer-events-none', [['pointer-events', 'none']]);
        $b->staticUtility('pointer-events-auto', [['pointer-events', 'auto']]);

        /** @css `visibility` */
        $b->staticUtility('visible', [['visibility', 'visible']]);
        $b->staticUtility('invisible', [['visibility', 'hidden']]);
        $b->staticUtility('collapse', [['visibility', 'collapse']]);

        /** @css `position` */
        $b->staticUtility('static', [['position', 'static']]);
        $b->staticUtility('fixed', [['position', 'fixed']]);
        $b->staticUtility('absolute', [['position', 'absolute']]);
        $b->staticUtility('relative', [['position', 'relative']]);
        $b->staticUtility('sticky', [['position', 'sticky']]);

        /** @css `inset` */
        foreach ([
            ['inset', 'inset'],
            ['inset-x', 'inset-inline'],
            ['inset-y', 'inset-block'],
            ['inset-s', 'inset-inline-start'],
            ['inset-e', 'inset-inline-end'],
            ['inset-bs', 'inset-block-start'],
            ['inset-be', 'inset-block-end'],
            ['top', 'top'],
            ['right', 'right'],
            ['bottom', 'bottom'],
            ['left', 'left'],
        ] as [$name, $property]) {
            $b->staticUtility($name . '-auto', [[$property, 'auto']]);
            $b->staticUtility($name . '-full', [[$property, '100%']]);
            $b->staticUtility('-' . $name . '-full', [[$property, '-100%']]);
            $b->spacingUtility($name, ['--inset', '--spacing'], static function (string $value) use ($property): array {
                return [new Declaration($property, $value)];
            }, [
                'supportsNegative' => true,
                'supportsFractions' => true,
            ]);
        }

        /** @css `isolation` */
        $b->staticUtility('isolate', [['isolation', 'isolate']]);
        $b->staticUtility('isolation-auto', [['isolation', 'auto']]);

        /** @css `z-index` */
        $b->functionalUtility('z', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--z-index'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('z-index', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('z-index', 'auto')],
            ],
        ]);

        $b->suggest('z', static function (): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => ['0', '10', '20', '30', '40', '50'],
                    'valueThemeKeys' => ['--z-index'],
                ],
            ];
        });

        /** @css `order` */
        $b->functionalUtility('order', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--order'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('order', $value)];
            },
            'staticValues' => [
                'first' => [new Declaration('order', '-9999')],
                'last' => [new Declaration('order', '9999')],
            ],
        ]);

        $b->suggest('order', static function () use ($range): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => $range(12),
                    'valueThemeKeys' => ['--order'],
                ],
            ];
        });

        /** @css `grid-column` */
        $b->functionalUtility('col', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-column'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-column', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-column', 'auto')],
            ],
        ]);

        $b->functionalUtility('col-span', [
            'handleBareValue' => $bareInt,
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-column', 'span ' . $value . ' / span ' . $value)];
            },
            'staticValues' => [
                'full' => [new Declaration('grid-column', '1 / -1')],
            ],
        ]);

        /** @css `grid-column-start` */
        $b->functionalUtility('col-start', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-column-start'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-column-start', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-column-start', 'auto')],
            ],
        ]);

        /** @css `grid-column-end` */
        $b->functionalUtility('col-end', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-column-end'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-column-end', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-column-end', 'auto')],
            ],
        ]);

        $b->suggest('col-span', static function () use ($range): array {
            return [
                [
                    'values' => $range(12),
                    'valueThemeKeys' => [],
                ],
            ];
        });

        $b->suggest('col-start', static function () use ($range): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => $range(13),
                    'valueThemeKeys' => ['--grid-column-start'],
                ],
            ];
        });

        $b->suggest('col-end', static function () use ($range): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => $range(13),
                    'valueThemeKeys' => ['--grid-column-end'],
                ],
            ];
        });

        /** @css `grid-row` */
        $b->functionalUtility('row', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-row'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-row', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-row', 'auto')],
            ],
        ]);

        $b->functionalUtility('row-span', [
            'themeKeys' => [],
            'handleBareValue' => $bareInt,
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-row', 'span ' . $value . ' / span ' . $value)];
            },
            'staticValues' => [
                'full' => [new Declaration('grid-row', '1 / -1')],
            ],
        ]);

        /** @css `grid-row-start` */
        $b->functionalUtility('row-start', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-row-start'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-row-start', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-row-start', 'auto')],
            ],
        ]);

        /** @css `grid-row-end` */
        $b->functionalUtility('row-end', [
            'supportsNegative' => true,
            'handleBareValue' => $bareInt,
            'themeKeys' => ['--grid-row-end'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('grid-row-end', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('grid-row-end', 'auto')],
            ],
        ]);

        $b->suggest('row-span', static function () use ($range): array {
            return [
                [
                    'values' => $range(12),
                    'valueThemeKeys' => [],
                ],
            ];
        });

        $b->suggest('row-start', static function () use ($range): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => $range(13),
                    'valueThemeKeys' => ['--grid-row-start'],
                ],
            ];
        });

        $b->suggest('row-end', static function () use ($range): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => $range(13),
                    'valueThemeKeys' => ['--grid-row-end'],
                ],
            ];
        });

        /** @css `float` */
        $b->staticUtility('float-start', [['float', 'inline-start']]);
        $b->staticUtility('float-end', [['float', 'inline-end']]);
        $b->staticUtility('float-right', [['float', 'right']]);
        $b->staticUtility('float-left', [['float', 'left']]);
        $b->staticUtility('float-none', [['float', 'none']]);

        /** @css `clear` */
        $b->staticUtility('clear-start', [['clear', 'inline-start']]);
        $b->staticUtility('clear-end', [['clear', 'inline-end']]);
        $b->staticUtility('clear-right', [['clear', 'right']]);
        $b->staticUtility('clear-left', [['clear', 'left']]);
        $b->staticUtility('clear-both', [['clear', 'both']]);
        $b->staticUtility('clear-none', [['clear', 'none']]);

        /** @css `margin` */
        foreach ([
            ['m', 'margin'],
            ['mx', 'margin-inline'],
            ['my', 'margin-block'],
            ['ms', 'margin-inline-start'],
            ['me', 'margin-inline-end'],
            ['mbs', 'margin-block-start'],
            ['mbe', 'margin-block-end'],
            ['mt', 'margin-top'],
            ['mr', 'margin-right'],
            ['mb', 'margin-bottom'],
            ['ml', 'margin-left'],
        ] as [$namespace, $property]) {
            $b->staticUtility($namespace . '-auto', [[$property, 'auto']]);
            $b->spacingUtility($namespace, ['--margin', '--spacing'], static function (string $value) use ($property): array {
                return [new Declaration($property, $value)];
            }, [
                'supportsNegative' => true,
            ]);
        }

        /** @css `box-sizing` */
        $b->staticUtility('box-border', [['box-sizing', 'border-box']]);
        $b->staticUtility('box-content', [['box-sizing', 'content-box']]);

        /** @css `line-clamp` */
        $b->functionalUtility('line-clamp', [
            'themeKeys' => ['--line-clamp'],
            'handleBareValue' => $bareInt,
            'handle' => static function (string $value) use ($d): array {
                return [
                    $d('overflow', 'hidden'),
                    $d('display', '-webkit-box'),
                    $d('-webkit-box-orient', 'vertical'),
                    $d('-webkit-line-clamp', $value),
                ];
            },
            'staticValues' => [
                'none' => [
                    new Declaration('overflow', 'visible'),
                    new Declaration('display', 'block'),
                    new Declaration('-webkit-box-orient', 'horizontal'),
                    new Declaration('-webkit-line-clamp', 'unset'),
                ],
            ],
        ]);

        $b->suggest('line-clamp', static function (): array {
            return [
                [
                    'values' => ['1', '2', '3', '4', '5', '6'],
                    'valueThemeKeys' => ['--line-clamp'],
                ],
            ];
        });

        /** @css `display` */
        $b->staticUtility('block', [['display', 'block']]);
        $b->staticUtility('inline-block', [['display', 'inline-block']]);
        $b->staticUtility('inline', [['display', 'inline']]);
        $b->staticUtility('hidden', [['display', 'none']]);
        // flex is registered below
        $b->staticUtility('inline-flex', [['display', 'inline-flex']]);
        $b->staticUtility('table', [['display', 'table']]);
        $b->staticUtility('inline-table', [['display', 'inline-table']]);
        $b->staticUtility('table-caption', [['display', 'table-caption']]);
        $b->staticUtility('table-cell', [['display', 'table-cell']]);
        $b->staticUtility('table-column', [['display', 'table-column']]);
        $b->staticUtility('table-column-group', [['display', 'table-column-group']]);
        $b->staticUtility('table-footer-group', [['display', 'table-footer-group']]);
        $b->staticUtility('table-header-group', [['display', 'table-header-group']]);
        $b->staticUtility('table-row-group', [['display', 'table-row-group']]);
        $b->staticUtility('table-row', [['display', 'table-row']]);
        $b->staticUtility('flow-root', [['display', 'flow-root']]);
        $b->staticUtility('flex', [['display', 'flex']]);
        $b->staticUtility('grid', [['display', 'grid']]);
        $b->staticUtility('inline-grid', [['display', 'inline-grid']]);
        $b->staticUtility('contents', [['display', 'contents']]);
        $b->staticUtility('list-item', [['display', 'list-item']]);

        /** @css `field-sizing` */
        $b->staticUtility('field-sizing-content', [['field-sizing', 'content']]);
        $b->staticUtility('field-sizing-fixed', [['field-sizing', 'fixed']]);

        /** @css `aspect-ratio` */
        $b->functionalUtility('aspect', [
            'themeKeys' => ['--aspect'],
            'handleBareValue' => static function (UtilityValue $v): ?string {
                $fraction = $v->fraction;
                if ($fraction === null) {
                    return null;
                }
                $parts = Segment::segment($fraction, '/');
                if (!InferDataType::isValidSpacingMultiplier($parts[0]) || !InferDataType::isValidSpacingMultiplier($parts[1] ?? '')) {
                    return null;
                }
                return $fraction;
            },
            'handle' => static function (string $value) use ($d): array {
                return [$d('aspect-ratio', $value)];
            },
            'staticValues' => [
                'auto' => [new Declaration('aspect-ratio', 'auto')],
                'square' => [new Declaration('aspect-ratio', '1 / 1')],
            ],
        ]);

        /**
         * @css `size`
         * @css `width`
         * @css `min-width`
         * @css `max-width`
         * @css `height`
         * @css `min-height`
         * @css `max-height`
         */
        foreach ([
            ['full', '100%'],
            ['svw', '100svw'],
            ['lvw', '100lvw'],
            ['dvw', '100dvw'],
            ['svh', '100svh'],
            ['lvh', '100lvh'],
            ['dvh', '100dvh'],
            ['min', 'min-content'],
            ['max', 'max-content'],
            ['fit', 'fit-content'],
        ] as [$key, $value]) {
            $b->staticUtility('size-' . $key, [
                ['--tw-sort', 'size'],
                ['width', $value],
                ['height', $value],
            ]);
            $b->staticUtility('w-' . $key, [['width', $value]]);
            $b->staticUtility('h-' . $key, [['height', $value]]);
            $b->staticUtility('min-w-' . $key, [['min-width', $value]]);
            $b->staticUtility('min-h-' . $key, [['min-height', $value]]);
            $b->staticUtility('max-w-' . $key, [['max-width', $value]]);
            $b->staticUtility('max-h-' . $key, [['max-height', $value]]);
        }

        $b->staticUtility('size-auto', [
            ['--tw-sort', 'size'],
            ['width', 'auto'],
            ['height', 'auto'],
        ]);
        $b->staticUtility('w-auto', [['width', 'auto']]);
        $b->staticUtility('h-auto', [['height', 'auto']]);
        $b->staticUtility('min-w-auto', [['min-width', 'auto']]);
        $b->staticUtility('min-h-auto', [['min-height', 'auto']]);

        $b->staticUtility('h-lh', [['height', '1lh']]);
        $b->staticUtility('min-h-lh', [['min-height', '1lh']]);
        $b->staticUtility('max-h-lh', [['max-height', '1lh']]);

        $b->staticUtility('w-screen', [['width', '100vw']]);
        $b->staticUtility('min-w-screen', [['min-width', '100vw']]);
        $b->staticUtility('max-w-screen', [['max-width', '100vw']]);
        $b->staticUtility('h-screen', [['height', '100vh']]);
        $b->staticUtility('min-h-screen', [['min-height', '100vh']]);
        $b->staticUtility('max-h-screen', [['max-height', '100vh']]);

        $b->staticUtility('max-w-none', [['max-width', 'none']]);
        $b->staticUtility('max-h-none', [['max-height', 'none']]);

        $b->spacingUtility(
            'size',
            ['--size', '--spacing'],
            static function (string $value) use ($d): array {
                return [$d('--tw-sort', 'size'), $d('width', $value), $d('height', $value)];
            },
            [
                'supportsFractions' => true,
            ]
        );

        foreach ([
            ['w', ['--width', '--spacing', '--container'], 'width'],
            ['min-w', ['--min-width', '--spacing', '--container'], 'min-width'],
            ['max-w', ['--max-width', '--spacing', '--container'], 'max-width'],
            ['h', ['--height', '--spacing'], 'height'],
            ['min-h', ['--min-height', '--height', '--spacing'], 'min-height'],
            ['max-h', ['--max-height', '--height', '--spacing'], 'max-height'],
        ] as [$name, $namespaces, $property]) {
            $b->spacingUtility($name, $namespaces, static function (string $value) use ($property): array {
                return [new Declaration($property, $value)];
            }, [
                'supportsFractions' => true,
            ]);
        }

        /**
         * @css `inline-size`
         * @css `min-inline-size`
         * @css `max-inline-size`
         * @css `block-size`
         * @css `min-block-size`
         * @css `max-block-size`
         */
        foreach ([
            ['full', '100%'],
            ['min', 'min-content'],
            ['max', 'max-content'],
            ['fit', 'fit-content'],
        ] as [$key, $value]) {
            $b->staticUtility("inline-{$key}", [['inline-size', $value]]);
            $b->staticUtility("block-{$key}", [['block-size', $value]]);
            $b->staticUtility("min-inline-{$key}", [['min-inline-size', $value]]);
            $b->staticUtility("min-block-{$key}", [['min-block-size', $value]]);
            $b->staticUtility("max-inline-{$key}", [['max-inline-size', $value]]);
            $b->staticUtility("max-block-{$key}", [['max-block-size', $value]]);
        }

        // inline-size viewport units (like width)
        foreach ([['svw', '100svw'], ['lvw', '100lvw'], ['dvw', '100dvw']] as [$key, $value]) {
            $b->staticUtility("inline-{$key}", [['inline-size', $value]]);
            $b->staticUtility("min-inline-{$key}", [['min-inline-size', $value]]);
            $b->staticUtility("max-inline-{$key}", [['max-inline-size', $value]]);
        }

        // block-size viewport units (like height)
        foreach ([['svh', '100svh'], ['lvh', '100lvh'], ['dvh', '100dvh']] as [$key, $value]) {
            $b->staticUtility("block-{$key}", [['block-size', $value]]);
            $b->staticUtility("min-block-{$key}", [['min-block-size', $value]]);
            $b->staticUtility("max-block-{$key}", [['max-block-size', $value]]);
        }

        $b->staticUtility('inline-auto', [['inline-size', 'auto']]);
        $b->staticUtility('block-auto', [['block-size', 'auto']]);
        $b->staticUtility('min-inline-auto', [['min-inline-size', 'auto']]);
        $b->staticUtility('min-block-auto', [['min-block-size', 'auto']]);

        $b->staticUtility('block-lh', [['block-size', '1lh']]);
        $b->staticUtility('min-block-lh', [['min-block-size', '1lh']]);
        $b->staticUtility('max-block-lh', [['max-block-size', '1lh']]);

        $b->staticUtility('inline-screen', [['inline-size', '100vw']]);
        $b->staticUtility('min-inline-screen', [['min-inline-size', '100vw']]);
        $b->staticUtility('max-inline-screen', [['max-inline-size', '100vw']]);
        $b->staticUtility('block-screen', [['block-size', '100vh']]);
        $b->staticUtility('min-block-screen', [['min-block-size', '100vh']]);
        $b->staticUtility('max-block-screen', [['max-block-size', '100vh']]);

        $b->staticUtility('max-inline-none', [['max-inline-size', 'none']]);
        $b->staticUtility('max-block-none', [['max-block-size', 'none']]);

        foreach ([
            ['inline', ['--spacing', '--container'], 'inline-size'],
            ['min-inline', ['--spacing', '--container'], 'min-inline-size'],
            ['max-inline', ['--spacing', '--container'], 'max-inline-size'],
            ['block', ['--spacing'], 'block-size'],
            ['min-block', ['--spacing'], 'min-block-size'],
            ['max-block', ['--spacing'], 'max-block-size'],
        ] as [$name, $namespaces, $property]) {
            $b->spacingUtility($name, $namespaces, static function (string $value) use ($property): array {
                return [new Declaration($property, $value)];
            }, [
                'supportsFractions' => true,
            ]);
        }

        $utilities->static('container', static function () use ($theme): array {
            $breakpoints = array_values($theme->namespace('--breakpoint'));
            $breakpoints = V8Sort::sort($breakpoints, static function ($a, $z) {
                return CompareBreakpoints::compareBreakpoints((string) $a, (string) $z, 'asc');
            });

            $decls = [new Declaration('--tw-sort', '--tw-container-component'), new Declaration('width', '100%')];
            foreach ($breakpoints as $breakpoint) {
                $decls[] = new AtRule('@media', '(width >= ' . $breakpoint . ')', [new Declaration('max-width', (string) $breakpoint)]);
            }

            return $decls;
        });

        /** @css `flex` */
        $b->staticUtility('flex-auto', [['flex', 'auto']]);
        $b->staticUtility('flex-initial', [['flex', '0 auto']]);
        $b->staticUtility('flex-none', [['flex', 'none']]);

        // The `flex` utility generates `display: flex` but utilities like `flex-1`
        // generate `flex: 1`. Our `functionalUtility` helper can't handle two properties
        // using the same namespace, so we handle this one manually.
        $utilities->functional('flex', static function (Candidate $candidate) {
            if ($candidate->value === null) {
                return null;
            }

            if ($candidate->value->kind === 'arbitrary') {
                if ($candidate->modifier !== null) {
                    return null;
                }
                return [new Declaration('flex', $candidate->value->value)];
            }

            if ($candidate->value->fraction !== null && $candidate->value->fraction !== '') {
                $parts = Segment::segment($candidate->value->fraction, '/');
                if (!InferDataType::isPositiveInteger($parts[0]) || !InferDataType::isPositiveInteger($parts[1] ?? '')) {
                    return null;
                }
                return [new Declaration('flex', 'calc(' . $candidate->value->fraction . ' * 100%)')];
            }

            if (InferDataType::isPositiveInteger($candidate->value->value)) {
                if ($candidate->modifier !== null) {
                    return null;
                }
                return [new Declaration('flex', $candidate->value->value)];
            }

            return null;
        });

        $b->suggest('flex', static function () use ($range): array {
            return [
                ['supportsFractions' => true],
                ['values' => $range(12)],
            ];
        });

        /** @css `flex-shrink` */
        $b->functionalUtility('shrink', [
            'defaultValue' => '1',
            'handleBareValue' => $bareInt,
            'handle' => static function (string $value) use ($d): array {
                return [$d('flex-shrink', $value)];
            },
        ]);

        /** @css `flex-grow` */
        $b->functionalUtility('grow', [
            'defaultValue' => '1',
            'handleBareValue' => $bareInt,
            'handle' => static function (string $value) use ($d): array {
                return [$d('flex-grow', $value)];
            },
        ]);

        $b->suggest('shrink', static function (): array {
            return [
                [
                    'values' => ['0'],
                    'valueThemeKeys' => [],
                    'hasDefaultValue' => true,
                ],
            ];
        });

        $b->suggest('grow', static function (): array {
            return [
                [
                    'values' => ['0'],
                    'valueThemeKeys' => [],
                    'hasDefaultValue' => true,
                ],
            ];
        });

        /** @css `flex-basis` */
        $b->staticUtility('basis-auto', [['flex-basis', 'auto']]);
        $b->staticUtility('basis-full', [['flex-basis', '100%']]);
        $b->spacingUtility(
            'basis',
            ['--flex-basis', '--spacing', '--container'],
            static function (string $value) use ($d): array {
                return [$d('flex-basis', $value)];
            },
            [
                'supportsFractions' => true,
            ]
        );

        /** @css `table-layout` */
        $b->staticUtility('table-auto', [['table-layout', 'auto']]);
        $b->staticUtility('table-fixed', [['table-layout', 'fixed']]);

        /** @css `caption-side` */
        $b->staticUtility('caption-top', [['caption-side', 'top']]);
        $b->staticUtility('caption-bottom', [['caption-side', 'bottom']]);

        /** @css `border-collapse` */
        $b->staticUtility('border-collapse', [['border-collapse', 'collapse']]);
        $b->staticUtility('border-separate', [['border-collapse', 'separate']]);

        $borderSpacingProperties = static function (): AtRoot {
            return new AtRoot([
                UtilityHelpers::property('--tw-border-spacing-x', '0', '<length>'),
                UtilityHelpers::property('--tw-border-spacing-y', '0', '<length>'),
            ]);
        };

        /** @css `border-spacing` */
        $b->spacingUtility('border-spacing', ['--border-spacing', '--spacing'], static function (string $value) use ($borderSpacingProperties, $d): array {
            return [
                $borderSpacingProperties(),
                $d('--tw-border-spacing-x', $value),
                $d('--tw-border-spacing-y', $value),
                $d('border-spacing', 'var(--tw-border-spacing-x) var(--tw-border-spacing-y)'),
            ];
        });

        $b->spacingUtility('border-spacing-x', ['--border-spacing', '--spacing'], static function (string $value) use ($borderSpacingProperties, $d): array {
            return [
                $borderSpacingProperties(),
                $d('--tw-border-spacing-x', $value),
                $d('border-spacing', 'var(--tw-border-spacing-x) var(--tw-border-spacing-y)'),
            ];
        });

        $b->spacingUtility('border-spacing-y', ['--border-spacing', '--spacing'], static function (string $value) use ($borderSpacingProperties, $d): array {
            return [
                $borderSpacingProperties(),
                $d('--tw-border-spacing-y', $value),
                $d('border-spacing', 'var(--tw-border-spacing-x) var(--tw-border-spacing-y)'),
            ];
        });

        /** @css `transform-origin` */
        $b->functionalUtility('origin', [
            'themeKeys' => ['--transform-origin'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('transform-origin', $value)];
            },
            'staticValues' => [
                'center' => [new Declaration('transform-origin', 'center')],
                'top' => [new Declaration('transform-origin', 'top')],
                'top-right' => [new Declaration('transform-origin', '100% 0')],
                'right' => [new Declaration('transform-origin', '100%')],
                'bottom-right' => [new Declaration('transform-origin', '100% 100%')],
                'bottom' => [new Declaration('transform-origin', 'bottom')],
                'bottom-left' => [new Declaration('transform-origin', '0 100%')],
                'left' => [new Declaration('transform-origin', '0')],
                'top-left' => [new Declaration('transform-origin', '0 0')],
            ],
        ]);

        $b->functionalUtility('perspective-origin', [
            'themeKeys' => ['--perspective-origin'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('perspective-origin', $value)];
            },
            'staticValues' => [
                'center' => [new Declaration('perspective-origin', 'center')],
                'top' => [new Declaration('perspective-origin', 'top')],
                'top-right' => [new Declaration('perspective-origin', '100% 0')],
                'right' => [new Declaration('perspective-origin', '100%')],
                'bottom-right' => [new Declaration('perspective-origin', '100% 100%')],
                'bottom' => [new Declaration('perspective-origin', 'bottom')],
                'bottom-left' => [new Declaration('perspective-origin', '0 100%')],
                'left' => [new Declaration('perspective-origin', '0')],
                'top-left' => [new Declaration('perspective-origin', '0 0')],
            ],
        ]);

        /** @css `perspective` */
        $b->functionalUtility('perspective', [
            'themeKeys' => ['--perspective'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('perspective', $value)];
            },
            'staticValues' => [
                'none' => [new Declaration('perspective', 'none')],
            ],
        ]);

        $translateProperties = static function (): AtRoot {
            return new AtRoot([
                UtilityHelpers::property('--tw-translate-x', '0'),
                UtilityHelpers::property('--tw-translate-y', '0'),
                UtilityHelpers::property('--tw-translate-z', '0'),
            ]);
        };

        /** @css `translate` */
        $b->staticUtility('translate-none', [['translate', 'none']]);
        $b->staticUtility('-translate-full', [
            $translateProperties,
            ['--tw-translate-x', '-100%'],
            ['--tw-translate-y', '-100%'],
            ['translate', 'var(--tw-translate-x) var(--tw-translate-y)'],
        ]);
        $b->staticUtility('translate-full', [
            $translateProperties,
            ['--tw-translate-x', '100%'],
            ['--tw-translate-y', '100%'],
            ['translate', 'var(--tw-translate-x) var(--tw-translate-y)'],
        ]);

        $b->spacingUtility(
            'translate',
            ['--translate', '--spacing'],
            static function (string $value) use ($translateProperties, $d): array {
                return [
                    $translateProperties(),
                    $d('--tw-translate-x', $value),
                    $d('--tw-translate-y', $value),
                    $d('translate', 'var(--tw-translate-x) var(--tw-translate-y)'),
                ];
            },
            ['supportsNegative' => true, 'supportsFractions' => true]
        );

        foreach (['x', 'y'] as $axis) {
            $b->staticUtility('-translate-' . $axis . '-full', [
                $translateProperties,
                ['--tw-translate-' . $axis, '-100%'],
                ['translate', 'var(--tw-translate-x) var(--tw-translate-y)'],
            ]);
            $b->staticUtility('translate-' . $axis . '-full', [
                $translateProperties,
                ['--tw-translate-' . $axis, '100%'],
                ['translate', 'var(--tw-translate-x) var(--tw-translate-y)'],
            ]);
            $b->spacingUtility(
                'translate-' . $axis,
                ['--translate', '--spacing'],
                static function (string $value) use ($translateProperties, $axis, $d): array {
                    return [
                        $translateProperties(),
                        $d('--tw-translate-' . $axis, $value),
                        $d('translate', 'var(--tw-translate-x) var(--tw-translate-y)'),
                    ];
                },
                [
                    'supportsNegative' => true,
                    'supportsFractions' => true,
                ]
            );
        }

        $b->spacingUtility(
            'translate-z',
            ['--translate', '--spacing'],
            static function (string $value) use ($translateProperties, $d): array {
                return [
                    $translateProperties(),
                    $d('--tw-translate-z', $value),
                    $d('translate', 'var(--tw-translate-x) var(--tw-translate-y) var(--tw-translate-z)'),
                ];
            },
            [
                'supportsNegative' => true,
            ]
        );

        $b->staticUtility('translate-3d', [
            $translateProperties,
            ['translate', 'var(--tw-translate-x) var(--tw-translate-y) var(--tw-translate-z)'],
        ]);

        $scaleProperties = static function (): AtRoot {
            return new AtRoot([
                UtilityHelpers::property('--tw-scale-x', '1'),
                UtilityHelpers::property('--tw-scale-y', '1'),
                UtilityHelpers::property('--tw-scale-z', '1'),
            ]);
        };

        /** @css `scale` */
        $b->staticUtility('scale-none', [['scale', 'none']]);
        $handleScale = static function (bool $negative) use ($theme, $scaleProperties): callable {
            return static function (Candidate $candidate) use ($negative, $theme, $scaleProperties) {
                if ($candidate->value === null || $candidate->modifier !== null) {
                    return null;
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $value = $negative ? 'calc(' . $value . ' * -1)' : $value;
                    return [new Declaration('scale', $value)];
                }

                $value = $theme->resolve($candidate->value->value, ['--scale']);
                if (($value === null || $value === '') && InferDataType::isPositiveInteger($candidate->value->value)) {
                    $value = $candidate->value->value . '%';
                }
                if ($value === null || $value === '') {
                    return null;
                }

                $value = $negative ? 'calc(' . $value . ' * -1)' : $value;
                return [
                    $scaleProperties(),
                    new Declaration('--tw-scale-x', $value),
                    new Declaration('--tw-scale-y', $value),
                    new Declaration('--tw-scale-z', $value),
                    new Declaration('scale', 'var(--tw-scale-x) var(--tw-scale-y)'),
                ];
            };
        };
        $utilities->functional('-scale', $handleScale(true));
        $utilities->functional('scale', $handleScale(false));

        $b->suggest('scale', static function (): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => ['0', '50', '75', '90', '95', '100', '105', '110', '125', '150', '200'],
                    'valueThemeKeys' => ['--scale'],
                ],
            ];
        });

        foreach (['x', 'y', 'z'] as $axis) {
            /** @css `scale` */
            $b->functionalUtility('scale-' . $axis, [
                'supportsNegative' => true,
                'themeKeys' => ['--scale'],
                'handleBareValue' => static function (UtilityValue $v): ?string {
                    if (!InferDataType::isPositiveInteger($v->value)) {
                        return null;
                    }
                    return $v->value . '%';
                },
                'handle' => static function (string $value) use ($scaleProperties, $axis): array {
                    return [
                        $scaleProperties(),
                        new Declaration('--tw-scale-' . $axis, $value),
                        new Declaration(
                            'scale',
                            'var(--tw-scale-x) var(--tw-scale-y)' . ($axis === 'z' ? ' var(--tw-scale-z)' : '')
                        ),
                    ];
                },
            ]);

            $b->suggest('scale-' . $axis, static function (): array {
                return [
                    [
                        'supportsNegative' => true,
                        'values' => ['0', '50', '75', '90', '95', '100', '105', '110', '125', '150', '200'],
                        'valueThemeKeys' => ['--scale'],
                    ],
                ];
            });
        }

        /** @css `scale` */
        $b->staticUtility('scale-3d', [
            $scaleProperties,
            ['scale', 'var(--tw-scale-x) var(--tw-scale-y) var(--tw-scale-z)'],
        ]);

        /**
         * @css `rotate`
         *
         * `rotate-45` => `rotate: 45deg`
         * `rotate-[x_45deg]` => `rotate: x 45deg`
         * `rotate-[1_2_3_45deg]` => `rotate: 1 2 3 45deg`
         */
        $b->staticUtility('rotate-none', [['rotate', 'none']]);

        $handleRotate = static function (bool $negative) use ($theme): callable {
            return static function (Candidate $candidate) use ($negative, $theme) {
                if ($candidate->value === null || $candidate->modifier !== null) {
                    return null;
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['angle', 'vector']);
                    if ($type === 'vector') {
                        return [new Declaration('rotate', $value . ' var(--tw-rotate)')];
                    } elseif ($type !== 'angle') {
                        return [new Declaration('rotate', $negative ? 'calc(' . $value . ' * -1)' : $value)];
                    }
                } else {
                    $value = $theme->resolve($candidate->value->value, ['--rotate']);
                    if (($value === null || $value === '') && InferDataType::isPositiveInteger($candidate->value->value)) {
                        $value = $candidate->value->value . 'deg';
                    }
                    if ($value === null || $value === '') {
                        return null;
                    }
                }
                return [new Declaration('rotate', $negative ? 'calc(' . $value . ' * -1)' : $value)];
            };
        };

        $utilities->functional('-rotate', $handleRotate(true));
        $utilities->functional('rotate', $handleRotate(false));

        $b->suggest('rotate', static function (): array {
            return [
                [
                    'supportsNegative' => true,
                    'values' => ['0', '1', '2', '3', '6', '12', '45', '90', '180'],
                    'valueThemeKeys' => ['--rotate'],
                ],
            ];
        });

        {
            $transformValue = implode(' ', [
                'var(--tw-rotate-x,)',
                'var(--tw-rotate-y,)',
                'var(--tw-rotate-z,)',
                'var(--tw-skew-x,)',
                'var(--tw-skew-y,)',
            ]);

            $transformProperties = static function (): AtRoot {
                return new AtRoot([
                    UtilityHelpers::property('--tw-rotate-x'),
                    UtilityHelpers::property('--tw-rotate-y'),
                    UtilityHelpers::property('--tw-rotate-z'),
                    UtilityHelpers::property('--tw-skew-x'),
                    UtilityHelpers::property('--tw-skew-y'),
                ]);
            };

            $degBare = static function (UtilityValue $v): ?string {
                if (!InferDataType::isPositiveInteger($v->value)) {
                    return null;
                }
                return $v->value . 'deg';
            };

            foreach (['x', 'y', 'z'] as $axis) {
                $b->functionalUtility('rotate-' . $axis, [
                    'supportsNegative' => true,
                    'themeKeys' => ['--rotate'],
                    'handleBareValue' => $degBare,
                    'handle' => static function (string $value) use ($transformProperties, $axis, $transformValue): array {
                        return [
                            $transformProperties(),
                            new Declaration('--tw-rotate-' . $axis, 'rotate' . strtoupper($axis) . '(' . $value . ')'),
                            new Declaration('transform', $transformValue),
                        ];
                    },
                ]);

                $b->suggest('rotate-' . $axis, static function (): array {
                    return [
                        [
                            'supportsNegative' => true,
                            'values' => ['0', '1', '2', '3', '6', '12', '45', '90', '180'],
                            'valueThemeKeys' => ['--rotate'],
                        ],
                    ];
                });
            }

            /**
             * @css `transform`
             * @css `skew()`
             */
            $b->functionalUtility('skew', [
                'supportsNegative' => true,
                'themeKeys' => ['--skew'],
                'handleBareValue' => $degBare,
                'handle' => static function (string $value) use ($transformProperties, $transformValue): array {
                    return [
                        $transformProperties(),
                        new Declaration('--tw-skew-x', 'skewX(' . $value . ')'),
                        new Declaration('--tw-skew-y', 'skewY(' . $value . ')'),
                        new Declaration('transform', $transformValue),
                    ];
                },
            ]);

            /**
             * @css `transform`
             * @css `skew()`
             */
            $b->functionalUtility('skew-x', [
                'supportsNegative' => true,
                'themeKeys' => ['--skew'],
                'handleBareValue' => $degBare,
                'handle' => static function (string $value) use ($transformProperties, $transformValue): array {
                    return [
                        $transformProperties(),
                        new Declaration('--tw-skew-x', 'skewX(' . $value . ')'),
                        new Declaration('transform', $transformValue),
                    ];
                },
            ]);

            /**
             * @css `transform`
             * @css `skew()`
             */
            $b->functionalUtility('skew-y', [
                'supportsNegative' => true,
                'themeKeys' => ['--skew'],
                'handleBareValue' => $degBare,
                'handle' => static function (string $value) use ($transformProperties, $transformValue): array {
                    return [
                        $transformProperties(),
                        new Declaration('--tw-skew-y', 'skewY(' . $value . ')'),
                        new Declaration('transform', $transformValue),
                    ];
                },
            ]);

            $b->suggest('skew', static function (): array {
                return [
                    [
                        'supportsNegative' => true,
                        'values' => ['0', '1', '2', '3', '6', '12'],
                        'valueThemeKeys' => ['--skew'],
                    ],
                ];
            });

            $b->suggest('skew-x', static function (): array {
                return [
                    [
                        'supportsNegative' => true,
                        'values' => ['0', '1', '2', '3', '6', '12'],
                        'valueThemeKeys' => ['--skew'],
                    ],
                ];
            });

            $b->suggest('skew-y', static function (): array {
                return [
                    [
                        'supportsNegative' => true,
                        'values' => ['0', '1', '2', '3', '6', '12'],
                        'valueThemeKeys' => ['--skew'],
                    ],
                ];
            });

            /** @css `transform` */
            $utilities->functional('transform', static function (Candidate $candidate) use ($transformProperties, $transformValue) {
                if ($candidate->modifier !== null) {
                    return null;
                }

                $value = null;
                if ($candidate->value === null) {
                    $value = $transformValue;
                } elseif ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                }

                if ($value === null) {
                    return null;
                }

                return [$transformProperties(), new Declaration('transform', $value)];
            });
            $b->suggest('transform', static function (): array {
                return [
                    [
                        'hasDefaultValue' => true,
                    ],
                ];
            });

            $b->staticUtility('transform-cpu', [['transform', $transformValue]]);
            $b->staticUtility('transform-gpu', [['transform', 'translateZ(0) ' . $transformValue]]);
            $b->staticUtility('transform-none', [['transform', 'none']]);
        }

        /** @css `zoom` */
        $b->functionalUtility('zoom', [
            'handleBareValue' => static function (UtilityValue $v): ?string {
                if (!InferDataType::isPositiveInteger($v->value)) {
                    return null;
                }
                return $v->value . '%';
            },
            'handle' => static function (string $value) use ($d): array {
                return [$d('zoom', $value)];
            },
        ]);

        $b->suggest('zoom', static function (): array {
            return [['values' => ['50', '75', '90', '95', '100', '105', '110', '125', '150', '200']]];
        });

        /** @css `transform-style` */
        $b->staticUtility('transform-flat', [['transform-style', 'flat']]);
        $b->staticUtility('transform-3d', [['transform-style', 'preserve-3d']]);

        /** @css `transform-box` */
        $b->staticUtility('transform-content', [['transform-box', 'content-box']]);
        $b->staticUtility('transform-border', [['transform-box', 'border-box']]);
        $b->staticUtility('transform-fill', [['transform-box', 'fill-box']]);
        $b->staticUtility('transform-stroke', [['transform-box', 'stroke-box']]);
        $b->staticUtility('transform-view', [['transform-box', 'view-box']]);

        /** @css `backface-visibility` */
        $b->staticUtility('backface-visible', [['backface-visibility', 'visible']]);
        $b->staticUtility('backface-hidden', [['backface-visibility', 'hidden']]);

        /** @css `cursor` */
        foreach ([
            'auto',
            'default',
            'pointer',
            'wait',
            'text',
            'move',
            'help',
            'not-allowed',
            'none',
            'context-menu',
            'progress',
            'cell',
            'crosshair',
            'vertical-text',
            'alias',
            'copy',
            'no-drop',
            'grab',
            'grabbing',
            'all-scroll',
            'col-resize',
            'row-resize',
            'n-resize',
            'e-resize',
            's-resize',
            'w-resize',
            'ne-resize',
            'nw-resize',
            'se-resize',
            'sw-resize',
            'ew-resize',
            'ns-resize',
            'nesw-resize',
            'nwse-resize',
            'zoom-in',
            'zoom-out',
        ] as $value) {
            $b->staticUtility('cursor-' . $value, [['cursor', $value]]);
        }

        $b->functionalUtility('cursor', [
            'themeKeys' => ['--cursor'],
            'handle' => static function (string $value) use ($d): array {
                return [$d('cursor', $value)];
            },
        ]);

        /** @css `touch-action` */
        foreach (['auto', 'none', 'manipulation'] as $value) {
            $b->staticUtility('touch-' . $value, [['touch-action', $value]]);
        }

        $touchProperties = static function (): AtRoot {
            return new AtRoot([UtilityHelpers::property('--tw-pan-x'), UtilityHelpers::property('--tw-pan-y'), UtilityHelpers::property('--tw-pinch-zoom')]);
        };

        foreach (['x', 'left', 'right'] as $value) {
            $b->staticUtility('touch-pan-' . $value, [
                $touchProperties,
                ['--tw-pan-x', 'pan-' . $value],
                ['touch-action', 'var(--tw-pan-x,) var(--tw-pan-y,) var(--tw-pinch-zoom,)'],
            ]);
        }

        foreach (['y', 'up', 'down'] as $value) {
            $b->staticUtility('touch-pan-' . $value, [
                $touchProperties,
                ['--tw-pan-y', 'pan-' . $value],
                ['touch-action', 'var(--tw-pan-x,) var(--tw-pan-y,) var(--tw-pinch-zoom,)'],
            ]);
        }

        $b->staticUtility('touch-pinch-zoom', [
            $touchProperties,
            ['--tw-pinch-zoom', 'pinch-zoom'],
            ['touch-action', 'var(--tw-pan-x,) var(--tw-pan-y,) var(--tw-pinch-zoom,)'],
        ]);

        /** @css `user-select` */
        foreach (['none', 'text', 'all', 'auto'] as $value) {
            $b->staticUtility('select-' . $value, [
                ['-webkit-user-select', $value],
                ['user-select', $value],
            ]);
        }

        /** @css `resize` */
        $b->staticUtility('resize-none', [['resize', 'none']]);
        $b->staticUtility('resize-x', [['resize', 'horizontal']]);
        $b->staticUtility('resize-y', [['resize', 'vertical']]);
        $b->staticUtility('resize', [['resize', 'both']]);

        /** @css `scroll-snap-type` */
        $b->staticUtility('snap-none', [['scroll-snap-type', 'none']]);

        $snapProperties = static function (): AtRoot {
            return new AtRoot([UtilityHelpers::property('--tw-scroll-snap-strictness', 'proximity', '*')]);
        };

        foreach (['x', 'y', 'both'] as $value) {
            $b->staticUtility('snap-' . $value, [
                $snapProperties,
                ['scroll-snap-type', $value . ' var(--tw-scroll-snap-strictness)'],
            ]);
        }

        $b->staticUtility('snap-mandatory', [$snapProperties, ['--tw-scroll-snap-strictness', 'mandatory']]);

        $b->staticUtility('snap-proximity', [$snapProperties, ['--tw-scroll-snap-strictness', 'proximity']]);

        $b->staticUtility('snap-align-none', [['scroll-snap-align', 'none']]);
        $b->staticUtility('snap-start', [['scroll-snap-align', 'start']]);
        $b->staticUtility('snap-end', [['scroll-snap-align', 'end']]);
        $b->staticUtility('snap-center', [['scroll-snap-align', 'center']]);

        $b->staticUtility('snap-normal', [['scroll-snap-stop', 'normal']]);
        $b->staticUtility('snap-always', [['scroll-snap-stop', 'always']]);

        /** @css `scroll-margin` */
        foreach ([
            ['scroll-m', 'scroll-margin'],
            ['scroll-mx', 'scroll-margin-inline'],
            ['scroll-my', 'scroll-margin-block'],
            ['scroll-ms', 'scroll-margin-inline-start'],
            ['scroll-me', 'scroll-margin-inline-end'],
            ['scroll-mbs', 'scroll-margin-block-start'],
            ['scroll-mbe', 'scroll-margin-block-end'],
            ['scroll-mt', 'scroll-margin-top'],
            ['scroll-mr', 'scroll-margin-right'],
            ['scroll-mb', 'scroll-margin-bottom'],
            ['scroll-ml', 'scroll-margin-left'],
        ] as [$namespace, $property]) {
            $b->spacingUtility(
                $namespace,
                ['--scroll-margin', '--spacing'],
                static function (string $value) use ($property): array {
                    return [new Declaration($property, $value)];
                },
                [
                    'supportsNegative' => true,
                ]
            );
        }
    }
}
