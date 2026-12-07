<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\UtilityParts\Part1;
use Hyva\TwPhp\V4\UtilityParts\Part2;
use Hyva\TwPhp\V4\UtilityParts\Part3;
use Hyva\TwPhp\V4\UtilityParts\Part4;

/** `createUtilities(theme)` of utilities.ts: the built-in utilities (the body is split over the UtilityParts classes). */
final class CreateUtilities
{
    public static function createUtilities(Theme $theme): Utilities
    {
        $utilities = new Utilities();
        $builder = new UtilityBuilder($theme, $utilities);

        // registration order matters (utilities of one root are tried in order)
        Part1::register($builder);
        Part2::register($builder);
        Part3::register($builder);
        Part4::register($builder);

        return $utilities;
    }
}
