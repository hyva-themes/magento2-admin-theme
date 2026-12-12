<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableDraft;
use Hyva\AdminCompatibility\Model\Product\ConfigurableLinks;
use Hyva\AdminCompatibility\Model\Product\ConfigurableSourceQuantities;
use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\RelationshipDraft;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\AttributeSet\Options as AttributeSets;
use PHPUnit\Framework\TestCase;

/**
 * A rejected save of an Edit configurations change comes back staged, posting the same fields again.
 */
class ConfigurableDraftWizardTest extends TestCase
{
    public function testStagesAConfigurationsChangeAgain(): void
    {
        $posted = $this->posted();
        $group = $this->draft()->restore($this->product(), $this->group(), $posted);

        $fields = array_diff_key($posted, ['product[name]' => true, ConfigurableLinks::PROOF => true]);
        self::assertSame(
            ['fields' => array_map(null, array_keys($fields), array_values($fields)), 'count' => 2],
            $group['data']['wizardDraft']
        );
        // Saving again posts exactly these, with the links proof.
        self::assertSame($fields + [ConfigurableLinks::PROOF => 'proof'], $group['data']['preserved']);
    }

    public function testStagesAChangeThatMovesTheProductToAnotherAttributeSet(): void
    {
        // An option outside the product's set, added to another set (Magento's "Choose Affected Attribute Set").
        $posted = ['new-variations-attribute-set-id' => '12'] + $this->posted();
        $group = $this->draft([9, 12])->restore($this->product(), $this->group(), $posted);
        self::assertSame('12', $group['data']['preserved']['new-variations-attribute-set-id']);
        // Not a product attribute set.
        self::assertNull($this->draft([9, 12])->restore(
            $this->product(),
            $this->group(),
            ['new-variations-attribute-set-id' => '13'] + $posted
        ));
    }

    public function testStagesAChangeThatKeepsNoVariant(): void
    {
        $posted = $this->posted([], [['id' => null, 'newProduct' => 1, 'sku' => 'chair-Leather-Modern',
            'name' => 'Chair', 'configurable_attribute' => '{"fabric":"53","style":"39"}']]);
        self::assertNotNull($this->draft()->restore($this->product(), $this->group(), $posted));
    }

    public function testLeavesOutChangesItCannotAccountFor(): void
    {
        $draft = $this->draft();
        $new = ['id' => null, 'newProduct' => 1, 'sku' => 'chair-Leather', 'name' => 'Chair',
            'configurable_attribute' => '{"fabric":"53"}'];
        // A kept variant that is not linked.
        self::assertNull(
            $draft->restore($this->product(), $this->group(), $this->posted(['99'], [$this->kept('99'), $new]))
        );
        // Kept variants out of the order of the associated IDs.
        self::assertNull(
            $draft->restore($this->product(), $this->group(), $this->posted(['11'], [$new, $this->kept('11')]))
        );
        // A new variant that claims an ID.
        self::assertNull($draft->restore(
            $this->product(),
            $this->group(),
            $this->posted(['11'], [$this->kept('11'), ['id' => 5] + $new])
        ));
        // Another attribute set's variants.
        self::assertNull($draft->restore(
            $this->product(),
            $this->group(),
            ['new-variations-attribute-set-id' => '4'] + $this->posted()
        ));
        // An option without its description.
        $posted = $this->posted();
        $posted['attributes[1]'] = '150';
        self::assertNull($draft->restore($this->product(), $this->group(), $posted));
    }

    private function posted(array $kept = ['11'], ?array $matrix = null): array
    {
        $matrix ??= [$this->kept('11'), ['id' => null, 'newProduct' => 1, 'sku' => 'chair-Leather',
            'name' => 'Chair-Leather', 'configurable_attribute' => '{"fabric":"53"}', 'price' => '150', 'qty' => '7']];
        return [
            'product[name]' => 'Chair',
            ConfigurableLinks::PROOF => 'proof',
            'attributes[0]' => '154',
            'affect_configurable_product_attributes' => '1',
            'new-variations-attribute-set-id' => '9',
            'associated_product_ids_serialized' => json_encode($kept),
            'configurable-matrix-serialized' => json_encode($matrix),
            'product[configurable_attributes_data][154][attribute_id]' => '154',
            'product[configurable_attributes_data][154][code]' => 'fabric',
            'product[configurable_attributes_data][154][label]' => 'Fabric',
            'product[configurable_attributes_data][154][position]' => '0',
            'product[configurable_attributes_data][154][values][50][include]' => '1',
            'product[configurable_attributes_data][154][values][50][value_index]' => '50',
        ];
    }

    private function kept(string $id): array
    {
        return ['id' => $id, 'newProduct' => 0, 'was_changed' => true, 'sku' => 'chair-' . $id,
            'configurable_attribute' => '{"fabric":"50"}'];
    }

    private function group(): array
    {
        return [
            'template' => 'Hyva_AdminCompatibility::product/widgets/configurations.phtml',
            'data' => [
                'configurable' => true,
                'rows' => [['id' => 11], ['id' => 12]],
                'inputs' => ['associated_product_ids_serialized' => '[11,12]', ConfigurableLinks::PROOF => 'proof'],
            ],
        ];
    }

    private function product(): Product
    {
        $product = $this->createStub(Product::class);
        $product->method('getStoreId')->willReturn(0);
        $product->method('getAttributeSetId')->willReturn(9);
        return $product;
    }

    private function draft(array $sets = [9]): ConfigurableDraft
    {
        $attributeSets = $this->createStub(AttributeSets::class);
        $attributeSets->method('toOptionArray')->willReturn(array_map(
            static fn (int $id): array => ['value' => $id, 'label' => 'Set ' . $id],
            $sets
        ));
        return new ConfigurableDraft(
            $this->createStub(RelationshipDraft::class),
            $this->createStub(ConfigurableSourceQuantities::class),
            $this->createStub(ConfigurableVariantValues::class),
            $attributeSets
        );
    }
}
