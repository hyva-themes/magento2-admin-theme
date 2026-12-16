<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\Renderer\Rows;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\Theme\Block\Adminhtml\Form\Field\DeferredAlpineComponents;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Element\Context;
use Magento\Framework\View\Element\Html\Select;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Any Magento field array renders as the shared rows control without DI, posting the names Magento's table posts;
 * a field array whose cells the rows control cannot reproduce keeps the original form.
 */
// Magento's unit-test object manager builds block contexts from mocks.
#[AllowMockObjectsWithoutExpectations]
class RowsTest extends TestCase
{
    private const NAME = 'groups[js][fields][deferred_components][value]';

    private ObjectManager $objects;

    protected function setUp(): void
    {
        $this->objects = new ObjectManager($this);
        // Magento's block constructors fetch optional helpers from the application object manager.
        $application = $this->createStub(ObjectManagerInterface::class);
        $application->method('get')->willReturnCallback(fn (string $class) => $this->createStub($class));
        \Magento\Framework\App\ObjectManager::setInstance($application);
    }

    public function testHyvaThemeDeferredComponentsResolveToRowsWithoutRegistration(): void
    {
        $rows = new Rows();
        $registry = new RendererRegistry(
            $this->createStub(FallbackDiagnostics::class),
            $this->createStub(ObjectManagerInterface::class),
            frontendModelParents: [AbstractFieldArray::class => $rows]
        );

        $this->assertSame($rows, $registry->resolve(['frontend_model' => DeferredAlpineComponents::class]));
    }

    public function testARegisteredAdapterWinsAndFalseKeepsTheOriginalForm(): void
    {
        $own = $this->createStub(Rows::class);
        $parents = [AbstractFieldArray::class => new Rows()];
        $objects = $this->createStub(ObjectManagerInterface::class);
        $diagnostics = $this->createStub(FallbackDiagnostics::class);
        $model = ['frontend_model' => DeferredAlpineComponents::class];

        $registry = new RendererRegistry(
            $diagnostics,
            $objects,
            frontendModels: [$model['frontend_model'] => $own],
            frontendModelParents: $parents
        );
        $this->assertSame($own, $registry->resolve($model));

        $registry = new RendererRegistry(
            $diagnostics,
            $objects,
            frontendModels: [$model['frontend_model'] => false],
            frontendModelParents: $parents
        );
        $this->assertNull($registry->resolve($model));
    }

    public function testDeferredComponentsKeepMagentosRowIdsColumnsAndValues(): void
    {
        $saved = [
            '_1733000000000_0' => ['selector' => '#menu', 'defer_until' => 'interact'],
            '_1733000000001_1' => ['selector' => '.slider', 'defer_until' => 'intersect'],
        ];

        $field = $this->translate($this->objects->getObject(DeferredAlpineComponents::class), $saved);

        $this->assertSame('rows', $field['type']);
        $this->assertSame(['selector', 'defer_until'], array_keys($field['columns']));
        $this->assertSame(
            ['label' => 'Selector', 'options' => null, 'validation' => ['required-entry']],
            $field['columns']['selector']
        );
        $this->assertSame($saved, $field['rows']);
        $this->assertSame('Add', $field['addLabel']);
        $this->assertFalse($field['addAfter']);
    }

    public function testASelectColumnReadsTheOptionsMagentoRenders(): void
    {
        $array = $this->fieldArray(fn (AbstractFieldArray $block) => $block->addColumn('mode', [
            'label' => 'Mode',
            'renderer' => $this->select(['interact' => 'On interaction', 'idle' => 'When idle'])
                ->setClass('customer_group_select admin__control-select'),
        ]));

        $field = $this->translate($array, ['_1_1' => ['mode' => 'idle']]);

        $this->assertSame(
            [['value' => 'interact', 'label' => 'On interaction'], ['value' => 'idle', 'label' => 'When idle']],
            $field['columns']['mode']['options']
        );
        $this->assertSame(['_1_1' => ['mode' => 'idle']], $field['rows']);
    }

    public function testCellsKeepMagentosSelectIdentifierAndIpv4Rules(): void
    {
        $array = $this->fieldArray(function (AbstractFieldArray $block): void {
            $block->addColumn('mode', [
                'label' => 'Mode',
                'renderer' => $this->select(['' => 'Choose', 'idle' => 'When idle'])->setClass('validate-select'),
            ]);
            $block->addColumn('path', ['label' => 'Path', 'class' => 'input-text validate-identifier']);
            $block->addColumn('host', ['label' => 'Host', 'class' => 'ipv4']);
        });

        $field = $this->translate($array, ['_1_1' => ['mode' => 'idle', 'path' => 'a-b', 'host' => '10.0.0.1']]);

        $this->assertSame(['validate-select'], $field['columns']['mode']['validation']);
        $this->assertSame(['validate-identifier'], $field['columns']['path']['validation']);
        // Before ipv4 was a rule, the class was read as a look and the cell went unchecked.
        $this->assertSame(['ipv4'], $field['columns']['host']['validation']);
    }

