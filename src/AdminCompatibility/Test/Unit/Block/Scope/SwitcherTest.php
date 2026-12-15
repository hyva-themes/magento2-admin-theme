<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Block\Scope;

use Hyva\AdminCompatibility\Block\Adminhtml\Scope\Switcher;
use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Hyva\AdminCompatibility\ViewModel\ScopeContext;
use Magento\Backend\Block\Store\Switcher as StoreSwitcher;
use Magento\Backend\Block\Template\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\Group;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

class SwitcherTest extends TestCase
{
    public function testReportKeysBecomeLevelsWithTheKeyAsValue(): void
    {
        $options = Switcher::keyedOptions([
            '' => 'All Store Views',
            'website:1' => 'Website · Main',
            'group:2' => 'Store · Benelux',
            'store:3' => 'Store View · Nederlands',
        ], 'group:2');

        $this->assertSame(['all', 'website', 'group', 'view'], array_column($options, 'level'));
        $this->assertSame([null, 1, 2, 3], array_column($options, 'id'));
        $this->assertSame(['', 'website:1', 'group:2', 'store:3'], array_column($options, 'value'));
        $this->assertSame([false, false, true, false], array_column($options, 'current'));
        // The store names its own levels; the page's prefixed label is only the fallback.
        $this->assertSame(['All Store Views', '', '', ''], array_column($options, 'label'));
        $this->assertSame('Store View · Nederlands', $options[3]['fallback']);
    }

    public function testRowsGroupStoreViewsUnderTheirWebsiteAndStore(): void
    {
        $website = $this->configuredStub(Website::class, ['getId' => 1, 'getName' => 'Main Website', 'getCode' => 'base']);
        $group = $this->configuredStub(Group::class, ['getId' => 2, 'getName' => 'Benelux', 'getWebsiteId' => 1]);
        $store = $this->configuredStub(StoreInterface::class, [
            'getId' => 3, 'getName' => 'Nederlands', 'getCode' => 'nl', 'getWebsiteId' => 1, 'getStoreGroupId' => 2,
        ]);
        $stores = $this->createStub(StoreManagerInterface::class);
        $stores->method('getWebsite')->willReturn($website);
        $stores->method('getGroup')->willReturn($group);
        $stores->method('getStore')->willReturn($store);
        $context = new ScopeContext(
            $stores,
            $this->createStub(RequestInterface::class),
            $this->createStub(UrlInterface::class),
            $this->createStub(AdminGwsRole::class)
        );

        $result = $context->rows([
            ['level' => 'all', 'value' => '/all', 'current' => false],
            ['level' => 'view', 'id' => 3, 'value' => '/nl', 'current' => true],
        ]);

        $this->assertSame(['all', 'heading', 'view'], array_column($result['rows'], 'type'));
        $this->assertSame('All store views', $result['rows'][0]['title']);
        $this->assertSame(['website' => 'Main Website', 'group' => 'Benelux'], array_slice($result['rows'][1], 1));
        $this->assertSame('Nederlands', $result['current']['title']);
        $this->assertSame('/nl', $result['current']['value']);
        $this->assertStringStartsWith('nl', $result['current']['sub']);
        $this->assertSame(1, $result['views']);
    }

