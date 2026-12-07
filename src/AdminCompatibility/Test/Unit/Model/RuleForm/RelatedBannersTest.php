<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\RuleForm;

use Hyva\AdminCompatibility\Model\RuleForm\FieldTranslator;
use Hyva\AdminCompatibility\Model\RuleForm\RelatedBanners;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\TestCase;

class RelatedBannersTest extends TestCase
{
    private const SECTION = 'Magento\Banner\Block\Adminhtml\Promo\Salesrule\Edit\Tab\Banners';

    public function testAFormWithoutTheSectionHasNone(): void
    {
        self::assertNull($this->banners()->find(['rule_information' => ['arguments' => []]]));
    }

    public function testReadsTheDeclaredSection(): void
    {
        self::assertSame([
            'name' => 'salesrule.related.banners.content',
            'label' => 'Related Dynamic Blocks',
            'order' => 100,
            'related' => 'getRelatedBannersBySalesRuleId',
        ], $this->banners()->find(['salesrule.related.banners.content' => $this->child()]));
    }

    public function testRejectsASectionWithOtherBlocks(): void
    {
        $child = $this->child('<block class="Vendor\Extra\Block"/>');

        self::assertFalse($this->banners()->find(['salesrule.related.banners.content' => $child]));
    }

    public function testRejectsAnUndeclaredBannerBlock(): void
    {
        $child = $this->child();
        $child['arguments']['block']['layout'] = str_replace('Salesrule\Edit', 'Other\Edit', $child['arguments']['block']['layout']);

        self::assertFalse($this->banners()->find(['salesrule.related.banners.content' => $child]));
    }

    public function testRejectsTheSectionWhenTheBannerModuleIsMissing(): void
    {
        $banners = new RelatedBanners(
            $this->createStub(ObjectManagerInterface::class),
            new FieldTranslator(),
            $this->sections(),
            'Magento\Banner\Model\Missing'
        );

        self::assertFalse($banners->find(['salesrule.related.banners.content' => $this->child()]));
    }

    private function banners(): RelatedBanners
    {
        return new RelatedBanners(
            $this->createStub(ObjectManagerInterface::class),
            new FieldTranslator(),
            $this->sections(),
            \stdClass::class,
            \ArrayObject::class
        );
    }

    private function sections(): array
    {
        return [self::SECTION => [
            'grid' => self::SECTION . '\Grid',
            'serializer' => 'Magento\Banner\Block\Adminhtml\Promo\Salesrule\Widget\Grid\Serializer',
            'related' => 'getRelatedBannersBySalesRuleId',
        ]];
    }

    private function child(string $extra = ''): array
    {
        $layout = '<?xml version="1.0"?><layout><block class="' . self::SECTION . '" name="salesrule.related.banners">'
            . '<block class="' . self::SECTION . '\Grid" name="grid"/>'
            . '<block class="Magento\Banner\Block\Adminhtml\Promo\Salesrule\Widget\Grid\Serializer" name="serializer"/>'
            . $extra . '</block></layout>';

        return [
            'attributes' => ['class' => 'Magento\Ui\Component\HtmlContent', 'sortOrder' => '100'],
            'arguments' => [
                'data' => ['wrapper' => ['label' => 'Related Dynamic Blocks', 'canShow' => true, 'componentType' => 'fieldset']],
                'block' => ['layout' => $layout],
            ],
        ];
    }
}
