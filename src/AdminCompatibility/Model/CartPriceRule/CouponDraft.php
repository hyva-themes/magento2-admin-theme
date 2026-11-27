<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\CartPriceRule;

use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Serialize\Serializer\Serialize;

class CouponDraft
{
    private const KEY = 'hyva_admin_cart_rule_coupon';
    private bool $isolated = false;
    private ?array $pending = null;

    public function __construct(
        private readonly Serialize $serializer,
        private readonly Session $session,
        private readonly DataPersistorInterface $drafts
    ) {
    }

    public function capture(array $post): void
    {
        $pageData = $this->session->getPageData();
        $rule = $post['rule'] ?? null;
        if (!is_array($pageData) || !is_array($rule)
            || !is_array($rule['conditions'] ?? null) || !is_array($rule['actions'] ?? null)
            || ($post['name'] ?? null) !== ($pageData['name'] ?? null)
            || ($post['coupon_code'] ?? null) !== ($pageData['coupon_code'] ?? null)
            || (int) ($post['rule_id'] ?? 0) !== (int) ($pageData['rule_id'] ?? 0)
        ) {
            return;
        }
        $entry = [
            'state' => $this->state($pageData),
            'rule' => array_intersect_key($rule, ['conditions' => true, 'actions' => true]),
        ];
        if ($this->isolated) {
            $this->pending = $entry;
        } else {
            $this->drafts->set(self::KEY, $entry);
        }
    }

    public function restore(int $id, mixed $pageData): ?array
    {
        if (!is_array($pageData) || (int) ($pageData['rule_id'] ?? 0) !== $id) {
            return null;
        }
        $draft = $this->isolated ? $this->pending : $this->drafts->get(self::KEY);
        if (!is_array($draft) || ($draft['state'] ?? null) !== $this->state($pageData)) {
            return null;
        }
        foreach (['from_date', 'to_date'] as $field) {
            if (($pageData[$field] ?? null) instanceof \DateTimeInterface) {
                $pageData[$field] = $pageData[$field]->format('Y-m-d');
            }
        }
        $pageData['rule'] = $draft['rule'];

        return $pageData;
    }

    public function clear(): void
    {
        $this->drafts->clear(self::KEY);
    }

    public function isolate(callable $save): mixed
    {
        $this->isolated = true;
        try {
            return $save();
        } finally {
            $this->isolated = false;
            $this->pending = null;
        }
    }

    private function state(array $pageData): string
    {
        return hash('sha256', $this->serializer->serialize($pageData));
    }
}
