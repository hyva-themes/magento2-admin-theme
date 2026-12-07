<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Cms;

use Hyva\AdminCompatibility\Model\Cms\PageHierarchy;
use Magento\Cms\Model\PageFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\BlockInterface;
use PHPUnit\Framework\TestCase;

class PageHierarchyTest extends TestCase
{
    public function testReadsTheTreeAndPostedValuesWithThePageRegisteredOnlyDuringTheRead(): void
    {
        $registry = new Registry();
        $page = new class extends DataObject {
            public function load($id)
            {
                return $this->setData(['page_id' => $id, 'website_root' => '1']);
            }

            public function getId()
            {
                return $this->getData('page_id');
            }
        };
        $pages = $this->createStub(PageFactory::class);
        $pages->method('create')->willReturn($page);
        $block = $this->block($registry, [
            ['node_id' => '5', 'parent_node_id' => null, 'label' => 'Company &amp; Co', 'sort_order' => 1],
            ['node_id' => '6', 'parent_node_id' => '5', 'label' => 'About', 'sort_order' => 0],
            ['node_id' => '7', 'parent_node_id' => null, 'label' => 'QA page', 'current_page' => true, 'sort_order' => 0],
        ], '6');

        $native = (new PageHierarchy($registry, $pages))->prepare($block, [], ['page_id' => '10']);

        self::assertNull($registry->registry('cms_page'));
        self::assertSame(['node_ids', 'website_root', 'nodes_data', 'assign_to_root'], $native['inputs']);
        self::assertSame(['7', '5'], array_column($native['data']['tree'], 'id'));
        self::assertSame('Company & Co', $native['data']['tree'][1]['label']);
        self::assertTrue($native['data']['tree'][1]['children'][0]['selected']);
        self::assertTrue($native['data']['rootSelected']);
        self::assertSame('6', $native['data']['nodeIds']);
        self::assertSame('1', $native['data']['websiteRoot']);
    }

    public function testKeepsTheFormOnMagentoForANodeWithAnUnknownParent(): void
    {
        $registry = new Registry();
        $registry->register('cms_page', new DataObject(['website_root' => '0']));
        $block = $this->block($registry, [['node_id' => '6', 'parent_node_id' => '99', 'label' => 'Orphan']], '');

        self::assertNull((new PageHierarchy($registry, $this->createStub(PageFactory::class)))->prepare($block, [], []));
    }

    private function block(Registry $registry, array $nodes, string $selected): BlockInterface
    {
        return new class ($registry, $nodes, $selected) implements BlockInterface {
            public function __construct(private Registry $registry, private array $nodes, private string $selected)
            {
            }

            public function toHtml()
            {
                return '';
            }

            public function getPage()
            {
                return $this->registry->registry('cms_page');
            }

            public function getNodes(): array
            {
                return $this->getPage() ? $this->nodes : [];
            }

            public function getSelectedNodeIds(): string
            {
                return $this->selected;
            }

            public function getPrefilledData(): string
            {
                return '{}';
            }

            public function getCurrentPageJson(): string
            {
                return '{"id":"10","label":"QA page"}';
            }
        };
    }
}
