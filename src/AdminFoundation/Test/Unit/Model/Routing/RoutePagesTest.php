<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Routing;

use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Plugin\RoutePage\PageFactoryHooks;
use Hyva\AdminFoundation\Test\Unit\Model\Routing\Fixture\FactoryPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\ObjectManager\ConfigInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Result\PageFactory;
use PHPUnit\Framework\TestCase;

class RoutePagesTest extends TestCase
{
    private FactoryPage $page;
    private array $built = [];

    public function testBuildsNothingForAnActionWithoutAPage(): void
    {
        self::assertSame([], $this->pages('vendor_other_index')->for('beforeCreate', $this->subject(PageFactory::class)));
        self::assertSame([], $this->pages('vendor_listing_index')->for('beforeCreate', $this->subject(PageFactory::class)));
        self::assertSame([], $this->built, 'no page and no unmarked capability is built');
    }

    public function testBuildsTheRegisteredPageOnlyForItsOwnSubject(): void
    {
        $pages = $this->pages('Vendor_Page_Edit');
        self::assertSame([$this->page], $pages->for('beforeCreate', $this->subject(PageFactory::class)));
        self::assertSame([], $pages->for('beforeCreate', $this->subject(ResultFactory::class)), 'typed for PageFactory');
        self::assertSame([], $pages->for('afterCreate', $this->subject(PageFactory::class)), 'no such hook');
        self::assertSame([FactoryPage::class], array_unique($this->built));
    }

    public function testListedPagesAlsoRunForAnActionRegisteredToAnotherClass(): void
    {
        $pages = $this->pages('vendor_listing_index', ['vendor_listing_index' => ['editor' => FactoryPage::class]]);
        self::assertSame([$this->page], $pages->for('beforeCreate', $this->subject(PageFactory::class)));
    }

    public function testDispatcherPassesTheArgumentsAndReturnsTheChangedOnes(): void
    {
        $hooks = new PageFactoryHooks($this->pages('vendor_page_edit'));
        $factory = $this->subject(PageFactory::class);

        self::assertSame([false, ['isIsolated' => true, 'a' => 1]], $hooks->beforeCreate($factory, false, ['a' => 1]));
        self::assertNull($hooks->beforeCreate($factory, true));
        self::assertSame([['beforeCreate', false, ['a' => 1]], ['beforeCreate', true, []]], $this->page->calls);
        self::assertNull((new PageFactoryHooks($this->pages('vendor_other_index')))->beforeCreate($factory));
    }

    private function pages(string $action, array $extra = []): RoutePages
    {
        $this->page = new FactoryPage();
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($action);
        $objects = $this->createStub(ObjectManagerInterface::class);
        $objects->method('get')->willReturnCallback(function (string $class) {
            $this->built[] = $class;
            return $class === FactoryPage::class ? $this->page : new \stdClass();
        });
        $config = $this->createStub(ConfigInterface::class);
        $config->method('getInstanceType')->willReturnArgument(0);

        return new RoutePages($request, new RouteRegistry($objects, [
            'vendor_page_edit' => ['capability' => FactoryPage::class],
            'vendor_listing_index' => ['capability' => \stdClass::class],
        ]), $objects, $config, $extra);
    }

    private function subject(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }
}
