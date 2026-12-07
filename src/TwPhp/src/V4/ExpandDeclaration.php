<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Utils\Segment;

/** Port of `expand-declaration.ts`. */
final class ExpandDeclaration
{
    /** `SignatureFeatures` of canonicalize-candidates.ts */
    public const FEATURE_LOGICAL_TO_PHYSICAL = 2;

    /** @var array<string,array<int,list<array{0:string,1:int}>>>|null */
    private static $variadic = null;
    /** @var array<string,array<int,list<array{0:string,1:int}>>>|null */
    private static $variadicLogical = null;

    /** @var array<string,list<string>> The entire value is mapped to each property */
    private const LOGICAL = [
        'border-block' => ['border-bottom', 'border-top'],
        'border-block-color' => ['border-bottom-color', 'border-top-color'],
        'border-block-style' => ['border-bottom-style', 'border-top-style'],
        'border-block-width' => ['border-bottom-width', 'border-top-width'],
        'border-inline' => ['border-left', 'border-right'],
        'border-inline-color' => ['border-left-color', 'border-right-color'],
        'border-inline-style' => ['border-left-style', 'border-right-style'],
        'border-inline-width' => ['border-left-width', 'border-right-width'],
    ];

    /** @return array<int,list<array{0:string,1:int}>> */
    private static function prefixedQuad(string $prefix, string $t = 'top', string $r = 'right', string $b = 'bottom', string $l = 'left'): array
    {
        return self::bareQuad("{$prefix}-{$t}", "{$prefix}-{$r}", "{$prefix}-{$b}", "{$prefix}-{$l}");
    }

    /** @return array<int,list<array{0:string,1:int}>> */
    private static function bareQuad(string $t = 'top', string $r = 'right', string $b = 'bottom', string $l = 'left'): array
    {
        return [
            1 => [[$t, 0], [$r, 0], [$b, 0], [$l, 0]],
            2 => [[$t, 0], [$r, 1], [$b, 0], [$l, 1]],
            3 => [[$t, 0], [$r, 1], [$b, 2], [$l, 1]],
            4 => [[$t, 0], [$r, 1], [$b, 2], [$l, 3]],
        ];
    }

    /** @return array<int,list<array{0:string,1:int}>> */
    private static function pair(string $lhs, string $rhs): array
    {
        return [
            1 => [[$lhs, 0], [$rhs, 0]],
            2 => [[$lhs, 0], [$rhs, 1]],
        ];
    }

    /**
     * Expands a shorthand declaration into longhands, or returns null when there is nothing to expand (or the number
     * of arguments does not match, like `undefined` in the TS code).
     *
     * @return list<Declaration>|null
     */
    public static function expandDeclaration(Declaration $node, int $options): ?array
    {
        if (self::$variadic === null) {
            self::$variadic = [
                'inset' => self::bareQuad(),
                'margin' => self::prefixedQuad('margin'),
                'padding' => self::prefixedQuad('padding'),
                'scroll-margin' => self::prefixedQuad('scroll-margin'),
                'scroll-padding' => self::prefixedQuad('scroll-padding'),
                'border-width' => self::prefixedQuad('border', 'top-width', 'right-width', 'bottom-width', 'left-width'),
                'border-style' => self::prefixedQuad('border', 'top-style', 'right-style', 'bottom-style', 'left-style'),
                'border-color' => self::prefixedQuad('border', 'top-color', 'right-color', 'bottom-color', 'left-color'),
                'gap' => self::pair('row-gap', 'column-gap'),
                'overflow' => self::pair('overflow-x', 'overflow-y'),
                'overscroll-behavior' => self::pair('overscroll-behavior-x', 'overscroll-behavior-y'),
            ];
            self::$variadicLogical = [
                'inset-block' => self::pair('top', 'bottom'),
                'inset-inline' => self::pair('left', 'right'),
                'margin-block' => self::pair('margin-top', 'margin-bottom'),
                'margin-inline' => self::pair('margin-left', 'margin-right'),
                'padding-block' => self::pair('padding-top', 'padding-bottom'),
                'padding-inline' => self::pair('padding-left', 'padding-right'),
                'scroll-margin-block' => self::pair('scroll-margin-top', 'scroll-margin-bottom'),
                'scroll-margin-inline' => self::pair('scroll-margin-left', 'scroll-margin-right'),
                'scroll-padding-block' => self::pair('scroll-padding-top', 'scroll-padding-bottom'),
                'scroll-padding-inline' => self::pair('scroll-padding-left', 'scroll-padding-right'),
            ];
        }

        $property = $node->property;

        if ($options & self::FEATURE_LOGICAL_TO_PHYSICAL) {
            if (isset(self::$variadicLogical[$property])) {
                return self::variadic(self::$variadicLogical[$property], $node);
            }

            if (isset(self::LOGICAL[$property])) {
                $out = [];
                foreach (self::LOGICAL[$property] as $prop) {
                    $out[] = new Declaration($prop, $node->value, $node->important);
                }
                return $out;
            }
        }

        if (isset(self::$variadic[$property])) {
            return self::variadic(self::$variadic[$property], $node);
        }

        return null;
    }

    /**
     * @param array<int,list<array{0:string,1:int}>> $map
     * @return list<Declaration>|null
     */
    private static function variadic(array $map, Declaration $node): ?array
    {
        $args = Segment::segment((string) $node->value, ' ');
        if (!isset($map[count($args)])) {
            return null;
        }
        $out = [];
        foreach ($map[count($args)] as [$prop, $index]) {
            $out[] = new Declaration($prop, $args[$index], $node->important);
        }
        return $out;
    }
}
