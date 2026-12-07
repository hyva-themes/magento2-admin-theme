<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ConfigCondition;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;

class StockSalesLayout
{
    private const BLOCK_PREFIXES = [
        'Magento\\Sales\\', 'Magento\\Shipping\\', 'Magento\\Backend\\', 'Magento\\Framework\\View\\Element\\',
        'Magento\\Bundle\\', 'Magento\\Downloadable\\', 'Magento\\GiftMessage\\', 'Magento\\GroupedProduct\\',
        'Magento\\InventoryShippingAdminUi\\', 'Magento\\InventoryInStorePickupSalesAdminUi\\',
        'Magento\\LoginAsCustomerAdminUi\\', 'Magento\\LoginAsCustomerAssistance\\', 'Magento\\Paypal\\',
        'Magento\\Tax\\', 'Magento\\Weee\\',
    ];
    private const TEMPLATE_MODULES = [
        'Magento_Sales', 'Magento_Backend', 'Magento_Bundle', 'Magento_Downloadable', 'Magento_GiftMessage',
        'Magento_Shipping', 'Magento_Tax', 'Magento_Weee', 'Magento_LoginAsCustomerAdminUi',
        'Magento_LoginAsCustomerAssistance', 'Magento_InventoryShippingAdminUi',
    ];
    private const TOTALS_BLOCKS = ['order_totals', 'invoice_totals', 'creditmemo_totals'];

    public function __construct(
        private readonly ConfigCondition $configCondition,
        private readonly array $additionalBlockClasses = []
    ) {
    }

    public function prepare(
        ProcessorFactory $updates,
        LegacyLayoutFactory $layouts,
        ThemeInterface $theme,
        string|array $handles,
        string $pageLayout,
        array $uiComponents = [],
        array $templates = [],
        array $deferredBlockSlots = []
    ): ?LegacyLayout {
        $args = ['theme' => $theme, 'cacheSuffix' => 'hyva_admin_stock_sales_detail'];
        $handles = (array) $handles;
        $action = $updates->create($args);
        $action->load($handles);
        if (!$this->supports($action->asSimplexml(), $uiComponents, $templates, $deferredBlockSlots)) {
            return null;
        }

        $update = $updates->create($args);
        $update->load([$pageLayout, 'default', ...$handles]);
        $layout = $layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        return $layout;
    }

    public function supports(
        \SimpleXMLElement $layout,
        array $uiComponents,
        array $templates = [],
        array $deferredBlockSlots = []
    ): bool {
        foreach ($layout->xpath('//block|//referenceBlock[@class or @template]') ?: [] as $element) {
            $configPath = (string) $element['ifconfig'];
            if ($element->getName() === 'block' && $configPath !== ''
                && !$this->configCondition->isVisible(['configPath' => $configPath])
            ) {
                continue;
            }
            if ($deferredBlockSlots && $element->getName() === 'block'
                && !($element->xpath('./*[not(self::arguments)]') ?: [])
                && in_array((string) ($element->xpath('parent::*')[0]['name'] ?? ''), $deferredBlockSlots, true)
            ) {
                continue;
            }
            $class = (string) $element['class'];
            $template = (string) $element['template'];
            if (($class !== '' && !$this->supportsClass($class) && !$this->isDataBlock($element, $class))
                || ($template !== '' && !in_array(strtok($template, ':'), self::TEMPLATE_MODULES, true)
                    && !in_array($template, $templates, true)
                    && $template !== (string) ($element->xpath('./arguments/argument[@name="hyva_admin_native_template"]')[0] ?? ''))
                || ($element->getName() === 'block' && $class === '' && $template === '')
            ) {
                return false;
            }
        }
        foreach ($layout->xpath('//uiComponent') ?: [] as $component) {
            if (!in_array((string) $component['name'], $uiComponents, true)) {
                return false;
            }
        }

        return true;
    }

    private function isDataBlock(\SimpleXMLElement $element, string $class): bool
    {
        $parent = ($element->xpath('parent::block | parent::referenceBlock') ?: [])[0] ?? null;
        if ($element->getName() !== 'block' || !$parent || (string) $element['template'] !== '') {
            return false;
        }

        $parentName = (string) $parent['name'];
        if ($parentName === 'sales.transactions.grid.columnSet' && is_subclass_of($class, Column::class)) {
            return !($element->xpath('./*[not(self::arguments)]') ?: []);
        }
        if (!in_array($parentName, self::TOTALS_BLOCKS, true)
            || $element->children()->count() || !is_subclass_of($class, AbstractBlock::class)
            || !method_exists($class, 'initTotals')
        ) {
            return false;
        }

        $method = new \ReflectionMethod($class, 'initTotals');

        return $method->isPublic() && !$method->isStatic() && $method->getNumberOfRequiredParameters() === 0;
    }

    public function navigationActions(
        Container $view,
        LayoutInterface $layout,
        array $legacyActions,
        array $urls,
        array $confirmedActions = [],
        array $controls = []
    ): ?array {
        $actions = [];
        foreach ($layout->getAllBlocks() as $block) {
            if (!$block instanceof ToolbarButton || $block->getContext() !== $view) {
                continue;
            }
            $button = $block->getButtonItem();
            if (!$button || !$view->canRender($button)) {
                continue;
            }
            $key = preg_replace('/_button\z/', '', (string) $button->getButtonKey());
            if (in_array($key, $legacyActions, true)) {
                continue;
            }
            if (isset($controls[$key])) {
                $action = $controls[$key]($button);
                if ($action === null) {
                    return null;
                }
                if ($action) {
                    $actions[] = $action;
                }
                continue;
            }
            if (isset($confirmedActions[$key])) {
                $action = $confirmedActions[$key];
                $handler = $action['handler'] ?? null;
                if (isset($action['messagePattern'])) {
                    $handler = (string) $button->getOnclick();
                    if (preg_match($action['messagePattern'], $handler, $matches) !== 1) {
                        return null;
                    }
                    $action['message'] = $matches['message'];
                }
                $valid = $handler !== null
                    ? $button->getOnclick() === $handler && (array) $button->getDataAttribute() === ($action['handlerData'] ?? [])
                    : !$button->getOnclick() && $button->getDataAttribute() === ['url' => $action['url']]
                        && $button->getId() === $key;
                if (!$valid || $button->getClassName()) {
                    return null;
                }
                unset($action['handler'], $action['handlerData'], $action['messagePattern']);
                $actions[] = $action + ['label' => (string) $button->getLabel(), 'post' => true];
                continue;
            }
            $url = null;
            foreach ($urls[$key] ?? [] as $candidate) {
                if (rtrim((string) $button->getOnclick(), ';') === "setLocation('$candidate')") {
                    $url = $candidate;
                    break;
                }
            }
            if ($url === null) {
                return null;
            }
            $actions[] = ['label' => (string) $button->getLabel(), 'url' => $url];
        }

        return $actions;
    }

    private function supportsClass(string $class): bool
    {
        if (in_array($class, $this->additionalBlockClasses, true)) {
            return true;
        }
        foreach (self::BLOCK_PREFIXES as $prefix) {
            if (str_starts_with($class, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
