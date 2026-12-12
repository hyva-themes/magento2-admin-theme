<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Draft\SaveGuard;
use Hyva\AdminCompatibility\Model\Form\AccountDraft;
use Magento\Backend\Controller\Adminhtml\System\Account\Save;
use Magento\Framework\Controller\Result\Redirect;
use Magento\User\Model\UserFactory;

class AccountSaveDraft
{
    public function __construct(
        private readonly AccountDraft $draft,
        private readonly UserFactory $users,
        private readonly SaveGuard $guard
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $id = $this->draft->accountId();
        if (!$this->guard->accepts($request, Save::ADMIN_RESOURCE) || !$this->draft->matches($request, $id)) {
            return $proceed();
        }

        $original = $this->profile($id);
        $before = $this->guard->snapshot();
        $result = $proceed();
        if (!$result instanceof Redirect || $this->draft->accountId() !== $id) {
            return $result;
        }
        if ($this->guard->succeeded($before) || $this->profile($id) !== $original) {
            $this->draft->clear($id);
        } elseif ($this->guard->failed($before)) {
            $this->draft->remember($id, $request->getPostValue(), $original);
        }

        return $result;
    }

    private function profile(int $id): array
    {
        return array_intersect_key(
            $this->users->create()->load($id)->getData(),
            array_fill_keys([...AccountDraft::FIELDS, 'password'], true)
        );
    }
}
