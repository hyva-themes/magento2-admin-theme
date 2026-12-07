<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Inventory\SourceDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\InventoryAdminUi\Controller\Adminhtml\Source\Save;
use Magento\InventoryApi\Api\SourceRepositoryInterface;

class SourceSaveDraft
{
    public function __construct(
        private readonly SourceDraft $draft,
        private readonly Session $session,
        private readonly SourceRepositoryInterface $sources,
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

        $general = $request->getPostValue('general');
        $source = $general['source_code'] ?? null;
        $identity = $general['id_field_name'] ?? null;
        if (!is_array($general) || !is_string($source) || ($identity !== null && $identity !== 'source_code')) {
            return $proceed();
        }
        $code = $identity === 'source_code' ? $source : null;
        $flow = $code === null ? $this->draft->flow($request) : null;
        if (!$this->draft->matches($request, $code, $flow)) {
            return $proceed();
        }

        $previous = $this->session->getSourceFormData();
        $before = $this->messages->getMessages()->getItems();
        $result = $proceed();
        if (!$result instanceof Redirect) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (!preg_match('~/inventory/source/(?:index|edit|new)(?:/|$)~i', $path)) {
            return $result;
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($code, $flow);
            return $result;
        }

        $saved = $this->session->getSourceFormData()['general'] ?? null;
        if (!is_array($saved) || $saved !== array_intersect_key($general, $saved)
            || array_diff_key($general, $saved, ['latitude' => true, 'longitude' => true])
            || !$this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
        ) {
            return $result;
        }
        if ($code !== null) {
            try {
                $this->sources->get($code);
            } catch (NoSuchEntityException) {
                $this->draft->clear($code, $flow);
                return $result;
            }
        }

        $this->draft->remember($code, $flow, $saved);
        $this->session->setSourceFormData($previous);
        $result->setUrl($this->draft->editUrl($code, $flow));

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
