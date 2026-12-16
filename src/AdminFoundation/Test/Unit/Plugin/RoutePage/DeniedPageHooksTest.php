<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Plugin\RoutePage;

use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Hyva\AdminFoundation\Plugin\RoutePage\PageResultHooks;
use Hyva\AdminFoundation\Plugin\RoutePage\ViewHooks;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\App\View;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\TestCase;

/**
 * Magento renders its access denied page for an action whose route was already prepared: the route's page hooks
 * must not run for it.
 */
class DeniedPageHooksTest extends TestCase
{
    public function testViewHooksRunForTheActionPage(): void
    {
        $page = $this->page();
        $view = $this->view(['default', 'customer_index_edit']);
        $hooks = new ViewHooks($this->pages($page));

        self::assertSame([['hyva_extra'], true, true, true], $hooks->beforeLoadLayout($view));
        self::assertSame($view, $hooks->afterLoadLayout($view, $view));
        $hooks->beforeRenderLayout($view);
        self::assertSame('wrapped', $hooks->aroundRenderLayout($view, static fn () => 'rendered'));

        self::assertSame(['beforeLoadLayout', 'afterLoadLayout', 'beforeRenderLayout', 'aroundRenderLayout'], $page->calls);
    }

    public function testViewHooksSkipTheAccessDeniedPage(): void
    {
        $page = $this->page();
        $handles = ['default', 'adminhtml_denied'];
        $view = $this->view($handles);
        $hooks = new ViewHooks($this->pages($page));

        // Backend\App\AbstractAction::dispatch: loadLayout(['default', 'adminhtml_denied'], true, true, false).
        self::assertNull($hooks->beforeLoadLayout($view, $handles, true, true, false));
        self::assertSame($view, $hooks->afterLoadLayout($view, $view, $handles, true, true, false));
        self::assertNull($hooks->beforeRenderLayout($view));
        self::assertSame('rendered', $hooks->aroundRenderLayout($view, static fn () => 'rendered'));

        self::assertSame([], $page->calls);
    }

    public function testPageResultHooksRunForTheActionPage(): void
    {
        $page = $this->page();
        $result = $this->pageResult(['default', 'customer_index_edit']);

        $output = (new PageResultHooks($this->pages($page)))
            ->aroundRenderResult($result, static fn () => 'rendered', $this->createStub(ResponseInterface::class));

        self::assertSame('wrapped', $output);
        self::assertSame(['aroundRenderResult'], $page->calls);
    }

    public function testPageResultHooksSkipTheAccessDeniedPage(): void
    {
        $page = $this->page();
        $result = $this->pageResult(['default', 'adminhtml_denied']);

        $output = (new PageResultHooks($this->pages($page)))
            ->aroundRenderResult($result, static fn () => 'rendered', $this->createStub(ResponseInterface::class));

        self::assertSame('rendered', $output);
        self::assertSame([], $page->calls);
    }

    private function page(): PageHooksInterface
    {
        return new class implements PageHooksInterface {
            public array $calls = [];

            public function beforeLoadLayout(View $view, $handles = null): array
            {
                $this->calls[] = __FUNCTION__;
                return [['hyva_extra']];
            }

            public function afterLoadLayout(View $view, $result)
            {
                $this->calls[] = __FUNCTION__;
                return $result;
            }

            public function beforeRenderLayout(View $view, $output = ''): ?array
            {
                $this->calls[] = __FUNCTION__;
                return null;
            }

            public function aroundRenderLayout(View $view, callable $proceed, $output = '')
            {
                $this->calls[] = __FUNCTION__;
                $proceed($output);
                return 'wrapped';
            }

            public function aroundRenderResult(Page $result, callable $proceed, ResponseInterface $response)
            {
                $this->calls[] = __FUNCTION__;
                $proceed($response);
                return 'wrapped';
            }
        };
    }

    private function pages(PageHooksInterface $page): RoutePages
    {
        $pages = $this->createStub(RoutePages::class);
        $pages->method('for')->willReturnCallback(
            static fn (string $method) => method_exists($page, $method) ? [$page] : []
        );

        return $pages;
    }

    private function view(array $handles): View
    {
        $view = $this->createStub(View::class);
        $view->method('getLayout')->willReturn($this->layout($handles));

        return $view;
    }

    private function pageResult(array $handles): Page
    {
        $result = $this->createStub(Page::class);
        $result->method('getLayout')->willReturn($this->layout($handles));

        return $result;
    }

    private function layout(array $handles): LayoutInterface
    {
        $update = $this->getMockBuilder(Merge::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $update->addHandle($handles);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        return $layout;
    }
}
