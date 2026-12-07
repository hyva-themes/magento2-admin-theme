<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Compat;

use Hyva\TwPhp\V4\AstUtil;
use Hyva\TwPhp\V4\DesignSystem;
use Hyva\TwPhp\V4\Utils\InferDataType;
use Hyva\TwPhp\V4\Utils\Segment;

/** Port of `compat/legacy-utilities.ts`: utilities removed in v4 that stay available for compatibility. */
final class LegacyUtilities
{
    public static function registerLegacyUtilities(DesignSystem $designSystem): void
    {
        $utilities = $designSystem->utilities;
        $none = static function (): array {
            return [];
        };

        foreach ([
            ['t', 'top'],
            ['tr', 'top right'],
            ['r', 'right'],
            ['br', 'bottom right'],
            ['b', 'bottom'],
            ['bl', 'bottom left'],
            ['l', 'left'],
            ['tl', 'top left'],
        ] as [$value, $direction]) {
            $utilities->suggest('bg-gradient-to-' . $value, $none);
            $utilities->static('bg-gradient-to-' . $value, static function () use ($direction): array {
                return [
                    AstUtil::decl('--tw-gradient-position', 'to ' . $direction . ' in oklab'),
                    AstUtil::decl('background-image', 'linear-gradient(var(--tw-gradient-stops))'),
                ];
            });
        }

        // Legacy `background-position` and `object-position` utilities for compatibility with v4.0 and earlier
        foreach (['background-position' => 'bg', 'object-position' => 'object'] as $property => $prefix) {
            foreach (['left-top', 'right-top', 'left-bottom', 'right-bottom'] as $position) {
                $utilities->suggest($prefix . '-' . $position, $none);
                $utilities->static($prefix . '-' . $position, static function () use ($property, $position): array {
                    return [AstUtil::decl($property, str_replace('-', ' ', $position))];
                });
            }
        }

        $utilities->suggest('max-w-screen', $none);
        $utilities->functional('max-w-screen', static function ($candidate) use ($designSystem) {
            if ($candidate->value === null) {
                return null;
            }
            if ($candidate->value->kind === 'arbitrary') {
                return null;
            }
            $value = $designSystem->theme->resolve($candidate->value->value, ['--breakpoint']);
            if ($value === null || $value === '') {
                return null;
            }
            return [AstUtil::decl('max-width', $value)];
        });

        $utilities->suggest('overflow-ellipsis', $none);
        $utilities->static('overflow-ellipsis', static function (): array {
            return [AstUtil::decl('text-overflow', 'ellipsis')];
        });

        $utilities->suggest('decoration-slice', $none);
        $utilities->static('decoration-slice', static function (): array {
            return [
                AstUtil::decl('-webkit-box-decoration-break', 'slice'),
                AstUtil::decl('box-decoration-break', 'slice'),
            ];
        });

        $utilities->suggest('decoration-clone', $none);
        $utilities->static('decoration-clone', static function (): array {
            return [
                AstUtil::decl('-webkit-box-decoration-break', 'clone'),
                AstUtil::decl('box-decoration-break', 'clone'),
            ];
        });

        foreach (['flex-shrink', 'flex-grow'] as $name) {
            $utilities->suggest($name, $none);
            $utilities->functional($name, static function ($candidate) use ($name) {
                if ($candidate->modifier !== null) {
                    return null;
                }

                if ($candidate->value === null) {
                    return [AstUtil::decl($name, '1')];
                }

                if ($candidate->value->kind === 'arbitrary') {
                    return [AstUtil::decl($name, $candidate->value->value)];
                }

                if (InferDataType::isPositiveInteger($candidate->value->value)) {
                    return [AstUtil::decl($name, $candidate->value->value)];
                }

                return null;
            });
        }

        $utilities->suggest('order-none', $none);
        $utilities->static('order-none', static function (): array {
            return [AstUtil::decl('order', '0')];
        });

        $utilities->suggest('break-words', $none);
        $utilities->static('break-words', static function (): array {
            return [AstUtil::decl('overflow-wrap', 'break-word')];
        });

        // Legacy `start` and `end` inset utilities, replaced by `inset-s` and `inset-e`
        foreach ([['start', 'inset-inline-start'], ['end', 'inset-inline-end']] as [$name, $property]) {
            $utilities->static($name . '-auto', static function () use ($property): array {
                return [AstUtil::decl($property, 'auto')];
            });
            $utilities->static($name . '-full', static function () use ($property): array {
                return [AstUtil::decl($property, '100%')];
            });
            $utilities->static('-' . $name . '-full', static function () use ($property): array {
                return [AstUtil::decl($property, '-100%')];
            });
            $utilities->static($name . '-px', static function () use ($property): array {
                return [AstUtil::decl($property, '1px')];
            });
            $utilities->static('-' . $name . '-px', static function () use ($property): array {
                return [AstUtil::decl($property, '-1px')];
            });

            $handleInset = static function (bool $negative) use ($designSystem, $property): callable {
                return static function ($candidate) use ($designSystem, $property, $negative) {
                    if ($candidate->value === null) {
                        return null;
                    }

                    if ($candidate->value->kind === 'arbitrary') {
                        if ($candidate->modifier !== null) {
                            return null;
                        }
                        $value = $candidate->value->value;

                        return [AstUtil::decl($property, $negative ? 'calc(' . $value . ' * -1)' : $value)];
                    }

                    $value = $designSystem->theme->resolve($candidate->value->fraction ?? $candidate->value->value, ['--inset', '--spacing']);

                    // Handle fractions like `start-1/2`
                    if ($value === null && $candidate->value->fraction !== null && $candidate->value->fraction !== '') {
                        $parts = Segment::segment($candidate->value->fraction, '/');
                        if (!InferDataType::isPositiveInteger($parts[0]) || !InferDataType::isPositiveInteger($parts[1] ?? '')) {
                            return null;
                        }
                        $value = 'calc(' . $candidate->value->fraction . ' * 100%)';
                    }

                    // Handle bare spacing multiplier values like `-start-4`
                    if ($value === null && $negative) {
                        $multiplier = $designSystem->theme->resolve(null, ['--spacing']);
                        if ($multiplier !== null && $multiplier !== '' && InferDataType::isValidSpacingMultiplier($candidate->value->value)) {
                            return [AstUtil::decl($property, 'calc(' . $multiplier . ' * -' . $candidate->value->value . ')')];
                        }
                    }

                    if ($value === null) {
                        $multiplier = $designSystem->theme->resolve(null, ['--spacing']);
                        if ($multiplier !== null && $multiplier !== '' && InferDataType::isValidSpacingMultiplier($candidate->value->value)) {
                            $value = 'calc(' . $multiplier . ' * ' . $candidate->value->value . ')';
                        }
                    }

                    if ($value === null) {
                        return null;
                    }

                    return [AstUtil::decl($property, $negative ? 'calc(' . $value . ' * -1)' : $value)];
                };
            };

            $utilities->functional('-' . $name, $handleInset(true));
            $utilities->functional($name, $handleInset(false));
        }
    }
}
