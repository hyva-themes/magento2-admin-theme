<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Form;

use Hyva\AdminCompatibility\Model\Form\Compatibility;
use Hyva\AdminCompatibility\Model\Form\ListingPicker;
use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Hyva\AdminCompatibility\Model\Product\DownloadableFileStage;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ListingPickerTest extends TestCase
{
    private const ROWS = 'Magento_Ui/js/dynamic-rows/dynamic-rows-grid';
    private const LISTING = 'Magento_Ui/js/form/components/insert-listing';

    private ContextInterface $context;

    protected function setUp(): void
    {
        $this->context = $this->createStub(ContextInterface::class);
    }

    public function testTheStockPatternNeedsNoRegistration(): void
    {
        $fieldset = $this->fieldset();
        $picker = $this->picker();

        self::assertTrue($picker->matches($fieldset));
        self::assertSame(['members'], $picker->translate($fieldset, null)->recordKeys);

        $record = ['set_id' => 7, 'colours' => ['red', 'blue'], 'members' => ['items' => [
            ['id' => '3', 'name' => 'Chair', 'sku' => 'chair'], ['id' => '5', 'name' => 'Table', 'sku' => 'table'],
        ]]];
        $section = $picker->translate($fieldset, $record);
        $collection = $section->data['data']['collections'][0];

        self::assertSame([ListingPicker::HANDLE], $section->handles);
        self::assertSame('members[items]', $collection['name']);
        self::assertSame(['3', '5'], array_column($collection['rows'], 'id'));
        self::assertSame('Choose items', $collection['picker']['label']);
        self::assertSame('Add them', $collection['picker']['submitLabel']);
        self::assertSame('vendor_item_listing', $collection['picker']['namespace']);
        self::assertSame('Pick the items in this set.', $collection['description']);
        self::assertSame(['members[items][0][id]' => '3', 'members[items][1][id]' => '5'], $section->data['data']['preserved']);
        // Magento's import and export pair becomes a request parameter read from the live form field.
        self::assertSame([
            ['name' => 'colours', 'field' => 'colours', 'value' => 'red,blue'],
            ['name' => 'current_set', 'field' => 'set_id', 'value' => '7'],
        ], $collection['picker']['params']);
    }

    public function testACustomControlBlocksUntilAModuleDescribesIt(): void
    {
        $fieldset = $this->fieldset(rows: 'Vendor_Items/js/rows', extra: ['banner' => 'Vendor_Items/js/banner']);
        $blocked = null;
        self::assertNull($this->picker()->translate($fieldset, null, $blocked));
        self::assertSame('banner', $blocked->getName());

        $blocked = null;
        $ignored = ['Vendor_Items/js/banner' => ['ignore' => true]];
        self::assertNull($this->picker($ignored)->translate($fieldset, null, $blocked));
        self::assertSame('items', $blocked->getName());

        $described = $ignored + ['Vendor_Items/js/rows' => ['as' => self::ROWS, 'options' => ['linkAttributes' => 'colours[]', 'post' => 'no']]];
        $section = $this->picker($described)->translate($fieldset, ['members' => ['items' => []]]);
        self::assertNotNull($section);
        self::assertSame('colours[]', $section->data['data']['collections'][0]['linkAttributes']);
        self::assertTrue($section->data['data']['collections'][0]['post']);
    }

    public function testAnUnknownCellOrListingBlocks(): void
    {
        $blocked = null;
        self::assertNull($this->picker()->translate($this->fieldset(cell: 'Vendor_Items/js/cell'), null, $blocked));
        self::assertSame('sku', $blocked->getName());

        $blocked = null;
        self::assertNull($this->picker()->translate($this->fieldset(listing: 'Vendor_Items/js/listing'), null, $blocked));
        self::assertSame('vendor_item_listing', $blocked->getName());
    }

    public function testAListingThatIsNotAProductListingBlocks(): void
    {
        $blocked = null;
        $fieldset = $this->fieldset(map: ['id' => 'post_id', 'name' => 'title']);
        self::assertNull($this->picker()->translate($fieldset, null, $blocked));
        self::assertSame('items', $blocked->getName());
    }

    public function testAnOrdinaryFieldsetIsNotAPicker(): void
    {
        $fieldset = new Fieldset($this->context, ['name' => $this->field('name', 'Magento_Ui/js/form/element/abstract')]);
        self::assertFalse($this->picker()->matches($fieldset));
    }

    private function picker(array $controls = []): ListingPicker
    {
        return new ListingPicker(
            new Compatibility([], [], [], $controls),
            new CollectionTranslator($this->createStub(DownloadableFileStage::class)),
            $this->createStub(CollectionFactory::class)
        );
    }

    private function fieldset(
        string $rows = self::ROWS,
        string $listing = self::LISTING,
        string $cell = 'Magento_Ui/js/form/element/text',
        array $map = ['id' => 'entity_id', 'name' => 'name', 'sku' => 'sku'],
        array $extra = []
    ): Fieldset {
        $children = [];
        foreach ($extra as $name => $component) {
            $children[$name] = $this->node($name, [], [], ['component' => $component]);
        }
        $children['button_set'] = $this->node('button_set', ['componentType' => 'container', 'content' => 'Pick the items in this set.'], [
            'open' => $this->node('open', ['componentType' => 'container', 'title' => 'Choose items',
                'component' => 'Magento_Ui/js/form/components/button']),
        ]);
        $children['modal'] = $this->node('modal', ['componentType' => 'modal', 'options' => ['buttons' => [
            ['text' => 'Cancel'], ['text' => 'Add them', 'class' => 'action-primary'],
        ]]], [
            'vendor_item_listing' => $this->node('vendor_item_listing', [
                'componentType' => 'insertListing', 'component' => $listing, 'ns' => 'vendor_item_listing',
                'render_url' => 'https://example.test/admin/mui/index/render/',
                'params' => ['colours' => 'red'],
                'imports' => ['set' => '${ $.provider }:data.set_id', 'colours' => '${ $.provider }:data.colours'],
                'exports' => ['set' => '${ $.externalProvider }:params.current_set', 'colours' => '${ $.externalProvider }:params.colours'],
            ]),
        ]);
        $children['items'] = $this->node('items', [
            'componentType' => 'dynamicRows', 'component' => $rows, 'dataScope' => 'members',
            'dataProvider' => 'data.vendor_item_listing', 'map' => $map, 'addButton' => false,
        ], [
            'record' => $this->node('record', ['componentType' => 'container', 'component' => 'Magento_Ui/js/dynamic-rows/record'], [
                'id' => $this->field('id', 'Magento_Ui/js/form/element/text'),
                'sku' => $this->field('sku', $cell),
            ]),
        ]);
        return new Fieldset($this->context, $children, ['name' => 'members', 'config' => ['label' => 'Members']]);
    }

    private function node(string $name, array $config, array $children = [], array $javascript = []): Container
    {
        return new Container($this->context, $children, ['name' => $name, 'config' => $config, 'js_config' => $javascript]);
    }

    private function field(string $name, string $component): Field
    {
        return new Field($this->context, $this->createStub(UiComponentFactory::class), [], ['name' => $name, 'config' => [
            'formElement' => 'input', 'dataScope' => $name, 'label' => $name, 'component' => $component,
            'elementTmpl' => 'ui/dynamic-rows/cells/text',
        ]]);
    }
}
