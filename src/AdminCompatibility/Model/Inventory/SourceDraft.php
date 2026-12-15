<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Hyva\AdminCompatibility\Model\Draft\DraftSlot;
use Hyva\AdminCompatibility\Model\Draft\DraftStore;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class SourceDraft
{
    private const FLOW = 'hyva_admin_source_flow';
    private const PROOF = 'hyva_admin_source_draft';
    private const DISCARD = 'hyva_admin_source_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls
    ) {
    }

    public function flow(Http $request): ?string
    {
        return $this->drafts->flow($request, self::FLOW);
    }

    public function matches(Http $request, ?string $code, ?string $flow): bool
    {
        return ($code !== null || $flow !== null)
            && $this->slot($code, $flow)->verifies(self::PROOF, $request->getQueryValue(self::PROOF));
    }

    public function prepare(Http $request, ?string $code): array
    {
        $flow = $code === null ? ($this->flow($request) ?? $this->drafts->newFlow()) : null;
        $slot = $this->slot($code, $flow);
        $values = $slot->discardIfRequested($request, self::DISCARD) ? [] : $slot->values();
        $reset = $this->parameters($code, $flow);
        if ($values) {
            $reset['_query'][self::DISCARD] = $slot->discardProof(self::DISCARD);
        }

        $save = ['_query' => $flow === null ? [] : [self::FLOW => $flow]];
        $save['_query'][self::PROOF] = $slot->sign(self::PROOF);
        $route = 'inventory/source/save';

        return [
            'values' => $values,
            'action' => $this->urls->getUrl($route, $save + ['back' => 1]),
            'reset' => $this->urls->getUrl($this->route($code), $reset),
            'saveOptions' => [
                ['url' => $this->urls->getUrl($route, $save), 'label' => __('Save & Close')],
                ['url' => $this->urls->getUrl($route, $save + ['redirect_to_new' => 1]), 'label' => __('Save & New')],
            ],
        ];
    }

    public function remember(?string $code, ?string $flow, array $values): void
    {
        $this->slot($code, $flow)->save(
            array_diff_key($values, ['id_field_name' => true, 'disable_source_code' => true]) + ['latitude' => '', 'longitude' => '']
        );
    }

    public function clear(?string $code, ?string $flow): void
    {
        $this->slot($code, $flow)->clear();
    }

    public function editUrl(?string $code, ?string $flow): string
    {
        return $this->urls->getUrl($this->route($code), $this->parameters($code, $flow));
    }

    private function route(?string $code): string
    {
        return $code === null ? 'inventory/source/new' : 'inventory/source/edit';
    }

    private function parameters(?string $code, ?string $flow): array
    {
        return $code === null ? ['_query' => [self::FLOW => $flow]] : ['source_code' => $code];
    }

    private function slot(?string $code, ?string $flow): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, hash('sha256', $code === null ? 'new:' . $flow : 'edit:' . $code));
    }
}
