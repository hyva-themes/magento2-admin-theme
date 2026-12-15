<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Form\AdminUserDraft;
use Magento\Backend\Model\Session;
use Magento\User\Controller\Adminhtml\User\Save;

class AdminUserSaveDraft
{
    public function __construct(
        private readonly AdminUserDraft $drafts,
        private readonly Session $session,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(Save $subject, callable $proceed): mixed
    {
        $request = $subject->getRequest();
        $post = $this->guard->accepts($request, Save::ADMIN_RESOURCE) ? $request->getPostValue() : null;
        if (!is_array($post)) {
            return $proceed();
        }
        $userId = $post['user_id'] ?? null;
        $owner = array_key_exists('user_id', $post)
            ? (is_string($userId) && ctype_digit($userId) ? (int) $userId : null)
            : $this->drafts->flow($request->getQueryValue(AdminUserDraft::FLOW));
        if ($owner === null || $userId !== $request->getParam('user_id')
            || !$this->drafts->matches($owner, $request->getQueryValue(AdminUserDraft::PROOF))
        ) {
            return $proceed();
        }

        $result = $proceed();
        $saved = $this->session->getUserData();
        unset($post['form_key']);
        if ($saved === $post) {
            // Replace Magento's single-use session data with the non-secret fields for this form.
            $this->session->unsUserData();
            $this->drafts->remember($owner, $post);
        } elseif (!$saved) {
            $this->drafts->clear($owner);
        }

        return $result;
    }
}
