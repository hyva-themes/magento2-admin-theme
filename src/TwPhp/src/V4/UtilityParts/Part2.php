<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\UtilityParts;

use Hyva\TwPhp\V4\Ast\AtRoot;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\StyleRule;
use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\Candidate;
use Hyva\TwPhp\V4\CandidateModifier;
use Hyva\TwPhp\V4\UtilityBuilder;
use Hyva\TwPhp\V4\UtilityHelpers;
use Hyva\TwPhp\V4\UtilityValue;
use Hyva\TwPhp\V4\Utils\Dimensions;
use Hyva\TwPhp\V4\Utils\InferDataType;

/**
 * Part 2 of `createUtilities` (utilities.ts): `scroll-padding` up to (excluding) the `mask-image` gradients.
 */
final class Part2
{
    public static function register(UtilityBuilder $b): void
    {
        $theme = $b->theme;
        $utilities = $b->utilities;
        $s = [$b, 'staticUtility'];

    /**
     * @css `scroll-padding`
     */

    foreach ([
        ['scroll-p', 'scroll-padding'],
        ['scroll-px', 'scroll-padding-inline'],
        ['scroll-py', 'scroll-padding-block'],
        ['scroll-ps', 'scroll-padding-inline-start'],
        ['scroll-pe', 'scroll-padding-inline-end'],
        ['scroll-pbs', 'scroll-padding-block-start'],
        ['scroll-pbe', 'scroll-padding-block-end'],
        ['scroll-pt', 'scroll-padding-top'],
        ['scroll-pr', 'scroll-padding-right'],
        ['scroll-pb', 'scroll-padding-bottom'],
        ['scroll-pl', 'scroll-padding-left'],
    ] as [$namespace, $property]) {
        $b->spacingUtility($namespace, ['--scroll-padding', '--spacing'], static function ($value) use ($property) {
            return [new Declaration($property, $value)];
        });
    }

    $s('list-inside', [['list-style-position', 'inside']]);
    $s('list-outside', [['list-style-position', 'outside']]);


    $b->functionalUtility('list', [
        'themeKeys' => ['--list-style-type'],
        'handle' => static function ($value) {
            return [new Declaration('list-style-type', $value)];
        },
        'staticValues' => [
            'none' => [new Declaration('list-style-type', 'none')],
            'disc' => [new Declaration('list-style-type', 'disc')],
            'decimal' => [new Declaration('list-style-type', 'decimal')],
        ],
    ]);

    // list-image-*


    $b->functionalUtility('list-image', [
        'themeKeys' => ['--list-style-image'],
        'handle' => static function ($value) {
            return [new Declaration('list-style-image', $value)];
        },
        'staticValues' => [
            'none' => [new Declaration('list-style-image', 'none')],
        ],
    ]);

    $s('appearance-none', [['appearance', 'none']]);
    $s('appearance-auto', [['appearance', 'auto']]);

    $s('scheme-normal', [['color-scheme', 'normal']]);
    $s('scheme-dark', [['color-scheme', 'dark']]);
    $s('scheme-light', [['color-scheme', 'light']]);
    $s('scheme-light-dark', [['color-scheme', 'light dark']]);
    $s('scheme-only-dark', [['color-scheme', 'only dark']]);
    $s('scheme-only-light', [['color-scheme', 'only light']]);


    $b->functionalUtility('columns', [
        'themeKeys' => ['--columns', '--container'],
        'handleBareValue' => static function (UtilityValue $v): ?string {
            if (!InferDataType::isPositiveInteger($v->value)) {
                return null;
            }
            return $v->value;
        },
        'handle' => static function ($value) {
            return [new Declaration('columns', $value)];
        },
        'staticValues' => [
            'auto' => [new Declaration('columns', 'auto')],
        ],
    ]);


    $b->suggest('columns', static function (): array {
        return [[
            'values' => array_map('strval', range(1, 12)),
            'valueThemeKeys' => ['--columns', '--container'],
        ]];
    });


    foreach (['auto', 'avoid', 'all', 'avoid-page', 'page', 'left', 'right', 'column'] as $value) {
        $s("break-before-{$value}", [['break-before', $value]]);
    }


    foreach (['auto', 'avoid', 'avoid-page', 'avoid-column'] as $value) {
        $s("break-inside-{$value}", [['break-inside', $value]]);
    }


    foreach (['auto', 'avoid', 'all', 'avoid-page', 'page', 'left', 'right', 'column'] as $value) {
        $s("break-after-{$value}", [['break-after', $value]]);
    }

    $s('grid-flow-row', [['grid-auto-flow', 'row']]);
    $s('grid-flow-col', [['grid-auto-flow', 'column']]);
    $s('grid-flow-dense', [['grid-auto-flow', 'dense']]);
    $s('grid-flow-row-dense', [['grid-auto-flow', 'row dense']]);
    $s('grid-flow-col-dense', [['grid-auto-flow', 'column dense']]);


    $b->functionalUtility('auto-cols', [
        'themeKeys' => ['--grid-auto-columns'],
        'handleBareValue' => static function (UtilityValue $v) use ($theme): ?string {
            if (!$theme->resolve(null, ['--spacing'])) {
                return null;
            }
            if (!InferDataType::isValidSpacingMultiplier($v->value)) {
                return null;
            }
            return '--spacing(' . $v->value . ')';
        },
        'handle' => static function ($value) {
            return [new Declaration('grid-auto-columns', $value)];
        },
        'staticValues' => [
            'auto' => [new Declaration('grid-auto-columns', 'auto')],
            'min' => [new Declaration('grid-auto-columns', 'min-content')],
            'max' => [new Declaration('grid-auto-columns', 'max-content')],
            'fr' => [new Declaration('grid-auto-columns', 'minmax(0, 1fr)')],
        ],
    ]);


    $b->functionalUtility('auto-rows', [
        'themeKeys' => ['--grid-auto-rows'],
        'handleBareValue' => static function (UtilityValue $v) use ($theme): ?string {
            if (!$theme->resolve(null, ['--spacing'])) {
                return null;
            }
            if (!InferDataType::isValidSpacingMultiplier($v->value)) {
                return null;
            }
            return '--spacing(' . $v->value . ')';
        },
        'handle' => static function ($value) {
            return [new Declaration('grid-auto-rows', $value)];
        },
        'staticValues' => [
            'auto' => [new Declaration('grid-auto-rows', 'auto')],
            'min' => [new Declaration('grid-auto-rows', 'min-content')],
            'max' => [new Declaration('grid-auto-rows', 'max-content')],
            'fr' => [new Declaration('grid-auto-rows', 'minmax(0, 1fr)')],
        ],
    ]);


    $b->functionalUtility('grid-cols', [
        'themeKeys' => ['--grid-template-columns'],
        'handleBareValue' => static function (UtilityValue $v): ?string {
            if (!InferDataType::isStrictPositiveInteger($v->value)) {
                return null;
            }
            return 'repeat(' . $v->value . ', minmax(0, 1fr))';
        },
        'handle' => static function ($value) {
            return [new Declaration('grid-template-columns', $value)];
        },
        'staticValues' => [
            'none' => [new Declaration('grid-template-columns', 'none')],
            'subgrid' => [new Declaration('grid-template-columns', 'subgrid')],
        ],
    ]);


    $b->functionalUtility('grid-rows', [
        'themeKeys' => ['--grid-template-rows'],
        'handleBareValue' => static function (UtilityValue $v): ?string {
            if (!InferDataType::isStrictPositiveInteger($v->value)) {
                return null;
            }
            return 'repeat(' . $v->value . ', minmax(0, 1fr))';
        },
        'handle' => static function ($value) {
            return [new Declaration('grid-template-rows', $value)];
        },
        'staticValues' => [
            'none' => [new Declaration('grid-template-rows', 'none')],
            'subgrid' => [new Declaration('grid-template-rows', 'subgrid')],
        ],
    ]);


    $b->suggest('grid-cols', static function (): array {
        return [[
            'values' => array_map('strval', range(1, 12)),
            'valueThemeKeys' => ['--grid-template-columns'],
        ]];
    });


    $b->suggest('grid-rows', static function (): array {
        return [[
            'values' => array_map('strval', range(1, 12)),
            'valueThemeKeys' => ['--grid-template-rows'],
        ]];
    });

    $s('flex-row', [['flex-direction', 'row']]);
    $s('flex-row-reverse', [['flex-direction', 'row-reverse']]);
    $s('flex-col', [['flex-direction', 'column']]);
    $s('flex-col-reverse', [['flex-direction', 'column-reverse']]);

    $s('flex-wrap', [['flex-wrap', 'wrap']]);
    $s('flex-nowrap', [['flex-wrap', 'nowrap']]);
    $s('flex-wrap-reverse', [['flex-wrap', 'wrap-reverse']]);

    $s('place-content-center', [['place-content', 'center']]);
    $s('place-content-start', [['place-content', 'start']]);
    $s('place-content-end', [['place-content', 'end']]);
    $s('place-content-center-safe', [['place-content', 'safe center']]);
    $s('place-content-end-safe', [['place-content', 'safe end']]);
    $s('place-content-between', [['place-content', 'space-between']]);
    $s('place-content-around', [['place-content', 'space-around']]);
    $s('place-content-evenly', [['place-content', 'space-evenly']]);
    $s('place-content-baseline', [['place-content', 'baseline']]);
    $s('place-content-stretch', [['place-content', 'stretch']]);

    $s('place-items-center', [['place-items', 'center']]);
    $s('place-items-start', [['place-items', 'start']]);
    $s('place-items-end', [['place-items', 'end']]);
    $s('place-items-center-safe', [['place-items', 'safe center']]);
    $s('place-items-end-safe', [['place-items', 'safe end']]);
    $s('place-items-baseline', [['place-items', 'baseline']]);
    $s('place-items-stretch', [['place-items', 'stretch']]);

    $s('content-normal', [['align-content', 'normal']]);
    $s('content-center', [['align-content', 'center']]);
    $s('content-start', [['align-content', 'flex-start']]);
    $s('content-end', [['align-content', 'flex-end']]);
    $s('content-center-safe', [['align-content', 'safe center']]);
    $s('content-end-safe', [['align-content', 'safe flex-end']]);
    $s('content-between', [['align-content', 'space-between']]);
    $s('content-around', [['align-content', 'space-around']]);
    $s('content-evenly', [['align-content', 'space-evenly']]);
    $s('content-baseline', [['align-content', 'baseline']]);
    $s('content-stretch', [['align-content', 'stretch']]);

    $s('items-center', [['align-items', 'center']]);
    $s('items-start', [['align-items', 'flex-start']]);
    $s('items-end', [['align-items', 'flex-end']]);
    $s('items-center-safe', [['align-items', 'safe center']]);
    $s('items-end-safe', [['align-items', 'safe flex-end']]);
    $s('items-baseline', [['align-items', 'baseline']]);
    $s('items-baseline-last', [['align-items', 'last baseline']]);
    $s('items-stretch', [['align-items', 'stretch']]);

    $s('justify-normal', [['justify-content', 'normal']]);
    $s('justify-center', [['justify-content', 'center']]);
    $s('justify-start', [['justify-content', 'flex-start']]);
    $s('justify-end', [['justify-content', 'flex-end']]);
    $s('justify-center-safe', [['justify-content', 'safe center']]);
    $s('justify-end-safe', [['justify-content', 'safe flex-end']]);
    $s('justify-between', [['justify-content', 'space-between']]);
    $s('justify-around', [['justify-content', 'space-around']]);
    $s('justify-evenly', [['justify-content', 'space-evenly']]);
    $s('justify-baseline', [['justify-content', 'baseline']]);
    $s('justify-stretch', [['justify-content', 'stretch']]);

    $s('justify-items-normal', [['justify-items', 'normal']]);
    $s('justify-items-center', [['justify-items', 'center']]);
    $s('justify-items-start', [['justify-items', 'start']]);
    $s('justify-items-end', [['justify-items', 'end']]);
    $s('justify-items-center-safe', [['justify-items', 'safe center']]);
    $s('justify-items-end-safe', [['justify-items', 'safe end']]);
    $s('justify-items-stretch', [['justify-items', 'stretch']]);


    $b->spacingUtility('gap', ['--gap', '--spacing'], static function ($value) {
        return [new Declaration('gap', $value)];
    });

    $b->spacingUtility('gap-x', ['--gap', '--spacing'], static function ($value) {
        return [new Declaration('column-gap', $value)];
    });

    $b->spacingUtility('gap-y', ['--gap', '--spacing'], static function ($value) {
        return [new Declaration('row-gap', $value)];
    });


    $isZeroSpacing = static function (string $value): bool {
        if ($value === '--spacing(0)' || $value === '--spacing(-0)') {
            return true;
        }

        $parsed = Dimensions::get($value);

        return $parsed !== null && $parsed[0] == 0.0 && ($parsed[1] === null || InferDataType::isLength($value));
    };

    $b->spacingUtility(
        'space-x',
        ['--space', '--spacing'],
        static function ($value) use ($isZeroSpacing) {
            $zero = $isZeroSpacing($value);

            return [
                new AtRoot([UtilityHelpers::property('--tw-space-x-reverse', '0')]),

                new StyleRule(':where(& > :not(:last-child))', [
                    new Declaration('--tw-sort', 'row-gap'),
                    new Declaration('--tw-space-x-reverse', '0'),
                    new Declaration('margin-inline-start', $zero ? '0' : 'calc(' . $value . ' * var(--tw-space-x-reverse))'),
                    new Declaration('margin-inline-end', $zero ? '0' : 'calc(' . $value . ' * calc(1 - var(--tw-space-x-reverse)))'),
                ]),
            ];
        },
        ['supportsNegative' => true]
    );


    $b->spacingUtility(
        'space-y',
        ['--space', '--spacing'],
        static function ($value) use ($isZeroSpacing) {
            $zero = $isZeroSpacing($value);

            return [
                new AtRoot([UtilityHelpers::property('--tw-space-y-reverse', '0')]),
                new StyleRule(':where(& > :not(:last-child))', [
                    new Declaration('--tw-sort', 'column-gap'),
                    new Declaration('--tw-space-y-reverse', '0'),
                    new Declaration('margin-block-start', $zero ? '0' : 'calc(' . $value . ' * var(--tw-space-y-reverse))'),
                    new Declaration('margin-block-end', $zero ? '0' : 'calc(' . $value . ' * calc(1 - var(--tw-space-y-reverse)))'),
                ]),
            ];
        },
        ['supportsNegative' => true]
    );


    $s('space-x-reverse', [
        static function () {
            return new AtRoot([UtilityHelpers::property('--tw-space-x-reverse', '0')]);
        },
        static function () {
            return new StyleRule(':where(& > :not(:last-child))', [
                new Declaration('--tw-sort', 'row-gap'),
                new Declaration('--tw-space-x-reverse', '1'),
            ]);
        },
    ]);


    $s('space-y-reverse', [
        static function () {
            return new AtRoot([UtilityHelpers::property('--tw-space-y-reverse', '0')]);
        },
        static function () {
            return new StyleRule(':where(& > :not(:last-child))', [
                new Declaration('--tw-sort', 'column-gap'),
                new Declaration('--tw-space-y-reverse', '1'),
            ]);
        },
    ]);

    $s('accent-auto', [['accent-color', 'auto']]);

    $b->colorUtility('accent', [
        'themeKeys' => ['--accent-color', '--color'],
        'handle' => static function ($value) {
            return [new Declaration('accent-color', $value)];
        },
    ]);


    $b->colorUtility('caret', [
        'themeKeys' => ['--caret-color', '--color'],
        'handle' => static function ($value) {
            return [new Declaration('caret-color', $value)];
        },
    ]);


    $b->colorUtility('divide', [
        'themeKeys' => ['--divide-color', '--border-color', '--color'],
        'handle' => static function ($value) {
            return [
                new StyleRule(':where(& > :not(:last-child))', [
                    new Declaration('--tw-sort', 'divide-color'),
                    new Declaration('border-color', $value),
                ]),
            ];
        },
    ]);

    $s('place-self-auto', [['place-self', 'auto']]);
    $s('place-self-start', [['place-self', 'start']]);
    $s('place-self-end', [['place-self', 'end']]);
    $s('place-self-center', [['place-self', 'center']]);
    $s('place-self-end-safe', [['place-self', 'safe end']]);
    $s('place-self-center-safe', [['place-self', 'safe center']]);
    $s('place-self-stretch', [['place-self', 'stretch']]);

    $s('self-auto', [['align-self', 'auto']]);
    $s('self-start', [['align-self', 'flex-start']]);
    $s('self-end', [['align-self', 'flex-end']]);
    $s('self-center', [['align-self', 'center']]);
    $s('self-end-safe', [['align-self', 'safe flex-end']]);
    $s('self-center-safe', [['align-self', 'safe center']]);
    $s('self-stretch', [['align-self', 'stretch']]);
    $s('self-baseline', [['align-self', 'baseline']]);
    $s('self-baseline-last', [['align-self', 'last baseline']]);

    $s('justify-self-auto', [['justify-self', 'auto']]);
    $s('justify-self-start', [['justify-self', 'flex-start']]);
    $s('justify-self-end', [['justify-self', 'flex-end']]);
    $s('justify-self-center', [['justify-self', 'center']]);
    $s('justify-self-end-safe', [['justify-self', 'safe flex-end']]);
    $s('justify-self-center-safe', [['justify-self', 'safe center']]);
    $s('justify-self-stretch', [['justify-self', 'stretch']]);


    foreach (['auto', 'hidden', 'clip', 'visible', 'scroll'] as $value) {
        $s("overflow-{$value}", [['overflow', $value]]);
        $s("overflow-x-{$value}", [['overflow-x', $value]]);
        $s("overflow-y-{$value}", [['overflow-y', $value]]);
    }


    foreach (['auto', 'contain', 'none'] as $value) {
        $s("overscroll-{$value}", [['overscroll-behavior', $value]]);
        $s("overscroll-x-{$value}", [['overscroll-behavior-x', $value]]);
        $s("overscroll-y-{$value}", [['overscroll-behavior-y', $value]]);
    }

    $s('scroll-auto', [['scroll-behavior', 'auto']]);
    $s('scroll-smooth', [['scroll-behavior', 'smooth']]);

    $s('scrollbar-auto', [['scrollbar-width', 'auto']]);
    $s('scrollbar-thin', [['scrollbar-width', 'thin']]);
    $s('scrollbar-none', [['scrollbar-width', 'none']]);

    {
        $scrollbarColorProperties = static function (): AtRoot {
            return new AtRoot([
                UtilityHelpers::property('--tw-scrollbar-thumb', '#0000', '<color>'),
                UtilityHelpers::property('--tw-scrollbar-track', '#0000', '<color>'),
            ]);
        };

        $b->colorUtility('scrollbar-thumb', [
            'themeKeys' => ['--color'],
            'handle' => static function ($value) use ($scrollbarColorProperties) {
                return [
                    $scrollbarColorProperties(),
                    new Declaration('--tw-scrollbar-thumb', $value),
                    new Declaration('scrollbar-color', 'var(--tw-scrollbar-thumb) var(--tw-scrollbar-track)'),
                ];
            },
        ]);

        $b->colorUtility('scrollbar-track', [
            'themeKeys' => ['--color'],
            'handle' => static function ($value) use ($scrollbarColorProperties) {
                return [
                    $scrollbarColorProperties(),
                    new Declaration('--tw-scrollbar-track', $value),
                    new Declaration('scrollbar-color', 'var(--tw-scrollbar-thumb) var(--tw-scrollbar-track)'),
                ];
            },
        ]);
    }

    $s('scrollbar-gutter-auto', [['scrollbar-gutter', 'auto']]);
    $s('scrollbar-gutter-stable', [['scrollbar-gutter', 'stable']]);
    $s('scrollbar-gutter-both', [['scrollbar-gutter', 'stable both-edges']]);

    $s('truncate', [
        ['overflow', 'hidden'],
        ['text-overflow', 'ellipsis'],
        ['white-space', 'nowrap'],
    ]);

    $s('text-ellipsis', [['text-overflow', 'ellipsis']]);
    $s('text-clip', [['text-overflow', 'clip']]);

    $s('hyphens-none', [
        ['-webkit-hyphens', 'none'],
        ['hyphens', 'none'],
    ]);
    $s('hyphens-manual', [
        ['-webkit-hyphens', 'manual'],
        ['hyphens', 'manual'],
    ]);
    $s('hyphens-auto', [
        ['-webkit-hyphens', 'auto'],
        ['hyphens', 'auto'],
    ]);

    $s('whitespace-normal', [['white-space', 'normal']]);
    $s('whitespace-nowrap', [['white-space', 'nowrap']]);
    $s('whitespace-pre', [['white-space', 'pre']]);
    $s('whitespace-pre-line', [['white-space', 'pre-line']]);
    $s('whitespace-pre-wrap', [['white-space', 'pre-wrap']]);
    $s('whitespace-break-spaces', [['white-space', 'break-spaces']]);

    $b->functionalUtility('tab', [
        'handleBareValue' => static function (UtilityValue $v): ?string {
            if (!InferDataType::isPositiveInteger($v->value)) {
                return null;
            }
            return $v->value;
        },
        'handle' => static function ($value) {
            return [new Declaration('tab-size', $value)];
        },
    ]);

    $b->suggest('tab', static function (): array {
        return [['values' => ['2', '4', '8']]];
    });

    $s('text-wrap', [['text-wrap', 'wrap']]);
    $s('text-nowrap', [['text-wrap', 'nowrap']]);
    $s('text-balance', [['text-wrap', 'balance']]);
    $s('text-pretty', [['text-wrap', 'pretty']]);
    $s('break-normal', [
        ['overflow-wrap', 'normal'],
        ['word-break', 'normal'],
    ]);
    $s('break-all', [['word-break', 'break-all']]);
    $s('break-keep', [['word-break', 'keep-all']]);

    $s('wrap-anywhere', [['overflow-wrap', 'anywhere']]);
    $s('wrap-break-word', [['overflow-wrap', 'break-word']]);
    $s('wrap-normal', [['overflow-wrap', 'normal']]);


    {
        // border-radius
        foreach ([
            ['rounded', ['border-radius']],
            ['rounded-s', ['border-start-start-radius', 'border-end-start-radius']],
            ['rounded-e', ['border-start-end-radius', 'border-end-end-radius']],
            ['rounded-t', ['border-top-left-radius', 'border-top-right-radius']],
            ['rounded-r', ['border-top-right-radius', 'border-bottom-right-radius']],
            ['rounded-b', ['border-bottom-right-radius', 'border-bottom-left-radius']],
            ['rounded-l', ['border-top-left-radius', 'border-bottom-left-radius']],
            ['rounded-ss', ['border-start-start-radius']],
            ['rounded-se', ['border-start-end-radius']],
            ['rounded-ee', ['border-end-end-radius']],
            ['rounded-es', ['border-end-start-radius']],
            ['rounded-tl', ['border-top-left-radius']],
            ['rounded-tr', ['border-top-right-radius']],
            ['rounded-br', ['border-bottom-right-radius']],
            ['rounded-bl', ['border-bottom-left-radius']],
        ] as [$root, $properties]) {
            $b->functionalUtility($root, [
                'themeKeys' => ['--radius'],
                'handle' => static function ($value) use ($properties) {
                    return array_map(static function ($property) use ($value) {
                        return new Declaration($property, $value);
                    }, $properties);
                },
                'staticValues' => [
                    'none' => array_map(static function ($property) {
                        return new Declaration($property, '0');
                    }, $properties),
                    'full' => array_map(static function ($property) {
                        return new Declaration($property, 'calc(infinity * 1px)');
                    }, $properties),
                ],
            ]);
        }
    }

    $s('border-solid', [
        ['--tw-border-style', 'solid'],
        ['border-style', 'solid'],
    ]);
    $s('border-dashed', [
        ['--tw-border-style', 'dashed'],
        ['border-style', 'dashed'],
    ]);
    $s('border-dotted', [
        ['--tw-border-style', 'dotted'],
        ['border-style', 'dotted'],
    ]);
    $s('border-double', [
        ['--tw-border-style', 'double'],
        ['border-style', 'double'],
    ]);
    $s('border-hidden', [
        ['--tw-border-style', 'hidden'],
        ['border-style', 'hidden'],
    ]);
    $s('border-none', [
        ['--tw-border-style', 'none'],
        ['border-style', 'none'],
    ]);


    {
        // border-* (color)
        $borderProperties = static function (): AtRoot {
            return new AtRoot([UtilityHelpers::property('--tw-border-style', 'solid')]);
        };

        /**
         * @param array{width:callable(string):?array,color:callable(string):?array} $desc
         */
        $borderSideUtility = static function (string $classRoot, array $desc) use ($b, $theme, $utilities, $borderProperties): void {
            $utilities->functional($classRoot, static function (Candidate $candidate) use ($desc, $theme, $borderProperties) {
                if ($candidate->value === null) {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->get(['--default-border-width']) ?? '1px';
                    $decls = ($desc['width'])($value);
                    if ($decls === null) {
                        return null;
                    }
                    return array_merge([$borderProperties()], $decls);
                }

                if ($candidate->value->kind === 'arbitrary') {
                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'line-width', 'length']);

                    switch ($type) {
                        case 'line-width':
                        case 'length':
                            if ($candidate->modifier !== null) {
                                return null;
                            }
                            $decls = ($desc['width'])($value);
                            if ($decls === null) {
                                return null;
                            }
                            return array_merge([$borderProperties()], $decls);
                        default:
                            $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                            if ($value === null) {
                                return null;
                            }

                            return ($desc['color'])($value);
                    }
                }

                // `border-color` property
                {
                    $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--border-color', '--color']);
                    if ($value !== null && $value !== '') {
                        return ($desc['color'])($value);
                    }
                }

                // `border-width` property
                {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $theme->resolve($candidate->value->value, ['--border-width']);
                    if ($value !== null && $value !== '') {
                        $decls = ($desc['width'])($value);
                        if ($decls === null) {
                            return null;
                        }
                        return array_merge([$borderProperties()], $decls);
                    }

                    if (InferDataType::isPositiveInteger($candidate->value->value)) {
                        $decls = ($desc['width'])($candidate->value->value . 'px');
                        if ($decls === null) {
                            return null;
                        }
                        return array_merge([$borderProperties()], $decls);
                    }
                }

                return null;
            });

            $b->suggest($classRoot, static function (): array {
                $modifiers = [];
                for ($index = 0; $index < 21; $index++) {
                    $modifiers[] = (string) ($index * 5);
                }
                return [
                    [
                        'values' => ['current', 'inherit', 'transparent'],
                        'modifierThemeKeys' => ['--opacity'],
                        'valueThemeKeys' => ['--border-color', '--color'],
                        'modifiers' => $modifiers,
                        'hasDefaultValue' => true,
                    ],
                    [
                        'values' => ['0', '2', '4', '8'],
                        'valueThemeKeys' => ['--border-width'],
                    ],
                ];
            });
        };

