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
 * An admin's own settings, one JSON document per registered code (table hyva_admin_user). Codes are registered in
 * di.xml on Hyva\AdminShell\Model\UserSettings\CodeRegistry; an unregistered code is rejected.
 *
 * Every method acts on the signed-in admin unless a user id is given. Reads are cached for the request.
 */
interface UserSettingsInterface
{
    /**
     * The stored document, or an empty array when the admin has none (or no admin is signed in).
     *
     * @return array<mixed>
     * @throws LocalizedException When the code isn't registered.
     */
    public function get(string $code, ?int $userId = null): array;

    /**
     * The stored document with its version (a hash of the stored JSON) and the Unix time it last changed,
     * or null when the admin has none.
     *
     * @return array{value: array<mixed>, version: string, updatedAt: int}|null
     * @throws LocalizedException When the code isn't registered.
     */
    public function getEntry(string $code, ?int $userId = null): ?array;

    /**
     * Replaces the document. It passes the code's sanitiser and must fit the code's size limit.
     *
     * @param array<mixed> $value
     * @throws LocalizedException When the code isn't registered, no admin is known or the document is rejected.
     */
    public function set(string $code, array $value, ?int $userId = null): void;

    /**
     * Applies a JSON Merge Patch (RFC 7396: null removes a key, objects merge, anything else replaces) to the
     * stored document and saves the result.
     *
     * @param array<mixed> $patch
     * @return array<mixed> The saved document.
     * @throws LocalizedException As set().
     */
    public function merge(string $code, array $patch, ?int $userId = null): array;

    /**
     * Forgets the document.
     *
     * @throws LocalizedException When the code isn't registered or no admin is known.
     */
    public function delete(string $code, ?int $userId = null): void;
}