    public function testTheSortableFlagOfTheFieldReachesTheRowsControl(): void
    {
        $array = fn () => $this->objects->getObject(DeferredAlpineComponents::class);
        $saved = ['_1_1' => ['selector' => '#menu', 'defer_until' => 'interact']];

        self::assertFalse($this->translate($array(), $saved)['sortable']);
        self::assertFalse($this->translate($array(), $saved, ['hyva_admin_sortable' => '0'])['sortable']);
        $field = $this->translate($array(), $saved, ['hyva_admin_sortable' => '1']);
        self::assertTrue($field['sortable']);
        // Nothing else changes: the same columns and rows, in the saved order.
        self::assertSame($saved, $field['rows']);
    }

    #[DataProvider('unrepresentableFieldArrays')]
    public function testAFieldArrayTheRowsCannotReproduceKeepsTheOriginalForm(string $case): void
    {
        $value = ['_1_1' => ['code' => 'a']];
        $array = match ($case) {
            'hidden cell' => $this->fieldArray(
                fn (AbstractFieldArray $block) => $block->addColumn('code', ['label' => 'Code']),
                fn (string $column, string $name) => '<span><%- code %></span><input type="hidden" name="' . $name . '">'
            ),
            'other posted name' => $this->fieldArray(
                fn (AbstractFieldArray $block) => $block->addColumn('code', ['label' => 'Code']),
                fn (string $column, string $name) => '<input type="text" name="' . $name . '[]">'
            ),
            'maxlength' => $this->fieldArray(
                fn (AbstractFieldArray $block) => $block->addColumn('code', ['label' => 'Code']),
                fn (string $column, string $name) => '<input type="text" maxlength="3" name="' . $name . '">'
            ),
            'unknown validator' => $this->fieldArray(
                fn (AbstractFieldArray $block) => $block->addColumn('code', ['label' => 'Code', 'class' => 'validate-sku'])
            ),
            'multiple select' => $this->fieldArray(fn (AbstractFieldArray $block) => $block->addColumn('code', [
                'label' => 'Code', 'renderer' => $this->select(['a' => 'A'])->setExtraParams('multiple="multiple"'),
            ])),
            'frontend model throws' => $this->fieldArray(
                fn (AbstractFieldArray $block) => throw new \RuntimeException('A faulty third-party frontend model')
            ),
            'no columns' => $this->fieldArray(fn (AbstractFieldArray $block) => null),
            'saved key without column', 'json string' => $this->fieldArray(
                fn (AbstractFieldArray $block) => $block->addColumn('code', ['label' => 'Code'])
            ),
        };
        if ($case === 'saved key without column') {
            $value['_1_1']['extra'] = 'b';
        }

        $this->assertNull($this->translate($array, $case === 'json string' ? json_encode($value) : $value));
    }

    public static function unrepresentableFieldArrays(): array
    {
        $cases = ['hidden cell', 'other posted name', 'maxlength', 'unknown validator', 'multiple select',
            'saved key without column', 'json string', 'frontend model throws', 'no columns'];

        return array_combine($cases, array_map(static fn (string $case): array => [$case], $cases));
    }

    private function translate(AbstractFieldArray $array, mixed $value, array $config = []): ?array
    {
        $element = $this->objects->getObject(Text::class);
        $element->setFieldConfig($config + ['id' => 'deferred_components', 'path' => 'js']);
        $element->setForm($this->createStub(\Magento\Framework\Data\Form::class));
        $element->setName(self::NAME)->setHtmlId('js_deferred_components')->setValue($value)->setRenderer($array);

        return (new Rows())->translate($element, $this->createStub(PreparedForm::class), [
            'name' => self::NAME, 'value' => $value, 'validation' => [],
        ]);
    }

    /**
     * A third-party field array: `$prepare` adds its columns, `$cell` optionally replaces a cell template.
     */
    private function fieldArray(callable $prepare, ?callable $cell = null): AbstractFieldArray
    {
        $array = new class($this->objects->getObject(\Magento\Backend\Block\Template\Context::class)) extends AbstractFieldArray {
            public $prepare;
            public $cell;

            protected function _prepareToRender()
            {
                ($this->prepare)($this);
            }

            public function renderCellTemplate($columnName)
            {
                return $this->cell
                    ? ($this->cell)($columnName, $this->_getCellInputElementName($columnName))
                    : parent::renderCellTemplate($columnName);
            }
        };
        $array->prepare = $prepare;
        $array->cell = $cell;

        return $array;
    }

    private function select(array $options): Select
    {
        $context = $this->objects->getObject(Context::class, ['escaper' => new Escaper()]);
        $select = new class($context) extends Select {
            public function setInputName($value)
            {
                return $this->setName($value);
            }
        };

        return $select->setOptions($options)->setData('is_render_to_js_template', true);
    }
}
