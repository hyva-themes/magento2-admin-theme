<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Design\ScheduleDraft;
use Hyva\AdminCompatibility\Model\RedirectTarget;
use Magento\Backend\Controller\Adminhtml\System\Design\Save;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Theme\Model\ResourceModel\Design;

class DesignScheduleSaveDraft
{
    private bool $saving = false;
    private bool $saved = false;

    public function __construct(
        private readonly ScheduleDraft $draft,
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
        $id = filter_var($request->getParam('id', 0), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $flow = $id === false ? null : $this->draft->signedFlow($request, $id);
        if ($flow === null || !is_array($post['design'] ?? null)) {
            return $proceed();
        }

        $before = $this->messages->getMessages()->getItems();
        $previous = $this->session->getDesignData();
        $this->saving = true;
        try {
            $result = $proceed();
            $saved = $this->saved;
        } finally {
            $this->saving = false;
            $this->saved = false;
        }
        if (!$result instanceof Redirect) {
            return $result;
        }

        if ($saved) {
            $this->draft->clear($id, $flow);
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        $stored = $this->session->getDesignData();
        if ($this->matchesEdit($path, $id) && is_array($stored) && $this->matchesPost($post, $stored)
            && $this->hasNewError($before)
        ) {
            $this->draft->remember($id, $flow, $stored['design']);
            $this->session->setDesignData($previous);
            $result->setUrl($this->draft->editUrl($id, $flow));
        }

        return $result;
    }

    public function afterSave(Design $resource, mixed $result): mixed
    {
        if ($this->saving) {
            $this->saved = true;
        }

        return $result;
    }

    private function matchesEdit(string $path, int $id): bool
    {
        preg_match('~/id/(\d+)(?:/|$)~', $path, $target);

        return preg_match('~/system_design/edit(?:/|$)~', $path) && (int) ($target[1] ?? 0) === $id;
    }

    private function matchesPost(array $post, array $stored): bool
    {
        $dates = ['date_from' => true, 'date_to' => true];

        return ($post['form_key'] ?? null) === ($stored['form_key'] ?? null)
            && is_array($stored['design'] ?? null)
            && array_diff_key($post['design'], $dates) === array_diff_key($stored['design'], $dates);
    }

    private function hasNewError(array $before): bool
    {
        foreach ($this->messages->getMessages()->getItemsByType(MessageInterface::TYPE_ERROR) as $message) {
            if (!in_array($message, $before, true)) {
                return true;
            }
        }

        return false;
    }
}
