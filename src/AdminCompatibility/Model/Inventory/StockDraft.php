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
use Magento\Framework\Api\SearchCriteriaBuilderFactory;
use Magento\Framework\App\Request\Http;
use Magento\InventoryApi\Api\SourceRepositoryInterface;
use Magento\InventoryCatalogApi\Api\DefaultSourceProviderInterface;

class StockDraft
{
    public const FLOW = 'hyva_admin_stock_flow';
    public const PROOF = 'hyva_admin_stock_draft';
    public const DISCARD = 'hyva_admin_stock_discard';

    public function __construct(
        private readonly DraftStore $drafts,
        private readonly UrlInterface $urls,
        private readonly InventorySources $inventory,
        private readonly SearchCriteriaBuilderFactory $criteria
    ) {
    }

    public function flow(Http $request): ?string
    {
        return $this->drafts->flow($request, self::FLOW);
    }

    public function matches(Http $request, int|string $owner): bool
    {
        return $this->slot($owner)->verifies(self::PROOF, $request->getQueryValue(self::PROOF));
    }

    public function clear(int|string $owner): void
    {
        $this->slot($owner)->clear();
    }

    public function bindCreatedStock(string $flow, int $id): void
    {
        $this->slot($flow . '_created')->write($id);
    }

    public function createdStock(string $flow): ?int
    {
        $id = $this->slot($flow . '_created')->read();

        return is_int($id) && $id > 0 ? $id : null;
    }

    public function remember(int|string $owner, array $input): void
    {
        $name = $input['general']['name'] ?? null;
        $websites = $input['sales_channels']['website'] ?? [];
        $sources = $input['sources']['assigned_sources'] ?? [];
        $rows = [];
        foreach (is_array($sources) ? $sources : [] as $source) {
            $code = $source['source_code'] ?? null;
            $priority = $source['priority'] ?? null;
            if (is_string($code) && $code !== '' && strlen($code) <= 255 && is_scalar($priority)
                && ctype_digit((string) $priority) && (int) $priority <= 65535
            ) {
                $rows[$code] = (int) $priority;
            }
        }
        $this->slot($owner)->save([
            'name' => is_string($name) ? mb_substr($name, 0, 1024) : null,
            'websites' => is_array($websites) ? array_filter($websites, 'is_string') : [],
            'sources' => $rows,
        ]);
    }

    public function apply(Http $request, int $id, array $editor): array
    {
        $owner = $id ?: ($this->flow($request) ?? $this->drafts->newFlow());
        $params = $this->ownerParams($owner);
        $query = $params['_query'] ?? [];
        $slot = $this->slot($owner);
        $draft = $slot->discardIfRequested($request, self::DISCARD) ? null : $slot->values();
        $editor['action'] = $this->saveUrl($owner, ['back' => 1]);
        $editor['saveOptions'] = [
            ['url' => $this->saveUrl($owner), 'label' => __('Save & Close')],
            ['url' => $this->saveUrl($owner, ['redirect_to_new' => 1]), 'label' => __('Save & New')],
        ];
        if ($draft) {
            $query[self::DISCARD] = $slot->discardProof(self::DISCARD);
        }
        $params['_query'] = $query;
        $editor['reset'] = $this->urls->getUrl($id ? 'inventory/stock/edit' : 'inventory/stock/new', $params);
        if (!$draft) {
            return $editor;
        }
        // Values of a refused save: the form starts with unsaved changes.
        $editor['draft'] = true;

        foreach ($editor['groups'] as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['disabled']) {
                    continue;
                }
                if ($field['name'] === 'general[name]' && $draft['name'] !== null) {
                    $field['value'] = $draft['name'];
                }
                if ($field['name'] === 'sales_channels[website]') {
                    $available = array_column(array_filter($field['options'], static fn (array $option): bool =>
                        empty($option['disabled'])), 'value');
                    $field['value'] = array_values(array_intersect($draft['websites'], $available));
                    if (array_diff($draft['websites'], $available)) {
                        $field['notice'] .= ' ' . __('Some selected websites are no longer available.');
                    }
                }
            }
            unset($field);
        }
        unset($group);
        $editor['sources'] = $this->applySources($editor['sources'], $draft['sources']);

        return $editor;
    }

    public function ownerParams(int|string $owner): array
    {
        return is_int($owner) ? ['stock_id' => $owner] : ['_query' => [self::FLOW => $owner]];
    }

    private function applySources(array $sources, array $priorities): array
    {
        if (!$sources['editable']) {
            return $sources;
        }

        $names = [];
        if ($priorities) {
            $criteria = $this->criteria->create()->addFilter('source_code', array_keys($priorities), 'in')->create();
            $defaultSource = $this->inventory->get(DefaultSourceProviderInterface::class)->getCode();
            foreach ($this->inventory->get(SourceRepositoryInterface::class)->getList($criteria)->getItems() as $source) {
                if ($source->getSourceCode() !== $defaultSource) {
                    $names[$source->getSourceCode()] = $source->getName();
                }
            }
        }
        $sources['assignments'] = [];
        foreach ($priorities as $code => $priority) {
            if (isset($names[$code])) {
                $sources['assignments'][] = ['code' => (string) $code, 'name' => $names[$code], 'priority' => $priority];
            }
        }
        if (count($sources['assignments']) !== count($priorities)) {
            $sources['notice'] = trim($sources['notice'] . ' ' . __('Some selected sources are no longer available.'));
        }

        return $sources;
    }

    private function saveUrl(int|string $owner, array $params = []): string
    {
        $query = $this->ownerParams($owner)['_query'] ?? [];

        return $this->urls->getUrl('inventory/stock/save', $params + [
            '_query' => $query + [self::PROOF => $this->slot($owner)->sign(self::PROOF)],
        ]);
    }

    private function slot(int|string $owner): DraftSlot
    {
        return $this->drafts->slot(self::PROOF, $owner);
    }
}
