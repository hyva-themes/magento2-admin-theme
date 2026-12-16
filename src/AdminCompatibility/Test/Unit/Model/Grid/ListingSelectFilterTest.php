<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\CellTemplates;
use Hyva\AdminCompatibility\Model\Grid\ListingColumns;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminCompatibility\Model\Grid\View\Snapshot;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Select;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\Column;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ListingSelectFilterTest extends TestCase
{
    private ListingColumns $translator;

    protected function setUp(): void
    {
        $templates = $this->createStub(CellTemplates::class);
        $templates->method('resolve')->willReturn(null);
        $this->translator = new ListingColumns(
            $this->createStub(PreparedHtml::class),
            $this->createStub(FallbackDiagnostics::class),
            $templates
        );
    }

    public function testStandardSingleSelectsKeepTheirOwnOptionsAndCaption(): void
    {
        $options = [['label' => 'Pending', 'value' => 'pending']];
        $uiSelect = [
            'component' => 'Magento_Ui/js/form/element/ui-select', 'template' => 'ui/grid/filters/elements/ui-select',
            'multiple' => false, 'options' => $options, 'caption' => 'Any status',
        ];
        $traditional = [
            'component' => 'Magento_Ui/js/form/element/select', 'template' => 'ui/grid/filters/field',
            'imports' => ['visible' => 'ns = ${ $.ns }, index = ${ $.index }:visible'],
            'options' => $options, 'caption' => 'Any status',
        ];
        foreach ([$traditional, $uiSelect] as $settings) {
            foreach ([Select::class, Column::class] as $class) {
                $config = $class === Select::class ? $settings : ['filter' => ['filterType' => 'select'] + $settings];
                $result = $this->getFilter($class, $config);
                self::assertSame('select', $result['type']);
                self::assertSame($options, $result['options']);
                self::assertSame('Any status', $result['caption']);
            }
        }
    }

    public function testLocalUiSelectCarriesMultipleValuesThroughTheRequestAndSavedViews(): void
    {
        $settings = [
            'component' => 'Magento_Ui/js/form/element/ui-select',
            'template' => 'ui/grid/filters/field',
            'elementTmpl' => 'ui/grid/filters/elements/ui-select',
            'filterOptions' => true,
            'options' => [['label' => 'Draft', 'value' => '0'], ['label' => 'Published', 'value' => '1']],
        ];
        $filter = $this->getFilter(Select::class, $settings);
        self::assertTrue($filter['multiple']);
        self::assertSame($settings['options'], $filter['options']);
        self::assertFalse($this->getFilter(Select::class, $settings + ['searchUrl' => 'vendor/search']));
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnCallback(
            static fn ($name) => $name === 'filters' ? ['status' => ['0', '1']] : null
        );
        $input = new ListingInput();
        $query = $input->read($request, [], ['status' => $filter], false);
        self::assertSame(['status' => ['0', '1']], $query['filters']);
        $filter['multiple'] = false;
        self::assertNull($input->read($request, [], ['status' => $filter], false));
        self::assertNull($input->read($request, [], ['status' => ['type' => 'textRange']], false));

        $views = new Snapshot();
        $snapshot = $views->fromState($query, null, ['pageSize' => 20]);
        self::assertSame(['filters' => $query['filters']], $snapshot);
        self::assertSame($snapshot, $views->restrict($snapshot, ['filters' => ['status' => 'select-multiple']]));
        self::assertSame([], $views->restrict($snapshot, ['filters' => ['status' => 'select']]));
        self::assertNull($views->normalise(['filters' => ['status' => [['bad']]]]));
    }

    public function testCustomAndUndeclaredMultiValueFiltersRequireTheirOwnAdapter(): void
    {
        foreach ([
            ['component' => 'Vendor_Module/js/filter'],
            ['template' => 'Vendor_Module/filters/status'],
            ['elementTmpl' => 'Vendor_Module/filters/status'],
            ['multiple' => true],
            ['component' => 'Magento_Ui/js/form/element/ui-select'],
            ['searchUrl' => 'vendor/status/search'],
            ['imports' => ['options' => 'customProvider:choices']],
        ] as $settings) {
            self::assertFalse($this->getFilter(Select::class, $settings));
            self::assertFalse($this->getFilter(Column::class, ['filter' => ['filterType' => 'select'] + $settings]));
        }
        self::assertFalse($this->getFilter(Column::class, ['filter' => ['component' => 'Vendor_Module/js/filter']]));
    }

    public function testToolbarPresetAppliesOnlyToTheGeneratedSelectFiltersItOwns(): void
    {
        $objects = new ObjectManager($this);
        $context = $this->createStub(ContextInterface::class);
        $options = [['value' => 'draft', 'label' => 'Draft']];
        $base = ['component' => 'Magento_Ui/js/grid/columns/column', 'label' => 'Status', 'options' => $options];
        $column = $objects->getObject(Column::class, [
            'context' => $context, 'data' => ['name' => 'status', 'config' => $base + ['filter' => 'select']],
        ]);
        $columns = $objects->getObject(Columns::class, ['context' => $context, 'components' => ['status' => $column]]);
        $stock = ['template' => 'ui/grid/filters/elements/ui-select', 'component' => 'Magento_Ui/js/form/element/ui-select'];
        $custom = ['component' => 'Vendor_Module/js/filter-status'];
        $group = $objects->getObject(Filters::class, ['context' => $context]);
        $group->setData('config', ['templates' => ['filters' => ['select' => $stock]]]);
        self::assertSame($options, $this->translator->translate($columns, filterGroup: $group)['status']['filter']['options']);

        $group->setData('config', ['templates' => ['filters' => ['select' => $custom]]]);
        self::assertNull($this->translator->translate($columns, filterGroup: $group));
        $column->setData('config', $base + ['filter' => 'text']);
        self::assertSame('text', $this->translator->translate($columns, filterGroup: $group)['status']['filter']['type']);
        $column->setData('config', $base + ['filter' => ['filterType' => 'select', 'component' => 'Magento_Ui/js/form/element/select']]);
        self::assertSame('select', $this->translator->translate($columns, filterGroup: $group)['status']['filter']['type']);

        $column->setData('config', $base + ['filter' => 'select']);
        $explicit = $objects->getObject(Select::class, ['context' => $context, 'data' => ['name' => 'status']]);
        $group = $objects->getObject(Filters::class, [
            'context' => $context, 'components' => ['status' => $explicit],
            'data' => ['config' => ['templates' => ['filters' => ['select' => $custom]]]],
        ]);
        self::assertNull($this->translator->translate($columns, filterGroup: $group)['status']['filter']);
    }

    private function getFilter(string $class, array $config): array|false|null
    {
        $component = (new ObjectManager($this))->getObject($class, [
            'context' => $this->createStub(ContextInterface::class),
            'data' => ['name' => 'status', 'config' => $config],
        ]);
        return $this->translator->getFilter($component);
    }
}
