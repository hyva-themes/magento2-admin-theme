<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Controller\Adminhtml\Search;

use Hyva\AdminCompatibility\Model\Config\PaymentSection;
use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Hyva\AdminImprovements\Model\Config\SearchAccess;
use Hyva\AdminImprovements\Model\Config\SettingSearch;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

class Index extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = SearchAccess::RESOURCE;

    public function __construct(
        Action\Context $context,
        private readonly SettingSearch $search,
        private readonly SearchAccess $access,
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $storeManager,
        private readonly AdminGwsRole $gwsRole
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed(): bool
    {
        return $this->access->isAllowed();
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $query = $request->getPostValue('q', '');
        $payment = PaymentSection::getCountryParameters($request);
        try {
            $scope = $this->getScope();
            if (!is_string($query) || mb_strlen($query) > 120
                || ($request->getParam(PaymentSection::COUNTRY) !== null && !$payment)
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\InvalidArgumentException | NoSuchEntityException) {
            return $result->setHttpResponseCode(400)->setData(['results' => []]);
        }

        // Values only at a scope the admin may open: this route is not one Adobe Commerce's website permissions check, so
        // it applies their rule for the configuration pages itself. Elsewhere labels and links alone are searched.
        $values = $this->gwsRole->allowsScope(
            isset($scope['store']) ? 'stores' : (isset($scope['website']) ? 'websites' : 'default'),
            (int) ($scope['store'] ?? $scope['website'] ?? 0)
        );

        return $result->setData(['results' => $this->search->find($query, $scope, $payment, values: $values)]);
    }

    private function getScope(): array
    {
        $scope = [];
        foreach (['website', 'store'] as $type) {
            $value = $this->getRequest()->getParam($type, '');
            if (is_int($value)) {
                $value = (string) $value;
            }
            if (!is_string($value) || ($value !== '' && !preg_match('/\A[a-zA-Z0-9_]+\z/', $value))) {
                throw new \InvalidArgumentException();
            }

            if ($value !== '' && $value !== '0') {
                $entity = $type === 'store'
                    ? $this->storeManager->getStore($value)
                    : $this->storeManager->getWebsite($value);
                if ((int) $entity->getId() < 1) {
                    throw new \InvalidArgumentException();
                }
                $scope[$type] = (string) $entity->getId();
            }
        }

        return $scope;
    }
}
