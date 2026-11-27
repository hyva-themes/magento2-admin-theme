<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\UrlRewrite;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\CategoryFactory;
use Magento\Catalog\Model\ProductFactory;
use Magento\Cms\Model\PageFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form;
use Magento\Framework\View\LayoutInterface;
use Magento\UrlRewrite\Block\Catalog;
use Magento\UrlRewrite\Block\Cms;
use Magento\UrlRewrite\Block\Edit;
use Magento\UrlRewrite\Block\Link;
use Magento\UrlRewrite\Block\Selector;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite;
use Magento\UrlRewrite\Model\UrlRewrite;
use Magento\UrlRewrite\Model\UrlRewriteFactory;

class Editor
{
    private const EDIT = 'adminhtml/url_rewrite/edit';
    private const SAVE = 'adminhtml/url_rewrite/save';
    private const MODES = [
        'product' => [Rewrite::ENTITY_TYPE_PRODUCT, Catalog\Product\Edit::class],
        'category' => [Rewrite::ENTITY_TYPE_CATEGORY, Catalog\Category\Edit::class],
        'cms_page' => [Rewrite::ENTITY_TYPE_CMS_PAGE, Cms\Page\Edit::class],
    ];

    public function __construct(
        private readonly UrlRewriteFactory $rewrites,
        private readonly ProductFactory $products,
        private readonly CategoryFactory $categories,
        private readonly PageFactory $pages,
        private readonly UrlInterface $url,
        private readonly LegacyFields $fields,
        private readonly LegacyGrid $grids,
        private readonly Draft $draft
    ) {
    }

    public function prepare(LayoutInterface $layout, Http $request): ?array
    {
        $keys = ['id', ...array_keys(self::MODES), 'rewrite_parent'];
        $params = [];
        foreach ($keys as $key) {
            $value = $request->getParam($key);
            if ($value !== null && ((!is_string($value) && !is_int($value)) || !preg_match('/\A\d{0,10}\z/', (string) $value))) {
                return null;
            }
            $params[$key] = (int) $value;
        }
        $rewrite = $this->rewrites->create();
        if ($params['id']) {
            $rewrite->load($params['id']);
            if ((int) $rewrite->getId() !== $params['id']) {
                return null;
            }
        }

        $entities = [
            'product' => $this->products->create(),
            'category' => $this->categories->create(),
            'cms_page' => $this->pages->create(),
        ];
        $metadata = (array) $rewrite->getMetadata();
        $mode = 'id';
        foreach (self::MODES as $key => [$type]) {
            $id = $params[$key] ?: ($rewrite->getEntityType() === $type ? (int) $rewrite->getEntityId() : 0);
            if ($key === 'category' && !$id) {
                $id = (int) ($metadata['category_id'] ?? 0);
            }
            if ($id) {
                $entities[$key]->load($id);
                if ((int) $entities[$key]->getId() !== $id) {
                    return null;
                }
            }
            if ($mode === 'id' && ($id || $request->has($key))) {
                $mode = $key;
            }
        }
        $class = self::MODES[$mode][1] ?? Edit::class;
        $stock = $layout->createBlock($class, '', ['data' => [
            'url_rewrite' => $rewrite,
            'is_category_mode' => $request->has('category'),
        ] + $entities]);
        if (!$this->supports($stock, $class)) {
            return null;
        }

        $stockForm = $stock->getChildBlock('form');
        $selector = $this->selector($stock, $mode, (bool) $rewrite->getId());
        $links = $this->links($stock, (bool) $rewrite->getId());
        $form = $stockForm ? $this->form($stockForm, $mode, $params, $rewrite, $entities, $request) : null;
        $grid = $this->grid($stock, $mode, $request);
        $tree = $this->tree($stock, $params['rewrite_parent'], $params['product']);
        if ($links === null || $selector === null || $grid === null || $tree === null || ($stockForm && $form === null)
            || (!$form && !$grid && !$tree)
        ) {
            return null;
        }

        return compact('class', 'selector', 'links', 'form', 'grid', 'tree', 'mode');
    }

    public function supports(mixed $block, string $class): bool
    {
        if ($this->baseClass($block) !== $class || $block->getTemplate() !== 'Magento_UrlRewrite::edit.phtml'
            || $block->getValidationUrl()
        ) {
            return false;
        }
        $known = ['selector', 'form', 'product_link', 'category_link', 'cms_page_link', 'products_grid', 'cms_pages_grid',
            'categories_tree', 'skip_categories'];
        foreach ($block->getChildNames() as $name) {
            $alias = $block->getLayout()->getElementAlias($name);
            if (!in_array($alias, $known, true)) {
                return false;
            }
        }

        return true;
    }

