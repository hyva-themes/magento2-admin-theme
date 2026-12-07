<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Product;

use Hyva\AdminCompatibility\Model\Product\ConfigurableExtensions;
use Hyva\AdminCompatibility\Model\Product\ConfigurableLinks;
use Hyva\AdminCompatibility\Model\Product\ConfigurableSourceQuantities;
use Hyva\AdminCompatibility\Model\Product\ConfigurableVariantValues;
use Hyva\AdminCompatibility\Model\Product\Configurations;
use Magento\Backend\Model\UrlInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class ConfigurationsTest extends TestCase
{
    private const LABELS = ['color' => ['49' => 'Navy', '50' => 'Charcoal'], 'size' => ['167' => 'M', '168' => 'XL']];

    public function testVariantLabelListsValuesInAttributeOrder(): void
    {
        $row = ['configurable_attribute' => '{"size":"168","color":"50"}', 'attributes' => 'Size: XL, Color: Charcoal'];

        self::assertSame('Charcoal · XL', $this->configurations()->variantLabel($row, self::LABELS));
    }

    public function testVariantLabelFallsBackToMagentosAttributeText(): void
    {
        $unknown = ['configurable_attribute' => '{"color":"51","size":"167"}', 'attributes' => 'Color: Oatmeal, Size: M'];
        $missing = ['configurable_attribute' => '{"color":"49"}', 'attributes' => 'Color: Navy'];

        self::assertSame('Color: Oatmeal, Size: M', $this->configurations()->variantLabel($unknown, self::LABELS));
        self::assertSame('Color: Navy', $this->configurations()->variantLabel($missing, self::LABELS));
        self::assertSame('', $this->configurations()->variantLabel(['configurable_attribute' => 'x'], self::LABELS));
    }

    private function configurations(): Configurations
    {
        return new Configurations(
            $this->createStub(UrlInterface::class),
            $this->createStub(ConfigurableVariantValues::class),
            $this->createStub(ConfigurableSourceQuantities::class),
            $this->createStub(ConfigurableLinks::class),
            $this->createStub(ConfigurableExtensions::class)
        );
    }
}
