<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * A listing's `row_menu` presentation option (beside `icon_columns`): what its row "⋯" menu adds to the row actions
 * Magento or the module declared.
 *
 * - `label`: the menu's first line, with %1 for the record ("Order #%1").
 * - `label_column`: the row field the first line shows instead of the record's label (a product's SKU), or a list of
 *   them, the first with a value winning (a scope row: store view, store, website); the record's label stays the
 *   menu's name. An option column shows its option's label.
 * - `labels`: row action key => a clearer label for it ("view" => "View order").
 * - `actions`: key => an item, in menu order (destructive ones still go last, after the rule):
 *   - `bulk`: the key of one of the listing's bulk actions, posted for this row alone with the bulk action's own URL,
 *     fields and ACL; a download posts straight away, others ask with `confirm` or the bulk action's own message.
 *   - or `route` and `params` (request parameter => row field): a link to that admin route, shown only when the user
 *     has `resource` (an ACL resource, or a list of them that are all required); with `confirm` it asks first.
 *   - `label`, optional `confirm` (`title`, `message`; %1 is the record), optional `guard` (a RowGuardInterface that
 *     decides per row).
 */
class GridRowExtras implements ArgumentInterface
{
    /**
     * Row menu view model.
     *
     * @param AuthorizationInterface $authorization
     * @param UrlInterface $urls
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls
    ) {
    }

    /**
     * The menu's first line: the listing's label with the record filled in, or the record label itself.
     *
     * @param array $config
     * @param string $rowLabel
     * @param array $row The row, for the `label_column` option.
     * @param array $columns The listing's columns, for the option labels of a `label_column`.
     * @return string
     */
    public function label(array $config, string $rowLabel, array $row = [], array $columns = []): string
    {
        $rowLabel = $this->labelValue($config, $row, $columns) ?: $rowLabel;
        $label = $config['label'] ?? null;

        return is_string($label) && $label !== '' && $rowLabel !== '' ? (string) __($label, $rowLabel) : $rowLabel;
    }

    /**
     * The value of the row's first `label_column` that has one (an option's label for an option column), or ''.
     *
     * @param array $config
     * @param array $row
     * @param array $columns
     * @return string
     */
    public function labelValue(array $config, array $row, array $columns = []): string
    {
        foreach ((array) ($config['label_column'] ?? []) as $column) {
            $value = is_string($column) ? ($row[$column] ?? null) : null;
            if (!is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            $value = trim((string) $value);
            foreach ((array) ($columns[$column]['choices'] ?? []) as $choice) {
                if (is_array($choice) && is_scalar($choice['value'] ?? null) && (string) $choice['value'] === $value) {
                    $value = trim((string) ($choice['label'] ?? ''));
                    break;
                }
            }
            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    /**
     * The row's own actions with the clearer labels the listing declares.
     *
     * @param array $config
     * @param array<string,array> $actions
     * @return array<string, array>
     */
    public function relabel(array $config, array $actions): array
    {
        foreach ((array) ($config['labels'] ?? []) as $key => $label) {
            if (is_array($actions[$key] ?? null) && is_string($label) && $label !== '') {
                $actions[$key]['label'] = (string) __($label);
                unset($actions[$key]['ariaLabel']);
            }
        }

        return $actions;
    }

    /**
     * The items the listing adds for this row, as row actions (href, label, post, data, confirm, direct, download).
     *
     * @param array $config
     * @param array $row
     * @param array $rows
     * @param array|null $bulk
     * @param string $rowLabel
     * @return array<string, array>
     */
    public function actions(array $config, array $row, array $rows, ?array $bulk, string $rowLabel): array
    {
        $items = [];
        foreach ((array) ($config['actions'] ?? []) as $key => $item) {
            if (!is_array($item) || !is_string($item['label'] ?? null)
                || (($item['guard'] ?? null) instanceof RowGuardInterface && !$item['guard']->allows($row, $rows))
            ) {
                continue;
            }
            $action = isset($item['bulk']) ? $this->fromBulk($item, $row, $bulk) : $this->link($item, $row);
            if ($action === null) {
                continue;
            }
            $confirm = $this->confirm($item['confirm'] ?? null, $rowLabel);
            if ($confirm !== null) {
                $action['confirm'] = $confirm;
                unset($action['direct']);
            }
            $items['row_menu_' . $key] = ['label' => (string) __($item['label'])] + $action;
        }

        return $items;
    }

    /**
     * A menu item that posts one of the listing's bulk actions for this row alone, or null when it cannot.
     *
     * @param array $item
     * @param array $row
     * @param array|null $bulk
     * @return array|null
     */
    private function fromBulk(array $item, array $row, ?array $bulk): ?array
    {
        $source = $bulk['actions'][$item['bulk']] ?? null;
        $id = $row['massaction_id'] ?? null;
        if (!is_array($source) || !is_string($source['url'] ?? null) || $source['url'] === ''
            || !empty($source['option'])
            || !is_scalar($id) || (string) $id === ''
        ) {
            return null;
        }
        $field = (string) ($bulk['field'] ?? 'selected');
        $data = array_map('strval', (array) ($source['fields'] ?? []));
        if (($bulk['selectionFormat'] ?? '') === 'array') {
            $data[$field . '[]'] = (string) $id;
        } else {
            $data[$field] = (string) $id;
            $data['massaction_prepare_key'] = $field;
        }
        $action = ['href' => $source['url'], 'post' => true, 'data' => $data];
        if (!empty($source['download'])) {
            return $action + ['direct' => true, 'download' => true];
        }
        $message = (string) ($source['message'] ?? '');

        return $action + ($message === '' ? ['direct' => true]
            : ['confirm' => ['title' => (string) ($source['label'] ?? ''), 'message' => $message]]);
    }

    /**
     * A menu item linking to an admin route with row values, or null when not allowed or a value is missing.
     *
     * @param array $item
     * @param array $row
     * @return array|null
     */
    private function link(array $item, array $row): ?array
    {
        $route = $item['route'] ?? null;
        $resources = $item['resource'] ?? null;
        $resources = is_string($resources) ? [$resources] : $resources;
        if (!is_string($route) || $route === '' || !is_array($resources) || !$resources) {
            return null;
        }
        foreach ($resources as $resource) {
            if (!is_string($resource) || $resource === '' || !$this->authorization->isAllowed($resource)) {
                return null;
            }
        }
        $params = [];
        foreach ((array) ($item['params'] ?? []) as $param => $field) {
            $value = $field === 'massaction_id' ? ($row['massaction_id'] ?? null) : ($row[$field] ?? null);
            $value = is_array($value) ? ($value['value'] ?? null) : $value;
            if (!is_scalar($value) || (string) $value === '') {
                return null;
            }
            $params[(string) $param] = (string) $value;
        }

        return ['href' => $this->urls->getUrl($route, $params)];
    }

    /**
     * The confirmation title and message with the record filled in, or null when the item declares none.
     *
     * @param mixed $confirm
     * @param string $rowLabel
     * @return array{title: string, message: string}|null
     */
    private function confirm(mixed $confirm, string $rowLabel): ?array
    {
        if (!is_array($confirm) || !is_string($confirm['title'] ?? null)) {
            return null;
        }

        return [
            'title' => (string) __($confirm['title'], $rowLabel),
            'message' => (string) __((string) ($confirm['message'] ?? ''), $rowLabel),
        ];
    }
}
