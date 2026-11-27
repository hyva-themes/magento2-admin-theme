<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Paypal\Model\Billing\Agreement;

class BillingAgreementActions
{
    public const PROOF = 'hyva_admin_billing_agreement_action';

    public function __construct(
        private readonly UrlInterface $urls,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly Serialize $serializer
    ) {
    }

    public function confirmationUrl(Agreement $agreement, string $action): string
    {
        return $this->urls->getUrl('paypal/billing_agreement/' . $action, [
            'agreement' => $agreement->getId(),
            '_query' => [self::PROOF => $this->encryptor->encrypt($this->signature($agreement, $action))],
        ]);
    }

    public function matches(Agreement $agreement, string $action, string $proof): bool
    {
        if (!preg_match('/\A[0-9]+:' . Encryptor::CIPHER_AEAD_CHACHA20POLY1305 . ':[A-Za-z0-9+\/=]{1,512}\z/', $proof)) {
            return false;
        }

        try {
            return hash_equals($this->signature($agreement, $action), $this->encryptor->decrypt($proof));
        } catch (\Exception) {
            return false;
        }
    }

    private function signature(Agreement $agreement, string $action): string
    {
        return hash('sha256', $this->serializer->serialize([
            self::PROOF, $this->formKey->getFormKey(), $action, (int) $agreement->getId(),
            (int) $agreement->getCustomerId(), (int) $agreement->getStoreId(), (string) $agreement->getStatus(),
            (string) $agreement->getReferenceId(), (string) $agreement->getMethodCode(),
            (string) $agreement->getCreatedAt(), (string) $agreement->getUpdatedAt(),
        ]));
    }
}
