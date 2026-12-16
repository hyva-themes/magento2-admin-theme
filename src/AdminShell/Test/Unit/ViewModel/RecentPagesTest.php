<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\ViewModel;

use Hyva\AdminShell\Block\Menu;
use Hyva\AdminShell\Model\RecentPagePermissions;
use Hyva\AdminShell\ViewModel\RecentPages;
use Magento\Backend\Model\Auth\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\View\Page\Config;
use Magento\Theme\Block\Html\Title;
use Magento\User\Model\User;
use PHPUnit\Framework\TestCase;

class RecentPagesTest extends TestCase
{
    private array $stored = [];

    public function testRecordsTheCurrentPageUnderItsHeading(): void
    {
        $history = $this->recentPages()->getHistory($this->menu(['default', 'customer_index_edit']));

        self::assertNotNull($history['current']);
        self::assertSame('Jane Doe', $history['entries'][0]['label']);
        self::assertCount(1, $this->stored['entries']);
    }

    public function testDoesNotRecordTheAccessDeniedPageOfAnAction(): void
    {
        $history = $this->recentPages()->getHistory($this->menu(['default', 'adminhtml_denied']));

        self::assertSame(['current' => null, 'entries' => []], $history);
        self::assertSame([], $this->stored['entries']);
    }

    private function recentPages(): RecentPages
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('getRouteName')->willReturn('customer');
        $request->method('getControllerName')->willReturn('index');
        $request->method('getActionName')->willReturn('edit');
        $request->method('getUserParams')->willReturn(['id' => '5']);
        $request->method('getQueryValue')->willReturn([]);
        $session = $this->getMockBuilder(Session::class)->disableOriginalConstructor()
            ->onlyMethods(['isLoggedIn', 'getData', '__call'])->getMock();
        $session->method('isLoggedIn')->willReturn(true);
        $session->method('getData')->willReturn(null);
        $session->method('__call')->willReturnCallback(function (string $method, array $args) use ($session) {
            if ($method === 'setData') {
                $this->stored = $args[1];
            }
            return $method === 'getUser' ? $this->createStub(User::class) : $session;
        });
        $permissions = $this->createStub(RecentPagePermissions::class);
        $permissions->method('fingerprint')->willReturn('scope');
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturn('https://admin.test/customer/index/edit/id/5/');

        return new RecentPages($request, $session, $url, $this->createStub(Config::class), $permissions);
    }

    private function menu(array $handles): Menu
    {
        $update = $this->getMockBuilder(Merge::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $update->addHandle($handles);
        $title = $this->createStub(Title::class);
        $title->method('getPageHeading')->willReturn('Jane Doe');
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);
        $layout->method('getBlock')->willReturnMap([['page.title', $title]]);
        $menu = $this->createStub(Menu::class);
        $menu->method('getLayout')->willReturn($layout);

        return $menu;
    }
}
