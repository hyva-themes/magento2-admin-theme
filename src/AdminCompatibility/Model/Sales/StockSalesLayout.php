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
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Block\Widget\Container;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Framework\DataObject;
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
     * Takes the blocks, templates and optional features the stock sales page translations accept.
     *
     * @param ConfigCondition $configCondition Evaluates a layout block's ifconfig setting.
     * @param string[] $additionalBlockClasses Block classes outside the stock module prefixes the pages accept.
     * @param array<string,array{class:string,template:string}> $nativeBlocks Blocks of optional modules whose
     *        server-rendered template is plain markup the native pages can place as it is.
     * @param array<string,array{class:string,template:string,fields:array<string,string>}> $optionalBlocks
     *        Blocks of optional features that print nothing unless the order or one of its items carries one of
     *        the declared fields. A page whose order uses the feature falls back to the original page, unless the
     *        declaration says how the native pages read it: `rows` (the labels of the item table columns the
     *        block's item row fills, '' for a column it leaves empty), `pairs` (an item note printed as
     *        "Label: value"), or `translated` (a page translation reads the block itself).
     * @param FallbackDiagnostics|null $diagnostics Records why a layout keeps the original page.
     */
    public function __construct(
        private readonly ConfigCondition $configCondition,
        private readonly array $additionalBlockClasses = [],
        private readonly array $nativeBlocks = [],
        private readonly array $optionalBlocks = [],
        private readonly ?FallbackDiagnostics $diagnostics = null
    ) {
    }

    /**
     * True when the layout holds a declared optional block and the order uses its feature.
     *
     * @param LayoutInterface $layout
     * @param Order $order
     * @return bool
     */
    public function usesOptionalBlocks(LayoutInterface $layout, Order $order): bool
    {
        foreach ($layout->getAllBlocks() as $block) {
            $declaration = $this->optionalDeclaration($block);
            if ($declaration === null || $this->isTranslated($declaration)) {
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

    /**
     * True for a declared block whose item rows or notes itemExtraOptions() reads.
     *
     * @param mixed $block
     * @return bool
     */
    public function readsItemExtra(mixed $block): bool
    {
        $declaration = $block instanceof AbstractBlock ? $this->optionalDeclaration($block) : null;
        return isset($declaration['rows']) || !empty($declaration['pairs']);
    }

    /**
     * True when a page translation reads the optional block (its rows, its note pairs, or the block itself).
     *
     * @param array<string,mixed> $declaration
     * @return bool
     */
    private function isTranslated(array $declaration): bool
    {
        return isset($declaration['rows']) || !empty($declaration['pairs']) || !empty($declaration['translated']);
    }

    /**
     * Item notes from the declared blocks under the item's extra info (gift wrapping rows and tooltips).
     *
     * Null when one of them prints markup the declaration does not describe.
     *
     * @param LayoutInterface $layout
     * @param DataObject $item
     * @return array<int,array{label:string,value:string}>|null
     */
    public function itemExtraOptions(LayoutInterface $layout, DataObject $item): ?array
    {
        $container = $layout->getBlock('order_item_extra_info');
        if (!$container instanceof AbstractBlock) {
            return [];
        }
        $names = $layout->getChildNames('order_item_extra_info');
        foreach ($names as $name) {
            array_push($names, ...$layout->getChildNames($name));
        }
        $previous = $container->getData('item');
        $container->setData('item', $item);
        try {
            $options = [];
            foreach ($names as $name) {
                $block = $layout->getBlock($name);
                $declaration = $block instanceof AbstractBlock ? $this->optionalDeclaration($block) : null;
                if ($declaration === null || (!isset($declaration['rows']) && empty($declaration['pairs']))) {
                    continue;
                }
                $html = trim((string) $block->toHtml());
                if ($html === '') {
                    continue;
                }
                $lines = isset($declaration['rows'])
                    ? $this->rowOptions($html, array_values((array) $declaration['rows']))
                    : $this->pairOptions($html);
                if ($lines === null) {
                    return null;
                }
                array_push($options, ...$lines);
            }
            return $options;
        } finally {
            $container->setData('item', $previous);
        }
    }

    /**
     * Item notes read from a block's table rows, labelled by the declared column labels; null when they do not fit.
     *
     * @param string $html
     * @param string[] $columns
     * @return array<int,array{label:string,value:string}>|null
     */
    private function rowOptions(string $html, array $columns): ?array
    {
        $xpath = $this->markup('<table>' . $html . '</table>');
        $options = [];
        foreach ($xpath->query('//tr') as $row) {
            $cells = [];
            foreach ($xpath->query('./td|./th', $row) as $cell) {
                $cells[] = $this->cellText($cell);
                for ($span = (int) $cell->getAttribute('colspan'); $span > 1; $span--) {
                    $cells[] = '';
                }
            }
            if (count($cells) !== count($columns) || $cells[0] === '') {
                return null;
            }
            $parts = [];
            foreach (array_slice($cells, 1, null, true) as $index => $text) {
                if ($text === '') {
                    continue;
                }
                if ((string) $columns[$index] === '') {
                    return null;
                }
                $parts[] = (string) __('%1: %2', __((string) $columns[$index]), $text);
            }
            $options[] = ['label' => $cells[0], 'value' => implode(', ', $parts)];
        }
        return $options ?: null;
    }

    /**
     * The item note a block prints as "Label: value", or null when its text has another shape.
     *
     * @param string $html
     * @return array<int,array{label:string,value:string}>|null
     */
    private function pairOptions(string $html): ?array
    {
        $text = $this->cellText($this->markup('<div>' . $html . '</div>')->query('//body')->item(0));
        if ($text === '') {
            return [];
        }
        if (!preg_match('/\A([^:]+?)\s*:\s*(\S.*)\z/su', $text, $match)) {
            return null;
        }
        return [['label' => $match[1], 'value' => $match[2]]];
    }

    /**
     * Parses block markup into an XPath query object, without its scripts and styles.
     *
     * @param string $html
     * @return \DOMXPath
     */
    private function markup(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);
        foreach (iterator_to_array($xpath->query('//script|//style')) as $node) {
            $node->parentNode->removeChild($node);
        }
        return $xpath;
    }

    /**
     * The node's text with whitespace collapsed, or '' without a node.
     *
     * @param \DOMNode|null $node
     * @return string
     */
    private function cellText(?\DOMNode $node): string
    {
        return $node ? trim((string) preg_replace('/\s+/u', ' ', $node->textContent)) : '';
    }

    /**
     * True for a block declared as an optional feature block.
     *
     * @param mixed $block
     * @return bool
     */
    public function isOptionalBlock(mixed $block): bool
    {
        return $block instanceof AbstractBlock && $this->optionalDeclaration($block) !== null;
    }

    /**
     * The optional block declaration matching the block's class and template, if any.
     *
     * @param AbstractBlock $block
     * @return array<string,mixed>|null
     */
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

    /**
     * True when the declaration names this template and this class (or its interceptor).
     *
     * @param array<string,mixed> $declaration
     * @param string $class
     * @param string $template
     * @return bool
     */
    private function declares(array $declaration, string $class, string $template): bool
    {
        $declared = (string) ($declaration['class'] ?? '');

        return $declared !== '' && $template === (string) ($declaration['template'] ?? '')
            && in_array(ltrim($class, '\\'), [$declared, $declared . '\\Interceptor'], true);
    }

    /**
     * True when the block renders on a native page.
     *
     * A block renders on a native page when it declares its native-compatible template, or when the
     * class and template pair is declared as native in di.xml.
     *
     * @param AbstractBlock $block
     * @return bool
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

    /**
     * True when di.xml declares this class and template pair as native.
     *
     * @param string $class
     * @param string $template
     * @return bool
     */
    private function isDeclaredNative(string $class, string $template): bool
    {
        foreach ($this->nativeBlocks as $declaration) {
            if ($this->declares($declaration, $class, $template)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Builds the stock sales page layout, or returns null when its handles hold blocks the native page cannot show.
     *
     * @param ProcessorFactory $updates
     * @param LegacyLayoutFactory $layouts
     * @param ThemeInterface $theme
     * @param string|string[] $handles
     * @param string $pageLayout
     * @param string[] $uiComponents
     * @param string[] $templates
     * @param string[] $deferredBlockSlots
     * @param array<string,string[]> $tabSlots
     * @return LegacyLayout|null
     */
    public function prepare(
        ProcessorFactory $updates,
        LegacyLayoutFactory $layouts,
        ThemeInterface $theme,
        string|array $handles,
        string $pageLayout,
        array $uiComponents = [],
        array $templates = [],
        array $deferredBlockSlots = [],
        array $tabSlots = []
    ): ?LegacyLayout {
        $args = ['theme' => $theme, 'cacheSuffix' => 'hyva_admin_stock_sales_detail'];
        $handles = (array) $handles;
        $action = $updates->create($args);
        $action->load($handles);
        if (!$this->supports($action->asSimplexml(), $uiComponents, $templates, $deferredBlockSlots, $tabSlots)) {
            return null;
        }

        $update = $updates->create($args);
        $update->load([$pageLayout, 'default', ...$handles]);
        $layout = $layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        return $layout;
    }

    /**
     * True when every block and UI component in the layout XML is one the native page can show.
     *
     * @param \SimpleXMLElement $layout
     * @param string[] $uiComponents
     * @param string[] $templates
     * @param string[] $deferredBlockSlots
     * @param array<string,string[]> $tabSlots Tab blocks (sales_order_tabs) whose other modules' tabs the page shows
     *        as Magento renders them, by the names of the tabs inside that the page still translates (order_tab_info).
     * @return bool
     */
    public function supports(
        \SimpleXMLElement $layout,
        array $uiComponents,
        array $templates = [],
        array $deferredBlockSlots = [],
        array $tabSlots = []
    ): bool {
        foreach ($layout->xpath('//block|//referenceBlock[@class or @template]') ?: [] as $element) {
            if ($tabSlots && $this->inTabSlot($element, $tabSlots)) {
                continue;
            }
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
                    && $template !== (string) (
                        $element->xpath('./arguments/argument[@name="hyva_admin_native_template"]')[0] ?? ''
                    ))
                || ($element->getName() === 'block' && $class === '' && $template === '')
            ) {
                $this->diagnostics?->record('sales-block-unsupported', array_filter([
                    'block' => (string) $element['name'], 'class' => $class, 'template' => $template,
                ]));
                return false;
            }
        }
        foreach ($layout->xpath('//uiComponent') ?: [] as $component) {
            if (!in_array((string) $component['name'], $uiComponents, true)
                && !($tabSlots && $this->inTabSlot($component, $tabSlots))
            ) {
                $this->diagnostics?->record(
                    'sales-ui-component-unsupported',
                    ['component' => (string) $component['name']]
                );
                return false;
            }
        }

        return true;
    }

    /**
     * Whether the element is (inside) a tab another module declares in one of the tab blocks.
     *
     * Tabs the page translates itself do not count.
     *
     * @param \SimpleXMLElement $element
     * @param array<string,string[]> $tabSlots
     * @return bool
     */
    private function inTabSlot(\SimpleXMLElement $element, array $tabSlots): bool
    {
        $names = array_map(
            static fn (\SimpleXMLElement $node): string => (string) $node['name'],
            $element->xpath('ancestor-or-self::*[self::block or self::referenceBlock or self::uiComponent]') ?: []
        );
        foreach ($tabSlots as $slot => $translated) {
            $at = array_search($slot, $names, true);
            if ($at !== false && $at < count($names) - 1
                && !array_intersect(array_slice($names, $at + 1), $translated)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when this class and template pair is declared as an optional feature block.
     *
     * @param string $class
     * @param string $template
     * @return bool
     */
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
     *
     * @param \SimpleXMLElement $element
     * @param string $class
     * @return bool
     */
    private function isTotalsRow(\SimpleXMLElement $element, string $class): bool
    {
        $parent = ($element->xpath('parent::block | parent::referenceBlock') ?: [])[0] ?? null;

        return $parent && in_array((string) $parent['name'], self::TOTALS_BLOCKS, true)
            && !($element->xpath('./*[not(self::arguments or self::action[starts-with(@method, "set")])]') ?: [])
            && is_a(ltrim($class, '\\'), TotalsItem::class, true);
    }

    /**
     * True for a name column renderer of another product type.
     *
     * The item translation accepts only the stock name renderers, so an order item that needs another one falls back.
     *
     * @param \SimpleXMLElement $element
     * @return bool
     */
    private function isNameColumn(\SimpleXMLElement $element): bool
    {
        return (string) $element['group'] === 'column' && str_starts_with((string) $element['name'], 'column_name_')
            && !($element->xpath('./*[not(self::arguments)]') ?: []);
    }

    /**
     * True for a template-less block that only supplies data: a transactions grid column or a totals initialiser.
     *
     * @param \SimpleXMLElement $element
     * @param string $class
     * @return bool
     */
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

    /**
     * The page's toolbar buttons as actions, or null when one of them does something a native action cannot.
     *
     * Each has the button's key (its id without "_button", or a toolbar button's layout name), so a page can tell
     * them apart (an icon per action).
     *
     * @param Container $view
     * @param LayoutInterface $layout
     * @param string[] $legacyActions Button keys the page leaves out.
     * @param array<string,string[]> $urls The URLs each button key may open.
     * @param array<string,array<string,mixed>> $confirmedActions Actions posted after a confirmation, by key.
     * @param array<string,callable> $controls Builders of a custom action from the button, by key.
     * @return array<int,array<string,mixed>>|null
     */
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
                    $actions[] = $action + ['key' => $key];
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
                    ? $button->getOnclick() === $handler
                        && (array) $button->getDataAttribute() === ($action['handlerData'] ?? [])
                    : !$button->getOnclick() && $button->getDataAttribute() === ['url' => $action['url']]
                        && $button->getId() === $key;
                if (!$valid || $button->getClassName()) {
                    return null;
                }
                unset($action['handler'], $action['handlerData'], $action['messagePattern']);
                $actions[] = $action + ['label' => (string) $button->getLabel(), 'post' => true, 'key' => $key];
                continue;
            }
            $url = null;
            foreach ($urls[$key] ?? [] as $candidate) {
                if (rtrim((string) $button->getOnclick(), ';') === "setLocation('$candidate')") {
                    $url = $candidate;
                    break;
                }
            }
            // A button another module adds with addButton() that only opens a page becomes a link, as below.
            if ($url === null && !isset($urls[$key])) {
                $url = $this->locationOnly($button);
            }
            if ($url === null) {
                return null;
            }
            $actions[] = ['label' => (string) $button->getLabel(), 'url' => $url, 'key' => $key];
        }

        // Other modules add plain buttons to the page toolbar directly (returns, archive, App Builder buttons).
        // One that only opens a page becomes a link; any other behaviour keeps the original page.
        foreach ($layout->getChildBlocks('page.actions.toolbar') as $button) {
            if (!$button instanceof Button) {
                continue;
            }
            $url = $this->locationOnly($button);
            if ($url === null) {
                return null;
            }
            $actions[] = [
                'label' => (string) $button->getLabel(),
                'url' => $url,
                'key' => (string) $button->getNameInLayout(),
            ];
        }

        return $actions;
    }

    /**
     * The address a button opens when its only behaviour is Magento's setLocation('...') with a plain URL.
     *
     * @param DataObject $button
     * @return string|null
     */
    private function locationOnly(DataObject $button): ?string
    {
        if ($button->getDataAttribute() || $button->getDisabled() || $button->getData('url')
            || preg_match("~\\AsetLocation\\('([^'\\\\]+)'\\);?\\z~", (string) $button->getOnclick(), $match) !== 1
        ) {
            return null;
        }

        return $match[1];
    }

    /**
     * True for a block class from a stock module prefix or the additional accepted classes.
     *
     * @param string $class
     * @return bool
     */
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
