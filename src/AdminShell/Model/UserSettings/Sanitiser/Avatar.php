<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings\Sanitiser;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;
use Hyva\AdminShell\Model\Avatar\AvatarStorage;
use Magento\Framework\Exception\LocalizedException;

/**
 * The profile picture document AvatarStorage writes. Only a file it named can be recorded, so the setting can never
 * point the avatar at another file.
 */
class Avatar implements UserSettingSanitiserInterface
{
    public function sanitise(array $value, int $userId): array
    {
        $file = $value['file'] ?? null;
        $hash = $value['hash'] ?? null;
        $uploadedAt = $value['uploadedAt'] ?? null;
        if (!is_string($file) || !preg_match(AvatarStorage::FILE_PATTERN, $file)
            || !is_string($hash) || !preg_match('/^[a-f0-9]{12}$/', $hash)
            || !is_int($uploadedAt) || $uploadedAt <= 0
        ) {
            throw new LocalizedException(__('The profile picture couldn’t be saved.'));
        }

        return ['file' => $file, 'hash' => $hash, 'uploadedAt' => $uploadedAt];
    }
}
