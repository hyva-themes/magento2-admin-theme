<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\TaxRuleDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Tax\Api\TaxRuleRepositoryInterface;
use Magento\Tax\Controller\Adminhtml\Rule\Save;

class TaxRuleSaveDraft
{
    public function __construct(
        private readonly TaxRuleDraft $draft,
        private readonly Session $session,
        private readonly TaxRuleRepositoryInterface $rules,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->formKey->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
        ) {
            return $proceed();
        }

        $post = $request->getPostValue();
        $id = array_key_exists('tax_calculation_rule_id', $post)
            ? filter_var($post['tax_calculation_rule_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : 0;
        $flow = $id !== false ? $this->draft->signedFlow($request, $id) : null;
        if ($flow === null) {
            return $proceed();
        }

        $previous = $this->session->getRuleData();
        $before = $this->messages->getMessages()->getItems();
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/tax/rule(?:/?$|/(?:index|edit|new)(?:/|$))~i', $path)) {
            return $result;
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
            return $result;
        }

        $post['calculate_subtotal'] = $request->getParam('calculate_subtotal', 0);
        if ($this->session->getRuleData() !== $post || !$this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)) {
            return $result;
        }

        if ($id > 0) {
            try {
                $this->rules->get($id);
            } catch (NoSuchEntityException) {
                $this->draft->clear($id, $flow);
                return $result;
            }
        }

        $this->draft->remember($id, $flow, $post);
        $this->session->setRuleData($previous);
        $result->setUrl($this->draft->editUrl($id, $flow));

        return $result;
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
