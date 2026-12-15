<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\DeclarationCheck;
use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * A grid's presentation options, from the `hyva.admin.grid` block's arguments (layout XML) or, for a discovered
 * listing, DiscoveredListing's `presentation` argument (di.xml, keyed by the listing name); a block argument wins.
 *
 * An option name the grid does not know, or a `row_menu` or `icon_columns` value in the wrong shape, throws in
 * developer mode with what was expected; in production it is logged and the grid leaves out what it cannot use.
 * See docs/grid-extensions.md#grid-presentation-options.
 */
class GridPresentation implements ArgumentInterface
{
    /** Option name => what it holds, for the developer-mode message. */
    public const OPTIONS = [
        'primary_column' => 'the column that names the row (a column key)',
        'identifier_columns' => 'columns that hold the record ID (list of column keys)',
        'link_columns' => 'further columns that open the record (list of column keys)',
        'compact_columns' => 'columns that stay on the row on narrow screens; the others fold into its details'
            . ' (list of column keys)',
        'quantity_columns' => 'columns shown as stock quantities (list of column keys)',
        'status_tones' => 'column => option value => tone (success, warning, danger, info, neutral)',
        'column_order' => 'the columns the grid starts with, in order (list of column keys)',
        'filter_priority' => 'the filters shown first, in order (list of filter keys)',
        'record_noun' => 'what the records are called in the pager ("products")',
        'icon_columns' => 'column => option value => icon name, or [icon, muted]',
        'row_menu' => 'label, labels and actions of the row "⋯" menu',
    ];

    private const ROW_MENU_KEYS = ['label', 'label_column', 'labels', 'actions'];

    private const ROW_MENU_ACTION_KEYS = ['label', 'bulk', 'route', 'params', 'resource', 'confirm', 'guard'];

    /**
     * @param DeclarationCheck $check
     */
    public function __construct(
        private readonly DeclarationCheck $check
    ) {
    }

    /**
     * Every known option of the grid, block argument first; an option that is set nowhere is left out.
     *
     * @param AbstractBlock $listing the `hyva.admin.grid` block
     * @param array $grid the prepared grid; its `presentation` holds the di.xml options of a discovered listing
     * @return array<string, mixed>
     */
    public function options(AbstractBlock $listing, array $grid): array
    {
        $declared = is_array($grid['presentation'] ?? null) ? $grid['presentation'] : [];
        $label = (string) ($grid['listingLabel'] ?? $listing->getNameInLayout());
        $where = sprintf('the options of the "%s" grid', $label);
        $this->check->names(array_keys($declared), array_keys(self::OPTIONS), 'grid option', $where);
        // The block holds other arguments too (template, view model…): only a near miss of an option is a typo.
        $nearMisses = array_filter(
            array_keys((array) $listing->getData()),
            fn ($key): bool => is_string($key) && !isset(self::OPTIONS[$key])
                && $this->check->suggestion($key, array_keys(self::OPTIONS)) !== ''
        );
        $this->check->names($nearMisses, array_keys(self::OPTIONS), 'grid option', 'the arguments of the grid block '
            . $listing->getNameInLayout());
        $options = [];
        foreach (array_keys(self::OPTIONS) as $name) {
            $value = $listing->getData($name) ?? $declared[$name] ?? null;
            if ($value !== null) {
                $options[$name] = $value;
            }
        }
        $this->checkShapes($options, $where);

        return $options;
    }

    /**
     * Report a row menu or icon column declaration in the wrong shape.
     *
     * @param array $options
     * @param string $where
     * @return void
     */
    private function checkShapes(array $options, string $where): void
    {
        foreach ((array) ($options['icon_columns'] ?? []) as $column => $icons) {
            foreach (is_array($icons) ? $icons : [null => $icons] as $value => $icon) {
                if (!is_string($icon) && !(is_array($icon) && is_string($icon['icon'] ?? null))) {
                    $this->check->report(sprintf(
                        'icon_columns.%s in %s: give each option value an icon name, or an array with "icon" and'
                        . ' optionally "muted"%s.',
                        $column,
                        $where,
                        $value === '' ? '' : ' (option ' . $value . ')'
                    ));
                }
            }
        }
        $menu = $options['row_menu'] ?? [];
        if (!is_array($menu)) {
            $this->check->report(sprintf('row_menu in %s must be an array of label, label_column, labels and actions.', $where));
            return;
        }
        $this->check->names(array_keys($menu), self::ROW_MENU_KEYS, 'row_menu key', $where);
        foreach ((array) ($menu['actions'] ?? []) as $key => $action) {
            $this->checkAction((string) $key, $action, $where);
        }
    }

    /**
     * Report a row menu item that could never show.
     *
     * @param string $key
     * @param mixed $action
     * @param string $where
     * @return void
     */
    private function checkAction(string $key, mixed $action, string $where): void
    {
        $prefix = sprintf('row_menu.actions.%s in %s', $key, $where);
        if (!is_array($action)) {
            $this->check->report($prefix . ' must be an array with label and either bulk or route.');
            return;
        }
        $what = 'row_menu.actions.' . $key . ' key';
        $this->check->names(array_keys($action), self::ROW_MENU_ACTION_KEYS, $what, $where);
        $problem = match (true) {
            !is_string($action['label'] ?? null) || $action['label'] === '' => 'needs a label',
            isset($action['bulk']) === isset($action['route'])
                => 'needs either bulk (a bulk action key) or route (an admin route), not both',
            isset($action['route']) && !$this->isResource($action['resource'] ?? null)
                => 'needs resource, the ACL resource (or a list of ACL resources, all required) that may open the route',
            isset($action['guard']) && !$action['guard'] instanceof RowGuardInterface
                => 'has a guard that does not implement ' . RowGuardInterface::class,
            isset($action['confirm']) && !is_string($action['confirm']['title'] ?? null)
                => 'has a confirm without a title',
            default => null,
        };
        if ($problem !== null) {
            $this->check->report($prefix . ' ' . $problem . '.');
        }
    }

    /**
     * Whether a row menu link's resource is an ACL resource or a non-empty list of them.
     *
     * @param mixed $resource
     * @return bool
     */
    private function isResource(mixed $resource): bool
    {
        $resources = is_array($resource) ? $resource : [$resource];

        return $resources !== [] && array_filter(
            $resources,
            static fn (mixed $one): bool => !is_string($one) || $one === ''
        ) === [];
    }
}
