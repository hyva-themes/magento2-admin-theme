<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\MerchandiserSection;
use Hyva\AdminCompatibility\Model\Category\VisualMerchandiser;
use Hyva\AdminCompatibility\Model\Form\NativeSection;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Config\Data;
use Magento\Ui\Config\DataFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class MerchandiserSectionTest extends TestCase
{
    private const KEY = '6b1703ea43bce';
    private const SORTING = ['0' => 'None', '7' => 'Name: A - Z'];

    public function testVisualMerchandisersProductsInCategoryBecomesTheNativeSection(): void
    {
        $merchandiser = $this->merchandiser();
        $merchandiser->expects(self::once())->method('claimSessionPositions')->with(self::KEY);
        $section = $this->section($merchandiser)->translate($this->fieldset(), ['entity_id' => '4'], 'category_form');

        self::assertInstanceOf(NativeSection::class, $section);
        self::assertSame(MerchandiserSection::TEMPLATE, $section->template);
        self::assertSame(MerchandiserSection::RECORD_KEYS, $section->recordKeys);
        self::assertSame('Products in Category', $section->label);
        self::assertSame(self::KEY, $section->data['cacheKey']);
        self::assertTrue($section->data['existing']);
        self::assertTrue($section->data['smart']);
        self::assertSame('7', $section->data['automaticSorting']);
        self::assertSame('0', $section->data['sortOrder']);
        self::assertSame('hyva_admin_config/category/merchandiser?id=4&store=0', $section->data['urls']['products']);
        self::assertSame('merchandiser/position/save', $section->data['urls']['positions']);
        self::assertSame('merchandiser/products/massassign', $section->data['urls']['skus']);
    }

    public function testANewCategoryReadsItsParentFromTheRequestLikeMagentosDataProvider(): void
    {
        $category = $this->category(null);
        $section = $this->section($this->merchandiser(), $category, parent: '3')->translate($this->fieldset(), null, 'category_form');

        self::assertFalse($section->data['existing']);
        self::assertFalse($section->data['smart']);
        self::assertSame('hyva_admin_config/category/merchandiser?parent=3', $section->data['urls']['products']);
        self::assertNull($this->section($this->merchandiser(), $this->category(null), parent: null)
            ->translate($this->fieldset(), null, 'category_form'));
    }

    public function testOnlyMagentosOwnVisualMerchandiserFieldsetIsTranslated(): void
    {
        $declaration = $this->declaration();
        self::assertTrue(MerchandiserSection::isStockDeclaration($declaration));

        $catalog = $declaration;
        $catalog['children']['assign_products_container']['children']['html_content']['arguments']['block'] = [
            'name' => 'gallery',
            'layout' => '<layout><block name="gallery" class="Magento\Catalog\Block\Adminhtml\Category\AssignProducts"/></layout>',
        ];
        $extraChild = $declaration;
        $extraChild['children']['assign_products_container']['children']['vendor_note'] = ['attributes' => ['class' => HtmlContent::class]];
        $extraConfig = $declaration;
        $extraConfig['children']['assign_products_container']['arguments']['data']['config']['visible'] = false;
        $replacedBlock = $declaration;
        $replacedBlock['children']['assign_products_container']['children']['html_content']['arguments']['block']['layout']
            = '<layout><block name="assignProducts" class="Vendor\Merchandiser\Block\AssignProducts"/></layout>';
        $extraSection = $declaration;
        $extraSection['children']['vendor_rules'] = ['attributes' => ['class' => Container::class]];
        foreach ([$catalog, $extraChild, $extraConfig, $replacedBlock, $extraSection, []] as $changed) {
            self::assertFalse(MerchandiserSection::isStockDeclaration($changed));
        }
        self::assertNull($this->section($this->merchandiser(), declaration: $catalog)
            ->translate($this->fieldset(), ['entity_id' => '4'], 'category_form'));
    }

    public function testStatesTheSectionCannotShowKeepTheEditorOnMagento(): void
    {
        $unavailable = $this->merchandiser(available: false);
        self::assertNull($this->section($unavailable)->translate($this->fieldset(), ['entity_id' => '4'], 'category_form'));

        $unreadableRules = $this->merchandiser(rules: null);
        self::assertNull($this->section($unreadableRules)->translate($this->fieldset(), ['entity_id' => '4'], 'category_form'));

        self::assertNull($this->section($this->merchandiser())->translate($this->fieldset(), ['entity_id' => '4'], 'product_form'));
        self::assertNull($this->section($this->merchandiser())->translate($this->fieldset('gallery'), ['entity_id' => '4'], 'category_form'));
        self::assertNull($this->section($this->merchandiser())->translate($this->fieldset(), ['entity_id' => '5'], 'category_form'));
        self::assertNull($this->section($this->merchandiser(), key: 'not-a-key')->translate($this->fieldset(), null, 'category_form'));

        $readonlyProducts = $this->category(4);
        $readonlyProducts->setData('products_readonly', true);
        self::assertNull($this->section($this->merchandiser(), $readonlyProducts)->translate($this->fieldset(), null, 'category_form'));
    }

    public function testARejectedSaveRestoresThePostedStateAndItsPositions(): void
    {
        $merchandiser = $this->merchandiser();
        $merchandiser->method('positions')->with('6b1703ea4aaaa')->willReturn([9 => 0, 4 => 1]);
        $merchandiser->expects(self::once())->method('savePositions')->with(self::KEY, [9 => 0, 4 => 1]);
        $owner = $this->section($merchandiser);
        $section = $owner->translate($this->fieldset(), ['entity_id' => '4'], 'category_form');

        $restored = $owner->restore($section, [
            'position_cache_key' => '6b1703ea4aaaa',
            'is_smart_category' => '0',
            'smart_category_rules' => '[{"attribute":"sku","operator":"like","value":"cup","logic":"OR"}]',
            'automatic_sorting' => '0',
            'sort_order' => '7',
        ]);

        self::assertTrue($restored->data['draft']);
        self::assertFalse($restored->data['smart']);
        self::assertSame('0', $restored->data['automaticSorting']);
        self::assertSame('7', $restored->data['sortOrder']);
        self::assertSame(self::KEY, $restored->data['cacheKey']);
    }

    public function testADraftItCannotRepresentFallsBack(): void
    {
        $owner = $this->section($this->merchandiser());
        $section = $owner->translate($this->fieldset(), ['entity_id' => '4'], 'category_form');

        foreach ([
            ['is_smart_category' => 'yes'],
            ['automatic_sorting' => '99'],
            ['sort_order' => ['7']],
            ['position_cache_key' => '../x'],
            ['smart_category_rules' => 'not json'],
            ['category_products' => '{}'],
        ] as $values) {
            self::assertNull($owner->restore($section, $values), json_encode($values));
        }
    }

    private function section(
        VisualMerchandiser $merchandiser,
        ?Category $category = null,
        ?array $declaration = null,
        string $key = self::KEY,
        ?string $parent = null
    ): MerchandiserSection {
        $category ??= $this->category(4);
        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturnMap([['current_category', $category], ['position_cache_key', $key]]);
        $urls = $this->createStub(UrlInterface::class);
        $urls->method('getUrl')->willReturnCallback(
            static fn (string $route, ?array $params = null): string => $route . ($params ? '?' . http_build_query($params) : '')
        );
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $config = $this->createStub(Data::class);
        $config->method('get')->willReturn(['children' => ['assign_products' => $declaration ?? $this->declaration()]]);
        $factory = $this->createStub(DataFactory::class);
        $factory->method('create')->willReturn($config);
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['parent', null, $parent]]);

        return new MerchandiserSection($merchandiser, $registry, $urls, $authorization, $factory, $request);
    }

    private function merchandiser(
        ?array $rules = ['active' => true, 'serialized' => '', 'rules' => []],
        bool $available = true
    ): VisualMerchandiser&MockObject
    {
        $merchandiser = $this->getMockBuilder(VisualMerchandiser::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['isAvailable', 'attributes', 'operators', 'sortingOptions', 'rules', 'automaticSorting',
                'claimSessionPositions', 'positions', 'savePositions'])
            ->getMock();
        $merchandiser->method('isAvailable')->willReturn($available);
        $merchandiser->method('attributes')->willReturn(['sku' => 'SKU']);
        $merchandiser->method('operators')->willReturn(['like' => 'Contains']);
        $merchandiser->method('sortingOptions')->willReturn(self::SORTING);
        $merchandiser->method('rules')->willReturn($rules);
        $merchandiser->method('automaticSorting')->willReturn('7');

        return $merchandiser;
    }

    private function category(?int $id): Category&MockObject
    {
        $category = $this->getMockBuilder(Category::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getId', 'getStoreId', 'getParentId', 'isReadonly'])
            ->getMock();
        $category->method('getId')->willReturn($id);
        $category->method('getStoreId')->willReturn(0);
        $category->method('getParentId')->willReturn($id ? 3 : 0);
        $category->method('isReadonly')->willReturn(false);

        return $category;
    }

    private function fieldset(string $name = 'assign_products'): UiComponentInterface
    {
        $fieldset = $this->createStub(UiComponentInterface::class);
        $fieldset->method('getName')->willReturn($name);
        $fieldset->method('getData')->willReturnMap([['config/label', null, 'Products in Category']]);

        return $fieldset;
    }

    /** The merged category_form declaration of Adobe Commerce 2.4.9 with Visual Merchandiser. */
    private function declaration(): array
    {
        return [
            'attributes' => ['class' => 'Magento\Ui\Component\Form\Fieldset', 'name' => 'assign_products'],
            'children' => [
                'assign_products_container' => [
                    'arguments' => ['data' => ['config' => ['component' => 'uiComponent', 'sortOrder' => '160']]],
                    'attributes' => ['class' => Container::class, 'component' => 'uiComponent', 'name' => 'assign_products_container'],
                    'children' => [
                        'html_content' => [
                            'arguments' => [
                                'data' => ['config' => ['component' => 'Magento_Ui/js/form/components/html']],
                                'block' => [
                                    'layout' => "<?xml version=\"1.0\"?>\n<layout xmlns:xsi=\"http://www.w3.org/2001/XMLSchema-instance\">\n"
                                        . "<block name=\"assignProducts\" class=\"" . VisualMerchandiser::ASSIGN_BLOCK . "\"/>\n</layout>",
                                    'name' => 'assignProducts',
                                ],
                            ],
                            'attributes' => ['class' => HtmlContent::class, 'name' => 'html_content'],
                            'children' => [],
                        ],
                    ],
                ],
            ],
        ];
    }
}
