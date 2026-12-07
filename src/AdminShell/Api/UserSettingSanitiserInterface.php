<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Api;

use Magento\Framework\Exception\LocalizedException;

/**
 * Checks (and may clean) a user settings document before it is saved. Register one per code in di.xml.
 */
interface UserSettingSanitiserInterface
{
    /**
     * @param array<mixed> $value
     * @return array<mixed> The document to save.
     * @throws LocalizedException To reject the document; the message is shown to the admin.
     */
    public function sanitise(array $value, int $userId): array;
}
