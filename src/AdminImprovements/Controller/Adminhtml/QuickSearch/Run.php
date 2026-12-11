<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\QuickSearch;

use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Hyva\AdminImprovements\Model\QuickSearch\Actions;
use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

class Run extends Action implements HttpPostActionInterface
{
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Actions $actions,
        private readonly StoreScope $scope,
        private readonly LoggerInterface $logger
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
        $code = $request->getPostValue('action');

        try {
            $store = $this->scope->resolve($request->getPostValue('store'));
        } catch (\InvalidArgumentException) {
            return $result->setHttpResponseCode(400)->setData(['message' => __('Invalid action or store view.')]);
        }
        if (!is_string($code) || !preg_match('/\A[a-z][a-z0-9_-]{0,63}\z/', $code)) {
            return $result->setHttpResponseCode(400)->setData(['message' => __('Invalid action or store view.')]);
        }

        try {
            $action = $this->actions->getAllowed($code);
            if (!$action) {
                return $result->setHttpResponseCode(403)->setData(['message' => __('This action is unavailable.')]);
            }

            // The role's store restriction applies to actions as it does to search, including a global action.
            [$storeIds, $websiteIds] = $this->scope->allowedIds($store);
            $context = new SearchContext(
                '',
                $store ? (int) $store->getId() : null,
                $store ? (int) $store->getWebsiteId() : null,
                false,
                0,
                allowedStoreIds: $storeIds,
                allowedWebsiteIds: $websiteIds
            );

            return $result->setData(['message' => $action->execute($context)]);
        } catch (LocalizedException $error) {
            return $result->setHttpResponseCode(400)->setData(['message' => $error->getMessage()]);
        } catch (\Throwable $error) {
            $this->logger->error('Quick Search action failed.', ['action' => $code, 'exception' => $error]);

            return $result->setHttpResponseCode(500)->setData(['message' => __('Could not run the action.')]);
        }
    }
}
