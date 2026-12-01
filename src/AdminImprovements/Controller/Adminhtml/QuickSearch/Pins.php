<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\QuickSearch;

use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Pins extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Search $search,
        private readonly StoreScope $scope
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $pins = $request->getPostValue('pins');
        if (!is_array($pins) || !array_is_list($pins) || count($pins) > Search::PIN_LIMIT) {
            return $result->setHttpResponseCode(400)->setData(['results' => []]);
        }

        try {
            $store = $this->scope->resolve($request->getPostValue('store'));
            return $result->setData(['results' => $this->search->resolvePins($pins, $store)]);
        } catch (\InvalidArgumentException) {
            return $result->setHttpResponseCode(400)->setData(['results' => []]);
        }
    }
}
