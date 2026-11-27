<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\Assistance;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\LoginAsCustomerAdminUi\Controller\Adminhtml\Login\Login;

class CustomerAssistanceAction
{
    public function __construct(
        private readonly Http $request,
        private readonly Assistance $assistance,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(Login $subject, callable $proceed): ResultInterface
    {
        if ($this->request->getParam(Assistance::TOKEN) === null) {
            return $proceed();
        }

        $data = (array) $this->request->getPostValue();
        $customer = $this->request->getParam('customer_id');
        $token = $data[Assistance::TOKEN] ?? null;
        $store = $data['store_id'] ?? null;
        if ($this->request->isPost() && $this->authorization->isAllowed(Login::ADMIN_RESOURCE)
            && is_string($data['form_key'] ?? null) && $this->formKey->validate($this->request)
            && !array_diff_key($data, array_fill_keys(['form_key', Assistance::TOKEN, 'store_id'], true))
            && (is_string($customer) || is_int($customer)) && ctype_digit((string) $customer) && (int) $customer > 0
            && is_string($token) && $token === $this->request->getParam(Assistance::TOKEN)
            && $store === $this->request->getParam('store_id')
        ) {
            try {
                $allowed = $this->assistance->accepts((int) $customer, $token, $store);
            } catch (NoSuchEntityException) {
                $allowed = false;
            }
            if ($allowed) {
                return $proceed();
            }
        }

        return $this->json->create()->setHttpResponseCode(403)->setData([
            'redirectUrl' => null,
            'messages' => [__('This shopping assistance request is unavailable. Reload the customer and try again.')],
        ]);
    }
}
