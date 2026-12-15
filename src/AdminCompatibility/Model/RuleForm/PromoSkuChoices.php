<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Hyva\AdminCompatibility\Model\Product\SelectorFields;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\CatalogRule\Block\Adminhtml\Promo\Widget\Chooser\Sku;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Widget\Chooser;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\LayoutFactory;

class PromoSkuChoices
{
    public const REQUEST_PARAM = 'hyva_admin_promo_skus';
    private const PAGE_SIZE = 20;

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $json,
        private readonly SelectorFields $fields,
        private readonly PriceCurrencyInterface $prices
    ) {
    }

    public function aroundExecute(Chooser $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->getQueryValue(self::REQUEST_PARAM) !== '1') {
            return $proceed();
        }

        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$request->isGet()) {
            return $result->setHttpResponseCode(405)->setData([]);
        }
        if (!$this->authorization->isAllowed($action::ADMIN_RESOURCE)) {
            return $result->setHttpResponseCode(403)->setData([]);
        }
        $term = $request->getQueryValue('searchKey', '');
        $page = $request->getQueryValue('page', '1');
        $query = $this->fields->query($request);
        if ($request->getUserParam('attribute') !== 'sku' || !is_string($term) || strlen($term) > 255
            || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page) || $query === null
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }

        $choices = $this->choices($request, ['search' => trim($term)] + $query, (int) $page);

        return $choices === null ? $result->setHttpResponseCode(400)->setData([]) : $result->setData($choices);
    }

    /**
     * The grid builds Magento's chooser collection (its store, sorting and any filters other modules add); the
     * selector's search, filters and columns are then applied to that collection before it loads.
     */
    private function choices(Http $request, array $query, int $page): ?array
    {
        $grid = $this->layouts->create()->createBlock(Sku::class, 'promo_widget_chooser_sku');
        if (!StockClass::is($grid, Sku::class)
            || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml'
        ) {
            return null;
        }
        $params = [
            $grid->getVarNameFilter() => [],
            $grid->getVarNameLimit() => 1,
            $grid->getVarNamePage() => 1,
            $grid->getVarNameSort() => 'chooser_sku',
            $grid->getVarNameDir() => 'asc',
        ];
        $original = array_intersect_key($request->getUserParams(), $params) + array_fill_keys(array_keys($params), null);
        try {
            $request->setParams($params);
            $grid->setTemplate('')->toHtml();
            $collection = $grid->getCollection();
            if (!$collection instanceof Collection) {
                return null;
            }
            $collection->clear();
            $this->fields->prepare($collection, $query);
            $collection->setPageSize(self::PAGE_SIZE)->setCurPage($page);
            $total = (int) $collection->getSize();
            $items = $page <= (int) ceil($total / self::PAGE_SIZE) ? $collection->getItems() : [];
            $options = [];
            foreach ($items as $item) {
                $price = $item->getData('price');
                $options[] = $this->fields->describe([
                    'id' => (int) $item->getId(),
                    'label' => (string) $item->getName(),
                    'path' => (string) $item->getSku(),
                    'type_id' => (string) $item->getTypeId(),
                    'status' => (string) $item->getData('status'),
                    'visibility' => (string) $item->getData('visibility'),
                    'price' => is_numeric($price) ? $this->prices->format((float) $price, false) : null,
                    'qty' => is_numeric($item->getData('qty')) ? (float) $item->getData('qty') : null,
                ]);
            }

            return ['options' => $options, 'total' => $total];
        } finally {
            $request->setParams($original);
        }
    }
}
