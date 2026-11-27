<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Cms\EditDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Cms\Controller\Adminhtml\Block\Save as BlockSave;
use Magento\Cms\Controller\Adminhtml\Page\Save as PageSave;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;

class CmsSaveDraft
{
    public function __construct(
        private readonly EditDraft $draft,
        private readonly DataPersistorInterface $data,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(PageSave|BlockSave $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$request->isPost() || $request->isAjax()
            || !$this->authorization->isAllowed($action::ADMIN_RESOURCE) || !$this->formKey->validate($request)
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)
        ) {
            return $proceed();
        }
        $post = $request->getPostValue();
        if (!is_array($post) || !is_string($post['title'] ?? null) || !is_string($post['identifier'] ?? null)) {
            return $proceed();
        }
        $kind = $action instanceof PageSave ? 'page' : 'block';
        $idField = $kind . '_id';
        $raw = $post[$idField] ?? null;
        $id = $raw === null ? 0 : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || $request->getParam($idField) !== $raw
            || ($flow = $this->draft->flow($request, $kind, $id, 'save')) === null
        ) {
            return $proceed();
        }

        $key = 'cms_' . $kind;
        $previous = $this->data->get($key);
        $before = $this->messages->getMessages()->getItems();
        $this->data->clear($key);
        try {
            $result = $proceed();
            $failed = $this->data->get($key);
        } finally {
            if ($previous === null) {
                $this->data->clear($key);
            } else {
                $this->data->set($key, $previous);
            }
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($kind, $id, $flow);
        } elseif ($result instanceof Redirect && is_array($failed) && (int) ($failed[$idField] ?? 0) === $id
            && ($failed['identifier'] ?? null) === $post['identifier'] && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)
        ) {
            $this->draft->remember($kind, $id, $flow, $failed, $post);
            $result->setUrl($this->draft->editUrl($kind, $id, $flow));
        } elseif ($failed !== null) {
            $this->data->set($key, $failed);
        }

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
