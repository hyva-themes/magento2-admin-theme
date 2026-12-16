<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListingControls;
use Hyva\AdminCompatibility\Model\Grid\ListingEditor;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Catalog\Ui\Component\Product\MassAction as ProductMassAction;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Control\ButtonProviderFactory;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;
use PHPUnit\Framework\TestCase;

class DiscoveredBulkActionsTest extends TestCase
{
    private const ACTION = [
        'type' => 'vendor_mark', 'url' => '/admin/vendor/product/massMark/', 'label' => 'Vendor: mark',
        'component' => 'uiComponent', 'confirm' => ['title' => 'Vendor', 'message' => 'Mark the selected records?'],
    ];

    public function testAddsAnotherModulesActionToAListingWhoseMassActionIsNotMagentosClass(): void
    {
        // The product grid's mass action is Magento\Catalog\Ui\Component\Product\MassAction, which does not extend
        // Magento\Ui\Component\MassAction; an action another module adds to it is still a plain confirmed post.
        [$massAction, $columns, $controls] = $this->listing(
            ProductMassAction::class,
            'Magento_Ui/js/grid/columns/multiselect'
        );

        $bulk = $controls->bulkActions($massAction, $columns, 'product_listing', [], false, [self::ACTION], []);

        self::assertSame('entity_id', $bulk['id']);
        self::assertSame(['vendor_mark'], array_keys($bulk['actions']));
        self::assertSame('/admin/vendor/product/massMark/', $bulk['actions']['vendor_mark']['url']);
        self::assertSame('Mark the selected records?', $bulk['actions']['vendor_mark']['message']);
        self::assertSame('product_listing', $bulk['actions']['vendor_mark']['fields']['namespace']);
        self::assertSame([], $controls->bulkActions(null, $columns, 'product_listing', [], false, [], []));
    }

    public function testAcceptsADeclaredSelectionComponentOnly(): void
    {
        // Magento's sales grids select rows with Magento_Sales/js/grid/columns/multiselect.
        $sales = 'Magento_Sales/js/grid/columns/multiselect';
        [$massAction, $columns, $controls] = $this->listing(MassAction::class, $sales);
        self::assertNull(
            $controls->bulkActions($massAction, $columns, 'sales_order_grid', [], false, [self::ACTION], [])
        );

        [$massAction, $columns, $controls] = $this->listing(MassAction::class, $sales, [$sales => true]);
        $bulk = $controls->bulkActions($massAction, $columns, 'sales_order_grid', [], false, [self::ACTION], []);
        self::assertSame(['vendor_mark'], array_keys($bulk['actions']));
    }

    public function testKeepsAnActionThatGivesItsSortOrder(): void
    {
        // Adobe Commerce's sales archive adds Move to Archive with a sortOrder in the action's settings.
        $sales = 'Magento_Sales/js/grid/columns/multiselect';
        [$massAction, $columns, $controls] = $this->listing(MassAction::class, $sales, [$sales => true]);
        $archive = [
            'component' => 'uiComponent', 'label' => 'Move to Archive', 'type' => 'add_order_to_archive',
            'url' => '/admin/sales/archive/massAdd/', 'sortOrder' => '1',
        ];

        $bulk = $controls->bulkActions($massAction, $columns, 'sales_order_grid', [], false, [$archive], []);

        self::assertSame(['add_order_to_archive'], array_keys($bulk['actions']));
        self::assertSame('/admin/sales/archive/massAdd/', $bulk['actions']['add_order_to_archive']['url']);
    }

    public function testDropsMagentosTemplateFlagWhereItLeavesNoTemplateToEvaluate(): void
    {
        [$massAction, $columns, $controls] = $this->listing(
            ProductMassAction::class,
            'Magento_Ui/js/grid/columns/multiselect'
        );
        $flagged = ['label' => 'Vendor: ${ mark }', '__disableTmpl' => true, 'confirm' => [
            'title' => 'Vendor', 'message' => 'Mark ${ all }?', '__disableTmpl' => ['message' => true],
        ]] + self::ACTION;

        $bulk = $controls->bulkActions($massAction, $columns, 'product_listing', [], false, [$flagged], []);

        self::assertSame('Vendor: ${ mark }', $bulk['actions']['vendor_mark']['label']);
        self::assertSame('Mark ${ all }?', $bulk['actions']['vendor_mark']['message']);

        // Magento still evaluates a templated string the flag leaves out, so the original grid stays.
        foreach ([['__disableTmpl' => false], ['confirm' => ['__disableTmpl' => true]]] as $override) {
            $action = $override + $flagged;
            self::assertNull(
                $controls->bulkActions($massAction, $columns, 'product_listing', [], false, [$action], []),
                json_encode($override)
            );
        }
    }

