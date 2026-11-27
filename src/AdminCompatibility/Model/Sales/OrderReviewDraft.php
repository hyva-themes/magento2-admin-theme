<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Model\Session\Quote;

class OrderReviewDraft
{
    private const SESSION_KEY = 'hyva_admin_order_review_draft';
    private const ACCOUNT_KEY = 'hyva_admin_order_review_account';

    public function __construct(private readonly Quote $session)
    {
    }

    public function remember(array $payload): void
    {
        $order = $payload['order'];
        $this->session->setData(self::SESSION_KEY, [
            'scope' => $this->scope(),
            'comment' => $order['comment']['customer_note'],
            'notify' => isset($order['comment']['customer_note_notify']),
            'sendConfirmation' => isset($order['send_confirmation']),
            'gifts' => $payload['giftmessage'] ?? [],
        ]);
    }

    public function restore(array $review): array
    {
        $draft = $this->session->getData(self::SESSION_KEY);
        if (($draft['scope'] ?? null) !== $this->scope()) {
            return $review;
        }

        $review['comment'] = $draft['comment'];
        $review['notify'] = $draft['notify'];
        $review['sendConfirmation'] = $draft['sendConfirmation'];
        foreach ($review['gifts'] as $id => $gift) {
            $saved = $draft['gifts'][$id] ?? null;
            if ($saved && $saved['type'] === $gift['type']) {
                $review['gifts'][$id] = $saved + $gift;
            }
        }
        return $review;
    }

    public function rememberAccount(array $values): void
    {
        $this->session->setData(self::ACCOUNT_KEY, ['scope' => $this->accountScope(), 'values' => $values]);
    }

    public function account(): array
    {
        $draft = $this->session->getData(self::ACCOUNT_KEY);
        return ($draft['scope'] ?? null) === $this->accountScope() ? $draft['values'] : [];
    }

    private function accountScope(): array
    {
        return [...$this->scope(), (int) $this->session->getCustomerId()];
    }

    private function scope(): array
    {
        return [(int) $this->session->getQuoteId(), (int) $this->session->getStoreId(),
            (int) $this->session->getOrderId(), (int) $this->session->getReordered()];
    }
}
