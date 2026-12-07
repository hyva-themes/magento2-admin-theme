<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\TaxRateDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Framework\Model\AbstractModel;
use Magento\Tax\Controller\Adminhtml\Rate\Save;
use Magento\Tax\Model\ResourceModel\Calculation\Rate;

class TaxRateSaveDraft
{
    private bool $saving = false;
    private bool $reachedResource = false;

    public function __construct(
        private readonly TaxRateDraft $draft,
        private readonly Session $session,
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
        $id = array_key_exists('tax_calculation_rate_id', $post)
            ? filter_var($post['tax_calculation_rate_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
        $flow = $id !== false ? $this->draft->signedFlow($request, $id) : null;
        if ($flow === null || ($post['tax_calculation_rate_id'] ?? null) !== $request->getParam('tax_calculation_rate_id')) {
            return $proceed();
        }

        $previous = $this->session->getFormData();
        $before = $this->messages->getMessages()->getItems();
        $this->saving = true;
        try {
            $result = $proceed();
            $reachedResource = $this->reachedResource;
        } finally {
            $this->saving = false;
            $this->reachedResource = false;
        }
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/tax/rate(?:/?$|/(?:index|add|edit)(?:/|$))~i', $path)) {
            return $result;
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif (!$reachedResource && $this->session->getFormData() === $post
            && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
        ) {
            $this->draft->remember($id, $flow, $post);
            $this->session->setFormData($previous);
            $result->setUrl($this->draft->editUrl($id, $flow));
        }

        return $result;
    }

    public function beforeSave(Rate $resource, AbstractModel $rate): ?array
    {
        if ($this->saving) {
            $this->reachedResource = true;
        }

        return null;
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
