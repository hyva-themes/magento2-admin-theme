<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Controller\Adminhtml\User;

use Hyva\AdminShell\Model\Avatar\AvatarStorage;
use Hyva\AdminShell\Model\Avatar\Initials;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;

/**
 * Uploads or removes the signed-in admin's own profile picture (hyva_admin_settings/user/avatar).
 *
 * POST, multipart: form_key, action (upload or remove) and, to upload, the image as "avatar". Only ever acts on the
 * signed-in admin. Answers with JSON: {ok, userId, url (null without a picture), initials}, or {ok: false, message}
 * with a 4xx status.
 */
class Avatar extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Backend::myaccount';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly Validator $formKeyValidator,
        private readonly AvatarStorage $storage,
        private readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->jsonFactory->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        if (!$this->formKeyValidator->validate($request)) {
            return $this->fail($result, 403, (string) __('Your session has expired. Reload the page and try again.'));
        }
        $user = $this->_auth->getUser();
        $userId = (int) $user?->getId();
        if ($userId <= 0) {
            return $this->fail($result, 403, (string) __('Sign in to change your picture.'));
        }

        try {
            match ((string) $request->getParam('action')) {
                'upload' => $this->storage->upload($userId),
                'remove' => $this->storage->remove($userId),
                default => throw new LocalizedException(__('Unknown action.')),
            };
        } catch (LocalizedException $exception) {
            return $this->fail($result, 400, $exception->getMessage());
        } catch (\Throwable $error) {
            $this->logger->error('Hyvä Admin could not change a profile picture.', ['exception' => $error]);
            return $this->fail($result, 500, (string) __('The picture couldn’t be saved. Try again.'));
        }

        return $result->setData([
            'ok' => true,
            'userId' => $userId,
            'url' => $this->storage->url($userId),
            'initials' => Initials::of($user->getFirstName(), $user->getLastName(), $user->getUserName()),
        ]);
    }

    private function fail(Json $result, int $status, string $message): Json
    {
        return $result->setHttpResponseCode($status)->setData(['ok' => false, 'message' => $message]);
    }
}
