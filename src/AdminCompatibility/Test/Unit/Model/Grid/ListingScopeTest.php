<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\UiListing;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProvider;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class ListingScopeTest extends TestCase
{
    public function testEveryScopeMustBeRequestBoundRegardlessOfOrder(): void
    {
        $provider = (new ObjectManager($this))->getObject(DataProvider::class, [
            'name' => 'grid', 'primaryFieldName' => 'id', 'requestFieldName' => 'id',
        ]);
        $provider->setConfigData(['filter_url_params' => ['website_id' => '*', 'group' => '*', 'status' => 'active']]);

        self::assertTrue(UiListing::supportsScope($provider, ['group' => 'trade', 'website_id' => '1']));
        self::assertFalse(UiListing::supportsScope($provider, ['website_id' => '1', 'status' => 'inactive']));
        self::assertFalse(UiListing::supportsScope($provider, ['customer_id' => '1']));
    }
}
