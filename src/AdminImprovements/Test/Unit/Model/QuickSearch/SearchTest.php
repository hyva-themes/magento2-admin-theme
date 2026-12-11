<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Hyva\AdminImprovements\Model\QuickSearch\Actions;
use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class SearchTest extends TestCase
{
    public function testDeclaredOrderHoldsAndSortOrdersPlaceProvidersBetweenThem(): void
    {
        $providers = [];
        foreach (['first', 'second', 'third', 'late', 'tie'] as $code) {
            $providers[$code] = $this->provider($code);
        }

        $this->assertSame(['first', 'second', 'third', 'late', 'tie'], $this->titles(new Search(
            new Actions(),
            new NullLogger(),
            $this->scope(),
            $providers
        )));
        // 'late' moves between 'first' (10) and 'second' (20); 'tie' shares 20 with 'second' and stays after it.
        $this->assertSame(['first', 'late', 'second', 'tie', 'third'], $this->titles(new Search(
            new Actions(),
            new NullLogger(),
            $this->scope(),
            $providers,
            [],
            ['late' => 15, 'tie' => '20']
        )));
    }

    private function titles(Search $search): array
    {
        return array_column($search->find('query', 'all', null)['results'], 'title');
    }

    private function scope(): StoreScope
    {
        $scope = $this->createStub(StoreScope::class);
        $scope->method('allowedIds')->willReturn([null, null]);

        return $scope;
    }

    private function provider(string $code): SearchProviderInterface
    {
        $provider = $this->createStub(SearchProviderInterface::class);
        $provider->method('getCategory')->willReturn('records');
        $provider->method('getLabel')->willReturn('Records');
        $provider->method('isAllowed')->willReturn(true);
        $provider->method('search')->willReturnCallback(
            static fn (SearchContext $context): array => [SearchResult::link($code, 'https://example.test/' . $code)]
        );

        return $provider;
    }
}
