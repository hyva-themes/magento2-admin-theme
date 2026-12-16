<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\MediaGallery;

use Hyva\AdminCompatibility\Model\MediaGallery\EnhancedGallery;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class EnhancedGalleryTest extends TestCase
{
    public function testUnavailableGalleryDoesNotResolveServicesOrAllowWrites(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(false);
        $objects = $this->createMock(ObjectManagerInterface::class);
        $objects->expects(self::never())->method('get');
        $gallery = new EnhancedGallery($modules, $objects);

        self::assertFalse($gallery->isEnabled());
        self::assertSame([], $gallery->directories(null));
        self::assertTrue($gallery->isExcluded('wysiwyg'));
    }
}
