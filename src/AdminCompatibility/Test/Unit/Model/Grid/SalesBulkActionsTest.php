<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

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
    private const ARCHIVE = [
        'sales_order_grid' => [
            'add_order_to_archive' => [
                'path' => 'sales/archive/massAdd',
                'resource' => 'Magento_SalesArchive::add',
                'message' => 'Move the selected orders to the archive?',
            ],
        ],
    ];

    public function testAnActionNobodyRegisteredMakesTheGridFallBack(): void
    {
        $this->assertNull($this->translate([], [$this->action('add_order_to_archive', 'sales/archive/massAdd')]));
    }

    public function testARegisteredActionIsOfferedWithItsConfirmation(): void
    {
        $bulk = $this->translate(self::ARCHIVE, [
            $this->action('cancel', 'sales/order/massCancel'),
            $this->action('add_order_to_archive', 'sales/archive/massAdd'),
        ]);

        $this->assertIsArray($bulk);
        $actions = $bulk['actions'];
        $this->assertSame(['cancel', 'add_order_to_archive'], array_keys($actions));
        $this->assertSame('url:sales/archive/massAdd', $actions['add_order_to_archive']['url']);
        $this->assertSame('Move the selected orders to the archive?', (string) $actions['add_order_to_archive']['message']);
        $this->assertFalse($actions['add_order_to_archive']['download']);
        $this->assertTrue((new SalesBulkActions($this->allow(true), $this->urls(), self::ARCHIVE))
            ->ownsAction('sales_order_grid', 'add_order_to_archive', []));
        $this->assertFalse((new SalesBulkActions($this->allow(true), $this->urls(), self::ARCHIVE))
            ->ownsAction('sales_order_invoice_grid', 'add_order_to_archive', []));
    }

    public function testARegisteredActionPointingElsewhereStillFallsBack(): void
    {
        $this->assertNull($this->translate(self::ARCHIVE, [$this->action('add_order_to_archive', 'sales/archive/other')]));
    }

    public function testARegisteredActionTheAdminMayNotUseIsLeftOut(): void
    {
        $bulk = $this->translate(self::ARCHIVE, [$this->action('add_order_to_archive', 'sales/archive/massAdd')], false);

        $this->assertSame([], $bulk);
    }

    public function testAnIncompleteRegistrationIsIgnored(): void
    {
        $actions = ['sales_order_grid' => ['add_order_to_archive' => ['path' => 'sales/archive/massAdd']]];

        $this->assertNull($this->translate($actions, [$this->action('add_order_to_archive', 'sales/archive/massAdd')]));
    }

    /**
     * @param array<string, mixed> $registered
     * @param array<int, array<string, mixed>> $actions
     */
    private function translate(array $registered, array $actions, bool $allowed = true): ?array
    {
        $massAction = $this->createMock(MassAction::class);
        $massAction->method('getData')->willReturnMap([
            ['config/componentDisabled', null, null],
            ['config/visible', null, null],
            ['config/component', null, 'Magento_Ui/js/grid/massactions'],
        ]);
        $massAction->method('getConfiguration')->willReturn(['actions' => $actions]);
        $context = $this->createMock(ContextInterface::class);
        $context->method('getRequestParam')->willReturnCallback(static fn (string $key, mixed $default = null) => $default);
        $massAction->method('getContext')->willReturn($context);
        $selection = $this->createMock(Selection::class);
        $selection->method('getData')->willReturnMap([['config/indexField', null, 'entity_id']]);
        $columns = $this->createMock(Columns::class);
        $columns->method('getChildComponents')->willReturn(['ids' => $selection]);

        $bulkActions = new SalesBulkActions($this->allow($allowed), $this->urls(), $registered);
        return $bulkActions->translate($massAction, $columns, 'sales_order_grid', ['id' => 'entity_id']);
    }

    private function action(string $type, string $path): array
    {
        return ['type' => $type, 'url' => 'url:' . $path, 'label' => ucfirst($type), 'component' => 'uiComponent'];
    }

    private function allow(bool $allowed): AuthorizationInterface
    {
        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturnCallback(
            static fn (string $resource): bool => $resource !== 'Magento_SalesArchive::add' || $allowed
        );
        return $authorization;
    }

    private function urls(): UrlInterface
    {
        $urls = $this->createMock(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(static fn (string $path): string => 'url:' . $path);
        return $urls;
    }
}
