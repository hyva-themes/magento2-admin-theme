<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Review;

use Hyva\AdminCompatibility\Model\Grid\ListingColumnsFactory;
use Hyva\AdminCompatibility\Model\Grid\UiListingFactory;
use Hyva\AdminCompatibility\Model\Product\Translator\Reviews;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Listing extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Reviews::ACL;

    public function __construct(
        Context $context,
        private readonly JsonFactory $json,
        private readonly UiListingFactory $listings,
        private readonly ListingColumnsFactory $columns
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $response = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $id = filter_var($request->getParam('id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $response->setHttpResponseCode(400)->setData([]);
        }

        $request->setParam('current_product_id', $id);
        $listing = $this->listings->create([
            'namespace' => 'review_listing',
            'resource' => self::ADMIN_RESOURCE,
            'translator' => $this->columns->create(['bodyTemplates' => ['ui/grid/cells/html']]),
        ]);
        if (!$listing->prepare($request)) {
            return $response->setHttpResponseCode(400)->setData([]);
        }

        $grid = $listing->getGrid();
        $grid['items'] = array_map(static function (array $row) use ($grid): array {
            if (is_string($row['visibility'] ?? null)) {
                $visibility = strip_tags(str_replace('<br/>', ' • ', $row['visibility']));
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
                $row['visibility'] = trim(html_entity_decode($visibility, ENT_QUOTES, 'UTF-8'), " •");
            }
            return array_intersect_key($row, $grid['columns']);
        }, $grid['items']);

        return $response->setData($grid);
    }

    protected function _isAllowed(): bool
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Catalog::products');
    }
}
