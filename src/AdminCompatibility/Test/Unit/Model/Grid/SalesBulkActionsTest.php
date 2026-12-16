<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\SalesBulkActions;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;
use PHPUnit\Framework\TestCase;

class SalesBulkActionsTest extends TestCase
{
    private const ROUTE = 'sales/document/print';
    private const ORIGINAL = '/admin/sales/document/print/';
    private const REPLACEMENT = '/admin/vendor/document/print/';

    public function testDownloadKeepsTheVerifiedReplacementAndSelection(): void
    {
        $bulk = $this->translate(self::REPLACEMENT);
        self::assertSame('selected', $bulk['field']);
        self::assertTrue($bulk['excludedSelection']);
        $action = $bulk['actions']['print'];
        self::assertTrue($action['download']);
        self::assertSame(self::REPLACEMENT, $action['url']);
        self::assertSame('documents', $action['fields']['namespace']);
        self::assertSame('123', $action['fields']['filters[increment_id]']);
    }

    public function testBothTheOriginalAndReplacementPermissionsApply(): void
    {
        self::assertSame([], $this->translate(self::REPLACEMENT, denied: 'Sales::print'));
        self::assertSame([], $this->translate(self::REPLACEMENT, denied: 'Vendor::print'));
    }

    public function testReplacementCanCheckPermissionAtDispatch(): void
    {
        $url = '/admin/vendor/dispatch/';
        self::assertSame($url, $this->translate($url)['actions']['print']['url']);
        self::assertSame([], $this->translate($url, denied: 'Sales::print'));
    }

    public function testOnlyVerifiedUnscopedDownloadsCanChangeTarget(): void
    {
        self::assertNull($this->translate('/unknown/'));
        self::assertNull($this->translate(self::REPLACEMENT, download: false));
        self::assertNull($this->translate(self::REPLACEMENT, scope: ['order_id' => 42]));
        self::assertSame(self::ORIGINAL, $this->translate(self::ORIGINAL)['actions']['print']['url']);
    }

    private function translate(string $url, bool $download = true, array $scope = [], string $denied = ''): ?array
    {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getRequestParam')->willReturnMap([
            ['search', '', ''], ['filters', [], ['increment_id' => '123']],
        ]);
        $component = $this->createStub(MassAction::class);
        $component->method('getContext')->willReturn($context);
        $component->method('getData')->willReturnMap([['config/component', null, 'Magento_Ui/js/grid/massactions']]);
        $component->method('getConfiguration')->willReturn(['actions' => [[
            'type' => 'print', 'label' => 'Print', 'url' => $url, 'component' => 'uiComponent',
        ] + ($scope ? ['pdfAction' => self::ROUTE] : [])]]);
        $selection = $this->createStub(Selection::class);
        $selection->method('getData')->willReturnMap([['config/indexField', null, 'entity_id']]);
        $columns = $this->createStub(Columns::class);
        $columns->method('getChildComponents')->willReturn([$selection]);

        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturn(self::ORIGINAL);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(static fn ($resource) => $resource !== $denied);
        $targets = $this->createStub(PreparedAdminAction::class);
        $targets->method('adminTarget')->willReturnMap([
            [self::REPLACEMENT, 'POST', null, ['url' => self::REPLACEMENT, 'resource' => 'Vendor::print']],
            ['/admin/vendor/dispatch/', 'POST', null, ['url' => '/admin/vendor/dispatch/', 'resource' => null]],
        ]);
        $translator = new SalesBulkActions($authorization, $urls, ['documents' => ['print' => [
            'route' => self::ROUTE, 'resource' => 'Sales::print', 'download' => $download,
        ]]], $targets);
        return $translator->translate($component, $columns, 'documents', ['id' => 'entity_id', 'scope' => $scope]);
    }
}
