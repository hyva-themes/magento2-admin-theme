<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Draft;

use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;

/**
 * One draft: its session entry and the proofs signed with its key. Made by DraftStore::slot().
 *
 * An entry is ['revision' => random id, 'values' => array] plus any extra keys the page stores. A new revision on each
 * save makes an older discard link stop working.
 */
class DraftSlot
{
    public function __construct(
        private readonly string $key,
        private readonly DataPersistorInterface $data,
        private readonly EncryptorInterface $encryptor,
        private readonly FormKey $formKey
    ) {
    }

    public function sign(string $intent): string
    {
        return $this->encryptor->hash($this->key . ':' . $intent . ':' . $this->formKey->getFormKey());
    }

    public function verifies(string $intent, mixed $proof): bool
    {
        return is_string($proof) && hash_equals($this->sign($intent), $proof);
    }

    /**
     * The stored entry, or null when there is none or it does not have the entry shape (for example one stored by an
     * older release in another shape, which is ignored).
     */
    public function entry(): ?array
    {
        $entry = $this->data->get($this->key);

        return is_array($entry) && is_string($entry['revision'] ?? null) && is_array($entry['values'] ?? null)
            ? $entry : null;
    }

    public function values(): array
    {
        return $this->entry()['values'] ?? [];
    }

    public function save(array $values, array $extra = []): void
    {
        $this->data->set($this->key, ['revision' => bin2hex(random_bytes(16)), 'values' => $values] + $extra);
    }

    /**
     * Adds keys to the stored entry without starting a new revision.
     */
    public function amend(array $extra): void
    {
        $entry = $this->entry();
        if ($entry !== null) {
            $this->data->set($this->key, array_replace($entry, $extra));
        }
    }

    public function clear(): void
    {
        $this->data->clear($this->key);
    }

    /**
     * A plain value kept under this key (for a marker a page keeps beside its draft, such as the id of a record the
     * form already created).
     */
    public function read(): mixed
    {
        return $this->data->get($this->key);
    }

    public function write(mixed $value): void
    {
        $this->data->set($this->key, $value);
    }

    /**
     * Keeps a payload behind a new random retry token (for pages whose redirect carries the token instead of a signed
     * flow) and returns the token.
     */
    public function stash(array $payload): string
    {
        $token = bin2hex(random_bytes(16));
        $this->data->set($this->key, ['token' => $token] + $payload);

        return $token;
    }

    /**
     * The stashed payload (with its token) when the token is the one it was stashed with, otherwise null.
     */
    public function claim(mixed $token): ?array
    {
        $entry = $this->data->get($this->key);

        return is_string($token) && preg_match('/\A[0-9a-f]{32}\z/', $token) && is_array($entry)
            && is_string($entry['token'] ?? null) && hash_equals($entry['token'], $token) ? $entry : null;
    }

    /**
     * The proof a "discard" link needs for the stored revision, or null when nothing is stored.
     */
    public function discardProof(string $param): ?string
    {
        $revision = $this->entry()['revision'] ?? null;

        return $revision === null ? null : $this->sign($param . ':' . $revision);
    }

    /**
     * Clears the draft when the query carries the discard proof for its current revision.
     */
    public function discardIfRequested(Http $request, string $param): bool
    {
        $proof = $this->discardProof($param);
        $discard = $request->getQueryValue($param);
        if ($proof === null || !is_string($discard) || !hash_equals($proof, $discard)) {
            return false;
        }
        $this->clear();

        return true;
    }
}
