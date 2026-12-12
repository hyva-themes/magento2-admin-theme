<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\ViewModel;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Hyva\AdminCompatibility\ViewModel\ScopeContext;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\TestCase;

class ScopeContextTest extends TestCase
{
    public function testTheDefaultLevelLinksForAnUnlimitedRole(): void
    {
        $chain = $this->scene(restricted: false)['chain'];

        $this->assertSame('/default', $chain[0]['url']);
        $this->assertFalse($chain[0]['current']);
        $this->assertTrue($chain[1]['current']);
    }

    public function testTheDefaultLevelIsNoLinkForARoleLimitedToWebsites(): void
    {
        $chain = $this->scene(restricted: true)['chain'];

        $this->assertNull($chain[0]['url']);
        $this->assertFalse($chain[0]['current']);
        $this->assertSame(['default', 'view'], array_column($chain, 'level'));
    }

    /** A product page at store view 3 (no website level). */
    private function scene(bool $restricted): array
    {
        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(3);
        $store->method('getName')->willReturn('Nederlands');
        $store->method('getWebsiteId')->willReturn(1);
        $store->method('getStoreGroupId')->willReturn(2);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('isSingleStoreMode')->willReturn(false);
        $stores->method('getStore')->willReturn($store);
        $stores->method('getWebsite')->willReturn($this->createStub(Website::class));
        $stores->method('getGroup')->willReturn($this->createStub(Group::class));
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name) => $name === 'store' ? '3' : null);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('/default');
        $role = $this->createStub(AdminGwsRole::class);
        $role->method('isRestricted')->willReturn($restricted);

        return (new ScopeContext($stores, $request, $url, $role))->scene('catalog/product/edit', ['id' => 1], false);
    }
}
