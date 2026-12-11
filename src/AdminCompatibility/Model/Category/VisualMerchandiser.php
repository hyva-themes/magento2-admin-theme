<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Backend\Model\Session;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Category;
use Magento\Framework\DB\Select;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\VisualMerchandiser\Model\Rules\Rule;

/**
 * Adobe Commerce Visual Merchandiser data for the native category editor.
 *
 * Magento's own position cache, product collection, sorting and rule models do the work; this class only reads them
 * and checks that their state is one the native section can show and post back unchanged. Visual Merchandiser is an
 * optional module, so its classes are referenced by name and resolved only when it is enabled.
 */
class VisualMerchandiser
{
    public const MODULE = 'Magento_VisualMerchandiser';
    public const ASSIGN_BLOCK = \Magento\VisualMerchandiser\Block\Adminhtml\Category\AssignProducts::class;
    public const CACHE_KEY = 'position_cache_key';
    public const PAGE_SIZES = [20, 30, 50, 100, 200];
    public const LOGIC = ['OR', 'AND'];
    public const MAX_PRODUCTS = 100000;

    private const CACHE = \Magento\VisualMerchandiser\Model\Position\Cache::class;
    private const PRODUCTS = \Magento\VisualMerchandiser\Model\Category\Products::class;
    private const RULES = \Magento\VisualMerchandiser\Model\Rules::class;
    private const SORTING = \Magento\VisualMerchandiser\Model\Sorting::class;
    private const RULE_KEYS = ['attribute', 'logic', 'operator', 'value'];
    private const IMAGE_SIZE = 130;

    public function __construct(
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly Session $session,
        private readonly PriceCurrencyInterface $prices,
        private readonly Image $images
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->modules->isEnabled(self::MODULE) && class_exists(self::CACHE) && class_exists(self::PRODUCTS)
            && class_exists(self::RULES) && class_exists(self::SORTING) && class_exists(Rule::class);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- A pure validation shared with the merchandiser controller.
    public static function isCacheKey(mixed $key): bool
    {
        return is_string($key) && preg_match('/\A[0-9a-f]{13,32}\z/', $key) === 1;
    }

    /**
     * The smart category state of a saved category, or null when its stored rules cannot be shown by the native editor.
     *
     * @return array{active: bool, serialized: string, rules: list<array<string, string>>}|null
     */
    public function rules(Category $category, array $attributes, array $operators): ?array
    {
        if (!$category->getId()) {
            return ['active' => false, 'serialized' => '', 'rules' => []];
        }
        $rule = $this->objects->create(self::RULES)->loadByCategory($category);
        $serialized = $rule->getData('conditions_serialized');
        $rules = $this->parseRules($serialized, $attributes, $operators);
        if ($rules === null) {
            return null;
        }

        return ['active' => (bool) $rule->getData('is_active'), 'serialized' => (string) $serialized, 'rules' => $rules];
    }

    /**
     * Rule rows as Magento's rule editor stores them: a list of {attribute, operator, value, logic} strings.
     * Anything else would be lost by the native editor, so it is rejected.
     */
    public function parseRules(mixed $serialized, array $attributes, array $operators): ?array
    {
        if ($serialized === null || $serialized === '') {
            return [];
        }
        if (!is_string($serialized)) {
            return null;
        }
        $decoded = json_decode($serialized, true, 3);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            return null;
        }
        $rules = [];
        foreach ($decoded as $row) {
            if (!is_array($row)) {
                return null;
            }
            $keys = array_keys($row);
            sort($keys);
            if ($keys !== self::RULE_KEYS || array_filter($row, static fn (mixed $value): bool => !is_string($value))
                || !isset($attributes[$row['attribute']])
                || ($row['operator'] !== '' && !isset($operators[$row['operator']]))
                || !in_array($row['logic'], self::LOGIC, true)
            ) {
                return null;
            }
            $rules[] = [
                'attribute' => $row['attribute'],
                'operator' => $row['operator'],
                'value' => $row['value'],
                'logic' => $row['logic'],
            ];
        }

        return $rules;
    }

    /** @return array<string, string> attribute code => label, as Magento's attribute select offers them */
    public function attributes(): array
    {
        return $this->labels($this->objects->get(self::RULES)->getAvailableAttributes());
    }

    /** @return array<string, string> */
    public function operators(): array
    {
        return $this->labels(Rule::getOperators());
    }

    /** @return array<string, string> option value => label */
    public function sortingOptions(): array
    {
        return $this->labels($this->objects->get(self::SORTING)->getSortingOptions());
    }

    /**
     * The automatic sorting option Magento's select would mark as selected.
     */
    public function automaticSorting(Category $category, array $options): string
    {
        $value = $category->getData('automatic_sorting');
        foreach (array_keys($options) as $option) {
            // Magento's select compares loosely: an unset value selects "None" (0).
            if ($value == $option) {
                return (string) $option;
            }
        }

        return (string) array_key_first($options);
    }

