<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\UserSettings;

use Hyva\AdminShell\Model\UserSettings\MergePatch;
use PHPUnit\Framework\TestCase;

class MergePatchTest extends TestCase
{
    public function testMergesObjectsAndRemovesNulls(): void
    {
        $target = ['scheme' => 'dark', 'palettes' => ['dark' => ['accent' => '#ff0000']], 'stock' => ['low' => 5]];
        $patch = ['scheme' => null, 'palettes' => ['dark' => ['canvas' => '#000000']], 'density' => 'compact'];

        self::assertSame(
            ['palettes' => ['dark' => ['accent' => '#ff0000', 'canvas' => '#000000']], 'stock' => ['low' => 5],
                'density' => 'compact'],
            MergePatch::apply($target, $patch)
        );
    }

    public function testListsAndScalarsReplace(): void
    {
        self::assertSame(['keys' => ['g', 'o']], MergePatch::apply(['keys' => ['g', 'p', 'x']], ['keys' => ['g', 'o']]));
        self::assertSame(['a' => ['b' => 1]], MergePatch::apply(['a' => 'text'], ['a' => ['b' => 1]]));
        self::assertSame(['a' => 1], MergePatch::apply(['a' => 1], []));
    }
}
