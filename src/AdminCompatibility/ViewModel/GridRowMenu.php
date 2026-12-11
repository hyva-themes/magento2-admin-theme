<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Orders a grid row's prepared actions (RowActions) for its "⋯" menu: the action that opens the record first, then
 * the other actions in the order Magento or the module declared them, then destructive ones (delete, cancel…) last.
 * Each item gets an icon chosen from its key, label and target. When the listing has no row delete but a bulk delete,
 * deleteFromBulk() turns that bulk action into a row action that posts the bulk action's own URL and fields for one
 * record, so the ACL and the confirmation stay Magento's.
 */
class GridRowMenu implements ArgumentInterface
{
    private const DESTRUCTIVE = [
        'delete', 'remove', 'cancel', 'void', 'purge', 'destroy', 'discard', 'uninstall', 'revoke', 'erase',
    ];

    // Words in an action's key or label and the icon that says what the action does; the first match wins.
    private const ICONS = [
        'quick' => 'compatibility/sliders-horizontal',
        'edit' => 'compatibility/pencil',
        'open' => 'compatibility/pencil',
        'view' => 'menu/eye',
        'preview' => 'menu/eye',
        'show' => 'menu/eye',
        'delete' => 'menu/trash-2',
        'remove' => 'menu/trash-2',
        'purge' => 'menu/trash-2',
        'discard' => 'menu/trash-2',
        'erase' => 'menu/trash-2',
        'destroy' => 'menu/trash-2',
        'cancel' => 'menu/ban',
        'void' => 'menu/ban',
        'revoke' => 'menu/ban',
        'uninstall' => 'menu/ban',
        'download' => 'compatibility/download',
        'export' => 'compatibility/download',
        'print' => 'compatibility/printer',
        'email' => 'menu/mail',
        'resend' => 'menu/mail',
        'send' => 'menu/mail',
        'duplicate' => 'menu/copy',
        'copy' => 'menu/copy',
        'clone' => 'menu/copy',
    ];

    public const ICON_EXTERNAL = 'menu/external-link';
    public const ICON_DEFAULT = 'menu/arrow-right';

    /**
     * @param array<int|string, array> $actions the row's prepared actions (href, label, target, post, confirm, data)
     * @return list<array{key: int|string, action: array, label: string, icon: string, destructive: bool}>
     */
    public function items(array $actions, ?array $rowDelete = null): array
    {
        $open = $this->openKey($actions);
        $items = [];
        $destructive = [];
        foreach ($actions as $key => $action) {
            if (!is_array($action) || empty($action['href']) || !empty($action['hidden'])) {
                continue;
            }
            $label = (string) ($action['label'] ?? __('Open'));
            $item = [
                'key' => $key,
                'action' => $action,
                'label' => $label,
                'icon' => $this->icon((string) $key, $label, ($action['target'] ?? '') === '_blank'),
                'destructive' => $key !== $open && $this->isDestructive((string) $key, $label),
            ];
            if ($item['destructive']) {
                $destructive[] = $item;
            } elseif ($key === $open) {
                array_unshift($items, $item);
            } else {
                $items[] = $item;
            }
        }
        if ($rowDelete !== null && !$this->hasDelete($destructive)) {
            $destructive[] = [
                'key' => 'delete',
                'action' => $rowDelete,
                'label' => (string) $rowDelete['label'],
                'icon' => self::ICONS['delete'],
                'destructive' => true,
            ];
        }

        return [...$items, ...$destructive];
    }

    /**
     * The listing's bulk delete (keyed "delete" or labelled Delete), when it is a plain POST. One the module posts
     * without asking (direct) is offered too: the row's Delete always asks first (deleteFromBulk()).
     */
    public function bulkDelete(?array $bulk): ?array
    {
        $actions = is_array($bulk['actions'] ?? null) ? $bulk['actions'] : [];
        foreach ($actions as $key => $action) {
            if (!is_array($action) || !is_string($action['url'] ?? null) || $action['url'] === ''
                || !empty($action['option']) || !empty($action['download'])
            ) {
                continue;
            }
            $label = (string) ($action['label'] ?? '');
            if ($key === 'delete' || in_array($label, ['Delete', (string) __('Delete')], true)) {
                return $action + ['field' => (string) ($bulk['field'] ?? 'selected'),
                    'array' => ($bulk['selectionFormat'] ?? '') === 'array'];
            }
        }

        return null;
    }

