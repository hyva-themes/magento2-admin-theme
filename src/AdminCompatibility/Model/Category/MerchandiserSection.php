<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\Form\FormSectionDraftInterface;
use Hyva\AdminCompatibility\Model\Form\FormSectionInterface;
use Hyva\AdminCompatibility\Model\Form\NativeSection;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\HtmlContent;
use Magento\Ui\Config\DataFactory;

/**
 * "Products in Category" as Adobe Commerce Visual Merchandiser replaces it.
 *
 * The section posts the fields Magento's merchandiser posts with the category form: the position cache key, the
 * positions, the smart category switch, its rules and automatic sorting. Product order changes go through Magento's
 * position cache controllers before the save, and Magento's save observers apply them.
 */
class MerchandiserSection implements FormSectionInterface, FormSectionDraftInterface
{
    public const TEMPLATE = 'Hyva_AdminCompatibility::category/merchandiser.phtml';
    public const RECORD_KEYS = [
        VisualMerchandiser::CACHE_KEY, 'vm_category_products', 'sort_order',
        'is_smart_category', 'smart_category_rules', 'automatic_sorting',
    ];
    private const FORM = 'category_form';
    private const PRODUCT_LISTING_RESOURCE = 'Magento_Catalog::products';

    public function __construct(
        private readonly VisualMerchandiser $merchandiser,
        private readonly Registry $registry,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly DataFactory $uiConfig,
        private readonly RequestInterface $request
    ) {
    }

    public function translate(UiComponentInterface $section, ?array $record, string $namespace): ?NativeSection
    {
        if ($namespace !== self::FORM || !$this->isStockStructure($section) || !$this->merchandiser->isAvailable()) {
            return null;
        }
        $category = $this->registry->registry('current_category');
        $key = $this->registry->registry(VisualMerchandiser::CACHE_KEY);
        if (!$category instanceof Category || $category->isReadonly() || $category->getProductsReadonly()
            || !VisualMerchandiser::isCacheKey($key)
            || ($record !== null && (int) ($record['entity_id'] ?? 0) !== (int) $category->getId())
        ) {
            return null;
        }

        $attributes = $this->merchandiser->attributes();
        $operators = $this->merchandiser->operators();
        $sorting = $this->merchandiser->sortingOptions();
        $rules = $this->merchandiser->rules($category, $attributes, $operators);
        if ($rules === null || !$sorting) {
            return null;
        }
        if ($record !== null) {
            $this->merchandiser->claimSessionPositions($key);
        }

        $id = (int) $category->getId();
        $store = (int) $category->getStoreId();
        // Like Magento's category data provider, a new category takes its parent from the request.
        $parent = $id ? 0 : (int) ($category->getParentId() ?: $this->request->getParam('parent'));
        if (!$id && $parent < Category::TREE_ROOT_ID) {
            return null;
        }
        $scope = $id ? ['id' => $id, 'store' => $store] : ['parent' => $parent];
        $label = (string) ($section->getData('config/label') ?: __('Products in Category'));

        return new NativeSection(self::TEMPLATE, [
            'label' => $label,
            'cacheKey' => $key,
            'categoryId' => $id,
            'store' => $store,
            'existing' => $id > 0,
            'smart' => $id > 0 && $rules['active'],
            'rules' => $rules['rules'],
            'serializedRules' => $rules['serialized'],
            'attributes' => $attributes,
            'operators' => $operators,
            'logic' => VisualMerchandiser::LOGIC,
            'sorting' => $sorting,
            'automaticSorting' => $this->merchandiser->automaticSorting($category, $sorting),
            'sortOrder' => (string) array_key_first($sorting),
            'pageSizes' => VisualMerchandiser::PAGE_SIZES,
            'canSearch' => $this->authorization->isAllowed(self::PRODUCT_LISTING_RESOURCE),
            'draft' => false,
            'urls' => [
                'products' => $this->urls->getUrl('hyva_admin_config/category/merchandiser', $scope),
                'positions' => $this->urls->getUrl('merchandiser/position/save'),
                'skus' => $this->urls->getUrl('merchandiser/products/massassign'),
                'listing' => $this->urls->getUrl('mui/index/render'),
            ],
        ], self::RECORD_KEYS, $label);
    }