        foreach ([
            ['border', 'border'],
            ['border-x', 'border-inline'],
            ['border-y', 'border-block'],
            ['border-s', 'border-inline-start'],
            ['border-e', 'border-inline-end'],
            ['border-bs', 'border-block-start'],
            ['border-be', 'border-block-end'],
            ['border-t', 'border-top'],
            ['border-r', 'border-right'],
            ['border-b', 'border-bottom'],
            ['border-l', 'border-left'],
        ] as [$root, $prefix]) {
            $borderSideUtility($root, [
                'width' => static function ($value) use ($prefix) {
                    return [
                        new Declaration($prefix . '-style', 'var(--tw-border-style)'),
                        new Declaration($prefix . '-width', $value),
                    ];
                },
                'color' => static function ($value) use ($prefix) {
                    return [new Declaration($prefix . '-color', $value)];
                },
            ]);
        }

        foreach (['x', 'y'] as $axis) {
            // divide-x / divide-y
            $b->functionalUtility('divide-' . $axis, [
                'defaultValue' => $theme->get(['--default-border-width']) ?? '1px',
                'themeKeys' => ['--divide-width', '--border-width'],
                'handleBareValue' => static function (UtilityValue $v): ?string {
                    if (!InferDataType::isPositiveInteger($v->value)) {
                        return null;
                    }
                    return $v->value . 'px';
                },
                'handle' => static function ($value) use ($axis, $borderProperties) {
                    if ($axis === 'x') {
                        return [
                            new AtRoot([UtilityHelpers::property('--tw-divide-x-reverse', '0')]),

                            new StyleRule(':where(& > :not(:last-child))', [
                                new Declaration('--tw-sort', 'divide-x-width'),
                                $borderProperties(),
                                new Declaration('--tw-divide-x-reverse', '0'),
                                new Declaration('border-inline-style', 'var(--tw-border-style)'),
                                new Declaration('border-inline-start-width', 'calc(' . $value . ' * var(--tw-divide-x-reverse))'),
                                new Declaration('border-inline-end-width', 'calc(' . $value . ' * calc(1 - var(--tw-divide-x-reverse)))'),
                            ]),
                        ];
                    }
                    return [
                        new AtRoot([UtilityHelpers::property('--tw-divide-y-reverse', '0')]),

                        new StyleRule(':where(& > :not(:last-child))', [
                            new Declaration('--tw-sort', 'divide-y-width'),
                            $borderProperties(),
                            new Declaration('--tw-divide-y-reverse', '0'),
                            new Declaration('border-bottom-style', 'var(--tw-border-style)'),
                            new Declaration('border-top-style', 'var(--tw-border-style)'),
                            new Declaration('border-top-width', 'calc(' . $value . ' * var(--tw-divide-y-reverse))'),
                            new Declaration('border-bottom-width', 'calc(' . $value . ' * calc(1 - var(--tw-divide-y-reverse)))'),
                        ]),
                    ];
                },
            ]);
        }

