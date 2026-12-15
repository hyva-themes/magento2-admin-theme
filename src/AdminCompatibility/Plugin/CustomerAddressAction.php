<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\AddressDraft;
use Hyva\AdminCompatibility\Model\Customer\AddressAttachments;
use Hyva\AdminCompatibility\Model\Customer\Addresses;
use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Controller\Adminhtml\Address\DefaultBillingAddress;
use Magento\Customer\Controller\Adminhtml\Address\DefaultShippingAddress;
use Magento\Customer\Controller\Adminhtml\Address\Delete;
use Magento\Customer\Controller\Adminhtml\Address\MassDelete;
use Magento\Customer\Controller\Adminhtml\Address\Save;
use Magento\Customer\Controller\Adminhtml\Address\Validate;
use Magento\Customer\Ui\Component\Listing\Address\DataProvider;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpFactory;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Ui\Component\MassAction\Filter;

class CustomerAddressAction
{
    public function __construct(
        private readonly Http $request,
        private readonly AddressRepositoryInterface $addresses,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly HttpFactory $response,
        private readonly JsonFactory $json,
        private readonly ManagerInterface $messages,
        private readonly UrlInterface $urls,
        private readonly Session $session,
        private readonly Filter $selection,
        private readonly ListingInput $listingInput,
        private readonly AddressDraft $drafts,
        private readonly AddressAttachments $attachments,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundExecute(
        Save|Validate|Delete|MassDelete|DefaultBillingAddress|DefaultShippingAddress $controller,
        callable $proceed
    ): mixed {
        if ($this->request->getParam(Addresses::MARKER) === null) {
            if ($controller instanceof Save && $this->currentTheme->isSwitchedOn() && ($address = $this->id($this->request->getParam('entity_id')))) {
                return $this->attachments->save($this->request, $proceed, 0, $address, false);
            }
            return $proceed();
        }

        $customer = $this->id($this->request->getParam('parent_id'));
        if (!$this->request->isPost() || $this->request->getPostValue(Addresses::MARKER) !== '1'
            || !is_string($this->request->getParam('form_key'))
            || $this->request->getPostValue('form_key') !== $this->request->getParam('form_key')
            || !$this->formKey->validate($this->request) || !$this->authorization->isAllowed($controller::ADMIN_RESOURCE)
            || !$customer
        ) {
            return $this->unavailable();
        }
        if ($controller instanceof MassDelete) {
            return $this->massDelete($customer, $proceed);
        }

        $save = $controller instanceof Save;
        $form = $save || $controller instanceof Validate;
        $address = $this->id($this->request->getParam($form ? 'entity_id' : 'id'), $form);
        if ($address === null) {
            return $this->unavailable();
        }
        $owner = $address && !$save ? $this->owner($address) : $customer;
        if ((int) $owner !== $customer || ($form && (
            $this->id($this->request->getPostValue('parent_id')) !== $customer
            || $this->id($this->request->getPostValue('entity_id'), true) !== $address
        ))) {
            return $this->unavailable();
        }
        $this->request->setParam('parent_id', $owner);
        $result = $save ? $this->attachments->save($this->request, $proceed, $customer, $address, true) : $proceed();
        if (!$result instanceof Json) {
            return $result;
        }
        if ($form) {
            $response = $this->response->create();
            $result->renderResult($response);
            $data = json_decode($response->getBody(), true);
            $draft = is_array($data) && (int) $response->getHttpResponseCode() !== 403
                ? $this->drafts->record($this->request, $customer, $address, $data, $save) : [];

            return $draft ? $result->setData($data + ['hyva_address_draft' => $draft]) : $result;
        }
        return $this->redirect($result, $customer);
    }

    private function massDelete(int $customer, callable $proceed): Json
    {
        foreach (['namespace', 'filters', 'search', 'selected', 'excluded'] as $field) {
            if ($this->request->getParam($field) !== $this->request->getPostValue($field)) {
                return $this->unavailable();
            }
        }
        $selected = $this->request->getPostValue('selected');
        $excluded = $this->request->getPostValue('excluded');
        $params = $this->listingInput->normalise($this->request);
        if ($this->id($this->request->getPostValue('parent_id')) !== $customer
            || $this->request->getPostValue('namespace') !== Addresses::LISTING_NAMESPACE || $params === null
            || ($selected !== null ? $excluded !== null || !$this->ids($selected)
                : $excluded !== 'false' && !$this->ids($excluded))
        ) {
            return $this->unavailable();
        }

        $original = $this->session->getData('customer_data');
        $previous = $this->request->getUserParams();
        $params['filters'] += ['placeholder' => 'true'];
        $this->request->setParams($params);
        $this->session->setData('customer_data', ['customer_id' => $customer] + (array) $original);
        try {
            $provider = $this->selection->getComponent()->getContext()->getDataProvider();
            if (!$provider instanceof DataProvider || $provider->getPrimaryFieldName() !== 'entity_id') {
                return $this->unavailable();
            }
            $provider->getCollection()->addFieldToFilter('parent_id', $customer);
            $result = $proceed();
        } finally {
            $this->request->clearParams()->setParams($previous);
            $this->session->setData('customer_data', $original);
        }

        return $this->redirect($result, $customer);
    }

    private function redirect(Json $result, int $customer): Json
    {
        $response = $this->response->create();
        $result->renderResult($response);
        $data = json_decode($response->getBody(), true);
        if (($data['error'] ?? true) === false && !empty($data['message'])) {
            $this->messages->addSuccessMessage($data['message']);
        } else {
            $this->messages->addErrorMessage(($data['message'] ?? '') ?: __('The customer address could not be updated.'));
        }

        $location = $this->urls->getUrl(Addresses::ROUTE, Addresses::params($customer));
        return $result->setHttpResponseCode(303)->setHeader('Location', $location, true);
    }

    private function unavailable(): Json
    {
        return $this->json->create()->setHttpResponseCode(403)->setData([
            'error' => true, 'messages' => __('This customer address is unavailable.'),
        ]);
    }

    private function ids(mixed $value): bool
    {
        return is_array($value) && array_is_list($value) && $value !== []
            && !array_filter($value, fn (mixed $id): bool => $this->id($id) === null);
    }

    private function owner(int $address): int|string|null
    {
        try {
            return $this->addresses->getById($address)->getCustomerId();
        } catch (NoSuchEntityException) {
            return null;
        }
    }

    private function id(mixed $value, bool $allowZero = false): ?int
    {
        if ((!is_int($value) && !is_string($value))
            || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', (string) $value) || (!$allowZero && (int) $value === 0)
        ) {
            return null;
        }

        return (int) $value;
    }
}
