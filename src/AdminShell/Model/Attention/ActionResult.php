<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

use Magento\Framework\Phrase;

/**
 * The JSON answer to a Needs attention POST action.
 *
 * Success shows `message` as a toast; failure shows it under the item and leaves the button ready to try again.
 * `resolved` takes the item out of the panel; `refresh` reloads the panel's items from the server instead.
 */
final class ActionResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string|Phrase $message = '',
        public readonly bool $resolved = false,
        public readonly bool $refresh = false
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Named constructors keep handlers short.
    public static function success(string|Phrase $message, bool $resolved = true): self
    {
        return new self(true, $message, $resolved);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Named constructors keep handlers short.
    public static function failure(string|Phrase $message): self
    {
        return new self(false, $message);
    }

    /**
     * @return array{ok: bool, message: string, resolved: bool, refresh: bool}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok,
            'message' => (string) $this->message,
            'resolved' => $this->ok && $this->resolved,
            'refresh' => $this->refresh,
        ];
    }
}
