<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\MediaGallery;

use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImagePage;
use PHPUnit\Framework\TestCase;

class FilesystemImagePageTest extends TestCase
{
    public function testAcceptsOnlyPositiveSizesAndCapsThem(): void
    {
        $pages = new FilesystemImagePage();

        self::assertSame(FilesystemImagePage::DEFAULT_SIZE, $pages->size(null));
        self::assertSame(40, $pages->size('40'));
        self::assertSame(FilesystemImagePage::MAX_SIZE, $pages->size('5000'));
        self::assertNull($pages->size('0'));
        self::assertNull($pages->size('-1'));
        self::assertNull($pages->size('20abc'));
        self::assertNull($pages->size(['40']));
    }

    public function testReportsWhetherAnotherPageExists(): void
    {
        $pages = new FilesystemImagePage();
        $thirty = range(1, 30);
        $fifty = range(1, 50);

        self::assertSame(['items' => range(1, 30), 'hasMore' => false], $pages->slice($thirty, 1, 40));
        self::assertSame(['items' => range(1, 40), 'hasMore' => true], $pages->slice($fifty, 1, 40));
        self::assertSame(['items' => range(41, 50), 'hasMore' => false], $pages->slice($fifty, 2, 40));
        self::assertSame(['items' => range(1, 40), 'hasMore' => false], $pages->slice(range(1, 40), 1, 40));
        self::assertSame(['items' => [], 'hasMore' => false], $pages->slice($fifty, 3, 40));
    }
}
