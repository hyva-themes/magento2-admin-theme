<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\VariableDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Registry;
use Magento\Variable\Controller\Adminhtml\System\Variable\Save;
use Magento\Variable\Model\Variable;

class VariableSaveDraft
{
    public function __construct(
        private readonly VariableDraft $draft,
        private readonly Registry $registry,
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
        $input = $request->getPostValue('variable');
        $id = filter_var($request->getParam('variable_id', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $store = filter_var($request->getParam('store', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $flow = $id !== false && $store !== false && ($id || !$store) ? $this->draft->signedFlow($request, $id, $store) : null;
        if (!is_array($input) || $flow === null) {
            return $proceed();
        }

        $before = $this->messages->getMessages()->getItems();
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $store, $flow);
        } elseif (preg_match('~/system_variable/edit(?:/|$)~i', $path)
            && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
            && $this->matchesVariable($id, $store)
        ) {
            $this->draft->remember($id, $store, $flow, $input);
            $result->setUrl($this->draft->editUrl($id, $store, $flow));
        }

        return $result;
    }

    private function matchesVariable(int $id, int $store): bool
    {
        $variable = $this->registry->registry('current_variable');

        return $variable instanceof Variable && (int) $variable->getOrigData('variable_id') === $id
            && (int) $variable->getStoreId() === $store;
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