    /**
     * Whether any of the rows has its own delete in one of the given action columns. A listing that offers delete
     * per row and leaves it out for some rows (default groups, system statuses…) means those rows cannot be deleted,
     * so the bulk delete must not be offered for them either.
     *
     * @param iterable<array> $rows
     * @param list<int|string> $columns the keys of the listing's action columns
     */
    public function rowsHaveDelete(iterable $rows, array $columns): bool
    {
        foreach ($rows as $row) {
            foreach ($columns as $column) {
                foreach (is_array($row[$column] ?? null) ? $row[$column] : [] as $key => $action) {
                    if (is_array($action) && !empty($action['href']) && empty($action['hidden'])
                        && $this->hasDelete([['key' => $key, 'label' => (string) ($action['label'] ?? '')]])
                    ) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * A row action that runs the bulk delete for one record: the bulk action's URL and fields plus this record as
     * the whole selection (never an exclusion list). It asks about this one record ("Delete Atlas Pouf?"), not with
     * the bulk action's wording for a selection, which the bulk action itself keeps.
     */
    public function deleteFromBulk(array $bulkDelete, int|string $id, string $rowLabel): array
    {
        $field = $bulkDelete['field'];
        $data = array_map('strval', (array) ($bulkDelete['fields'] ?? []));
        if ($bulkDelete['array']) {
            $data[$field . '[]'] = (string) $id;
        } else {
            $data[$field] = (string) $id;
            $data['massaction_prepare_key'] = $field;
        }
        $label = (string) $bulkDelete['label'];

        return [
            'href' => $bulkDelete['url'],
            'label' => $label,
            'post' => true,
            'data' => $data,
            'confirm' => [
                'title' => $rowLabel === '' ? (string) __('Delete this record?') : (string) __('Delete %1?', $rowLabel),
                'message' => (string) __('This can’t be undone.'),
            ],
        ];
    }

    private function openKey(array $actions): int|string|null
    {
        if (isset($actions['edit'])) {
            return 'edit';
        }
        $labels = ['Edit', 'View', 'Open', (string) __('Edit'), (string) __('View'), (string) __('Open')];
        foreach ($actions as $key => $action) {
            if (is_array($action) && empty($action['confirm']) && empty($action['post'])
                && in_array((string) ($action['label'] ?? ''), $labels, true)
            ) {
                return $key;
            }
        }

        return null;
    }

    private function words(string $key, string $label): array
    {
        return preg_split('/[^a-z]+/', strtolower($key . ' ' . $label), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function isDestructive(string $key, string $label): bool
    {
        if (in_array($label, [(string) __('Delete'), (string) __('Remove')], true)) {
            return true;
        }

        return (bool) array_intersect($this->words($key, $label), self::DESTRUCTIVE);
    }

    private function hasDelete(array $items): bool
    {
        foreach ($items as $item) {
            if (array_intersect($this->words((string) $item['key'], $item['label']), ['delete', 'remove'])
                || in_array($item['label'], [(string) __('Delete'), (string) __('Remove')], true)
            ) {
                return true;
            }
        }

        return false;
    }

    private function icon(string $key, string $label, bool $external): string
    {
        $words = $this->words($key, $label);
        if (in_array('quick', $words, true) && in_array('edit', $words, true)) {
            return self::ICONS['quick'];
        }
        foreach (self::ICONS as $word => $icon) {
            if ($word !== 'quick' && in_array($word, $words, true)) {
                return $external && $icon === self::ICONS['view'] ? self::ICON_EXTERNAL : $icon;
            }
        }
        if ($label === (string) __('Delete')) {
            return self::ICONS['delete'];
        }

        return $external ? self::ICON_EXTERNAL : self::ICON_DEFAULT;
    }
}
