<?php

declare(strict_types=1);

namespace Hyva\TestCategoryAttributes\Setup\Patch\Data;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Setup\CategorySetup;
use Magento\Catalog\Setup\CategorySetupFactory;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

class EnableWysiwygOnTestAttribute implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly CategorySetupFactory $categorySetupFactory
    ) {
    }

    public function apply(): self
    {
        /** @var CategorySetup $categorySetup */
        $categorySetup = $this->categorySetupFactory->create(['setup' => $this->moduleDataSetup]);

        $categorySetup->updateAttribute(
            Category::ENTITY,
            'test_cms_content',
            'is_wysiwyg_enabled',
            1
        );

        $categorySetup->updateAttribute(
            Category::ENTITY,
            'test_cms_content',
            'is_html_allowed_on_front',
            1
        );

        return $this;
    }

    public static function getDependencies(): array
    {
        return [AddTestCategoryAttribute::class];
    }

    public function getAliases(): array
    {
        return [];
    }
}
