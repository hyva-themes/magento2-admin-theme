<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Design;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class ScheduleDraft
{
    private const FLOW = 'hyva_admin_design_schedule_flow';
    private const PROOF = 'hyva_admin_design_schedule_draft';
    private const DISCARD = 'hyva_admin_design_schedule_discard';
    private const EDIT = 'adminhtml/system_design/edit';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function signedFlow(Http $request, int $id): ?string
    {
        return $this->drafts->signedFlow($request, self::FLOW, self::PROOF, self::PROOF, self::PROOF, $id);
    }

    public function prepare(Http $request, int $id): array
    {
        $flow = $this->drafts->flow($request, self::FLOW) ?? $this->drafts->newFlow();
        $slot = $this->slot($id, $flow);
        $draft = $slot->entry();
        $bound = is_array($draft);
        $params = $id ? ['id' => $id] : [];
        $reset = [self::FLOW => $flow];
        if ($slot->discardIfRequested($request, self::DISCARD)) {
            $draft = null;
        } elseif ($bound) {
            $reset[self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        return [
            'values' => $draft['values'] ?? [],
            'bound' => $bound,
            'reset' => $this->urls->getUrl(self::EDIT, $params + ['_query' => $reset]),
            'action' => $this->urls->getUrl('adminhtml/system_design/save', $params + ['_query' => [
                self::FLOW => $flow, self::PROOF => $slot->sign(self::PROOF),
            ]]),
        ];
    }

    public function remember(int $id, string $flow, array $filtered): void
    {
        $values = [];
        foreach (['store_id', 'design'] as $name) {
            if (is_scalar($filtered[$name] ?? null) && ctype_digit((string) $filtered[$name])) {
                $values[$name] = (string) $filtered[$name];
            }
        }
        foreach (['date_from', 'date_to'] as $name) {
            $date = $filtered[$name] ?? '';
            if (is_string($date) && ($date === '' || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date))) {
                $values[$name] = $date;
            }
        }
        $this->slot($id, $flow)->save($values);
    }

    public function clear(int $id, string $flow): void
    {
        $this->slot($id, $flow)->clear();
    }

    public function editUrl(int $id, string $flow): string
    {
        return $this->urls->getUrl(self::EDIT, ($id ? ['id' => $id] : []) + ['_query' => [self::FLOW => $flow]]);
    }

    private function slot(int $id, string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $id, $flow);
    }
}
