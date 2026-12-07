<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Hyva\AdminCompatibility\Model\Ui\JsOverrides;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use SimpleXMLElement;

/**
 * Finds changes other modules made to Magento's Configurations panel and its variation wizard.
 *
 * The native variations editor only knows the stock matrix columns and wizard steps. An extra column, wizard step,
 * mixin or replaced wizard script means Magento's own editor must make the changes, so the native page shows the
 * variations read-only and opens the original wizard instead.
 */
class ConfigurableExtensions
{
    public const WIZARD_HANDLE = 'catalog_product_wizard';
    public const WIZARD_MODULES = [
        'Magento_ConfigurableProduct/js/variations/variations',
        'Magento_ConfigurableProduct/js/variations/product-grid',
        'Magento_ConfigurableProduct/js/variations/steps/select_attributes',
        'Magento_ConfigurableProduct/js/variations/steps/attributes_values',
        'Magento_ConfigurableProduct/js/variations/steps/bulk',
        'Magento_ConfigurableProduct/js/variations/steps/summary',
        'Magento_ConfigurableProduct/js/components/container-configurable-handler',
        'Magento_ConfigurableProduct/js/components/dynamic-rows-configurable',
        'Magento_ConfigurableProduct/js/components/file-uploader',
        'Magento_InventoryConfigurableProductAdminUi/js/variations/steps/bulk',
        'Magento_InventoryConfigurableProductAdminUi/js/variations/steps/summary',
        'Magento_InventoryConfigurableProductAdminUi/js/components/dynamic-rows-configurable',
    ];
    // Magento's matrix columns, with Inventory's per-source quantity in place of the single quantity.
    private const COLUMNS = [
        'thumbnail_image_container', 'name_container', 'sku_container', 'price_container', 'quantity_container',
        'quantity_per_source_container', 'price_weight', 'status', 'attributes', 'actionsList',
    ];
    private const PANEL = ['configurable_products_button_set', 'configurable-matrix'];
    private const BUTTONS = ['add_products_manually_button', 'create_configurable_products_button'];
    private const STEPS = ['root.wizard', 'variation-steps-wizard', 'step1', 'step2', 'step3', 'step4'];

    public function __construct(
        private readonly JsOverrides $javascript,
        private readonly ProcessorFactory $updates
    ) {
    }

    /**
     * @return string[] the changed parts, empty when the panel and wizard are Magento's own
     */
    public function find(UiComponentInterface $section): array
    {
        $changes = [];
        foreach (array_diff(array_keys($section->getChildComponents()), self::PANEL) as $name) {
            $changes[] = 'panel:' . $name;
        }
        $buttons = $section->getComponent('configurable_products_button_set')?->getChildComponents() ?? [];
        foreach (array_diff(array_keys($buttons), self::BUTTONS) as $name) {
            $changes[] = 'button:' . $name;
        }
        $record = $section->getComponent('configurable-matrix')?->getComponent('record');
        foreach (array_diff(array_keys($record?->getChildComponents() ?? []), self::COLUMNS) as $name) {
            $changes[] = 'column:' . $name;
        }
        foreach ($this->javascript->moduleConflicts(self::WIZARD_MODULES) as $conflict) {
            $changes[] = 'javascript:' . $conflict['source'];
        }

        return [...$changes, ...$this->wizardSteps()];
    }

    /**
     * The wizard loads with its own layout handle, so its steps never reach the product form's UI components.
     *
     * This runs while the route is prepared, before the page's theme is chosen. The page's own layout update would
     * keep the provisional theme for the rest of the request, so the declarations are read from a separate one.
     *
     * Only the handles the wizard request merges count. A declaration in another handle never reaches the wizard:
     * Magento_Swatches, for example, still names step2 in catalog_product_superconfig_config, which only the product
     * page loads.
     */
    private function wizardSteps(): array
    {
        $update = $this->updates->create();
        if (!method_exists($update, 'getFileLayoutUpdatesXml')) {
            return [];
        }
        $xml = $update->getFileLayoutUpdatesXml();
        $handles = implode(' or ', array_map(
            static fn (string $handle): string => '@id="' . $handle . '"',
            $this->wizardHandles($xml)
        ));
        $steps = implode(' or ', array_map(static fn (string $name): string => '@name="' . $name . '"', self::STEPS));
        $changes = [];
        foreach ($xml->xpath('handle[' . $handles . ']//block') ?: [] as $block) {
            $name = (string) $block['name'];
            if (!in_array($name, self::STEPS, true)) {
                $changes[] = 'step:' . $name;
            }
        }
        $references = 'handle[' . $handles . ']//referenceBlock[' . $steps . ']'
            . ' | handle[' . $handles . ']//move[@destination="variation-steps-wizard"]';
        foreach ($xml->xpath($references) ?: [] as $node) {
            $changes[] = 'step:' . ((string) $node['name'] ?: (string) $node['element']);
        }

        return $changes;
    }

    /**
     * The wizard's own handle and every handle it pulls in with <update handle="..."/>.
     *
     * @param SimpleXMLElement $xml
     * @return string[]
     */
    private function wizardHandles(SimpleXMLElement $xml): array
    {
        $handles = [self::WIZARD_HANDLE];
        for ($i = 0; isset($handles[$i]); $i++) {
            foreach ($xml->xpath('handle[@id="' . $handles[$i] . '"]//update[@handle]') ?: [] as $update) {
                $handle = (string) $update['handle'];
                if (preg_match('/\A[\w.-]+\z/', $handle) && !in_array($handle, $handles, true)) {
                    $handles[] = $handle;
                }
            }
        }

        return $handles;
    }
}
