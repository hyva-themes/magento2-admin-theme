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
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ConfigCondition;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\Totals\Item as TotalsItem;
use Magento\Sales\Model\Order;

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

    /**
     * @param array<string, array{class: string, template: string}> $nativeBlocks Blocks of optional modules whose
     *        server-rendered template is plain markup the native pages can place as it is.
     * @param array<string, array{class: string, template: string, fields: array<string, string>}> $optionalBlocks
     *        Blocks of optional features that print nothing unless the order or one of its items carries one of
     *        the declared fields. A page whose order uses the feature falls back to the original page.
     */
    public function __construct(
        private readonly ConfigCondition $configCondition,
        private readonly array $additionalBlockClasses = [],
        private readonly array $nativeBlocks = [],
        private readonly array $optionalBlocks = []
    ) {
    }

    /**
     * True when the layout holds a declared optional block and the order uses its feature.
     */
    public function usesOptionalBlocks(LayoutInterface $layout, Order $order): bool
    {
        foreach ($layout->getAllBlocks() as $block) {
            $declaration = $this->optionalDeclaration($block);
            if ($declaration === null) {
                continue;
            }
            foreach ([$order, ...$order->getAllItems()] as $record) {
                foreach ((array) ($declaration['fields'] ?? []) as $field) {
                    if ($record->getData((string) $field)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    public function isOptionalBlock(mixed $block): bool
    {
        return $block instanceof AbstractBlock && $this->optionalDeclaration($block) !== null;
    }

    private function optionalDeclaration(AbstractBlock $block): ?array
    {
        $template = (string) $block->getTemplate();
        foreach ($this->optionalBlocks as $declaration) {
            if ($template !== '' && $this->declares($declaration, $block::class, $template)) {
                return $declaration;
            }
        }

        return null;
    }

    private function declares(array $declaration, string $class, string $template): bool
    {
        $declared = (string) ($declaration['class'] ?? '');

        return $declared !== '' && $template === (string) ($declaration['template'] ?? '')
            && in_array(ltrim($class, '\\'), [$declared, $declared . '\\Interceptor'], true);
    }

    /**
     * A block renders on a native page when it declares its native-compatible template, or when the
     * class and template pair is declared as native in di.xml.
     */
    public function isNativeBlock(AbstractBlock $block): bool
    {
        $template = (string) $block->getTemplate();
        if ($template === '') {
            return false;
        }
        if ($block->getData('hyva_admin_native_template') === $template) {
            return true;
        }

        return $this->isDeclaredNative($block::class, $template);
    }

    private function isDeclaredNative(string $class, string $template): bool
    {
        foreach ($this->nativeBlocks as $declaration) {
            if ($this->declares($declaration, $class, $template)) {
                return true;
            }
        }

        return false;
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
            if ($element->getName() === 'block' && $class !== '' && $template !== ''
                && ($this->isDeclaredNative($class, $template) || $this->isDeclaredOptional($class, $template)
                    || $this->isTotalsRow($element, $class) || $this->isNameColumn($element))
            ) {
                continue;
            }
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

    private function isDeclaredOptional(string $class, string $template): bool
    {
        foreach ($this->optionalBlocks as $declaration) {
            if ($this->declares($declaration, $class, $template)) {
                return true;
            }
        }

        return false;
    }

    /**
     * A totals row of another module renders table rows the totals translation reads, or the page falls back.
     */
    private function isTotalsRow(\SimpleXMLElement $element, string $class): bool
    {
        $parent = ($element->xpath('parent::block | parent::referenceBlock') ?: [])[0] ?? null;

        return $parent && in_array((string) $parent['name'], self::TOTALS_BLOCKS, true)
            && !($element->xpath('./*[not(self::arguments or self::action[starts-with(@method, "set")])]') ?: [])
            && is_a(ltrim($class, '\\'), TotalsItem::class, true);
    }

    /**
     * Name column renderers of other product types: the item translation accepts only the stock name renderers,
     * so an order item that needs another one falls back.
     */
    private function isNameColumn(\SimpleXMLElement $element): bool
    {
        return (string) $element['group'] === 'column' && str_starts_with((string) $element['name'], 'column_name_')
            && !($element->xpath('./*[not(self::arguments)]') ?: []);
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

        // Other modules add plain buttons to the page toolbar directly (returns, archive, App Builder buttons).
        // One that only opens a page becomes a link; any other behaviour keeps the original page.
        foreach ($layout->getChildBlocks('page.actions.toolbar') as $button) {
            if (!$button instanceof Button) {
                continue;
            }
            if ($button->getDataAttribute() || $button->getDisabled() || $button->getData('url')
                || preg_match("~\\AsetLocation\\('([^'\\\\]+)'\\);?\\z~", (string) $button->getOnclick(), $match) !== 1
            ) {
                return null;
            }
            $actions[] = ['label' => (string) $button->getLabel(), 'url' => $match[1]];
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