    private function form(
        Edit\Form $block,
        string $mode,
        array $params,
        UrlRewrite $rewrite,
        array $entities,
        Http $request
    ): ?array {
        $class = match ($mode) {
            'product', 'category' => Catalog\Edit\Form::class,
            'cms_page' => Cms\Page\Edit\Form::class,
            default => Edit\Form::class,
        };
        if ($this->baseClass($block) !== $class
            || $block->getTemplate() !== 'Magento_Backend::widget/form.phtml' || $block->getChildNames()
        ) {
            return null;
        }
        $saveParams = ['id' => $rewrite->getId()];
        if ($mode === 'product' || $mode === 'category') {
            $saveParams += ['product' => $entities['product']->getId(), 'category' => $entities['category']->getId()];
        } elseif ($mode === 'cms_page') {
            $saveParams['cms_page'] = $entities['cms_page']->getId();
        }
        $this->draft->prepareFields($request, $saveParams, static fn () => $block->setTemplate('')->toHtml());
        $form = $block->getForm();
        if (!$form instanceof Form || $form->getMethod() !== 'post'
            || $form->getAction() !== $this->url->getUrl(self::SAVE, $saveParams)
        ) {
            return null;
        }

        $store = $form->getElement('store_id');
        $lockStore = $store && $store->getReadonly() && $rewrite->getIsAutogenerated()
            && (string) $store->getValue() === (string) $rewrite->getStoreId();
        if ($lockStore) {
            $store->setReadonly(false);
        }
        $data = $this->fields->translate($form);
        if ($data === null) {
            return null;
        }
        if ($lockStore) {
            foreach ($data['groups'] as &$group) {
                foreach ($group['fields'] as &$field) {
                    if ($field['name'] === 'store_id' && $field['type'] === 'select') {
                        $data['hidden'][] = ['type' => 'hidden', 'id' => 'legacy-form-store-id-submission'] + $field;
                        $field['disabled'] = true;
                    }
                }
                unset($field);
            }
            unset($group);
        }
        $existing = (bool) $rewrite->getId();
        $back = !$existing ? match ($mode) {
            'product' => ['product' => $saveParams['product'], 'category' => '0'],
            'category', 'cms_page' => [$mode => '0'],
            default => [],
        } : [];

        return $this->draft->prepare($request, $saveParams, $data + [
            'backUrl' => $back ? $this->url->getUrl(self::EDIT, $back) : null,
            'backLabel' => match ($mode) {
                'product', 'category' => $back ? __('Choose Category') : null,
                'cms_page' => $back ? __('Choose CMS Page') : null,
                default => null,
            },
            'reset' => $existing ? $this->url->getUrl(self::EDIT, array_filter(array_intersect_key($params, $saveParams))) : null,
            'deletePost' => $existing ? [
                'url' => $this->url->getUrl('adminhtml/url_rewrite/delete', ['id' => $rewrite->getId()]),
                'label' => __('Delete URL Rewrite'),
                'prompt' => __('Delete this URL rewrite?'),
            ] : null,
        ]);
    }

    private function selector(Edit $stock, string $mode, bool $existing): ?array
    {
        $block = $stock->getChildBlock('selector');
        if (!$block || $existing) {
            return [];
        }
        if ($this->baseClass($block) !== Selector::class || $block->getTemplate() !== 'Magento_UrlRewrite::selector.phtml'
            || $block->getChildNames() || array_diff(array_keys($block->getModes()), ['id', ...array_keys(self::MODES)])
        ) {
            return null;
        }
        $options = [];
        foreach ($block->getModes() as $key => $label) {
            $options[] = ['label' => $label, 'url' => $block->getModeUrl($key), 'current' => $key === $mode];
        }

        return $options;
    }

    private function links(Edit $stock, bool $existing): ?array
    {
        $links = [];
        foreach (['product_link', 'category_link', 'cms_page_link'] as $alias) {
            $link = $stock->getChildBlock($alias);
            if ($link) {
                if ($this->baseClass($link) !== Link::class || $link->getChildNames()) {
                    return null;
                }
                $links[] = ['label' => $link->getLabel(), 'name' => $link->getItemName(),
                    'url' => $existing ? null : $link->getItemUrl()];
            }
        }

        return $links;
    }

    private function grid(Edit $stock, string $mode, Http $request): ?array
    {
        $grid = $stock->getChildBlock('products_grid') ?: $stock->getChildBlock('cms_pages_grid');
        if (!$grid) {
            return [];
        }
        $class = $mode === 'product' ? Catalog\Product\Grid::class : Cms\Page\Grid::class;
        if ($this->baseClass($grid) !== $class || !$grid->getUseAjax() || $grid->getRowClickCallback() !== 'openGridRow') {
            return null;
        }
        $grid->setUseAjax(false)->setData('row_link_label', __('Select'));
        $prepared = $this->grids->prepare($grid, $request);
        if ($prepared === null || $prepared['bulk'] || $prepared['exports']) {
            return null;
        }

        return $prepared + ['routeParams' => [$mode => '0']];
    }

    private function tree(Edit $stock, int $parent, int $product): ?array
    {
        $tree = $stock->getChildBlock('categories_tree');
        if (!$tree) {
            return [];
        }
        if ($this->baseClass($tree) !== Catalog\Category\Tree::class
            || $tree->getTemplate() !== 'Magento_UrlRewrite::categories.phtml' || $tree->getChildNames()
        ) {
            return null;
        }
        $route = $product ? ['product' => $product, 'category' => '0'] : ['category' => '0'];
        $nodes = $tree->getTreeArray($parent ?: null);
        return [
            'nodes' => $parent ? $nodes : ($nodes['children'] ?? []),
            'route' => self::EDIT,
            'params' => $route,
            'back' => $parent ? $this->url->getUrl(self::EDIT, $route) : null,
            'skip' => $product ? $this->url->getUrl(self::EDIT, ['product' => $product]) : null,
            'products' => $product ? $this->url->getUrl(self::EDIT, ['product' => '0']) : null,
        ];
    }

    private function baseClass(mixed $block): ?string
    {
        if (!is_object($block)) {
            return null;
        }
        $class = $block::class;
        $parent = get_parent_class($block);

        return $parent && $class === $parent . '\\Interceptor' ? $parent : $class;
    }
}
