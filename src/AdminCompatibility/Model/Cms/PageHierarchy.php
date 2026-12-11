<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Cms;

use Hyva\AdminCompatibility\Model\Form\BlockFieldInterface;
use Magento\Cms\Model\PageFactory;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\BlockInterface;

/**
 * Adobe Commerce's CMS page "Hierarchy" (Magento_VersionsCms): the parent nodes a page is assigned to.
 *
 * Magento's block lists the hierarchy nodes and the four values its tree script maintains and posts with the page:
 * `node_ids`, `website_root`, `nodes_data` (a JSON object of the nodes, with an entry for every new assignment of the
 * page) and `assign_to_root`. The native tree reads the same block and changes the same values in the same way
 * (cms-hierarchy.js); Magento's page save observer applies them.
 */
class PageHierarchy implements BlockFieldInterface
{
    // Magento_VersionsCms's tree uses this id for its "Website Root" entry.
    public const WEBSITE_ROOT_ID = '2';

    private const REGISTRY_KEY = 'cms_page';

    public function __construct(
        private readonly Registry $registry,
        private readonly PageFactory $pages
    ) {
    }

    public function prepare(BlockInterface $block, array $configuration, array $record): ?array
    {
        foreach (['getNodes', 'getSelectedNodeIds', 'getPrefilledData', 'getCurrentPageJson', 'getPage'] as $method) {
            if (!method_exists($block, $method)) {
                return null;
            }
        }
        if ($this->registry->registry(self::REGISTRY_KEY) !== null) {
            return $this->read($block);
        }
        // The native editor is prepared before Magento's edit action registers the page the block reads, so the page
        // is loaded the same way that action loads it, for the duration of the read only.
        $page = $this->pages->create();
        $id = (int) ($record['page_id'] ?? 0);
        if ($id) {
            $page->load($id);
            if ((int) $page->getId() !== $id) {
                return null;
            }
        }
        $this->registry->register(self::REGISTRY_KEY, $page);
        try {
            return $this->read($block);
        } finally {
            $this->registry->unregister(self::REGISTRY_KEY);
        }
    }

    private function read(BlockInterface $block): ?array
    {
        $page = $block->getPage();
        $nodes = $block->getNodes();
        $prefilled = $block->getPrefilledData();
        $current = json_decode((string) $block->getCurrentPageJson(), true);
        if (!is_object($page) || !is_array($nodes) || !is_string($prefilled) || !is_array(json_decode($prefilled, true))
            || !is_array($current)
        ) {
            return null;
        }
        $selected = array_filter(explode(',', (string) $block->getSelectedNodeIds()), 'strlen');
        $children = [];
        $known = [];
        $rootSelected = false;
        foreach ($nodes as $node) {
            if (!is_array($node) || !isset($node['node_id']) || !is_scalar($node['node_id'])
                || !is_scalar($node['label'] ?? null) || (string) $node['node_id'] === self::WEBSITE_ROOT_ID
            ) {
                return null;
            }
            $id = (string) $node['node_id'];
            $parent = (string) ($node['parent_node_id'] ?? '');
            $isCurrent = !empty($node['current_page']);
            $rootSelected = $rootSelected || ($isCurrent && $parent === '');
            $known[$id] = true;
            $children[$parent][] = [
                'id' => $id,
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Magento supplies entity-encoded tree labels.
                'label' => html_entity_decode((string) $node['label'], ENT_QUOTES | ENT_HTML5),
                'store' => $isCurrent ? '' : (string) ($node['store_label'] ?? ''),
                'current' => $isCurrent,
                'selected' => in_array($id, $selected, true),
                'sortOrder' => (int) ($node['sort_order'] ?? 0),
            ];
        }
        foreach (array_keys($children) as $parent) {
            if ($parent !== '' && !isset($known[$parent])) {
                return null;
            }
        }

        return [
            'template' => 'Hyva_AdminCompatibility::cms/hierarchy.phtml',
            'label' => (string) __('Parent page'),
            'inputs' => ['node_ids', 'website_root', 'nodes_data', 'assign_to_root'],
            'data' => [
                'tree' => $this->tree($children, ''),
                'rootId' => self::WEBSITE_ROOT_ID,
                'rootSelected' => (int) $page->getWebsiteRoot() === 1 && $rootSelected,
                'nodeIds' => (string) $block->getSelectedNodeIds(),
                'websiteRoot' => (string) $page->getWebsiteRoot(),
                'nodesData' => $prefilled,
                'currentPage' => ['id' => $current['id'] ?? null, 'label' => (string) ($current['label'] ?? '')],
            ],
        ];
    }

    private function tree(array $children, string $parent, int $depth = 0): array
    {
        $nodes = $children[$parent] ?? [];
        if ($depth > 50) {
            return [];
        }
        usort($nodes, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
        foreach ($nodes as &$node) {
            $node['children'] = $this->tree($children, $node['id'], $depth + 1);
        }

        return $nodes;
    }
}