    /**
     * Decodes positions as the merchandiser posts them: {"product id": position}.
     *
     * @return array<int, int>|null
     */
    public function decodePositions(mixed $value): ?array
    {
        if (!is_string($value) || strlen($value) > self::MAX_PRODUCTS * 24 + 2) {
            return null;
        }
        $decoded = json_decode($value, true, 2);
        if ($decoded === [] && in_array(trim($value), ['[]', '{}'], true)) {
            return [];
        }
        if (!is_array($decoded) || count($decoded) > self::MAX_PRODUCTS || (array_is_list($decoded) && $decoded)) {
            return null;
        }
        $positions = [];
        foreach ($decoded as $id => $position) {
            if (!is_int($id) || $id < 1 || $id > 4294967295
                || (!is_int($position) && !(is_string($position) && preg_match('/\A-?[0-9]{1,10}\z/', $position)))
                || (int) $position < -2147483648 || (int) $position > 2147483647
            ) {
                return null;
            }
            $positions[$id] = (int) $position;
        }

        return $positions;
    }

    /**
     * Writes positions to Magento's position cache, as its merchandiser does before the category is saved.
     */
    public function savePositions(string $key, array $positions): void
    {
        $this->objects->get(self::CACHE)->saveData($key, $positions);
    }

    /** @return array<int, int>|null the positions in Magento's position cache, or null when it holds none */
    public function positions(string $key): ?array
    {
        $positions = $this->objects->get(self::CACHE)->getPositions($key);
        return is_array($positions) ? $this->decodePositions(json_encode($positions ?: new \stdClass())) : null;
    }

    /**
     * Moves the positions Magento keeps in the session after a rejected save into the page's position cache, as the
     * merchandiser's tile view does when it renders.
     */
    public function claimSessionPositions(string $key): void
    {
        $positions = $this->session->getCategoryProductPositions(true);
        if (is_array($positions)) {
            $positions = $this->decodePositions(json_encode($positions));
            if ($positions !== null) {
                $this->savePositions($key, $positions);
            }
        }
    }

    /**
     * One page of the category's products in merchandised order, read through Magento's merchandiser collection.
     *
     * When the page's position cache holds positions, the read also stores the order Magento derives from them
     * (including a requested sort order) back into the cache, as the merchandiser's tile view does.
     *
     * @return array{items: list<array>, order: list<int>, total: int, page: int, pages: int, limit: int}
     */
    public function read(int $categoryId, int $store, string $key, int $page, int $limit): array
    {
        $cache = $this->objects->get(self::CACHE);
        $cached = is_array($cache->getPositions($key));
        $products = $this->objects->create(self::PRODUCTS);
        $products->setCacheKey($key);
        $collection = $products->getCollectionForGrid($categoryId, $store, null);
        $collection->addAttributeToSelect(['visibility', 'status']);
        $collection->getSelect()->group('e.entity_id');
        $collection->setPageSize($limit)->setCurPage($page);
        if ($cached) {
            $products->savePositions($collection);
            $positions = (array) $cache->getPositions($key);
            asort($positions, SORT_NUMERIC);
            $order = array_map('intval', array_keys($positions));
        } else {
            $collection->load();
            $select = clone $collection->getSelect();
            $select->reset(Select::LIMIT_COUNT);
            $select->reset(Select::LIMIT_OFFSET);
            $columns = $select->getPart(Select::COLUMNS);
            array_unshift($columns, ['e', 'entity_id', null]);
            $select->setPart(Select::COLUMNS, $columns);
            $order = array_map('intval', $collection->getConnection()->fetchCol($select));
        }
        $total = count($order);
        $pages = max(1, (int) ceil($total / $limit));
        $items = [];
        if ($page <= $pages) {
            $index = ($page - 1) * $limit;
            foreach ($collection as $product) {
                $items[] = $this->item($product, $index++);
            }
        }

        return ['items' => $items, 'order' => $order, 'total' => $total, 'page' => min($page, $pages), 'pages' => $pages,
            'limit' => $limit];
    }

    private function item(object $product, int $position): array
    {
        $stock = $product->getData('stock');
        try {
            $image = (string) $this->images->init($product, 'small_image', ['type' => 'small_image'])
                ->resize(self::IMAGE_SIZE, self::IMAGE_SIZE)->getUrl();
        } catch (\Throwable) {
            $image = '';
        }

        return [
            'id' => (int) $product->getId(),
            'name' => (string) $product->getName(),
            'sku' => (string) $product->getSku(),
            'price' => $product->getData('price') === null ? ''
                : (string) $this->prices->format((float) $product->getData('price'), false),
            'stock' => is_numeric($stock) ? (float) $stock : null,
            'enabled' => (int) $product->getData('status') !== 2,
            'image' => $image,
            'position' => $position,
        ];
    }

    private function labels(array $options): array
    {
        $labels = [];
        foreach ($options as $value => $label) {
            $labels[(string) $value] = (string) $label;
        }

        return $labels;
    }
}
