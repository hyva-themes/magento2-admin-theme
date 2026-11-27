<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Tax;

use Magento\Backend\App\Action;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Tax\Controller\Adminhtml\Rule;
use Magento\Tax\Model\Calculation\Rate;
use Magento\Tax\Model\Rate\Provider;

class Rates extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = Rule::ADMIN_RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly SearchCriteriaBuilder $criteria,
        private readonly Provider $rates,
        private readonly JsonFactory $json
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $query = $this->getRequest()->getParam('q', '');
        $page = $this->getRequest()->getParam('p', '1');
        if (!is_string($query) || mb_strlen($query) > 100 || !is_scalar($page)
            || !ctype_digit((string) $page) || (int) $page < 1 || (int) $page > 10000
        ) {
            return $result->setHttpResponseCode(400)->setData(['success' => false]);
        }

        if (trim($query) !== '') {
            $this->criteria->addFilter(Rate::KEY_CODE, '%' . trim($query) . '%', 'like');
        }
        $size = $this->rates->getPageSize();
        $criteria = $this->criteria->setPageSize($size)->setCurrentPage((int) $page)->create();
        $options = $this->rates->toOptionArray($criteria);

        return $result->setData(['success' => true, 'options' => $options, 'hasMore' => count($options) === $size]);
    }
}