    public function restore(NativeSection $section, array $values): ?NativeSection
    {
        $data = $section->data;
        if (array_diff_key($values, array_flip(self::RECORD_KEYS))) {
            return null;
        }
        $smart = $values['is_smart_category'] ?? null;
        $rules = $values['smart_category_rules'] ?? $data['serializedRules'];
        $parsed = $this->merchandiser->parseRules($rules, $data['attributes'], $data['operators']);
        $sorting = $values['automatic_sorting'] ?? $data['automaticSorting'];
        $sortOrder = $values['sort_order'] ?? $data['sortOrder'];
        $previousKey = $values[VisualMerchandiser::CACHE_KEY] ?? null;
        if (!in_array($smart, [null, '0', '1'], true) || $parsed === null
            || !is_scalar($sorting) || !array_key_exists((string) $sorting, $data['sorting'])
            || !is_scalar($sortOrder) || !array_key_exists((string) $sortOrder, $data['sorting'])
            || ($previousKey !== null && !VisualMerchandiser::isCacheKey($previousKey))
        ) {
            return null;
        }
        // The positions of the rejected save are still in Magento's cache under the submitted key.
        if ($previousKey !== null && $previousKey !== $data['cacheKey']) {
            $positions = $this->merchandiser->positions($previousKey);
            if ($positions !== null) {
                $this->merchandiser->savePositions($data['cacheKey'], $positions);
            }
        }

        return new NativeSection($section->template, [
            'smart' => $data['existing'] && $smart === '1',
            'rules' => $parsed,
            'serializedRules' => (string) $rules,
            'automaticSorting' => (string) $sorting,
            'sortOrder' => (string) $sortOrder,
            'draft' => true,
        ] + $data, $section->recordKeys, $section->label, $section->handles);
    }

    /**
     * The prepared fieldset does not keep its HTML content child, so the merged declaration is checked instead.
     */
    private function isStockStructure(UiComponentInterface $section): bool
    {
        if ($section->getName() !== 'assign_products') {
            return false;
        }
        $form = $this->uiConfig->create(['componentName' => self::FORM])->get(self::FORM);

        return self::isStockDeclaration($form['children']['assign_products'] ?? []);
    }

    /**
     * Magento Visual Merchandiser's "Products in Category": one container holding the AssignProducts block.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- This declaration check needs no Magento services.
    public static function isStockDeclaration(array $section): bool
    {
        $containers = $section['children'] ?? [];
        $container = $containers['assign_products_container'] ?? [];
        $children = $container['children'] ?? [];
        $content = $children['html_content'] ?? [];
        $args = $content['arguments'] ?? [];
        $block = $args['block'] ?? [];
        $config = $container['arguments']['data']['config'] ?? [];
        if (array_keys($containers) !== ['assign_products_container'] || array_keys($children) !== ['html_content']
            || ($container['attributes']['class'] ?? null) !== Container::class || ($config['component'] ?? null) !== 'uiComponent'
            || array_diff(array_keys($config), ['component', 'sortOrder'])
            || ($content['attributes']['class'] ?? null) !== HtmlContent::class || !empty($content['children'])
            || ($args['data']['config'] ?? null) !== ['component' => 'Magento_Ui/js/form/components/html']
            || ($block['name'] ?? null) !== 'assignProducts' || !is_string($block['layout'] ?? null)
        ) {
            return false;
        }
        $layout = simplexml_load_string($block['layout'], options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);

        return $layout && $layout->getName() === 'layout' && count($layout->children()) === 1
            && count($layout->block->attributes()) === 2 && count($layout->block->children()) === 0
            && (string) $layout->block['name'] === 'assignProducts'
            && (string) $layout->block['class'] === VisualMerchandiser::ASSIGN_BLOCK;
    }
}
