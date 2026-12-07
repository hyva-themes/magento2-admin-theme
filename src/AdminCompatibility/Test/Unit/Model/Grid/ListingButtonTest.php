<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListingControls;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Magento\Backend\Block\Widget\Button\SplitButton;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Model\UrlInterface;
use Magento\Backend\Block\Widget\Button\Item;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Controller\Adminhtml\Order\Create\Start;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ListingButtonTest extends TestCase
{
    public function testConfirmedPostKeepsTheOriginalMessageAndUsesThePostControllerAcl(): void
    {
        $url = 'https://shop.test/admin/example/item/refresh/key/signed/';
        $message = 'Refresh the "current" records?';
        $actions = $this->getMockBuilder(PreparedAdminAction::class)->disableOriginalConstructor()
            ->onlyMethods(['getResource'])->getMock();
        $actions->expects(self::once())->method('getResource')->with($url, 'POST', null)
            ->willReturn('Vendor_Demo::refresh');

        $arguments = json_encode($message, JSON_THROW_ON_ERROR) . ', ' . json_encode($url, JSON_THROW_ON_ERROR);
        self::assertSame(
            ['url' => $url, 'resource' => 'Vendor_Demo::refresh', 'postMessage' => $message],
            $actions->confirmedPost("deleteConfirm($arguments, {data: {}})")
        );
        self::assertNull($actions->confirmedPost("deleteConfirm($arguments, {data: {id: 1}})"));
        self::assertNull($actions->confirmedPost("deleteConfirm(buildMessage(), '$url', {data: {}})"));
    }

    public function testOnlyLiteralSameWindowNavigationIsRecognized(): void
    {
        $actions = (new ObjectManager($this))->getObject(PreparedAdminAction::class);
        $url = 'https://shop.test/admin/cms/page/index/store/1/';
        foreach ([
            'window.location = "' . $url . '";', "document.location.href = '$url'",
            'window.location.assign(' . json_encode($url) . ');', "setLocation('$url')",
        ] as $handler) {
            self::assertSame($url, $actions->getNavigationUrl($handler));
        }
        foreach (["location.replace('$url')", "setLocation('$url'); validate()", 'location.href = redirect()'] as $handler) {
            self::assertNull($actions->getNavigationUrl($handler));
        }
    }

    public function testDeclaredButtonAclAppliesOnlyToTheSignedGetController(): void
    {
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getBaseUrl')->willReturn('https://shop.test/');
        $urls->method('getAreaFrontName')->willReturn('admin');
        $urls->method('useSecretKey')->willReturn(true);
        $urls->method('getSecretKey')->willReturn('signed');
        $routes = $this->createStub(ConfigInterface::class);
        $routes->method('getRouteByFrontName')->willReturn('sales');
        $routes->method('getModulesByFrontName')->willReturn(['Magento_Sales']);
        $actions = $this->createStub(ActionList::class);
        $actions->method('get')->willReturn(Start::class);
        $methods = $this->createStub(HttpMethodMap::class);
        $methods->method('getMap')->willReturn(['GET' => HttpGetActionInterface::class, 'POST' => HttpPostActionInterface::class]);
        $resolver = new PreparedAdminAction($urls, $routes, $actions, $methods);
        $url = 'https://shop.test/admin/sales/order_create/start/key/signed/';
        self::assertNull($resolver->getResource($url, 'GET'));
        $filtered = $url . '?filters%5Bstatus%5D=processing#results';
        self::assertSame(['url' => $filtered, 'resource' => 'Magento_Sales::create'], $resolver->toolbarLink($filtered, 'Magento_Sales::create'));
        self::assertNull($resolver->getResource($filtered, 'GET'));
        self::assertNull($resolver->toolbarLink($url . '?key=alternative', 'Magento_Sales::create'));
        $docs = 'https://docs.example.com/vendor/guide?topic=orders#refunds';
        self::assertSame(['url' => $docs, 'resource' => null], $resolver->toolbarLink($docs));
        self::assertNull($resolver->toolbarLink('javascript:void(0)'));
        self::assertSame('Magento_Sales::create', $resolver->getResource($url, 'GET', 'Magento_Sales::create'));
        self::assertNull($resolver->getResource($url, 'POST', 'Magento_Sales::create'));
        self::assertNull($resolver->getResource(str_replace('signed', 'other', $url), 'GET', 'Magento_Sales::create'));
    }

    public function testProductSplitButtonKeepsItsDefaultAndOrderedTypeLinks(): void
    {
        $objects = new ObjectManager($this);
        $urls = [
            'Simple' => 'https://shop.test/admin/catalog/product/new/set/4/type/simple/',
            'Bundle' => 'https://shop.test/admin/catalog/product/new/set/4/type/bundle/',
        ];
        $options = [];
        foreach ($urls as $label => $url) {
            $options[] = ['label' => $label, 'onclick' => "setLocation('$url')", 'default' => $label === 'Simple'];
        }
        $item = new Item([
            'class_name' => SplitButton::class, 'id' => 'add_new_product', 'label' => 'Add Product',
            'options' => $options, 'dropdown_button_aria_label' => 'Choose a product type',
        ]);
        $owner = $this->createStub(Container::class);
        $owner->method('canRender')->willReturn(true);
        $toolbar = $objects->getObject(ToolbarButton::class);
        $toolbar->setData(['button_item' => $item, 'context' => $owner]);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturn(['add_new']);
        $layout->method('getBlock')->willReturn($toolbar);
        $actions = $this->createPartialMock(PreparedAdminAction::class, ['toolbarLink']);
        $actions->method('toolbarLink')->willReturnCallback(static fn (string $url) => ['url' => $url, 'resource' => 'Magento_Catalog::products']);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $companions = $objects->getObject(ListingCompanions::class, ['actions' => $actions, 'authorization' => $acl]);
        [$button] = $companions->toolbarButtons($layout);
        self::assertSame($urls['Simple'], $button['defaultUrl']);
        self::assertSame($urls, array_column($button['options'], 'url', 'label'));
        self::assertSame('Choose a product type', $button['toggleLabel']);
    }

    public function testOriginalToolbarRequiresAnOrdinaryAuthorizedLink(): void
    {
        $url = 'https://shop.test/admin/cms/page/index/store/3/';
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getChildNames')->willReturn(['ordinary']);
        $layout->method('getBlock')->willReturn(false);
        $layout->method('renderElement')->willReturnOnConsecutiveCalls(
            '<li><a class="secondary" title="Open" href="' . $url . '">Manage pages</a></li>',
            '<a href="' . $url . '" data-mage-init="{}">Manage pages</a>'
        );
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('toolbarLink')->willReturnCallback(static fn (string $url) => ['url' => $url, 'resource' => 'Magento_Cms::page']);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $companions = (new ObjectManager($this))->getObject(ListingCompanions::class, [
            'actions' => $actions, 'authorization' => $acl,
        ]);
        $buttons = $companions->toolbarButtons($layout);
        self::assertSame($url, $buttons[0]['url']);
        self::assertSame('Manage pages', $buttons[0]['label']);
        self::assertSame('Open', $buttons[0]['title']);
        self::assertNull($companions->toolbarButtons($layout));
    }

    public function testButtonKeepsItsClassTitleAndOrderAndHonorsBothAcls(): void
    {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getNamespace')->willReturn('example_listing');
        $context->method('getUrl')->willReturnCallback(static fn (string $path): string => 'https://shop.test/' . $path);
        $listing = $this->createStub(UiComponentInterface::class);
        $listing->method('getContext')->willReturn($context);
        $listing->method('getData')->willReturn([
            'late' => ['label' => 'Later', 'url' => 'later', 'sort_order' => 30],
            'denied' => ['label' => 'Denied', 'url' => 'private', 'aclResource' => 'Vendor_Demo::private'],
            'controller' => ['label' => 'Controller denied', 'url' => 'restricted'],
            'early' => ['id' => 'custom', 'label' => 'First', 'title' => 'Open', 'url' => 'first',
                'class' => 'primary vendor-style', 'sort_order' => 10],
        ]);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturnCallback(static fn (string $resource): bool => $resource === 'Vendor_Demo::view');
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('toolbarLink')->willReturnCallback(static fn (string $url): array => [
            'url' => $url, 'resource' => str_ends_with($url, 'restricted') ? 'Vendor_Demo::private' : 'Vendor_Demo::view',
        ]);
        $controls = (new ObjectManager($this))->getObject(DiscoveredListingControls::class, [
            'actions' => $actions, 'authorization' => $acl,
        ]);
        $buttons = $controls->buttons($listing);
        self::assertSame(['First', 'Later'], array_column($buttons, 'label'));
        self::assertSame('custom', $buttons[0]['id']);
        self::assertSame('Open', $buttons[0]['title']);
        self::assertSame('primary vendor-style', $buttons[0]['class']);
        self::assertTrue($buttons[0]['primary']);
    }
}
