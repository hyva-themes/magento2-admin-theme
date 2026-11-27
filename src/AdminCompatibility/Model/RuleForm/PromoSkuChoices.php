<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter\Text;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\CatalogRule\Block\Adminhtml\Promo\Widget\Chooser\Sku;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Widget\Chooser;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\LayoutFactory;

class PromoSkuChoices
{
    public const REQUEST_PARAM = 'hyva_admin_promo_skus';
    private const PAGE_SIZE = 20;

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $json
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
        if ($request->getUserParam('attribute') !== 'sku' || !is_string($term) || strlen($term) > 255
            || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }

        $choices = $this->choices($request, trim($term), (int) $page);

        return $choices === null ? $result->setHttpResponseCode(400)->setData([]) : $result->setData($choices);
    }

    private function choices(Http $request, string $term, int $page): ?array
    {
        $grid = $this->layouts->create()->createBlock(Sku::class, 'promo_widget_chooser_sku');
        if (!in_array($grid::class, [Sku::class, Sku::class . '\\Interceptor'], true)
            || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml'
        ) {
            return null;
        }
        $params = [
            $grid->getVarNameFilter() => [],
            $grid->getVarNameLimit() => $term === '' ? self::PAGE_SIZE : 1,
            $grid->getVarNamePage() => $term === '' ? $page : 1,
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
            if ($term !== '') {
                $filters = [];
                foreach (['chooser_sku' => 'sku', 'chooser_name' => 'name'] as $columnId => $attribute) {
                    $column = $grid->getColumn($columnId);
                    if (!$column instanceof Column || $column->getIndex() !== $attribute || !($filter = $column->getFilter()) instanceof Text) {
                        return null;
                    }
                    $filters[] = ['attribute' => $attribute] + $filter->setValue($term)->getCondition();
                }
                $collection->clear()->addAttributeToFilter($filters, null, 'left')->setPageSize(self::PAGE_SIZE)->setCurPage($page);
            }
            $total = (int) $collection->getSize();
            $items = $page <= (int) ceil($total / self::PAGE_SIZE) ? $collection->getItems() : [];
            $options = [];
            foreach ($items as $item) {
                $options[] = ['label' => (string) $item->getName(), 'path' => (string) $item->getSku()];
            }

            return ['options' => $options, 'total' => $total];
        } finally {
            $request->setParams($original);
        }
    }
}
