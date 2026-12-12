<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use InvalidArgumentException;
use Magento\Framework\App\State;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Psr\Log\LoggerInterface;

/**
 * A grid's presentation options, from the `hyva.admin.grid` block's arguments (layout XML) or, for a discovered
 * listing, DiscoveredListing's `presentation` argument (di.xml, keyed by the listing name); a block argument wins.
 *
 * An option name the grid does not know, or a `row_menu` or `icon_columns` value in the wrong shape, throws in
 * developer mode with what was expected; in production it is logged and the grid leaves out what it cannot use.
 * See docs/ui-components.md#grid-presentation-options.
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

    private const ROW_MENU_KEYS = ['label', 'labels', 'actions'];

    private const ROW_MENU_ACTION_KEYS = ['label', 'bulk', 'route', 'params', 'resource', 'confirm', 'guard'];

    /** @var array<string, true> Messages already logged in this request. */
    private array $reported = [];

    /**
     * @param State $appState
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly State $appState,
        private readonly LoggerInterface $logger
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
        $where = sprintf('options of the "%s" grid', (string) ($grid['listingLabel'] ?? $listing->getNameInLayout()));
        $this->check($declared, $where);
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
     * Report option names the grid does not know.
     *
     * @param array $options
     * @param string $where
     * @return void
     */
    private function check(array $options, string $where): void
    {
        foreach (array_keys($options) as $name) {
            if (!isset(self::OPTIONS[$name])) {
                $this->invalid(sprintf(
                    'Unknown grid option "%s" in the %s.%s Known options: %s.',
                    $name,
                    $where,
                    $this->suggestion((string) $name, array_keys(self::OPTIONS)),
                    implode(', ', array_keys(self::OPTIONS))
                ));
            }
        }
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
                    $this->invalid(sprintf(
                        'icon_columns.%s in the %s: give each option value an icon name, or an array with "icon" and'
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
            $this->invalid(sprintf('row_menu in the %s must be an array of label, labels and actions.', $where));
            return;
        }
        foreach (array_diff(array_keys($menu), self::ROW_MENU_KEYS) as $key) {
            $this->invalid(sprintf(
                'Unknown row_menu key "%s" in the %s. Known keys: %s.',
                $key,
                $where,
                implode(', ', self::ROW_MENU_KEYS)
            ));
        }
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
        $prefix = sprintf('row_menu.actions.%s in the %s', $key, $where);
        if (!is_array($action)) {
            $this->invalid($prefix . ' must be an array with label and either bulk or route.');
            return;
        }
        foreach (array_diff(array_keys($action), self::ROW_MENU_ACTION_KEYS) as $unknown) {
            $this->invalid(sprintf(
                '%s: unknown key "%s".%s Known keys: %s.',
                $prefix,
                $unknown,
                $this->suggestion((string) $unknown, self::ROW_MENU_ACTION_KEYS),
                implode(', ', self::ROW_MENU_ACTION_KEYS)
            ));
        }
        $problem = match (true) {
            !is_string($action['label'] ?? null) || $action['label'] === '' => 'needs a label',
            isset($action['bulk']) === isset($action['route'])
                => 'needs either bulk (a bulk action key) or route (an admin route), not both',
            isset($action['route']) && !is_string($action['resource'] ?? null)
                => 'needs resource, the ACL resource that may open the route',
            isset($action['guard']) && !$action['guard'] instanceof RowGuardInterface
                => 'has a guard that does not implement ' . RowGuardInterface::class,
            isset($action['confirm']) && !is_string($action['confirm']['title'] ?? null)
                => 'has a confirm without a title',
            default => null,
        };
        if ($problem !== null) {
            $this->invalid($prefix . ' ' . $problem . '.');
        }
    }

    /**
     * The closest known name, as a sentence, when a name looks like a typo of one.
     *
     * @param string $name
     * @param string[] $known
     * @return string
     */
    private function suggestion(string $name, array $known): string
    {
        $best = null;
        $distance = 3;
        foreach ($known as $candidate) {
            $candidateDistance = levenshtein($name, $candidate);
            if ($candidateDistance < $distance) {
                [$best, $distance] = [$candidate, $candidateDistance];
            }
        }

        return $best === null ? '' : ' Did you mean "' . $best . '"?';
    }

    /**
     * Throw in developer mode, otherwise log the message once.
     *
     * @param string $message
     * @return void
     * @throws InvalidArgumentException
     */
    private function invalid(string $message): void
    {
        if ($this->appState->getMode() === State::MODE_DEVELOPER) {
            throw new InvalidArgumentException('Hyvä Admin grid: ' . $message);
        }
        if (!isset($this->reported[$message])) {
            $this->reported[$message] = true;
            $this->logger->warning('Hyvä Admin grid: ' . $message);
        }
    }
}
