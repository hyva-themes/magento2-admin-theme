<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

/**
 * Prepares the views row above a listing: each view's request parameters (checked against this listing), its count
 * where one is declared, the current view and whether the grid on screen still matches it.
 */
class ViewsRow implements ArgumentInterface
{
    public function __construct(
        private readonly GridViews $views,
        private readonly Snapshot $snapshots,
        private readonly UiBookmarks $bookmarks,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @param array $grid The prepared grid (SourceInterface::getGrid()).
     * @param string|null $requested The view reference in the address (GridViews::PARAM).
     * @param array{primary?: string, storeId?: ?int} $context
     * @return array{namespace: string, views: list<array>, hidden: list<array>, active: array, modified: bool,
     *               current: array, canShare: bool}|null Null for a listing without views.
     */
    public function prepare(array $grid, ?string $requested, array $context = []): ?array
    {
        $namespace = $grid['namespace'] ?? null;
        if (!is_string($namespace) || $namespace === '' || !isset($grid['defaults'], $grid['query'])) {
            return null;
        }
        $primary = (string) ($context['primary'] ?? '');
        $this->import($namespace, $grid, $primary);

        $defaults = $grid['defaults'];
        $defaults['columns'] = $this->columns($defaults['columns'] ?? [], $primary);
        $shape = [
            'filters' => array_map(static fn (array $filter): string => !empty($filter['multiple'])
                ? 'select-multiple' : (string) ($filter['type'] ?? 'text'), $grid['filters'] ?? []),
            'sortable' => array_map(static fn (array $column): bool => (bool) ($column['sortable'] ?? false), $grid['columns'] ?? []),
            'columns' => array_map(static fn (array $column): bool => (bool) ($column['controllable'] ?? false), $grid['columns'] ?? []),
            'searchable' => (bool) ($grid['searchable'] ?? false),
        ];
        $selected = $grid['state'][UiBookmarks::COLUMNS] ?? null;
        $selected = is_string($selected) ? $this->columns($selected === '-' ? [] : explode(',', $selected), $primary) : null;
        $current = $this->snapshots->fromState($grid['query'], $selected, $defaults);

        $all = $this->views->all($namespace);
        $ref = is_string($requested) && isset($all[$requested]) ? $requested : 'all';
        $rows = [];
        $hidden = [];
        foreach ($all as $view) {
            $snapshot = $this->snapshots->restrict($view['snapshot'], $shape);
            if (isset($snapshot['columns'])) {
                $snapshot['columns'] = $this->columns($snapshot['columns'], $primary);
            }
            $provider = $view['countProvider'];
            $count = null;
            if ($provider) {
                $useGridTotal = $namespace === 'sales_order_grid' && $view['ref'] === ViewPool::ALL
                    && $provider::class === OrderViewCounts::class && !isset($context['storeId'])
                    && isset($grid['total']) && empty($grid['query']['filters']) && ($grid['query']['search'] ?? '') === '';
                $count = $useGridTotal ? (int) $grid['total']
                    : $this->count($provider, $namespace, $snapshot, $context['storeId'] ?? null);
            }
            $row = [
                'ref' => $view['ref'],
                'kind' => $view['kind'],
                'label' => $view['label'],
                'shared' => $view['shared'],
                'overridden' => $view['overridden'],
                'hidden' => $view['hidden'],
                'default' => $view['default'],
                'snapshot' => $snapshot,
                'params' => $this->snapshots->toParams($snapshot, $defaults),
                'count' => $count,
                'actions' => $this->views->actions($view),
            ];
            if ($view['hidden'] && $view['ref'] !== $ref) {
                $hidden[] = $row;
            } else {
                $rows[] = $row;
            }
        }
        $active = current(array_filter($rows, static fn (array $row): bool => $row['ref'] === $ref));

        return [
            'namespace' => $namespace,
            'views' => $rows,
            'hidden' => $hidden,
            'active' => $active,
            'modified' => !$this->snapshots->matches($active['snapshot'], $current, $defaults),
            'current' => $current,
            'canShare' => $this->views->canShare(),
        ];
    }

    private function count(ViewCountProviderInterface $provider, string $namespace, array $snapshot, ?int $storeId): ?int
    {
        try {
            return $provider->count($namespace, $snapshot, $storeId);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot count a grid view.', ['exception' => $error]);
            return null;
        }
    }

    /** A column choice without the primary column, which every view shows anyway. */
    private function columns(array $columns, string $primary): array
    {
        return array_values(array_filter(
            array_unique(array_map('strval', $columns)),
            static fn (string $key): bool => $key !== '' && $key !== $primary
        ));
    }

    /**
     * Brings the administrator's Magento bookmark views (ui_bookmark) into their personal views once per listing.
     * The bookmarks stay where they are for the original Magento grid.
     */
    private function import(string $namespace, array $grid, string $primary): void
    {
        $saved = array_diff_key((array) ($grid['bookmark']['views'] ?? []), [UiBookmarks::DEFAULT => true]);
        if (!$saved) {
            return;
        }
        try {
            $personal = $this->views->personal($namespace);
            if (!empty($personal['imported'])) {
                return;
            }
            $adapters = $this->bookmarks->listingRequest($namespace)['adapters'] ?? [];
            $defaults = $grid['defaults'] + [
                'allColumns' => array_keys($grid['columns'] ?? []),
                'multiple' => array_filter(
                    $grid['filters'] ?? [],
                    static fn (array $filter) => !empty($filter['multiple'])
                ),
            ];
            foreach ($saved as $view) {
                $label = trim(mb_substr((string) ($view['label'] ?? ''), 0, PersonalViewsSanitiser::MAX_LABEL));
                $snapshot = $this->snapshots->fromBookmark((array) ($view['data'] ?? []), $this->bookmarks, $adapters, $defaults);
                if ($label === '' || $snapshot === null || count($personal['views'] ?? []) >= PersonalViewsSanitiser::MAX_VIEWS) {
                    continue;
                }
                if (isset($snapshot['columns'])) {
                    $snapshot['columns'] = $this->columns($snapshot['columns'], $primary);
                }
                $personal['views']['b' . substr(hash('sha256', $label . "\0" . json_encode($snapshot)), 0, 11)] = [
                    'label' => $label,
                    'snapshot' => $snapshot,
                ];
            }
            $personal['imported'] = true;
            $this->views->savePersonal($namespace, $personal);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot bring saved bookmark views into the grid views.', ['exception' => $error]);
            $this->views->reset($namespace);
        }
    }
}
