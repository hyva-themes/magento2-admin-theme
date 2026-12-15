<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Draft;

use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * Where a rejected save's values wait for the editor to come back.
 *
 * A draft lives in the admin session under a key made of a prefix, the signed-in admin user and the record (plus,
 * usually, a random flow id that ties it to one editing tab). Links that act on it carry proofs signed with that key,
 * the intent and the session's form key, so a draft is never readable, restorable or discardable by another admin user,
 * for another record or from another session.
 */
class DraftStore
{
    public function __construct(
        private readonly DataPersistorInterface $data,
        private readonly Session $session,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function newFlow(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * The value when it has the shape of a flow id (or a retry token), otherwise null.
     */
    public function token(mixed $value): ?string
    {
        return is_string($value) && preg_match('/\A[0-9a-f]{32}\z/', $value) ? $value : null;
    }

    public function flow(Http $request, string $param): ?string
    {
        return $this->token($request->getQueryValue($param));
    }

    /**
     * The flow named in the query when the query also carries its proof for this intent.
     */
    public function signedFlow(
        Http $request,
        string $flowParam,
        string $proofParam,
        string $intent,
        string $prefix,
        int|string ...$owner
    ): ?string {
        $flow = $this->flow($request, $flowParam);

        return $flow !== null && $this->slot($prefix, ...[...$owner, $flow])
            ->verifies($intent, $request->getQueryValue($proofParam)) ? $flow : null;
    }

    public function slot(string $prefix, int|string ...$owner): DraftSlot
    {
        $key = implode('_', [$prefix, (int) $this->session->getUser()?->getId(), ...$owner]);

        return new DraftSlot($key, $this->data, $this->encryptor, $this->formKey);
    }
}
