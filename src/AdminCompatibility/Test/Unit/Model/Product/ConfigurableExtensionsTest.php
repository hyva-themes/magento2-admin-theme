<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableExtensions;
use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigurableExtensionsTest extends TestCase
{
    private const STOCK_WIZARD = '<handle id="catalog_product_wizard"><container name="root">'
        . '<block name="root.wizard"><block name="variation-steps-wizard"><block name="step1"/><block name="step2"/>'
        . '<block name="step3"/><block name="step4"/></block></block></container></handle>';
    private const STOCK_COLUMNS = [
        'thumbnail_image_container', 'name_container', 'sku_container', 'price_container', 'quantity_container',
        'price_weight', 'status', 'attributes', 'actionsList',
    ];

    public function testStockPanelAndWizardAreNotExtended(): void
    {
        self::assertSame([], $this->extensions()->find($this->section()));
    }

    public function testInventoryQuantityPerSourceColumnIsStock(): void
    {
        $columns = [...array_diff(self::STOCK_COLUMNS, ['quantity_container']), 'quantity_per_source_container'];

        self::assertSame([], $this->extensions()->find($this->section($columns)));
    }

    public function testAnExtraMatrixColumnIsAnExtension(): void
    {
        self::assertSame(
            ['column:vendor_cost'],
            $this->extensions()->find($this->section([...self::STOCK_COLUMNS, 'vendor_cost']))
        );
    }

    public function testAnExtraButtonIsAnExtension(): void
    {
        self::assertSame(
            ['button:vendor_import'],
            $this->extensions()->find($this->section(buttons: ['create_configurable_products_button', 'vendor_import']))
        );
    }

    public function testAWizardMixinIsAnExtension(): void
    {
        $conflicts = [['code' => 'form-javascript-mixin', 'target' => 'step', 'source' => 'Vendor_A/js/bulk-mixin']];

        self::assertSame(['javascript:Vendor_A/js/bulk-mixin'], $this->extensions($conflicts)->find($this->section()));
    }

    public function testAnAddedWizardStepIsAnExtension(): void
    {
        $layout = self::STOCK_WIZARD . '<handle id="catalog_product_wizard"><referenceBlock name="variation-steps-wizard">'
            . '<block name="vendor.step"/></referenceBlock></handle>';

        self::assertSame(
            ['step:vendor.step', 'step:variation-steps-wizard'],
            $this->extensions([], $layout)->find($this->section())
        );
    }

    public function testAStepReferenceOutsideTheWizardHandlesIsIgnored(): void
    {
        // Magento_Swatches names step2 in a handle that only the product page loads.
        $layout = self::STOCK_WIZARD . '<handle id="catalog_product_superconfig_config"><body>'
            . '<referenceBlock name="step2"><action method="setTemplate"/></referenceBlock></body></handle>'
            . '<handle id="catalog_product_configurable"><update handle="catalog_product_superconfig_config"/></handle>';

        self::assertSame([], $this->extensions([], $layout)->find($this->section()));
    }

    public function testAStepChangeInAHandleTheWizardIncludesIsAnExtension(): void
    {
        $layout = self::STOCK_WIZARD . '<handle id="catalog_product_wizard"><update handle="vendor_wizard"/></handle>'
            . '<handle id="vendor_wizard"><update handle="vendor_steps"/><update handle="catalog_product_wizard"/></handle>'
            . '<handle id="vendor_steps"><referenceBlock name="step3"><block name="vendor.bulk"/></referenceBlock>'
            . '<move element="vendor.extra" destination="variation-steps-wizard"/></handle>';

        self::assertSame(
            ['step:vendor.bulk', 'step:step3', 'step:vendor.extra'],
            $this->extensions([], $layout)->find($this->section())
        );
    }

    private function extensions(array $conflicts = [], string $layout = self::STOCK_WIZARD): ConfigurableExtensions
    {
        $javascript = $this->createStub(JsOverrides::class);
        $javascript->method('moduleConflicts')->willReturn($conflicts);
        $update = $this->createStub(Merge::class);
        $update->method('getFileLayoutUpdatesXml')->willReturn(new Element('<layouts>' . $layout . '</layouts>'));
        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($update);

        return new ConfigurableExtensions($javascript, $updates);
    }

    private function section(
        array $columns = self::STOCK_COLUMNS,
        array $buttons = ['add_products_manually_button', 'create_configurable_products_button']
    ): Fieldset {
        $context = $this->createStub(ContextInterface::class);
        $children = static fn (array $names): array => array_combine(
            $names,
            array_map(static fn (string $name): Fieldset => new Fieldset($context, [], ['name' => $name]), $names)
        );
        $record = new Fieldset($context, $children($columns), ['name' => 'record']);

        return new Fieldset($context, [
            'configurable_products_button_set' => new Fieldset($context, $children($buttons), ['name' => 'buttons']),
            'configurable-matrix' => new Fieldset($context, ['record' => $record], ['name' => 'configurable-matrix']),
        ], ['name' => 'configurable']);
    }
}
