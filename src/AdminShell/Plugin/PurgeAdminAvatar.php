<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Plugin;

use Hyva\AdminShell\Model\Avatar\AvatarStorage;
use Magento\Framework\Model\AbstractModel;
use Magento\User\Model\ResourceModel\User;
use Psr\Log\LoggerInterface;

/**
 * Deletes an admin's profile picture with the admin. Their hyva_admin_user rows go by foreign key; the file doesn't,
 * so it is looked up first and deleted once the admin really is gone.
 */
class PurgeAdminAvatar
{
    public function __construct(
        private readonly AvatarStorage $storage,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundDelete(User $subject, callable $proceed, AbstractModel $user): mixed
    {
        $userId = (int) $user->getId();
        $file = null;
        try {
            $file = $userId > 0 ? $this->storage->file($userId) : null;
        } catch (\Throwable $error) {
            $this->logger->warning('Hyvä Admin could not look up a profile picture.', ['exception' => $error]);
        }

        $deleted = $proceed($user);
        if ($deleted && $file !== null) {
            $this->storage->deleteFile($file);
        }

        return $deleted;
    }
}
