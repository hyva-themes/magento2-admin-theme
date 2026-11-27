<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Customer\GroupDraft;
use Magento\Backend\Model\Session;
use Magento\Customer\Controller\Adminhtml\Group\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class CustomerGroupSaveDraft
{
    public function __construct(
        private readonly GroupDraft $draft,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): ResultInterface
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->formKey->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
            || ($submitted = $this->submitted($request)) === null
        ) {
            return $proceed();
        }
        $owner = $this->draft->owner($request, $submitted['id']);
        if ($owner === null || !$this->draft->matches($request, $owner)) {
            return $proceed();
        }

        $previous = $this->session->getCustomerGroupData();
        $before = $this->messages->getMessages()->getItems();
        $this->session->setCustomerGroupData(null);
        try {
            $result = $proceed();
            $failed = $this->session->getCustomerGroupData();
        } finally {
            $this->session->setCustomerGroupData($previous);
        }

        if ($result instanceof Redirect && $this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($owner);
        } elseif ($result instanceof Redirect && is_array($failed) && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
            && (isset($failed['id']) ? (int) $failed['id'] : null) === $submitted['id']
            && (string) ($failed['tax_class_id'] ?? '') === $submitted['fields']['tax_class']
        ) {
            $this->draft->remember($owner, $submitted['fields']);
            $result->setUrl($this->draft->editUrl($owner));
        } elseif ($failed) {
            $this->session->setCustomerGroupData($failed);
        }

        return $result;
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        $names = ['id', 'code', 'tax_class', 'customer_group_excluded_websites'];
        if (!is_array($post) || array_diff(array_keys($post), [...$names, 'form_key'])) {
            return null;
        }
        foreach ($names as $name) {
            if (($post[$name] ?? null) !== $request->getParam($name)) {
                return null;
            }
        }
        $id = $post['id'] ?? null;
        $code = $post['code'] ?? null;
        $tax = $post['tax_class'] ?? null;
        $websites = $post['customer_group_excluded_websites'] ?? [];
        $websites = $websites === '' ? [] : $websites;
        if (($id !== null && (!is_string($id) || !preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $id)))
            || ($code !== null && (!is_string($code) || strlen($code) > 1024))
            || !is_string($tax) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $tax)
            || !is_array($websites) || !array_is_list($websites)
            || array_filter($websites, static fn (mixed $value): bool => !is_string($value) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $value))
        ) {
            return null;
        }

        return [
            'id' => $id === null ? null : (int) $id,
            'fields' => [
                'code' => $code,
                'tax_class' => $tax,
                'customer_group_excluded_websites' => array_values(array_unique($websites)),
            ],
        ];
    }

    private function hasNewMessage(string $type, array $before): bool
    {
        foreach ($this->messages->getMessages()->getItemsByType($type) as $message) {
            if (!in_array($message, $before, true)) {
                return true;
            }
        }

        return false;
    }
}