    public function testKeepsAnActionWhoseControllerAuthorisesAtDispatch(): void
    {
        // Fooman's Print Invoices posts to a controller that keeps the default ADMIN_RESOURCE and checks the ACL in
        // _isAllowed(): Magento's grid shows it to everyone and the controller decides, so the native grid does too.
        $sales = 'Magento_Sales/js/grid/columns/multiselect';
        $print = [
            'type' => 'fooman_order_pdfinvoices', 'label' => 'Print Invoices', 'component' => 'uiComponent',
            'url' => '/admin/fooman_pdfcustomiser/order/pdfinvoices/',
        ];
        $target = ['url' => $print['url'], 'resource' => null];
        [$massAction, $columns, $controls] = $this->listing(MassAction::class, $sales, [$sales => true], $target);

        $bulk = $controls->bulkActions($massAction, $columns, 'sales_order_grid', [], false, [$print], []);

        self::assertSame(['fooman_order_pdfinvoices'], array_keys($bulk['actions']));
        self::assertTrue($bulk['actions']['fooman_order_pdfinvoices']['direct']);

        // A URL that reaches no admin controller accepting the post still keeps the original grid.
        [$massAction, $columns, $controls] = $this->listing(MassAction::class, $sales, [$sales => true], null);
        self::assertNull(
            $controls->bulkActions($massAction, $columns, 'sales_order_grid', [], false, [$print], [])
        );
    }

    public function testTreeOptionsKeepTheirIndividualPostTargetsAndPermissions(): void
    {
        $group = ['type' => 'assign', 'label' => 'Assign', 'component' => 'uiComponent'];
        $options = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return [
                    ['type' => 'none', 'label' => 'None', 'url' => '/admin/assign/id/0/', '__disableTmpl' => true],
                    ['type' => 'one', 'label' => 'One', 'url' => '/admin/assign/id/1/', 'aclResource' => 'Vendor::deny'],
                ];
            }
        };
        [$mass, $columns, $controls] = $this->listing(
            MassAction::class,
            'Magento_Ui/js/grid/columns/multiselect',
            tree: true
        );
        $translate = static fn ($children) => $controls->bulkActions(
            $mass,
            $columns,
            'records',
            [],
            false,
            [$group + ['actions' => $children]],
            []
        );
        $items = $translate($options)['actions']['assign']['children'];
        self::assertSame(['none'], array_keys($items));
        self::assertSame('/admin/assign/id/0/', $items['none']['url']);
        self::assertSame('records', $items['none']['fields']['namespace']);
        self::assertTrue($items['none']['direct']);
        self::assertSame([], $translate([]));
        self::assertNull($translate([['callback' => 'custom'] + self::ACTION]));
        self::assertNull($translate([$group + ['actions' => $options]]));
    }

    private function listing(
        string $massActionClass,
        string $selector,
        array $selectionComponents = [],
        ?array $target = ['url' => '', 'resource' => 'Magento_Catalog::products'],
        bool $tree = false
    ): array {
        $context = $this->createStub(ContextInterface::class);
        $context->method('getRequestParam')->willReturnArgument(1);
        $massAction = $this->createStub($massActionClass);
        $massAction->method('getContext')->willReturn($context);
        $massAction->method('getData')->willReturnMap([
            ['config/componentDisabled', null, null],
            ['config/visible', null, null],
            ['config/component', null, $tree ? 'Magento_Ui/js/grid/tree-massactions' : 'Magento_Ui/js/grid/massactions'],
        ]);
        $selection = $this->createStub(Selection::class);
        $selection->method('getData')->willReturnMap([
            ['config/indexField', null, 'entity_id'],
            ['config/component', null, $selector],
            ['config/componentDisabled', null, null],
        ]);
        $columns = $this->createStub(Columns::class);
        $columns->method('getChildComponents')->willReturn(['ids' => $selection]);
        $actions = $this->createStub(PreparedAdminAction::class);
        $actions->method('adminTarget')->willReturn($target);
        $authorization = $this->createMock(AuthorizationInterface::class);
        // Only a resource the target names is checked; a target without one asks nothing.
        $authorization->expects(isset($target['resource']) ? self::any() : self::never())
            ->method('isAllowed')->willReturnCallback(static fn ($resource) => $resource !== 'Vendor::deny');
        $controls = new DiscoveredListingControls(
            $actions,
            $authorization,
            $this->createStub(ListingEditor::class),
            $this->createStub(ButtonProviderFactory::class),
            $this->createStub(FallbackDiagnostics::class),
            [],
            [],
            $selectionComponents
        );

        return [$massAction, $columns, $controls];
    }
}
