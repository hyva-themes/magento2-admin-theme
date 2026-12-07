<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Category;

use Hyva\AdminCompatibility\Model\Category\VisualMerchandiser;
use Magento\Backend\Model\Session;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Category;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class VisualMerchandiserTest extends TestCase
{
    private const ATTRIBUTES = ['sku' => 'SKU', 'price' => 'Price', 'category_id' => 'Clone category ID(s)'];
    private const OPERATORS = ['eq' => 'Equal', 'like' => 'Contains', 'gt' => 'Greater than'];

    public function testRulesAreReadAsMagentosRuleEditorStoresThem(): void
    {
        $merchandiser = $this->merchandiser();
        $stored = '[{"attribute":"sku","operator":"like","value":"bowl","logic":"OR"},'
            . '{"value":"10","logic":"AND","attribute":"price","operator":""}]';

        self::assertSame([
            ['attribute' => 'sku', 'operator' => 'like', 'value' => 'bowl', 'logic' => 'OR'],
            ['attribute' => 'price', 'operator' => '', 'value' => '10', 'logic' => 'AND'],
        ], $merchandiser->parseRules($stored, self::ATTRIBUTES, self::OPERATORS));
        self::assertSame([], $merchandiser->parseRules('', self::ATTRIBUTES, self::OPERATORS));
        self::assertSame([], $merchandiser->parseRules(null, self::ATTRIBUTES, self::OPERATORS));
        self::assertSame([], $merchandiser->parseRules('[]', self::ATTRIBUTES, self::OPERATORS));
    }

    public function testRulesTheEditorCannotRepresentAreRejected(): void
    {
        $merchandiser = $this->merchandiser();
        foreach ([
            'not json',
            '{"attribute":"sku","operator":"like","value":"x","logic":"OR"}',
            '[{"attribute":"color","operator":"eq","value":"red","logic":"OR"}]',
            '[{"attribute":"sku","operator":"in","value":"x","logic":"OR"}]',
            '[{"attribute":"sku","operator":"eq","value":"x","logic":"XOR"}]',
            '[{"attribute":"sku","operator":"eq","value":"x","logic":"OR","store":"1"}]',
            '[{"attribute":"sku","operator":"eq","value":["x"],"logic":"OR"}]',
            '[{"attribute":"sku","operator":"eq","value":7,"logic":"OR"}]',
            '["sku"]',
        ] as $stored) {
            self::assertNull($merchandiser->parseRules($stored, self::ATTRIBUTES, self::OPERATORS), $stored);
        }
        self::assertNull($merchandiser->parseRules(['sku'], self::ATTRIBUTES, self::OPERATORS));
    }

    public function testANewCategoryHasNoRule(): void
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(null);

        self::assertSame(
            ['active' => false, 'serialized' => '', 'rules' => []],
            $this->merchandiser()->rules($category, self::ATTRIBUTES, self::OPERATORS)
        );
    }

    public function testPositionsDecodeAsTheMerchandiserPostsThem(): void
    {
        $merchandiser = $this->merchandiser();

        self::assertSame([12 => 0, 7 => 1, 3 => -4], $merchandiser->decodePositions('{"12":0,"7":"1","3":-4}'));
        self::assertSame([], $merchandiser->decodePositions('{}'));
        self::assertSame([], $merchandiser->decodePositions('[]'));
        foreach (['', 'null', '[3,4]', '{"a":1}', '{"0":1}', '{"5":1.5}', '{"5":"x"}', '{"5":{"a":1}}', '{"5":99999999999}'] as $value) {
            self::assertNull($merchandiser->decodePositions($value), $value);
        }
        self::assertNull($merchandiser->decodePositions(['5' => 1]));
    }

    public function testAutomaticSortingSelectsTheOptionMagentosSelectWould(): void
    {
        $options = ['0' => 'None', '7' => 'Name: A - Z', '10' => 'SKU: Descending'];
        $merchandiser = $this->merchandiser();

        self::assertSame('10', $merchandiser->automaticSorting($this->sortedCategory('10'), $options));
        self::assertSame('7', $merchandiser->automaticSorting($this->sortedCategory(7), $options));
        self::assertSame('0', $merchandiser->automaticSorting($this->sortedCategory(null), $options));
        self::assertSame('0', $merchandiser->automaticSorting($this->sortedCategory('99'), $options));
    }

    public function testCacheKeysMatchMagentosUniqueIds(): void
    {
        self::assertTrue(VisualMerchandiser::isCacheKey('6b1703ea43bce'));
        foreach (['', '6b1703ea43bc', '6B1703EA43BCE', '../6b1703ea43bce', 123456789012345, null] as $key) {
            self::assertFalse(VisualMerchandiser::isCacheKey($key), var_export($key, true));
        }
    }

    public function testTheModuleIsUnavailableWhenDisabled(): void
    {
        $modules = $this->createStub(Manager::class);
        $modules->method('isEnabled')->willReturn(false);

        self::assertFalse($this->merchandiser($modules)->isAvailable());
    }

    private function sortedCategory(mixed $value): Category
    {
        $category = $this->createStub(Category::class);
        $category->method('getData')->willReturnMap([['automatic_sorting', null, $value]]);

        return $category;
    }

    private function merchandiser(?Manager $modules = null): VisualMerchandiser
    {
        return new VisualMerchandiser(
            $modules ?? $this->createStub(Manager::class),
            $this->createStub(ObjectManagerInterface::class),
            $this->createStub(Session::class),
            $this->createStub(PriceCurrencyInterface::class),
            $this->createStub(Image::class)
        );
    }
}
