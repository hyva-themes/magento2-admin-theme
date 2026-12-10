<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Element\UiComponent\Config\ManagerInterface;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Config\DataFactory;

/**
 * Checks the browser component a UI listing loads its rows with.
 *
 * The native grid reads rows on the server the way Magento's stock `Magento_Ui/js/grid/provider` requests them. A
 * listing with its own provider component may change when or how rows load (for example, only after a filter is
 * applied), so it keeps the original page unless a module declares that provider compatible in `components`.
 */
class ListingDataSource
{
    public const STOCK = 'Magento_Ui/js/grid/provider';

    /**
     * @param array<string, string> $components Provider components that load rows exactly like the stock provider
     */
    public function __construct(
        private readonly DataFactory $uiConfig,
        private readonly array $components = []
    ) {
    }

    /**
     * @return string|null The provider component the native grid cannot honour, or null when it is supported
     */
    public function unsupportedComponent(string $namespace): ?string
    {
        $definition = $this->uiConfig->create(['componentName' => $namespace])->get($namespace);
        foreach ($definition[ManagerInterface::CHILDREN_KEY] ?? [] as $child) {
            $class = $child[ManagerInterface::COMPONENT_ATTRIBUTES_KEY]['class'] ?? null;
            if (!is_string($class) || !is_a($class, DataSource::class, true)) {
                continue;
            }
            $components = array_filter([
                $child[ManagerInterface::COMPONENT_ATTRIBUTES_KEY]['component'] ?? null,
                $child[ManagerInterface::COMPONENT_ARGUMENTS_KEY]['data']['js_config']['component'] ?? null,
            ], static fn (mixed $component): bool => $component !== null && $component !== '');
            foreach ($components as $component) {
                if (!is_string($component)
                    || ($component !== self::STOCK && !in_array($component, $this->components, true))
                ) {
                    return is_string($component) ? $component : 'invalid';
                }
            }
        }

        return null;
    }
}
