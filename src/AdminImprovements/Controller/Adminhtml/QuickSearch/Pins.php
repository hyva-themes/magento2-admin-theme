<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\QuickSearch;

use Hyva\AdminFoundation\Service\ReadOnlySession;
use Hyva\AdminImprovements\Model\QuickSearch\Search;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;

class Pins extends Action implements HttpPostActionInterface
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
        $pins = $request->getPostValue('pins');
        if (!is_array($pins) || !array_is_list($pins) || count($pins) > Search::PIN_LIMIT) {
            return $this->invalid($result);
        }

        try {
            $store = $this->scope->resolve($request->getPostValue('store'));
            // Resolving favourites only reads the session, like a search.
            $this->readOnlySession->release();
            return $result->setData([
                'version' => Search::RESPONSE_VERSION,
                'results' => $this->search->resolvePins($pins, $store),
            ]);
        } catch (\InvalidArgumentException) {
            return $this->invalid($result);
        }
    }

    private function invalid(Json $result): Json
    {
        return $result->setHttpResponseCode(400)->setData(['version' => Search::RESPONSE_VERSION, 'results' => []]);
    }
}
