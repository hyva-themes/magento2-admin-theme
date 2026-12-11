<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\QuickSearch\Provider;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Model\QuickSearch\Provider\CollectionSearch;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DB\Helper;
use PHPUnit\Framework\TestCase;

class CollectionSearchTest extends TestCase
{
    public function testDeniedAclResourceHidesTheProvider(): void
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->with('Vendor_Returns::returns')->willReturn(false);

        $this->assertFalse($this->provider([], $authorization)->isAllowed());
        $this->assertFalse($this->provider(['resource' => ''])->isAllowed());
    }

    public function testRestrictedRoleWithoutScopeFieldsGetsNothing(): void
    {
        $provider = $this->provider();

        $this->assertSame([], $provider->search($this->context('RMA-1', [1], [1])));
        $this->assertSame([], $provider->search($this->context('RMA-1', [], [])));
        $this->assertSame([], $provider->search(new SearchContext('', null, null, true, 4, ['5'], [1], [1])));
    }

    public function testQueriesShorterThanTheMinimumLengthAreNotRun(): void
    {
        $this->assertSame([], $this->provider()->search($this->context('R')));
        $this->assertSame([], $this->provider(['minQueryLength' => 4])->search($this->context('RMA')));
    }

    private function context(string $query, ?array $stores = null, ?array $websites = null): SearchContext
    {
        return new SearchContext($query, null, null, false, 4, [], $stores, $websites);
    }

    private function provider(array $arguments = [], ?AuthorizationInterface $authorization = null): CollectionSearch
    {
        // Every case above must be decided before the database is queried.
        $factory = new class {
            public function create(): never
            {
                throw new \LogicException('The collection must not be created.');
            }
        };

        return new CollectionSearch(...$arguments + [
            'authorization' => $authorization ?? $this->createStub(AuthorizationInterface::class),
            'dbHelper' => $this->createStub(Helper::class),
            'backendUrl' => $this->createStub(UrlInterface::class),
            'collectionFactory' => $factory,
            'category' => 'returns',
            'label' => 'Returns',
            'resource' => 'Vendor_Returns::returns',
            'typeLabel' => 'Return',
            'route' => 'vendor_returns/returns/edit',
            'titleField' => 'main_table.increment_id',
        ]);
    }
}
