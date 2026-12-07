<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\App\AbstractAction;
use Magento\Backend\Controller\Adminhtml\Dashboard\Index as Dashboard;
use Magento\Backend\Controller\Adminhtml\Index\Index;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;
use PHPUnit\Framework\TestCase;

class PreparedAdminActionTest extends TestCase
{
    public function testDynamicResourcesMatchOnlyTheConfiguredMethodAndController(): void
    {
        $actions = new PreparedAdminAction(
            $this->createStub(UrlInterface::class),
            $this->createStub(ConfigInterface::class),
            $this->createStub(ActionList::class),
            $this->createStub(HttpMethodMap::class),
            dynamicResources: [
                'GET' => [Index::class => 'Example_Blog::comment', Dashboard::class => 'Example_Blog::other'],
                'PUT' => [Index::class => AbstractAction::ADMIN_RESOURCE],
                'DELETE' => [Index::class => 'invalid'],
            ]
        );
        self::assertSame('Example_Blog::comment', $actions->resourceForController(Index::class, 'GET'));
        self::assertSame('Example_Blog::comment', $actions->resourceForController(strtolower(Index::class), 'GET'));
        self::assertSame(Dashboard::ADMIN_RESOURCE, $actions->resourceForController(Dashboard::class, 'GET'));
        self::assertNull($actions->resourceForController(Index::class, 'POST'));
        self::assertNull($actions->resourceForController(Index::class, 'PUT'));
        self::assertNull($actions->resourceForController(Index::class, 'DELETE'));
        self::assertNull($actions->resourceForController($this->createStub(Index::class)::class, 'GET'));
    }
}
