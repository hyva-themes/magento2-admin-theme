<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Observer;

use Hyva\AdminCompatibility\Model\Routing\ProductFormPage;
use Hyva\AdminCompatibility\Model\Routing\ProductFrame;
use Hyva\AdminCompatibility\Observer\AddTranslatedLayout;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Event\Observer;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Model\Layout\Merge;
use PHPUnit\Framework\TestCase;

class AddTranslatedLayoutTest extends TestCase
{
    public function testAddsTheRouteHandleToTheNativePage(): void
    {
        $update = $this->update(['default', 'customer_index_edit']);

        $this->observer()->execute($this->event('customer_index_edit', $update));

        self::assertSame(['default', 'customer_index_edit', 'hyva_admin_customer_form'], $update->getHandles());
    }

    public function testAddsNoRouteHandleToTheAccessDeniedPage(): void
    {
        // Magento renders the denied page under the requested action's name after the route was prepared.
        $update = $this->update(['default', 'adminhtml_denied']);

        $this->observer()->execute($this->event('customer_index_edit', $update));

        self::assertSame(['default', 'adminhtml_denied'], $update->getHandles());
    }

    public function testAddsNoProductFrameToTheAccessDeniedPage(): void
    {
        $update = $this->update(['default', 'adminhtml_denied']);

        $this->observer([ProductFrame::PARAM => '1'])->execute($this->event(ProductFormPage::EDIT_ACTION, $update));

        self::assertSame(['default', 'adminhtml_denied'], $update->getHandles());
    }

    public function testAddsTheProductFrameWhenAllowed(): void
    {
        $update = $this->update(['default', ProductFormPage::EDIT_ACTION]);

        $this->observer([ProductFrame::PARAM => '1'])->execute($this->event(ProductFormPage::EDIT_ACTION, $update));

        self::assertSame(['default', ProductFormPage::EDIT_ACTION, 'hyva_admin_product_frame'], $update->getHandles());
    }

    private function observer(array $params = []): AddTranslatedLayout
    {
        $theme = $this->createStub(ThemeInterface::class);
        $theme->method('getFullPath')->willReturn(SelectTheme::SHELL_THEME);
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($theme);
        $request = $this->createStub(Http::class);
        $request->method('getParam')->willReturnCallback(static fn (string $name) => $params[$name] ?? null);
        $currentTheme = $this->createStub(CurrentTheme::class);
        $currentTheme->method('isSwitchedOn')->willReturn(true);
        $registry = new RouteRegistry($this->createStub(ObjectManagerInterface::class), [
            'customer_index_edit' => ['layout' => 'hyva_admin_customer_form'],
            ProductFormPage::EDIT_ACTION => ['layout' => 'hyva_admin_product_form'],
        ]);

        return new AddTranslatedLayout($design, new ResetTheme(), $request, $registry, $currentTheme);
    }

    private function update(array $handles): Merge
    {
        $update = $this->getMockBuilder(Merge::class)->disableOriginalConstructor()->onlyMethods([])->getMock();
        $update->addHandle($handles);

        return $update;
    }

    private function event(string $action, Merge $update): Observer
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getUpdate')->willReturn($update);

        return new Observer(['full_action_name' => $action, 'layout' => $layout]);
    }
}
