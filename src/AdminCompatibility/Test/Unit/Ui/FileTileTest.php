<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\FileTile;
use PHPUnit\Framework\TestCase;

class FileTileTest extends TestCase
{
    public function testIconFollowsTheEndOfTheFileNameInAnyCase(): void
    {
        self::assertSame('files/file-archive', FileTile::icon('koti-3d-pen-holder.ZIP'));
        self::assertSame('files/file-text', FileTile::icon('/g/u/guide.v2.pdf'));
        self::assertSame('files/file-box', FileTile::icon('model.3mf'));
    }

    public function testUnknownOrMissingEndingsShowThePlainFileAndLinksTheLink(): void
    {
        self::assertSame(FileTile::FILE, FileTile::icon('readme'));
        self::assertSame(FileTile::FILE, FileTile::icon('archive.unknown'));
        self::assertSame(FileTile::LINK, FileTile::icon('guide.pdf', true));
    }

    public function testTypesAndIconsCoverEachOther(): void
    {
        $types = FileTile::types();

        self::assertSame('files/file-image', $types['png']);
        self::assertSame([], array_diff(array_unique(array_values($types)), FileTile::icons()));
        self::assertContains(FileTile::LINK, FileTile::icons());
        self::assertContains(FileTile::FILE, FileTile::icons());
    }

    public function testEveryIconHasItsSvg(): void
    {
        $folder = dirname(__DIR__, 4) . '/AdminFoundation/view/adminhtml/web/svg/';
        foreach (FileTile::icons() as $icon) {
            self::assertFileExists($folder . $icon . '.svg');
        }
    }
}
