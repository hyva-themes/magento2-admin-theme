<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\AccountDraft;
use Magento\Backend\Controller\Adminhtml\System\Account\Save;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\User\Model\UserFactory;

class AccountSaveDraft
{
    public function __construct(
        private readonly AccountDraft $draft,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly ManagerInterface $messages,
        private readonly UserFactory $users
    ) {
    }

    public function aroundExecute(Save $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        $id = $this->draft->accountId();
        if (!$request instanceof Http || !$request->isPost() || !$this->authorization->isAllowed(Save::ADMIN_RESOURCE)
            || !$this->formKey->validate($request) || $request->getPostValue('form_key') !== $request->getParam('form_key')
            || !$this->draft->matches($request, $id)
        ) {
            return $proceed();
        }

        $original = $this->profile($id);
        $messages = $this->messages->getMessages();
        $errors = $messages->getCountByType(MessageInterface::TYPE_ERROR);
        $successes = $messages->getCountByType(MessageInterface::TYPE_SUCCESS);
        $result = $proceed();
        if (!$result instanceof Redirect || $this->draft->accountId() !== $id) {
            return $result;
        }
        if ($messages->getCountByType(MessageInterface::TYPE_SUCCESS) > $successes || $this->profile($id) !== $original) {
            $this->draft->clear($id);
        } elseif ($messages->getCountByType(MessageInterface::TYPE_ERROR) > $errors) {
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
