<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredLegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LayoutProbe;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Laminas\Stdlib\Parameters;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class DiscoveredLegacyGridTest extends TestCase
{
    public function testSkipsUnrelatedPagesBeforeConstructingTheOriginalLayout(): void
    {
        $updates = $this->createMock(ProcessorFactory::class);
        $updates->expects(self::never())->method('create');
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects(self::never())->method('isAllowed');
        $model = $this->model($updates, $this->createStub(LegacyLayoutFactory::class), $authorization);
        $xml = new SimpleXMLElement('<page><body><referenceContainer name="content"><block name="panel"/></referenceContainer></body></page>');

        self::assertNull($model->prepare('vendor_panel_index', $this->createStub(ThemeInterface::class), $this->request(), 'Vendor::view', $xml));
    }

    public function testLeavesOriginalGridAndItsSiblingTogether(): void
    {
        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($this->createStub(ProcessorInterface::class));
        $layout = $this->createMock(LegacyLayout::class);
        $layout->method('getChildNames')->willReturn(['grid', 'vendor.panel']);
        $layout->expects(self::never())->method('getBlock');
        $layouts = $this->createStub(LegacyLayoutFactory::class);
        $layouts->method('create')->willReturn($layout);
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->expects(self::once())->method('isAllowed')->with('Vendor::view')->willReturn(true);
        $model = $this->model($updates, $layouts, $authorization);
        $xml = new SimpleXMLElement('<layout><referenceContainer name="content">'
            . '<block name="grid" class="Magento\Backend\Block\Widget\Grid"/>'
            . '<block name="vendor.panel"/></referenceContainer></layout>');

        self::assertNull($model->prepare('vendor_grid_index', $this->createStub(ThemeInterface::class), $this->request(), null, $xml));
    }

    private function request(): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getUserParams')->willReturn([]);
        $request->method('getQuery')->willReturn(new Parameters());
        return $request;
    }

    private function model(
        ProcessorFactory $updates,
        LegacyLayoutFactory $layouts,
        AuthorizationInterface $authorization
    ): DiscoveredLegacyGrid {
        return new DiscoveredLegacyGrid(
            new LayoutProbe($updates, $layouts),
            new HyvaHandles(),
            $this->createStub(LegacyGrid::class),
            $this->createStub(ListingCompanions::class),
            $authorization,
            $this->createStub(FallbackDiagnostics::class),
            new LayoutPresentation(),
            ['vendor_grid_index' => 'Vendor::view']
        );
    }
}
