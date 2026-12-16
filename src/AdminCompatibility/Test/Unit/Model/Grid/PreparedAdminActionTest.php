<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\App\Action;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Page\Delete;
use Magento\Cms\Controller\Adminhtml\Page\Edit;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;
use PHPUnit\Framework\TestCase;

/**
 * A controller that keeps the default ADMIN_RESOURCE and authorises in _isAllowed() (Fooman's PDF mass actions) is a
 * real admin target whose ACL is decided on dispatch; a URL that reaches no such controller is no target at all.
 */
class PreparedAdminActionTest extends TestCase
{
    private const URL = 'https://shop.test/admin/vendor/order/pdfinvoices/key/signed/';

    public function testTellsAControllerThatAuthorisesAtDispatchFromNoController(): void
    {
        // A controller class with Magento's default ADMIN_RESOURCE and no HTTP method interface.
        $dispatch = $this->getMockBuilder(Action::class)->disableOriginalConstructor()->getMock()::class;

        self::assertSame(
            ['url' => self::URL, 'resource' => null],
            $this->prepared($dispatch)->adminTarget(self::URL, 'POST')
        );
        // getResource() keeps answering null for it, so callers that need a resource still refuse it.
        self::assertNull($this->prepared($dispatch)->getResource(self::URL, 'POST'));
        // With $atDispatch a toolbar control keeps it, without one it does not.
        $handler = sprintf('deleteConfirm("Delete?", "%s", {data: {}})', self::URL);
        self::assertNull($this->prepared($dispatch)->confirmedPost($handler));
        self::assertSame(
            ['url' => self::URL, 'resource' => null, 'postMessage' => 'Delete?'],
            $this->prepared($dispatch)->confirmedPost($handler, null, true)
        );

        self::assertSame(
            ['url' => self::URL, 'resource' => Delete::ADMIN_RESOURCE],
            $this->prepared(Delete::class)->adminTarget(self::URL, 'POST')
        );
        foreach ([
            'no controller' => [null, self::URL],
            'GET only' => [Edit::class, self::URL],
            'wrong key' => [$dispatch, str_replace('signed', 'forged', self::URL)],
            'other origin' => [$dispatch, str_replace('shop.test', 'other.test', self::URL)],
            'outside the admin' => [$dispatch, str_replace('/admin/', '/shop/', self::URL)],
        ] as $case => [$class, $url]) {
            self::assertNull($this->prepared($class)->adminTarget($url, 'POST'), $case);
        }
    }

    private function prepared(?string $class): PreparedAdminAction
    {
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getBaseUrl')->willReturn('https://shop.test/');
        $urls->method('getAreaFrontName')->willReturn('admin');
        $urls->method('useSecretKey')->willReturn(true);
        $urls->method('getSecretKey')->willReturn('signed');
        $routes = $this->createStub(ConfigInterface::class);
        $routes->method('getRouteByFrontName')->willReturn('vendor');
        $routes->method('getModulesByFrontName')->willReturn(['Vendor_Pdf']);
        $actions = $this->createStub(ActionList::class);
        $actions->method('get')->willReturn($class);
        $methods = $this->createStub(HttpMethodMap::class);
        $methods->method('getMap')->willReturn([
            'GET' => HttpGetActionInterface::class, 'POST' => HttpPostActionInterface::class,
        ]);

        return new PreparedAdminAction($urls, $routes, $actions, $methods);
    }
}
