<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

class ListingExtensions
{
    public function __construct(
        private readonly array $filters = [],
        private readonly array $rowActions = [],
        private readonly array $bulkActions = []
    ) {
    }

    public function filters(string $namespace): array
    {
        $matched = [];
        foreach ($this->filters as $definition) {
            if (in_array($namespace, $definition['listings'], true)) {
                $matched[$definition['field']] = $definition['adapter'];
            }
        }
        return $matched;
    }

    public function rows(string $namespace, array $columns, array $rows, RowActions $validator): ?array
    {
        foreach ($columns as $key => $column) {
            if ($column['cell'] !== 'actions') {
                continue;
            }
            $templates = $this->rowTemplates($namespace, $column['actionTemplates'] ?? [], $validator);
            if ($templates === null) {
                return null;
            }
            if (!$templates && !$this->rowActions) {
                continue;
            }
            foreach ($rows as &$row) {
                $actions = $row[$key] ?? [];
                if (!is_array($actions)) {
                    return null;
                }
                foreach (array_replace($actions, $templates) as $name => $action) {
                    if (!is_array($action)) {
                        return null;
                    }
                    $adapter = $this->match($this->rowActions, $namespace, (string) $name, $action);
                    if ($adapter && ($action['hidden'] ?? false) !== true) {
                        $action = $adapter->translate($action, $row);
                        if ($action === null) {
                            return null;
                        }
                    }
                    $row[$key][$name] = $action;
                }
            }
            unset($row);
        }
        return $rows;
    }

    private function rowTemplates(string $namespace, mixed $source, RowActions $validator): ?array
    {
        if (!is_array($source)) {
            return null;
        }
        $templates = [];
        $literal = [];
        foreach ($source as $key => $action) {
            if (!is_array($action)) {
                return null;
            }
            $name = $action['index'] ?? $key;
            if ((!is_int($name) && !is_string($name)) || str_contains((string) $name, '${')) {
                return null;
            }
            unset($action['index']);
            $templates[$name] = $action;
            if (($action['hidden'] ?? false) === true || $this->match($this->rowActions, $namespace, (string) $name, $action)) {
                continue;
            }
            if (str_contains((string) json_encode($action), '${')) {
                return null;
            }
            $literal[$name] = $action;
        }
        if ($literal && $validator->prepare(['actions' => ['cell' => 'actions']], [['actions' => $literal]]) === null) {
            return null;
        }
        return $templates;
    }

    /** Split contributed actions from the actions owned by the listing's original translator. */
    public function bulk(string $namespace, array $actions, ?UiBulkActions $owner, array $contract): ?array
    {
        $additional = [];
        foreach ($actions as $key => $action) {
            if (!is_array($action)) {
                return null;
            }
            if (!empty($action['actionDisable']) || !($action['visible'] ?? true)) {
                unset($actions[$key]);
                continue;
            }
            $name = $action['type'] ?? null;
            if (!is_string($name)) {
                return null;
            }
            if ($adapter = $this->match($this->bulkActions, $namespace, $name, $action)) {
                $translated = $adapter->translate($action, []);
                if ($translated === null || ($translated['type'] ?? null) !== $name) {
                    return null;
                }
                $additional[$key] = $translated;
                unset($actions[$key]);
            } elseif (!$owner || !$owner->ownsAction($namespace, $name, $contract)) {
                $additional[$key] = $action;
                unset($actions[$key]);
            }
        }
        return [$actions, $additional];
    }

    private function match(array $adapters, string $namespace, string $name, array $action): ?ListingActionAdapterInterface
    {
        foreach ($adapters as $adapter) {
            if ($adapter->supports($namespace, $name, $action)) {
                return $adapter;
            }
        }
        return null;
    }
}
