<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\UiFormButtons;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Magento\Backend\Model\UrlInterface;
use Magento\Cms\Controller\Adminhtml\Page\Delete;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Request\HttpMethodMap;
use Magento\Framework\App\Route\ConfigInterface;
use Magento\Framework\App\Router\ActionList;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use PHPUnit\Framework\TestCase;

class UiFormButtonsTest extends TestCase
{
    public function testEscapedDeleteUrlMustResolveToAnAuthorizedAdminPost(): void
    {
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getBaseUrl')->willReturn('https://shop.test/');
        $urls->method('getAreaFrontName')->willReturn('admin');
        $urls->method('useSecretKey')->willReturn(true);
        $urls->method('getSecretKey')->willReturn('signed');
        $routes = $this->createStub(ConfigInterface::class);
        $routes->method('getRouteByFrontName')->willReturn('cms');
        $routes->method('getModulesByFrontName')->willReturn(['Magento_Cms']);
        $actions = $this->createStub(ActionList::class);
        $actions->method('get')->willReturn(Delete::class);
        $methods = $this->createStub(HttpMethodMap::class);
        $methods->method('getMap')->willReturn(['POST' => HttpPostActionInterface::class]);
        $acl = $this->createMock(AuthorizationInterface::class);
        $acl->expects(self::once())->method('isAllowed')->with(Delete::ADMIN_RESOURCE)->willReturn(true);
        $buttons = new UiFormButtons(
            $this->createStub(ButtonProviderFactory::class),
            $acl,
            new PreparedAdminAction($urls, $routes, $actions, $methods),
            $this->createStub(UrlInterface::class)
        );
        $url = 'https://shop.test/admin/cms/page/delete/page_id/12/key/signed/';
        $prompt = "Delete this page's content?";
        $escaper = new Escaper();
        $toolbar = static fn (string $target): ?array => $buttons->translate([
            'save' => ['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save']]]],
            'delete' => ['label' => 'Delete', 'on_click' => sprintf(
                "deleteConfirm('%s', '%s', {data: {}})",
                $escaper->escapeJs($prompt),
                $escaper->escapeJs($target)
            )],
        ], 'cms_page_form', '');

        self::assertSame(['label' => 'Delete', 'prompt' => $prompt, 'url' => $url], $toolbar($url)['deletePost']);
        self::assertNull($toolbar(str_replace('shop.test', 'other.test', $url)));
        self::assertNull($toolbar(str_replace('signed', 'wrong', $url)));
    }

    public function testConfirmedDeleteAndScopedNavigationKeepTheirValidatedTargets(): void
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getNavigationUrl')->willReturnMap([["location.href = '/reply';", '/reply']]);
        $actions->method('getResource')->willReturnMap([
            ['/reply', 'GET', null, 'Vendor_Blog::save'],
            ['/delete', 'POST', null, 'Vendor_Blog::delete'],
        ]);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $buttons = new UiFormButtons(
            $this->createStub(ButtonProviderFactory::class),
            $acl,
            $actions,
            $this->createStub(UrlInterface::class)
        );
        $toolbar = ['save' => ['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save']]]]];
        $prepared = $buttons->translate($toolbar + [
            'reply' => ['label' => 'Reply', 'on_click' => "location.href = '/reply';"],
            'delete' => ['label' => 'Delete', 'on_click' => "deleteConfirm('Confirm?', '/delete')"],
        ], 'comment', '/save');
        self::assertSame([['label' => 'Reply', 'url' => '/reply']], $prepared['links']);
        self::assertSame('/delete', $prepared['deletePost']['url']);
        self::assertNull($buttons->translate($toolbar + ['reply' => ['label' => 'Reply', 'on_click' => 'vendor.open()']], 'comment', '/save'));
        self::assertNull($buttons->translate($toolbar + ['reply' => ['label' => 'Reply', 'url' => '/unknown']], 'comment', '/save'));
    }

    public function testButtonsDeclaredInFormXmlKeepTheirStockBehaviour(): void
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getResource')->willReturnMap([['/index', 'GET', null, 'Vendor_Events::providers']]);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $buttons = new UiFormButtons(
            $this->createStub(ButtonProviderFactory::class),
            $acl,
            $actions,
            $this->createStub(UrlInterface::class)
        );
        $save = ['save' => ['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save']]]]];
        $declared = [
            'back' => ['url' => '/index', 'class' => 'back', 'label' => 'Back', 'name' => 'back'],
            // Magento's form button adapter resets the form from the button with the id "reset".
            'reset' => ['class' => 'reset', 'label' => 'Reset', 'name' => 'reset'],
        ];

        $prepared = $buttons->translate($declared + $save, 'event_provider_form', '/save');

        self::assertSame('/index', $prepared['backUrl']);
        self::assertTrue($prepared['reset']);
        self::assertSame('Save', $prepared['saveLabel']);
        self::assertNull($buttons->translate(
            ['reset' => ['label' => 'Reset', 'name' => 'other']] + $save,
            'event_provider_form',
            '/save'
        ));
        self::assertNull($buttons->translate(
            ['reset' => ['label' => 'Reset', 'on_click' => 'vendor.reset()']] + $save,
            'event_provider_form',
            '/save'
        ));
    }

    public function testRoutePathOfAButtonDeclaredInFormXmlBecomesItsAddress(): void
    {
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('getResource')->willReturnMap([
            ['https://shop.test/admin/vendor/item/index/', 'GET', null, 'Vendor_Items::items'],
        ]);
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $urls = $this->createMock(UrlInterface::class);
        $urls->expects(self::once())->method('getUrl')->with('*/*/')
            ->willReturn('https://shop.test/admin/vendor/item/index/');
        $buttons = new UiFormButtons($this->createStub(ButtonProviderFactory::class), $acl, $actions, $urls);

        $prepared = $buttons->translate([
            'back' => ['url' => '*/*/', 'class' => 'back', 'label' => 'Back', 'name' => 'back'],
            'save' => ['label' => 'Save', 'data_attribute' => ['mage-init' => ['button' => ['event' => 'save']]]],
        ], 'vendor_item_form', '/save');

        self::assertSame('https://shop.test/admin/vendor/item/index/', $prepared['backUrl']);
    }

    public function testPlainButtonWithTheSaveIdSavesTheForm(): void
    {
        $acl = $this->createStub(AuthorizationInterface::class);
        $acl->method('isAllowed')->willReturn(true);
        $buttons = new UiFormButtons(
            $this->createStub(ButtonProviderFactory::class),
            $acl,
            $this->createStub(PreparedAdminAction::class),
            $this->createStub(UrlInterface::class)
        );

        // Support > System Report: a button provider that returns only a label and a class.
        $prepared = $buttons->translate(
            ['save' => ['label' => 'Create', 'class' => 'save primary']],
            'support_report_new_form',
            '/save'
        );

        self::assertSame('Create', $prepared['saveLabel']);
        self::assertNull($buttons->translate(
            ['save' => ['label' => 'Create', 'on_click' => 'vendor.create()']],
            'support_report_new_form',
            '/save'
        ));
        self::assertNull($buttons->translate(
            ['create' => ['label' => 'Create', 'class' => 'save primary', 'data_attribute' => ['role' => 'x']]],
            'support_report_new_form',
            '/save'
        ));
    }
}
