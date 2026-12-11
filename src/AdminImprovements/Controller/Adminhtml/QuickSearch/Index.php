<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\QuickSearch;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminFoundation\Service\ReadOnlySession;
use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Index extends Action implements HttpPostActionInterface
{
    private readonly ReadOnlySession $readOnlySession;

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Search $search,
        private readonly StoreScope $scope,
        ?ReadOnlySession $readOnlySession = null
    ) {
        parent::__construct($context);
        $this->readOnlySession = $readOnlySession ?? ObjectManager::getInstance()->get(ReadOnlySession::class);
    }

    protected function _isAllowed(): bool
    {
        return $this->_auth->isLoggedIn();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $query = $request->getPostValue('q', '');
        $category = $request->getPostValue('category', 'all');

        try {
            $store = $this->scope->resolve($request->getPostValue('store'));
        } catch (\InvalidArgumentException) {
            return $result->setHttpResponseCode(400)->setData(['results' => [], 'partial' => false]);
        }
        if (!is_string($query) || !mb_check_encoding($query, 'UTF-8') || mb_strlen($query, 'UTF-8') > 120
            || !is_string($category) || !preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $category)
            || ($request->getParam(PaymentSection::COUNTRY) !== null && !PaymentSection::getCountryParameters($request))
        ) {
            return $result->setHttpResponseCode(400)->setData(['results' => [], 'partial' => false]);
        }
        // Searching only reads the session, so a result clicked meanwhile need not wait behind this request.
        $this->readOnlySession->release();

        return $result->setData($this->search->find(trim($query), $category, $store));
    }
}
