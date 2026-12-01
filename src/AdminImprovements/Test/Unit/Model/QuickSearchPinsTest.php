<?php
declare(strict_types=1);

namespace Hyva\AdminImprovements\Test\Unit\Model;

use Hyva\AdminCompatibility\Model\AdminStoreScope;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Api\QuickSearch\SearchProviderInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchResult;
use Hyva\AdminImprovements\Model\QuickSearch\Actions;
use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\System\Store;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class QuickSearchPinsTest extends TestCase
{
    public function testResolvesOnlyRequestedRecordsFromAllowedProvidersInCurrentScope(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(7);
        $store->method('getWebsiteId')->willReturn(3);
        $allowed = $this->createMock(SearchProviderInterface::class);
        $allowed->expects(self::once())->method('isAllowed')->willReturn(true);
        $allowed->method('getCategory')->willReturn('content');
        $allowed->expects(self::once())->method('search')->willReturnCallback(static function (SearchContext $context): array {
            self::assertSame([7, 3, ['42']], [$context->storeId, $context->websiteId, $context->pinIds]);
            self::assertSame([[7], [3]], [$context->allowedStoreIds, $context->allowedWebsiteIds]);
            return [
                SearchResult::link('New title', '/current', [], 'Page', '42'),
                SearchResult::link('Unrequested', '/other', [], 'Page', '33'),
            ];
        });
        $denied = $this->createMock(SearchProviderInterface::class);
        $denied->method('isAllowed')->willReturn(false);
        $denied->expects(self::never())->method('search');
        $scope = $this->createStub(StoreScope::class);
        $scope->method('allowedIds')->willReturn([[7], [3]]);
        $search = new Search(new Actions(), new NullLogger(), $scope, ['pages' => $allowed, 'restricted' => $denied]);

        $results = $search->resolvePins(['pages|42', 'restricted|42', 'removed|x'], $store);
        self::assertSame(['New title'], array_column($results, 'title'));
        self::assertSame(['pages|42'], array_column($results, 'pin'));
        self::assertSame(['/current'], array_column($results, 'url'));
    }

    public function testAllStoresAndTheSelectedViewAreNarrowedToTheCurrentRole(): void
    {
        $stores = [];
        foreach ([1 => 1, 2 => 1, 3 => 2, 4 => 3] as $id => $website) {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($id);
            $store->method('getWebsiteId')->willReturn($website);
            $stores[$id] = $store;
        }
        $structure = $this->createStub(Store::class);
        $structure->method('getStoreCollection')->willReturn($stores);
        $allowed = $this->createStub(AdminStoreScope::class);
        $allowed->method('storeIds')->willReturn([2, 3]);
        $scope = new StoreScope($structure, $allowed);

        self::assertSame([2, 3], array_keys($scope->getStores()));
        self::assertSame([[2, 3], [1, 2]], $scope->allowedIds(null));
        self::assertSame([[2], [1]], $scope->allowedIds($stores[2]));
        self::assertSame([[], []], $scope->allowedIds($stores[4]));
        $this->expectException(\InvalidArgumentException::class);
        $scope->resolve('4');
    }

    public function testRejectsRawDestinations(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new Search(new Actions(), new NullLogger(), $this->createStub(StoreScope::class)))->resolvePins(['/admin/some/action'], null);
    }
}
