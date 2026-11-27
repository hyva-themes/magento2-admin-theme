<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\SearchSynonymDraft;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Search\Controller\Adminhtml\Synonyms\Edit;
use Magento\Search\Controller\Adminhtml\Synonyms\Save;

final class SearchSynonymRecovery
{
    public function __construct(
        private readonly SearchSynonymDraft $draft,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages
    ) {
    }

    public function aroundExecute(Edit|Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->isAjax() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || in_array($request->getParam(SelectTheme::LEGACY_PARAM), [1, '1'], true)
        ) {
            return $proceed();
        }

        $editing = $action instanceof Edit;
        $raw = $editing ? $request->getParam('group_id') : $request->getPostValue('group_id');
        $id = ($editing ? $raw === null : $raw === '') ? 0
            : filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            return $proceed();
        }
        if ($editing) {
            return $request->isGet() && $this->draft->flow($request, $id, 'edit') !== null
                ? $this->withIsolatedFormData($proceed) : $proceed();
        }

        $back = $request->getUserParam('back');
        if (!$request->isPost() || !$this->formKey->validate($request) || !in_array($back, [null, '1'], true)
            || $request->getParam('back') !== $back || ($post = $this->submitted($request)) === null
            || ($flow = $this->draft->flow($request, $id, $back ? 'continue' : 'save')) === null
        ) {
            return $proceed();
        }

        $messages = $this->messages->getMessages();
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        [$result, $failed] = $this->withIsolatedFormData(fn (): array => [$proceed(), $this->session->getFormData()]);
        if ($messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes) {
            $this->draft->clear($id, $flow);
        } elseif ($result instanceof Redirect && $messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors
            && $post['mergeOnConflict'] === 'false' && $failed === $this->conflictData($post, $id)
        ) {
            $this->draft->remember($id, $flow, array_intersect_key($failed, ['scope_id' => true, 'synonyms' => true]));
            $result->setUrl($this->draft->editUrl($id, $flow));
        } elseif ($failed !== null) {
            $this->session->setFormData($failed);
        }

        return $result;
    }

    private function submitted(Http $request): ?array
    {
        $post = $request->getPostValue();
        if (!is_array($post) || count($post) !== 5
            || array_diff(array_keys($post), ['group_id', 'scope_id', 'synonyms', 'mergeOnConflict', 'form_key'])
        ) {
            return null;
        }
        foreach ($post as $name => $value) {
            if (!is_string($value) || $request->getParam($name) !== $value) {
                return null;
            }
        }

        return strlen($post['synonyms']) <= 65535 && preg_match('/\A[0-9]+:[0-9]+\z/', $post['scope_id'])
            && in_array($post['mergeOnConflict'], ['true', 'false'], true) ? $post : null;
    }

    private function conflictData(array $post, int $id): array
    {
        if (!$id) {
            $post['group_id'] = null;
        }
        [$post['website_id'], $post['store_id']] = explode(':', $post['scope_id']);
        $post['synonyms'] = strtolower(implode(',', array_map('trim', explode(',', $post['synonyms']))));

        return $post;
    }

    private function withIsolatedFormData(callable $work): mixed
    {
        $previous = $this->session->getFormData();
        $this->session->unsFormData();
        try {
            return $work();
        } finally {
            $this->session->setFormData($previous);
        }
    }
}
