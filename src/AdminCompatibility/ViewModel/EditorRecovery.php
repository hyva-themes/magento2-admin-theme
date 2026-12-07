<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class EditorRecovery implements ArgumentInterface
{
    public function __construct(
        private readonly Session $session,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function key(string $kind, int $id, int $store): ?string
    {
        $userId = $this->session->getUser()?->getId();
        if (!$id || !$userId) {
            return null;
        }
        return $this->encryptor->hash(implode(':', ['hyva-admin-edit-recovery-v1', $userId, $kind, $id, $store]));
    }
}
