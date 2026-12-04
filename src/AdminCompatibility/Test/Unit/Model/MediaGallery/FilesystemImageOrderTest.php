<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\MediaGallery;

use Hyva\AdminCompatibility\Model\MediaGallery\FilesystemImageOrder;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class FilesystemImageOrderTest extends TestCase
{
    private function names(array $files): array
    {
        return array_map(static fn (DataObject $file): string => $file->getName(), $files);
    }

    public function testOrdersByModificationTimeAndNaturalName(): void
    {
        $files = [
            new DataObject(['name' => 'banner-10.png', 'mtime' => 300, 'size' => 10]),
            new DataObject(['name' => 'banner-2.png', 'mtime' => 100, 'size' => 900]),
            new DataObject(['name' => 'Logo.svg', 'mtime' => 200, 'size' => 50]),
            new DataObject(['name' => 'alpha.jpg', 'mtime' => 200, 'size' => 50]),
        ];
        $order = new FilesystemImageOrder();

        self::assertSame(['banner-10.png', 'alpha.jpg', 'Logo.svg', 'banner-2.png'], $this->names($order->sort($files, 'newest')));
        self::assertSame(['banner-2.png', 'alpha.jpg', 'Logo.svg', 'banner-10.png'], $this->names($order->sort($files, 'oldest')));
        self::assertSame(['alpha.jpg', 'banner-2.png', 'banner-10.png', 'Logo.svg'], $this->names($order->sort($files, 'name')));
        self::assertSame(['Logo.svg', 'banner-10.png', 'banner-2.png', 'alpha.jpg'], $this->names($order->sort($files, 'name_desc')));
        self::assertSame(['banner-2.png', 'alpha.jpg', 'Logo.svg', 'banner-10.png'], $this->names($order->sort($files, 'largest')));
    }

    public function testAcceptsOnlyKnownOrders(): void
    {
        $order = new FilesystemImageOrder();

        self::assertTrue($order->isOrder('name'));
        self::assertFalse($order->isOrder('size'));
        self::assertFalse($order->isOrder(['name']));
        self::assertFalse($order->isOrder(null));
    }
}
