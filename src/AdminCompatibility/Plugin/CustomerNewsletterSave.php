<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\Activity;
use Hyva\AdminCompatibility\Model\Customer\FormDraft;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Magento\Backend\Model\Session;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Controller\Adminhtml\Index\Save;
use Magento\Customer\Model\Customer\Mapper;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Newsletter\Controller\Adminhtml\Subscriber;

class CustomerNewsletterSave
{
    private const VIEW = 'newsletter';
    private const STATUS = 'subscription_status';
    private const STORE = 'subscription_store';

    public function __construct(
        private readonly FormDraft $drafts,
        private readonly Activity $activity,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly CustomerRepositoryInterface $customers,
        private readonly CustomerMetadataInterface $metadata,
        private readonly Mapper $mapper,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        $post = $request->getPostValue();
        $newsletter = $request instanceof Http && $request->getUserParam(Activity::VIEW) === self::VIEW;
        if (!$newsletter && !isset($post[FormDraft::NEWSLETTER_PROOF])) {
            return $proceed();
        }

        $input = $post['customer'] ?? null;
        $id = is_array($input) ? $this->positiveId($input['entity_id'] ?? null) : null;
        if (!$newsletter || !$id || !$this->validRequest($request, $post, $id)) {
            return $this->reject();
        }

        $previous = $this->session->getCustomerFormData();
        $this->session->unsCustomerFormData();
        try {
            $customer = $this->customers->getById($id);
            $rows = $this->activity->subscriptionRows($id);
            if ($rows === null || !$this->matchesSubscriptions($post, $customer, $rows)) {
                return $this->reject($id);
            }

            $request->setPostValue('customer', $this->currentAccount($customer));
            return $proceed();
        } catch (NoSuchEntityException) {
            return $this->reject();
        } finally {
            $request->setPostValue('customer', $input);
            $this->session->setCustomerFormData($previous);
        }
    }

    private function validRequest(Http $request, array $post, int $id): bool
    {
        $proof = $post[FormDraft::NEWSLETTER_PROOF] ?? null;
        return $request->isPost() && $this->formKey->validate($request)
            && $this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            && $this->authorization->isAllowed(Subscriber::ADMIN_RESOURCE)
            && ($post['form_key'] ?? null) === $request->getParam('form_key')
            && array_keys($post['customer']) === ['entity_id']
            && !array_diff(array_keys($post), ['customer', 'form_key', 'back', self::STATUS, self::STORE, FormDraft::NEWSLETTER_PROOF])
            && is_string($proof) && hash_equals($this->drafts->newsletterProof($id), $proof)
            && ($post['back'] ?? null) === '1' && $request->getParam('back') === '1'
            && $request->getParam('customer') === $post['customer']
            && $request->getParam(self::STATUS) === ($post[self::STATUS] ?? null)
            && $request->getParam(self::STORE) === ($post[self::STORE] ?? null);
    }

    private function matchesSubscriptions(array $post, CustomerInterface $customer, array $rows): bool
    {
        $statuses = $post[self::STATUS] ?? [];
        $stores = $post[self::STORE] ?? [];
        if (!is_array($statuses) || !is_array($stores) || array_diff_key($stores, $statuses)) {
            return false;
        }

        $rows = array_column($rows, null, 'id');
        foreach ($statuses as $id => $status) {
            $row = $rows[$id] ?? null;
            if ($row === null || $row['disabled'] || !in_array($status, ['0', '1'], true)) {
                return false;
            }
            $store = $stores[$id] ?? null;
            if (!$row['options']) {
                if ($store !== null || $id !== (int) $customer->getWebsiteId()) {
                    return false;
                }
                continue;
            }
            $allowed = [];
            foreach (PickerConfig::optionGroups($row['options']) as $options) {
                foreach ($options as $option) {
                    if (empty($option['disabled']) && $this->positiveId($option['value'] ?? null) !== null) {
                        $allowed[] = (string) $option['value'];
                    }
                }
            }
            if (!in_array($store, $allowed, true)) {
                return false;
            }
        }

        return true;
    }

    private function currentAccount(CustomerInterface $customer): array
    {
        $snapshot = $this->mapper->toFlatArray($customer);
        $data = [
            'entity_id' => (string) $customer->getId(),
            'website_id' => (string) $customer->getWebsiteId(),
        ];
        if ($customer->getStoreId() !== null) {
            $data['store_id'] = (string) $customer->getStoreId();
        }
        // Magento compacts omitted boolean fields to false.
        foreach ($this->metadata->getAttributes('adminhtml_customer') as $attribute) {
            if ($attribute->getFrontendInput() === 'boolean') {
                $code = $attribute->getAttributeCode();
                $data[$code] = filter_var($snapshot[$code] ?? false, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
            }
        }
        return $data;
    }

    private function positiveId(mixed $value): ?int
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)
            ? (int) $value : null;
    }

    private function reject(?int $id = null): ResultInterface
    {
        $this->messages->addErrorMessage(__('The newsletter choices changed or expired. Review the current subscriptions and try again.'));
        $response = $this->redirects->create();
        return $id ? $response->setPath('customer/index/edit', ['id' => $id, Activity::VIEW => self::VIEW])
            : $response->setPath('customer/index/index');
    }
}
