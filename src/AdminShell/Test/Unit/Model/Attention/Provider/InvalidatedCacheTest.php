<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Attention\Provider;

use Hyva\AdminShell\Model\Attention\Action\Post;
use Hyva\AdminShell\Model\Attention\Provider\InvalidatedCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\DataObject;
use PHPUnit\Framework\TestCase;

class InvalidatedCacheTest extends TestCase
{
    public function testNothingToShowWhenEveryTypeIsValid(): void
    {
        $types = $this->createStub(TypeListInterface::class);
        $types->method('getInvalidated')->willReturn([]);

        self::assertSame([], (new InvalidatedCache($types))->getItems());
    }

    public function testRefreshCleansExactlyTheInvalidatedTypes(): void
    {
        $types = $this->createMock(TypeListInterface::class);
        $types->method('getInvalidated')->willReturn([
            'full_page' => new DataObject(['cache_type' => 'Page Cache']),
            'config' => new DataObject(['cache_type' => 'Configuration']),
        ]);
        $cleaned = [];
        $types->expects(self::exactly(2))->method('cleanType')->willReturnCallback(function (string $type) use (&$cleaned): void {
            $cleaned[] = $type;
        });
        $provider = new InvalidatedCache($types);

        [$item] = $provider->getItems();
        $refresh = $item->getAction('refresh');
        $result = $provider->handle($item, $refresh, []);

        self::assertSame('Magento_Backend::cache', $item->aclResource);
        self::assertInstanceOf(Post::class, $refresh->target);
        self::assertSame('Magento_Backend::refresh_cache_type', $refresh->aclResource);
        self::assertSame(['full_page', 'config'], $cleaned);
        self::assertTrue($result->toArray()['ok']);
        self::assertTrue($result->toArray()['resolved']);
    }
}
