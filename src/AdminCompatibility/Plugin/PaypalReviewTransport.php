<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\Exception\LocalizedException;
use Magento\Paypal\Model\Api\Nvp;

class PaypalReviewTransport
{
    private ?array $review = null;
    private bool $calling = false;

    public function during(string $transactionId, string $action, callable $proceed): mixed
    {
        if ($this->review !== null || $transactionId === '' || !in_array($action, ['accept', 'deny'], true)) {
            throw new LocalizedException(__('The PayPal payment could not be reviewed.'));
        }

        $this->review = ['transactionId' => $transactionId, 'action' => ucfirst($action), 'step' => 0];
        try {
            return $proceed();
        } finally {
            $this->review = null;
        }
    }

    public function aroundCall(Nvp $subject, callable $proceed, mixed $methodName, array $request): mixed
    {
        if ($this->review === null || $this->calling) {
            return $proceed($methodName, $request);
        }

        $allowed = match ($this->review['step']) {
            0, 2 => $methodName === 'GetTransactionDetails' && !array_key_exists('ACTION', $request),
            1 => $methodName === 'ManagePendingTransactionStatus' && ($request['ACTION'] ?? null) === $this->review['action'],
            default => false,
        };
        if (!$allowed || ($request['TRANSACTIONID'] ?? null) !== $this->review['transactionId']) {
            throw new LocalizedException(__('The PayPal payment could not be reviewed.'));
        }
        $this->review['step']++;

        // Magento's NVP instance retains the closed adapter after each request.
        $client = clone $subject;
        $this->calling = true;
        try {
            return $client->call($methodName, $request);
        } finally {
            $this->calling = false;
        }
    }
}
