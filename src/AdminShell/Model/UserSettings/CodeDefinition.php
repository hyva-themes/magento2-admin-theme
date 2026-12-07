<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\UserSettings;

use Hyva\AdminShell\Api\UserSettingSanitiserInterface;

/**
 * One registered user settings code (see CodeRegistry).
 */
class CodeDefinition
{
    /**
     * @param int $maxSize The largest stored JSON document, in bytes.
     * @param bool $inline Print the admin's document in the head of every page (small documents only).
     * @param bool $client Read and written by the browser through the user settings endpoint.
     * @param string|null $aclResource Needed to read or write it through the endpoint.
     */
    public function __construct(
        public readonly string $code,
        public readonly int $maxSize,
        public readonly bool $inline = false,
        public readonly bool $client = true,
        public readonly ?string $aclResource = null,
        public readonly ?UserSettingSanitiserInterface $sanitiser = null
    ) {
    }
}
