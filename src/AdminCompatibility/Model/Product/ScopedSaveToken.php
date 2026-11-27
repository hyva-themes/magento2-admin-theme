<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;

class ScopedSaveToken
{
    public function __construct(private readonly EncryptorInterface $encryptor, private readonly FormKey $formKey)
    {
    }

    public function issue(Product $product, string $purpose): string
    {
        return $this->encryptor->encrypt($this->signature($product, $purpose));
    }

    public function matches(Product $product, string $purpose, string $token): bool
    {
        $signature = $this->decode($token);
        return $signature !== null && hash_equals($this->signature($product, $purpose), $signature);
    }

    public function sameSignature(string $previous, string $current): bool
    {
        $signature = $this->decode($current);
        return $signature !== null && hash_equals($signature, $this->decode($previous) ?? '');
    }

    private function decode(string $token): ?string
    {
        if (!preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,512}\z/', $token)) {
            return null;
        }
        try {
            return $this->encryptor->decrypt($token);
        } catch (\Exception) {
            return null;
        }
    }

    private function signature(Product $product, string $purpose): string
    {
        return implode(':', [$purpose, $product->getId(), $product->getStoreId(), $product->getAttributeSetId(),
            $this->formKey->getFormKey()]);
    }
}
