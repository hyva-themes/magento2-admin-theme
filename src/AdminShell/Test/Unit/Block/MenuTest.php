<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Block;

use Hyva\AdminShell\Block\Menu;
use Hyva\AdminShell\Model\RecentPagePermissions;
use Hyva\AdminShell\ViewModel\RecentPages;
use Magento\Backend\Block\Template\Context;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\Menu as MenuModel;
use Magento\Backend\Model\Menu\Config;
use Magento\Backend\Model\Menu\Filter\IteratorFactory;
use Magento\Backend\Model\Menu\Item;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

class MenuTest extends TestCase
{
    private const PRODUCTS = 'Magento_Catalog::catalog_products';
    private const CATALOG = 'Magento_Catalog::catalog';
    private const STORES = 'Magento_Backend::stores';

    private ?ObjectManagerInterface $previousObjects = null;

    protected function setUp(): void
    {
        try {
            $this->previousObjects = ObjectManager::getInstance();
        } catch (\RuntimeException) {
            $this->previousObjects = null;
        }
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(fn (string $type) => $this->createStub($type));
        ObjectManager::setInstance($objects);
    }

    protected function tearDown(): void
    {
        if ($this->previousObjects !== null) {
            ObjectManager::setInstance($this->previousObjects);
        }
    }

    public function testCacheKeyCoversAdminPermissionsLocaleAndThemeButNotTheCurrentPage(): void
    {
        $block = $this->menu(userId: 7, permissions: 'role-a', locale: 'de_DE', themeId: 4);
        $block->setTemplate('Hyva_AdminShell::admin/menu.phtml');
        $info = $block->getCacheKeyInfo();

        self::assertContains(7, $info);
        self::assertContains('role-a', $info);
        self::assertContains('de_DE', $info);
        self::assertContains('4', $info);
        self::assertContains('Hyva_AdminShell::admin/menu.phtml', $info);
        self::assertSame(86400, $block->getCacheLifetime());

        $onOtherPage = $this->menu(userId: 7, permissions: 'role-a', locale: 'de_DE', themeId: 4);
        $onOtherPage->setTemplate('Hyva_AdminShell::admin/menu.phtml');
        $onOtherPage->setActive(self::PRODUCTS);
        self::assertSame($info, $onOtherPage->getCacheKeyInfo());

        foreach ([
            $this->menu(userId: 8, permissions: 'role-a', locale: 'de_DE', themeId: 4),
            $this->menu(userId: 7, permissions: 'role-b', locale: 'de_DE', themeId: 4),
            $this->menu(userId: 7, permissions: 'role-a', locale: 'en_US', themeId: 4),
            $this->menu(userId: 7, permissions: 'role-a', locale: 'de_DE', themeId: 5),
        ] as $other) {
            $other->setTemplate('Hyva_AdminShell::admin/menu.phtml');
            self::assertNotSame($info, $other->getCacheKeyInfo());
        }
    }

    public function testMenuIsNotCachedWhenPermissionsCannotBeVerified(): void
    {
        self::assertNull($this->menu(permissions: null)->getCacheLifetime());
    }

    public function testCachedHtmlGetsSessionKeysCurrentPageAndRecentPages(): void
    {
        $block = $this->menu(recent: ['current' => self::PRODUCTS, 'entries' => [self::PRODUCTS]]);
        $block->setActive(self::PRODUCTS);
        $catalogPane = $block->getPaneId(self::CATALOG);
        $salesPane = $block->getPaneId('Magento_Sales::sales');
        $cached = '<nav data-nav-recent="" data-nav-recent-limit="8">'
            . '<button data-nav-forward="' . $salesPane . '"></button>'
            . '<button data-nav-forward="' . $catalogPane . '"></button>'
            . '<a href="https://example.test/admin/catalog/product/index/key/$catalog/product/index$/"'
            . ' data-nav-item="Magento_Catalog&#x3A;&#x3A;catalog_products" title="Products">Products</a>'
            . '<a href="#" data-nav-item="Magento_Catalog&#x3A;&#x3A;catalog_products_other">Other</a></nav>';

        $html = $this->afterToHtml($block, $cached);

        self::assertStringContainsString('/key/secret-catalog-product-index/', $html);
        self::assertStringNotContainsString('$', $html);
        self::assertSame(1, substr_count($html, 'aria-current="page"'));
        self::assertStringContainsString(
            'data-nav-item="Magento_Catalog&#x3A;&#x3A;catalog_products" aria-current="page" title="Products"',
            $html
        );
        self::assertStringContainsString('data-nav-forward="' . $catalogPane . '" data-current-ancestor', $html);
        self::assertSame(1, substr_count($html, 'data-current-ancestor'));
        self::assertStringContainsString(
            'data-nav-recent="{&quot;current&quot;&#x3A;&quot;Magento_Catalog&#x3A;&#x3A;catalog_products&quot;',
            $html
        );
        self::assertStringNotContainsString('data-nav-recent=""', $html);
    }

    public function testMenuPrintedWithCompactAttributeEncodingIsMarkedToo(): void
    {
        $block = $this->menu();
        $block->setActive(self::PRODUCTS);
        $cached = '<nav data-nav-recent=""><a data-nav-item="' . self::PRODUCTS . '">Products</a></nav>';

        self::assertStringContainsString(
            'data-nav-item="' . self::PRODUCTS . '" aria-current="page"',
            $this->afterToHtml($block, $cached)
        );
    }