        $b->suggest('divide-x', static function (): array {
            return [[
                'values' => ['0', '2', '4', '8'],
                'valueThemeKeys' => ['--divide-width', '--border-width'],
                'hasDefaultValue' => true,
            ]];
        });

        $b->suggest('divide-y', static function (): array {
            return [[
                'values' => ['0', '2', '4', '8'],
                'valueThemeKeys' => ['--divide-width', '--border-width'],
                'hasDefaultValue' => true,
            ]];
        });

        $s('divide-x-reverse', [
            static function () {
                return new AtRoot([UtilityHelpers::property('--tw-divide-x-reverse', '0')]);
            },
            static function () {
                return new StyleRule(':where(& > :not(:last-child))', [new Declaration('--tw-divide-x-reverse', '1')]);
            },
        ]);

        $s('divide-y-reverse', [
            static function () {
                return new AtRoot([UtilityHelpers::property('--tw-divide-y-reverse', '0')]);
            },
            static function () {
                return new StyleRule(':where(& > :not(:last-child))', [new Declaration('--tw-divide-y-reverse', '1')]);
            },
        ]);

        foreach (['solid', 'dashed', 'dotted', 'double', 'none'] as $value) {
            $s("divide-{$value}", [
                static function () use ($value) {
                    return new StyleRule(':where(& > :not(:last-child))', [
                        new Declaration('--tw-sort', 'divide-style'),
                        new Declaration('--tw-border-style', $value),
                        new Declaration('border-style', $value),
                    ]);
                },
            ]);
        }
    }

    $s('bg-auto', [['background-size', 'auto']]);
    $s('bg-cover', [['background-size', 'cover']]);
    $s('bg-contain', [['background-size', 'contain']]);

    $b->functionalUtility('bg-size', [
        'handle' => static function ($value) {
            if ($value === null || $value === '') {
                return null;
            }
            return [new Declaration('background-size', $value)];
        },
    ]);

    $s('bg-fixed', [['background-attachment', 'fixed']]);
    $s('bg-local', [['background-attachment', 'local']]);
    $s('bg-scroll', [['background-attachment', 'scroll']]);

    $s('bg-top', [['background-position', 'top']]);
    $s('bg-top-left', [['background-position', 'left top']]);
    $s('bg-top-right', [['background-position', 'right top']]);
    $s('bg-bottom', [['background-position', 'bottom']]);
    $s('bg-bottom-left', [['background-position', 'left bottom']]);
    $s('bg-bottom-right', [['background-position', 'right bottom']]);
    $s('bg-left', [['background-position', 'left']]);
    $s('bg-right', [['background-position', 'right']]);
    $s('bg-center', [['background-position', 'center']]);

    $b->functionalUtility('bg-position', [
        'handle' => static function ($value) {
            if ($value === null || $value === '') {
                return null;
            }
            return [new Declaration('background-position', $value)];
        },
    ]);

    $s('bg-repeat', [['background-repeat', 'repeat']]);
    $s('bg-no-repeat', [['background-repeat', 'no-repeat']]);
    $s('bg-repeat-x', [['background-repeat', 'repeat-x']]);
    $s('bg-repeat-y', [['background-repeat', 'repeat-y']]);
    $s('bg-repeat-round', [['background-repeat', 'round']]);
    $s('bg-repeat-space', [['background-repeat', 'space']]);

    $s('bg-none', [['background-image', 'none']]);


    {
        $suggestedModifiers = [
            'oklab',
            'oklch',
            'srgb',
            'hsl',
            'longer',
            'shorter',
            'increasing',
            'decreasing',
        ];

        $linearGradientDirections = [
            'to-t' => 'to top',
            'to-tr' => 'to top right',
            'to-r' => 'to right',
            'to-br' => 'to bottom right',
            'to-b' => 'to bottom',
            'to-bl' => 'to bottom left',
            'to-l' => 'to left',
            'to-tl' => 'to top left',
        ];

        $resolveInterpolationModifier = static function (?CandidateModifier $modifier): string {
            $interpolationMethod = 'in oklab';

            if ($modifier !== null && $modifier->kind === 'named') {
                switch ($modifier->value) {
                    case 'longer':
                    case 'shorter':
                    case 'increasing':
                    case 'decreasing':
                        $interpolationMethod = 'in oklch ' . $modifier->value . ' hue';
                        break;
                    default:
                        $interpolationMethod = 'in ' . $modifier->value;
                }
            } elseif ($modifier !== null && $modifier->kind === 'arbitrary') {
                $interpolationMethod = $modifier->value;
            }

            return $interpolationMethod;
        };

        $handleBgLinear = static function (bool $negative) use ($linearGradientDirections, $resolveInterpolationModifier): callable {
            return static function (Candidate $candidate) use ($negative, $linearGradientDirections, $resolveInterpolationModifier) {
                if ($candidate->value === null) {
                    return null;
                }

                if ($candidate->value->kind === 'arbitrary') {
                    if ($candidate->modifier !== null) {
                        return null;
                    }

                    $value = $candidate->value->value;
                    $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['angle']);

                    switch ($type) {
                        case 'angle':
                            $value = $negative ? 'calc(' . $value . ' * -1)' : $value;

                            return [
                                new Declaration('--tw-gradient-position', $value),
                                new Declaration('background-image', 'linear-gradient(var(--tw-gradient-stops,' . $value . '))'),
                            ];
                        default:
                            if ($negative) {
                                return null;
                            }

                            return [
                                new Declaration('--tw-gradient-position', $value),
                                new Declaration('background-image', 'linear-gradient(var(--tw-gradient-stops,' . $value . '))'),
                            ];
                    }
                }

                $value = $candidate->value->value;

                if (!$negative && isset($linearGradientDirections[$value])) {
                    $value = $linearGradientDirections[$value];
                } elseif (InferDataType::isPositiveInteger($value)) {
                    $value = $negative ? 'calc(' . $value . 'deg * -1)' : $value . 'deg';
                } else {
                    return null;
                }

                $interpolationMethod = $resolveInterpolationModifier($candidate->modifier);

                return [
                    new Declaration('--tw-gradient-position', $value),
                    AstUtil::rule('@supports (background-image: linear-gradient(in lab, red, red))', [
                        new Declaration('--tw-gradient-position', $value . ' ' . $interpolationMethod),
                    ]),
                    new Declaration('background-image', 'linear-gradient(var(--tw-gradient-stops))'),
                ];
            };
        };

        $utilities->functional('-bg-linear', $handleBgLinear(true));
        $utilities->functional('bg-linear', $handleBgLinear(false));

        $b->suggest('bg-linear', static function () use ($linearGradientDirections, $suggestedModifiers): array {
            return [
                [
                    'values' => array_keys($linearGradientDirections),
                    'modifiers' => $suggestedModifiers,
                ],
                [
                    'values' => ['0', '30', '60', '90', '120', '150', '180', '210', '240', '270', '300', '330'],
                    'supportsNegative' => true,
                    'modifiers' => $suggestedModifiers,
                ],
            ];
        });

        $handleBgConic = static function (bool $negative) use ($resolveInterpolationModifier): callable {
            return static function (Candidate $candidate) use ($negative, $resolveInterpolationModifier) {
                if ($candidate->value !== null && $candidate->value->kind === 'arbitrary') {
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    $value = $candidate->value->value;
                    return [
                        new Declaration('--tw-gradient-position', $value),
                        new Declaration('background-image', 'conic-gradient(var(--tw-gradient-stops,' . $value . '))'),
                    ];
                }

                $interpolationMethod = $resolveInterpolationModifier($candidate->modifier);

                if ($candidate->value === null) {
                    return [
                        new Declaration('--tw-gradient-position', $interpolationMethod),
                        new Declaration('background-image', 'conic-gradient(var(--tw-gradient-stops))'),
                    ];
                }

                $value = $candidate->value->value;

                if (!InferDataType::isPositiveInteger($value)) {
                    return null;
                }

                $value = $negative ? 'calc(' . $value . 'deg * -1)' : $value . 'deg';

                return [
                    new Declaration('--tw-gradient-position', 'from ' . $value . ' ' . $interpolationMethod),
                    new Declaration('background-image', 'conic-gradient(var(--tw-gradient-stops))'),
                ];
            };
        };

        $utilities->functional('-bg-conic', $handleBgConic(true));
        $utilities->functional('bg-conic', $handleBgConic(false));

        $b->suggest('bg-conic', static function () use ($suggestedModifiers): array {
            return [
                [
                    'hasDefaultValue' => true,
                    'modifiers' => $suggestedModifiers,
                ],
                [
                    'values' => ['0', '30', '60', '90', '120', '150', '180', '210', '240', '270', '300', '330'],
                    'supportsNegative' => true,
                    'modifiers' => $suggestedModifiers,
                ],
            ];
        });

        $utilities->functional('bg-radial', static function (Candidate $candidate) use ($resolveInterpolationModifier) {
            if ($candidate->value === null) {
                $interpolationMethod = $resolveInterpolationModifier($candidate->modifier);
                return [
                    new Declaration('--tw-gradient-position', $interpolationMethod),
                    new Declaration('background-image', 'radial-gradient(var(--tw-gradient-stops))'),
                ];
            }

            if ($candidate->value->kind === 'arbitrary') {
                if ($candidate->modifier !== null) {
                    return null;
                }
                $value = $candidate->value->value;
                return [
                    new Declaration('--tw-gradient-position', $value),
                    new Declaration('background-image', 'radial-gradient(var(--tw-gradient-stops,' . $value . '))'),
                ];
            }

            return null;
        });

        $b->suggest('bg-radial', static function () use ($suggestedModifiers): array {
            return [[
                'hasDefaultValue' => true,
                'modifiers' => $suggestedModifiers,
            ]];
        });
    }


    $utilities->functional('bg', static function (Candidate $candidate) use ($theme) {
        if ($candidate->value === null) {
            return null;
        }

        // Arbitrary values
        if ($candidate->value->kind === 'arbitrary') {
            $value = $candidate->value->value;
            $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, [
                'image',
                'color',
                'percentage',
                'position',
                'bg-size',
                'length',
                'url',
            ]);

            switch ($type) {
                case 'percentage':
                case 'position':
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [new Declaration('background-position', $value)];
                case 'bg-size':
                case 'length':
                case 'size':
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [new Declaration('background-size', $value)];
                case 'image':
                case 'url':
                    if ($candidate->modifier !== null) {
                        return null;
                    }
                    return [new Declaration('background-image', $value)];
                default:
                    $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                    if ($value === null) {
                        return null;
                    }

                    return [new Declaration('background-color', $value)];
            }
        }

        // `background-color` property
        {
            $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--background-color', '--color']);
            if ($value !== null && $value !== '') {
                return [new Declaration('background-color', $value)];
            }
        }

        // `background-image` property
        {
            if ($candidate->modifier !== null) {
                return null;
            }
            $value = $theme->resolve($candidate->value->value, ['--background-image']);
            if ($value !== null && $value !== '') {
                return [new Declaration('background-image', $value)];
            }
        }

        return null;
    });


    $b->suggest('bg', static function (): array {
        $modifiers = [];
        for ($index = 0; $index < 21; $index++) {
            $modifiers[] = (string) ($index * 5);
        }
        return [
            [
                'values' => ['current', 'inherit', 'transparent'],
                'modifierThemeKeys' => ['--opacity'],
                'valueThemeKeys' => ['--background-color', '--color'],
                'modifiers' => $modifiers,
            ],
            [
                'values' => [],
                'valueThemeKeys' => ['--background-image'],
            ],
        ];
    });


    $gradientStopProperties = static function (): AtRoot {
        return new AtRoot([
            UtilityHelpers::property('--tw-gradient-position'),
            UtilityHelpers::property('--tw-gradient-from', '#0000', '<color>'),
            UtilityHelpers::property('--tw-gradient-via', '#0000', '<color>'),
            UtilityHelpers::property('--tw-gradient-to', '#0000', '<color>'),
            UtilityHelpers::property('--tw-gradient-stops'),
            UtilityHelpers::property('--tw-gradient-via-stops'),
            UtilityHelpers::property('--tw-gradient-from-position', '0%', '<length-percentage>'),
            UtilityHelpers::property('--tw-gradient-via-position', '50%', '<length-percentage>'),
            UtilityHelpers::property('--tw-gradient-to-position', '100%', '<length-percentage>'),
        ]);
    };

    /**
     * @param array{color:callable(string):?array,position:callable(string):?array} $desc
     */
    $gradientStopUtility = static function (string $classRoot, array $desc) use ($b, $theme, $utilities): void {
        $utilities->functional($classRoot, static function (Candidate $candidate) use ($desc, $theme) {
            if ($candidate->value === null) {
                return null;
            }

            // Arbitrary values
            if ($candidate->value->kind === 'arbitrary') {
                $value = $candidate->value->value;
                $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['color', 'length', 'percentage']);

                switch ($type) {
                    case 'length':
                    case 'percentage':
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        return ($desc['position'])($value);
                    default:
                        $value = UtilityHelpers::asColor($value, $candidate->modifier, $theme);
                        if ($value === null) {
                            return null;
                        }

                        return ($desc['color'])($value);
                }
            }

            // Known values: Color Stops
            {
                $value = UtilityHelpers::resolveThemeColor($candidate, $theme, ['--background-color', '--color']);
                if ($value !== null && $value !== '') {
                    return ($desc['color'])($value);
                }
            }

            // Known values: Positions
            {
                if ($candidate->modifier !== null) {
                    return null;
                }
                $value = $theme->resolve($candidate->value->value, ['--gradient-color-stop-positions']);
                if ($value !== null && $value !== '') {
                    return ($desc['position'])($value);
                } elseif (
                    substr($candidate->value->value, -1) === '%' &&
                    InferDataType::isPositiveInteger(substr($candidate->value->value, 0, -1))
                ) {
                    return ($desc['position'])($candidate->value->value);
                }
            }

            return null;
        });

        $b->suggest($classRoot, static function (): array {
            $modifiers = [];
            $positions = [];
            for ($index = 0; $index < 21; $index++) {
                $modifiers[] = (string) ($index * 5);
                $positions[] = ($index * 5) . '%';
            }
            return [
                [
                    'values' => ['current', 'inherit', 'transparent'],
                    'modifierThemeKeys' => ['--opacity'],
                    'valueThemeKeys' => ['--background-color', '--color'],
                    'modifiers' => $modifiers,
                ],
                [
                    'values' => $positions,
                    'valueThemeKeys' => ['--gradient-color-stop-positions'],
                ],
            ];
        });
    };

    $gradientStopUtility('from', [
        'color' => static function ($value) use ($gradientStopProperties) {
            return [
                $gradientStopProperties(),
                new Declaration('--tw-sort', '--tw-gradient-from'),
                new Declaration('--tw-gradient-from', $value),
                new Declaration(
                    '--tw-gradient-stops',
                    'var(--tw-gradient-via-stops, var(--tw-gradient-position), var(--tw-gradient-from) var(--tw-gradient-from-position), var(--tw-gradient-to) var(--tw-gradient-to-position))'
                ),
            ];
        },
        'position' => static function ($value) use ($gradientStopProperties) {
            return [$gradientStopProperties(), new Declaration('--tw-gradient-from-position', $value)];
        },
    ]);
    $s('via-none', [['--tw-gradient-via-stops', 'initial']]);
    $gradientStopUtility('via', [
        'color' => static function ($value) use ($gradientStopProperties) {
            return [
                $gradientStopProperties(),
                new Declaration('--tw-sort', '--tw-gradient-via'),
                new Declaration('--tw-gradient-via', $value),
                new Declaration(
                    '--tw-gradient-via-stops',
                    'var(--tw-gradient-position), var(--tw-gradient-from) var(--tw-gradient-from-position), var(--tw-gradient-via) var(--tw-gradient-via-position), var(--tw-gradient-to) var(--tw-gradient-to-position)'
                ),
                new Declaration('--tw-gradient-stops', 'var(--tw-gradient-via-stops)'),
            ];
        },
        'position' => static function ($value) use ($gradientStopProperties) {
            return [$gradientStopProperties(), new Declaration('--tw-gradient-via-position', $value)];
        },
    ]);
    $gradientStopUtility('to', [
        'color' => static function ($value) use ($gradientStopProperties) {
            return [
                $gradientStopProperties(),
                new Declaration('--tw-sort', '--tw-gradient-to'),
                new Declaration('--tw-gradient-to', $value),
                new Declaration(
                    '--tw-gradient-stops',
                    'var(--tw-gradient-via-stops, var(--tw-gradient-position), var(--tw-gradient-from) var(--tw-gradient-from-position), var(--tw-gradient-to) var(--tw-gradient-to-position))'
                ),
            ];
        },
        'position' => static function ($value) use ($gradientStopProperties) {
            return [$gradientStopProperties(), new Declaration('--tw-gradient-to-position', $value)];
        },
    ]);

    /**
     * @css `mask-image`
     */

    $s('mask-none', [['mask-image', 'none']]);


    $utilities->functional('mask', static function (Candidate $candidate) {
        if ($candidate->value === null) {
            return null;
        }
        if ($candidate->modifier !== null) {
            return null;
        }
        if ($candidate->value->kind !== 'arbitrary') {
            return null;
        }

        // Arbitrary values
        $value = $candidate->value->value;
        $type = $candidate->value->dataType ?? InferDataType::inferDataType($value, ['image', 'percentage', 'position', 'bg-size', 'length', 'url']);

        switch ($type) {
            case 'percentage':
            case 'position':
                if ($candidate->modifier !== null) {
                    return null;
                }
                return [new Declaration('mask-position', $value)];
            case 'bg-size':
            case 'length':
            case 'size':
                return [new Declaration('mask-size', $value)];
            case 'image':
            case 'url':
            default:
                return [new Declaration('mask-image', $value)];
        }
    });

    /**
     * @css `mask-composite`
     */

    $s('mask-add', [['mask-composite', 'add']]);
    $s('mask-subtract', [['mask-composite', 'subtract']]);
    $s('mask-intersect', [['mask-composite', 'intersect']]);
    $s('mask-exclude', [['mask-composite', 'exclude']]);

    /**
     * @css `mask-mode`
     *
     * Sets the "mode" of the mask given by mask-image
     */

    $s('mask-alpha', [['mask-mode', 'alpha']]);
    $s('mask-luminance', [['mask-mode', 'luminance']]);
    $s('mask-match', [['mask-mode', 'match-source']]);

    /**
     * @css `mask-type`
     *
     * Sets the "mode" of the current `<mask>` element
     * Is overridden by `mask-mode` if used
     */
    $s('mask-type-alpha', [['mask-type', 'alpha']]);
    $s('mask-type-luminance', [['mask-type', 'luminance']]);

    /**
     * @css `mask-size`
     */

    $s('mask-auto', [['mask-size', 'auto']]);
    $s('mask-cover', [['mask-size', 'cover']]);
    $s('mask-contain', [['mask-size', 'contain']]);

    $b->functionalUtility('mask-size', [
        'handle' => static function ($value) {
            if ($value === null || $value === '') {
                return null;
            }
            return [new Declaration('mask-size', $value)];
        },
    ]);

    /**
     * @css `mask-position`
     */

    $s('mask-top', [['mask-position', 'top']]);
    $s('mask-top-left', [['mask-position', 'left top']]);
    $s('mask-top-right', [['mask-position', 'right top']]);
    $s('mask-bottom', [['mask-position', 'bottom']]);
    $s('mask-bottom-left', [['mask-position', 'left bottom']]);
    $s('mask-bottom-right', [['mask-position', 'right bottom']]);
    $s('mask-left', [['mask-position', 'left']]);
    $s('mask-right', [['mask-position', 'right']]);
    $s('mask-center', [['mask-position', 'center']]);

    $b->functionalUtility('mask-position', [
        'handle' => static function ($value) {
            if ($value === null || $value === '') {
                return null;
            }
            return [new Declaration('mask-position', $value)];
        },
    ]);

    /**
     * @css `mask-repeat`
     */

    $s('mask-repeat', [['mask-repeat', 'repeat']]);
    $s('mask-no-repeat', [['mask-repeat', 'no-repeat']]);
    $s('mask-repeat-x', [['mask-repeat', 'repeat-x']]);
    $s('mask-repeat-y', [['mask-repeat', 'repeat-y']]);
    $s('mask-repeat-round', [['mask-repeat', 'round']]);
    $s('mask-repeat-space', [['mask-repeat', 'space']]);

    /**
     * @css `mask-clip`
     */

    $s('mask-clip-border', [['mask-clip', 'border-box']]);
    $s('mask-clip-padding', [['mask-clip', 'padding-box']]);
    $s('mask-clip-content', [['mask-clip', 'content-box']]);
    $s('mask-clip-fill', [['mask-clip', 'fill-box']]);
    $s('mask-clip-stroke', [['mask-clip', 'stroke-box']]);
    $s('mask-clip-view', [['mask-clip', 'view-box']]);
    $s('mask-no-clip', [['mask-clip', 'no-clip']]);

    /**
     * @css `mask-origin`
     */

    $s('mask-origin-border', [['mask-origin', 'border-box']]);
    $s('mask-origin-padding', [['mask-origin', 'padding-box']]);
    $s('mask-origin-content', [['mask-origin', 'content-box']]);
    $s('mask-origin-fill', [['mask-origin', 'fill-box']]);
    $s('mask-origin-stroke', [['mask-origin', 'stroke-box']]);
    $s('mask-origin-view', [['mask-origin', 'view-box']]);

    }
}
