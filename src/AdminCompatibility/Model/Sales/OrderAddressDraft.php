<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\Element\Multiline;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Block\Adminhtml\Order\Address\Form;
use Magento\Sales\Controller\Adminhtml\Order\Address;
use Magento\Sales\Controller\Adminhtml\Order\AddressSave;

class OrderAddressDraft
{
    public const SUBMISSION = 'hyva_admin_order_address_form';
    public const RETRY = 'hyva_admin_order_address_retry';
    public const RESET = 'hyva_admin_order_address_reset';

    public function __construct(
        private readonly Http $request,
        private readonly DataPersistorInterface $data,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly FormFactory $forms
    ) {
    }

    public function afterExecute(AddressSave $action, mixed $result): mixed
    {
        $id = $this->addressId();
        if (!$id || !$result instanceof Redirect || !$this->request->isPost()
            || !$this->authorization->isAllowed(AddressSave::ADMIN_RESOURCE) || !$this->formKey->validate($this->request)
        ) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Validate the redirect’s route path independently of its query.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $key = $this->key($id);
        if (preg_match('~/sales/order/view/order_id/[1-9][0-9]*(?:/|$)~i', $path)) {
            $this->data->clear($key);
        } elseif ($this->request->getQuery(self::SUBMISSION) === '1'
            && preg_match('~/sales/order/address/address_id/' . $id . '(?:/|$)~i', $path)
        ) {
            try {
                $attributes = $this->forms->create('customer_address', 'adminhtml_customer_address')->getAttributes();
            } catch (NoSuchEntityException) {
                return $result;
            }
            $post = array_intersect_key($this->request->getPostValue(), $attributes);
            if (!$post) {
                return $result;
            }
            $token = bin2hex(random_bytes(16));
            $this->data->set($key, ['token' => $token, 'data' => $post]);
            $result->setPath('sales/order/address', ['address_id' => $id, '_query' => [self::RETRY => $token]]);
        }

        return $result;
    }

    public function afterGetFormValues(Form $block, array $values): array
    {
        $form = $block->getForm();
        if (!$form || $this->addressId() !== (int) ($values['entity_id'] ?? 0) || !($draft = $this->current(self::RETRY))) {
            return $values;
        }
        foreach ($draft['data'] as $name => $value) {
            $element = is_string($name) ? $form->getElement($name) : null;
            if (!$element || $element->getDisabled() || !in_array($element->getName(), [$name, $name . '[]'], true)) {
                continue;
            }
            $type = $element->getType();
            $list = $element instanceof Multiline || $type === 'multiselect';
            if (($name === 'region_id' || in_array($type, ['text', 'textarea', 'select', 'checkbox', 'multiselect'], true))
                && (is_string($value) || ($list && is_array($value) && array_is_list($value)
                    && count(array_filter($value, 'is_string')) === count($value)))
            ) {
                $values[$name] = $value;
            }
        }

        return $values;
    }

    public function retryToken(): ?string
    {
        return $this->current(self::RETRY)['token'] ?? null;
    }

    public function reset(): void
    {
        if ($this->current(self::RESET)) {
            $this->data->clear($this->key($this->addressId()));
        }
    }

    private function current(string $parameter): ?array
    {
        $id = $this->addressId();
        $token = $this->request->getQuery($parameter);
        if (!$id || !$this->request->isGet() || $this->request->isAjax()
            || $this->request->getFullActionName() !== 'sales_order_address'
            || !$this->authorization->isAllowed(Address::ADMIN_RESOURCE)
            || !is_string($token) || !preg_match('/\A[a-f0-9]{32}\z/', $token)
        ) {
            return null;
        }
        $draft = $this->data->get($this->key($id));

        return is_array($draft) && is_string($draft['token'] ?? null) && hash_equals($draft['token'], $token)
            && is_array($draft['data'] ?? null) ? $draft : null;
    }

    private function addressId(): int
    {
        $value = $this->request->getParam('address_id');
        return (is_string($value) || is_int($value)) && ctype_digit((string) $value) ? (int) $value : 0;
    }

    private function key(int $id): string
    {
        return 'hyva_admin_order_address_' . $id;
    }
}
