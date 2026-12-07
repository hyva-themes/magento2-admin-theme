<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;

class EditRevisionToken
{
    public function __construct(private readonly EncryptorInterface $encryptor)
    {
    }

    public function issue(array $payload): string
    {
        return $this->encryptor->encrypt(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function read(mixed $token): ?array
    {
        if (!is_string($token) || strlen($token) > 262144
            || !preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]+\z/', $token)
        ) {
            return null;
        }
        try {
            $payload = json_decode($this->encryptor->decrypt($token), true, 8, JSON_THROW_ON_ERROR);
            return is_array($payload) ? $payload : null;
        } catch (\Exception) {
            return null;
        }
    }

    public function fingerprint(mixed $value): string
    {
        if (is_array($value)) {
            if (array_filter($value, 'is_scalar') === $value) {
                $value = array_map('strval', $value);
                sort($value, SORT_STRING);
            }
        } else {
            $value = str_replace("\r\n", "\n", (string) $value);
        }
        return base64_encode(hash('sha256', json_encode($value, JSON_THROW_ON_ERROR), true));
    }
}