    // Magento's unit object manager mocks the block context's other dependencies.
    #[AllowMockObjectsWithoutExpectations]
    public function testRouteOptionsAreEmptyWhenMagentosSwitcherHides(): void
    {
        $this->assertSame([], $this->routeOptions(show: false, params: []));
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testStoreViewUrlsDropTheWebsiteAndWebsiteUrlsDropTheStore(): void
    {
        $options = $this->routeOptions(show: true, params: ['website' => '1'], levels: ['all', 'website', 'view']);

        $this->assertSame(['all', 'website', 'view'], array_column($options, 'level'));
        $this->assertSame(['store' => null, 'website' => null], $options[0]['value']);
        $this->assertSame(['store' => null, 'website' => 1], $options[1]['value']);
        $this->assertSame(['store' => 3, 'website' => null], $options[2]['value']);
        $this->assertSame([false, true, false], array_column($options, 'current'));
    }

    #[AllowMockObjectsWithoutExpectations]
    public function testRouteOptionsLeaveOutTheDefaultScopeWhenMagentosSwitcherDoes(): void
    {
        $options = $this->routeOptions(show: true, params: [], levels: ['all', 'website', 'view'], default: false);

        $this->assertSame(['website', 'view'], array_column($options, 'level'));
    }

    public function testAnOptionNotOfferedOnlyNamesTheCurrentScope(): void
    {
        $context = new ScopeContext(
            $this->createStub(StoreManagerInterface::class),
            $this->createStub(RequestInterface::class),
            $this->createStub(UrlInterface::class),
            $this->createStub(AdminGwsRole::class)
        );

        $result = $context->rows([
            ['level' => 'default', 'value' => '/default', 'current' => true, 'offered' => false],
            ['level' => 'view', 'label' => 'Nederlands', 'value' => '/nl', 'current' => false],
        ]);

        $this->assertSame(['view'], array_column($result['rows'], 'type'));
        $this->assertSame('Default configuration', $result['current']['title']);
        $this->assertSame('/default', $result['current']['value']);
    }

    /**
     * Runs the switcher's route options with one website, store and store view; each value is the URL params.
     *
     * @param array<string, string> $params
     * @param string[] $levels
     * @return array<int, array<string, mixed>>
     */
    private function routeOptions(bool $show, array $params, array $levels = [], bool $default = true): array
    {
        $website = $this->configuredStub(Website::class, ['getId' => 1]);
        $group = $this->configuredStub(Group::class, ['getId' => 2]);
        $store = $this->configuredStub(\Magento\Store\Model\Store::class, ['getId' => 3, 'getCode' => 'nl']);
        $core = $this->configuredStub(StoreSwitcher::class, [
            'isShow' => $show, 'getWebsites' => [$website], 'getStoreGroups' => [$group], 'getStores' => [$store],
            'hasDefaultOption' => $default,
        ]);
        $layout = $this->configuredStub(LayoutInterface::class, ['createBlock' => $core]);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn (string $name, $default = null) => $params[$name] ?? $default
        );
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static function (?string $route, array $query): string {
            unset($query['_current']);
            ksort($query);
            return json_encode($query, JSON_THROW_ON_ERROR);
        });
        $objects = new ObjectManager($this);
        // Magento's backend template asks the global object manager for its helpers.
        $objects->prepareObjectManager([
            [\Magento\Framework\Json\Helper\Data::class, $this->createStub(\Magento\Framework\Json\Helper\Data::class)],
            [\Magento\Directory\Helper\Data::class, $this->createStub(\Magento\Directory\Helper\Data::class)],
        ]);
        $context = $objects->getObject(Context::class, ['layout' => $layout, 'request' => $request, 'urlBuilder' => $url]);
        $block = $objects->getObject(Switcher::class, [
            'context' => $context,
            'scopeContext' => $this->createStub(ScopeContext::class),
            'data' => $levels ? ['levels' => $levels] : [],
        ]);
        $method = new \ReflectionMethod($block, 'routeOptions');

        // getUrl() returns the params as JSON here, so each option's value shows which params its URL sets.
        return array_map(static function (array $option): array {
            $option['value'] = json_decode($option['value'], true, 512, JSON_THROW_ON_ERROR);
            return $option;
        }, $method->invoke($block));
    }

    /**
     * Same as createConfiguredStub(), which PHPUnit 9 (Magento 2.4.6 and 2.4.7) does not have.
     *
     * @param class-string $class
     * @param array<string, mixed> $returns
     */
    private function configuredStub(string $class, array $returns): object
    {
        $stub = $this->createStub($class);
        foreach ($returns as $method => $value) {
            $stub->method($method)->willReturn($value);
        }
        return $stub;
    }
}
