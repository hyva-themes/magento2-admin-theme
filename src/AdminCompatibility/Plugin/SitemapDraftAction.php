<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\SitemapDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Sitemap\Controller\Adminhtml\Sitemap\Edit;
use Magento\Sitemap\Controller\Adminhtml\Sitemap\Save;

class SitemapDraftAction
{
    public function __construct(
        private readonly SitemapDraft $draft,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Edit|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || !$this->authorization->isAllowed($action::ADMIN_RESOURCE)
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), [1, '1'], true)
        ) {
            return $proceed();
        }
        $rawId = $request->getParam('sitemap_id');
        $id = $rawId === null ? 0 : filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $proceed();
        }

        if ($action instanceof Edit) {
            return $request->isGet() && $this->draft->signedFlow($request, $id, 'edit') !== null
                ? $this->edit($proceed) : $proceed();
        }

        $generate = $request->getParam('generate');
        if (!$request->isPost() || !$this->formKey->validate($request)
            || !in_array($generate, [null, '1'], true) || $generate !== $request->getUserParam('generate')
            || $request->getParam('back') !== null
            || ($flow = $this->draft->signedFlow($request, $id, $generate ? 'generate' : 'save')) === null
            || ($post = $this->submitted($request)) === null
        ) {
            return $proceed();
        }

        return $this->save($proceed, $id, $flow, $post);
    }

    private function edit(callable $proceed): mixed
    {
        $previous = $this->session->getFormData();
        $this->session->unsFormData();
        try {
            return $proceed();
        } finally {
            $this->session->setFormData($previous);
        }
    }

    private function save(callable $proceed, int $id, string $flow, array $post): mixed
    {
        $previous = $this->session->getFormData();
        $before = $this->messages->getMessages()->getItems();
        $this->session->unsFormData();
        try {
            $result = $proceed();
            $failed = $this->session->getFormData();
        } finally {
            $this->session->setFormData($previous);
        }

        if ($this->hasNewMessage(MessageInterface::TYPE_SUCCESS, $before)) {
            $this->draft->clear($id, $flow);
        } elseif ($result instanceof Redirect && $failed === $post && $this->hasNewMessage(MessageInterface::TYPE_ERROR, $before)) {
            $this->draft->remember($id, $flow, $post);
            $result->setUrl($this->draft->editUrl($id, $flow));
        } elseif ($failed) {
            $this->session->setFormData($failed);
        }

        return $result;
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || array_diff(array_keys($post), ['form_key', 'sitemap_id', 'sitemap_filename', 'sitemap_path', 'store_id'])) {
            return null;
        }
        foreach (['form_key', 'sitemap_id', 'sitemap_filename', 'sitemap_path', 'store_id'] as $name) {
            if (($post[$name] ?? null) !== $request->getParam($name)) {
                return null;
            }
        }
        if (!is_string($post['sitemap_filename'] ?? null) || strlen($post['sitemap_filename']) > 1024
            || !is_string($post['sitemap_path'] ?? null) || strlen($post['sitemap_path']) > 4096
            || !is_string($post['store_id'] ?? null) || !preg_match('/\A[1-9][0-9]{0,9}\z/', $post['store_id'])
        ) {
            return null;
        }

        return $post;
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
