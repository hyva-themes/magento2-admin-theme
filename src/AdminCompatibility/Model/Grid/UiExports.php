<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\ExportButton;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class UiExports
{
    private const ROUTES = ['csv' => 'mui/export/gridToCsv', 'xml' => 'mui/export/gridToXml'];

    public function __construct(private readonly UrlInterface $urls)
    {
    }

    public function translate(
        ?UiComponentInterface $component,
        string $namespace,
        array $scope = [],
        ?Columns $columns = null
    ): array {
        if (!$component instanceof ExportButton) {
            return [];
        }
        $config = $component->getConfiguration();
        $provider = $config['selectProvider'] ?? '';
        if (($config['component'] ?? null) !== 'Magento_Ui/js/grid/export'
            || ($config['additionalParams'] ?? []) !== array_fill_keys(array_keys($scope), '*')
            || ($provider && !$this->matchesSelectionProvider($provider, $namespace, $columns))
            || !empty($config['componentDisabled']) || !($config['visible'] ?? true)
        ) {
            return [];
        }
        $fields = $scope + ListingInput::postFields($component, $namespace);
        $links = [];
        foreach ($config['options'] ?? [] as $option) {
            $route = self::ROUTES[$option['value'] ?? ''] ?? null;
            $label = $option['label'] ?? null;
            if ($route && ($option['url'] ?? null) === $this->urls->getUrl($route, $scope)
                && (is_string($label) || $label instanceof Phrase)
                && !array_diff_key($option, ['url' => true, 'value' => true, 'label' => true])
            ) {
                $links[] = ['url' => $option['url'], 'label' => $label, 'fields' => $fields];
            }
        }

        return $links;
    }

    public function getSelection(Columns $columns, array $fields): array
    {
        $selection = $this->selectionColumn($columns);

        return $selection ? UiBulkActions::selection($selection->getData('config/indexField'), [], $fields) : [];
    }

    private function matchesSelectionProvider(mixed $provider, string $namespace, ?Columns $columns): bool
    {
        $selection = $columns ? $this->selectionColumn($columns) : null;

        return $selection && $provider === implode('.', [$namespace, $namespace, $columns->getName(), $selection->getName()]);
    }

    private function selectionColumn(Columns $columns): ?Selection
    {
        $selections = array_filter($columns->getChildComponents(), static fn ($column): bool => $column instanceof Selection);
        $selection = count($selections) === 1 ? reset($selections) : null;
        $config = $selection?->getData('config') ?? [];
        $id = $config['indexField'] ?? null;

        return is_string($id) && $id !== '' && in_array($config['component'] ?? null, [
            'Magento_Ui/js/grid/columns/multiselect', 'Magento_Sales/js/grid/columns/multiselect',
        ], true) ? $selection : null;
    }
}