    public function testCurrentPageOutsideTheRenderedMenuMarksNothing(): void
    {
        $block = $this->menu();
        $block->setActive(self::PRODUCTS);
        $cached = '<nav data-nav-recent=""><button data-nav-forward="' . $block->getPaneId(self::CATALOG) . '"></button></nav>';

        $html = $this->afterToHtml($block, $cached);

        self::assertStringNotContainsString('aria-current', $html);
        self::assertStringNotContainsString('data-current-ancestor', $html);
    }

    public function testPageWhoseActiveItemHasNoLinkMarksTheItemOfItsController(): void
    {
        $stores = $this->createStub(Item::class);
        $stores->method('getId')->willReturn(self::STORES);
        $grid = $this->menuItem('Vendor_Attributes::customer', 'adminhtml/customer_attribute');
        $other = $this->menuItem('Vendor_Attributes::address', 'adminhtml/customer_address_attribute');
        $request = $this->createStub(Http::class);
        $request->method('getRouteName')->willReturn('adminhtml');
        $request->method('getModuleName')->willReturn('admin');
        $request->method('getControllerName')->willReturn('customer_attribute');
        $request->method('getActionName')->willReturn('edit');
        $block = $this->menu(items: [
            [$other, [$stores]],
            'Vendor_Attributes::customer' => [$grid, [$stores]],
        ], request: $request);
        // The controller marks the Attributes group, which has no link of its own.
        $block->setActive('Magento_Backend::stores_attributes');
        $storesPane = $block->getPaneId(self::STORES);
        $cached = '<nav data-nav-recent=""><button data-nav-forward="' . $storesPane . '"></button>'
            . '<a data-nav-item="Vendor_Attributes&#x3A;&#x3A;address">Address</a>'
            . '<a data-nav-item="Vendor_Attributes&#x3A;&#x3A;customer">Customer</a></nav>';

        $html = $this->afterToHtml($block, $cached);

        self::assertStringContainsString('data-nav-item="Vendor_Attributes&#x3A;&#x3A;customer" aria-current="page"', $html);
        self::assertSame(1, substr_count($html, 'aria-current="page"'));
        self::assertStringContainsString('data-nav-forward="' . $storesPane . '" data-current-ancestor', $html);
    }

    public function testPageOfAControllerWithoutMenuItemMarksNothing(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getRouteName')->willReturn('adminhtml');
        $request->method('getControllerName')->willReturn('other');
        $request->method('getActionName')->willReturn('index');
        $block = $this->menu(items: [[$this->menuItem('Vendor_Attributes::customer', 'adminhtml/customer_attribute'), []]], request: $request);
        $cached = '<nav data-nav-recent=""><a data-nav-item="Vendor_Attributes&#x3A;&#x3A;customer">Customer</a></nav>';

        self::assertStringNotContainsString('aria-current', $this->afterToHtml($block, $cached));
    }

    private function menuItem(string $id, string $action): Item
    {
        $item = $this->createStub(Item::class);
        $item->method('getId')->willReturn($id);
        $item->method('getAction')->willReturn($action);

        return $item;
    }

    private function afterToHtml(Menu $block, string $html): string
    {
        return (fn (string $html) => $this->_afterToHtml($html))->call($block, $html);
    }

    private function menu(
        int $userId = 7,
        ?string $permissions = 'role-a',
        string $locale = 'en_US',
        int $themeId = 4,
        array $recent = ['current' => null, 'entries' => []],
        array $items = [],
        ?Http $request = null
    ): Menu {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(
            static fn ($value) => str_replace(':', '&#x3A;', htmlspecialchars((string) $value, ENT_QUOTES))
        );
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getId')->willReturn($themeId);
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $context = $this->createStub(Context::class);
        $context->method('getEscaper')->willReturn($escaper);
        $context->method('getDesignPackage')->willReturn($design);
        if ($request) {
            $context->method('getRequest')->willReturn($request);
        }

        $user = $this->createStub(User::class);
        $user->method('getId')->willReturn($userId);
        $session = $this->createStub(Session::class);
        $session->method('__call')->willReturnCallback(static fn ($method) => $method === 'getUser' ? $user : null);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getBaseUrl')->willReturn('https://example.test/admin/');
        $url->method('getSecretKey')->willReturnCallback(
            static fn (...$parts) => 'secret-' . implode('-', $parts)
        );
        $locales = $this->createStub(ResolverInterface::class);
        $locales->method('getLocale')->willReturn($locale);

        $catalog = $this->createStub(Item::class);
        $catalog->method('getId')->willReturn(self::CATALOG);
        $products = $this->createStub(Item::class);
        $products->method('getId')->willReturn(self::PRODUCTS);
        $model = $this->createStub(MenuModel::class);
        $model->method('get')->willReturnCallback(static fn ($id) => $id === self::PRODUCTS ? $products : null);
        $model->method('getParentItems')->willReturnCallback(
            static fn ($id) => $id === self::PRODUCTS ? [$catalog] : ($items[$id][1] ?? [])
        );
        $model->method('getIterator')->willReturn(new \ArrayIterator(array_column($items, 0)));
        $menuConfig = $this->createStub(Config::class);
        $menuConfig->method('getMenu')->willReturn($model);

        $fingerprints = $this->createStub(RecentPagePermissions::class);
        $fingerprints->method('fingerprint')->willReturn($permissions);
        $history = $this->createStub(RecentPages::class);
        $history->method('getHistory')->willReturn($recent);
        $routes = $this->createStub(ConfigInterface::class);
        $routes->method('getRouteByFrontName')->willReturnArgument(0);

        return new Menu(
            $context,
            $url,
            $this->createStub(IteratorFactory::class),
            $session,
            $menuConfig,
            $locales,
            $history,
            $fingerprints,
            $this->createStub(InlineInterface::class),
            routeConfig: $routes
        );
    }
}
