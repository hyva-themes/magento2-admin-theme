<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Customer\Model\Metadata\FormFactory;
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

    // A refused save's value replaced one of the form's values in this request.
    private bool $shown = false;

    public function __construct(
        private readonly Http $request,
        private readonly DraftStore $drafts,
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
        $slot = $this->slot($id);
        if (preg_match('~/sales/order/view/order_id/[1-9][0-9]*(?:/|$)~i', $path)) {
            $slot->clear();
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
            $token = $slot->stash(['data' => $post]);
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
                $this->shown = $this->shown || ($values[$name] ?? null) !== $value;
                $values[$name] = $value;
            }
        }

        return $values;
    }

    /**
     * Whether the form shows a refused save's values (a retry token alone may bring none the form can take).
     */
    public function isShown(): bool
    {
        return $this->shown;
    }

    public function retryToken(): ?string
    {
        return $this->current(self::RETRY)['token'] ?? null;
    }

    public function reset(): void
    {
        if ($this->current(self::RESET)) {
            $this->slot($this->addressId())->clear();
        }
    }

    private function current(string $parameter): ?array
    {
        $id = $this->addressId();
        if (!$id || !$this->request->isGet() || $this->request->isAjax()
            || $this->request->getFullActionName() !== 'sales_order_address'
            || !$this->authorization->isAllowed(Address::ADMIN_RESOURCE)
        ) {
            return null;
        }
        $draft = $this->slot($id)->claim($this->request->getQuery($parameter));

        return is_array($draft['data'] ?? null) ? $draft : null;
    }

    private function addressId(): int
    {
        $value = $this->request->getParam('address_id');
        return (is_string($value) || is_int($value)) && ctype_digit((string) $value) ? (int) $value : 0;
    }

    private function slot(int $id): DraftSlot
    {
        return $this->drafts->slot('hyva_admin_order_address', $id);
    }
}
