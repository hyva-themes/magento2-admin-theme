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
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;

/**
 * The gift options other modules add to the order draft (Adobe Commerce gift wrapping): a wrapping design, gift
 * receipt and printed card for the order, and a wrapping design per item. They post Magento's own
 * `giftwrapping[quote|quote_item][id][...]` fields.
 */
class OrderQuoteGiftWrapping
{
    public const OPERATION = 'gift_wrapping';
    private const ORDER_FIELDS = ['design', 'allow_gift_receipt', 'add_printed_card'];

    /**
     * @param array<string, array{area: string, class: string, template: string, role: string, children?: array}> $blocks
     *        Gift option blocks in the order data layout, by layout name. `role` says what the review reads from
     *        it: `order` (the order options), `items` (the item designs) or `display` (rows and tooltips the review
     *        shows from the same data). `children` lists the stock children a block may have, by layout name.
     */
    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuotePayment $payment,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $blocks = []
    ) {
    }

    /**
     * Layout names of the declared blocks in a gift area.
     */
    public function names(string $area): array
    {
        return array_keys(array_filter($this->blocks, static fn (array $block): bool => $block['area'] === $area));
    }

    /**
     * The order data layout the gift areas live in.
     */
    public function layout(ThemeInterface $theme, string $cacheSuffix): LegacyLayout
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => $cacheSuffix]);
        $update->load(['admin-1column', 'default', 'sales_order_create_load_block_data']);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        return $layout;
    }

    /**
     * Returns the gift wrapping controls Magento offers for the quote, [] when it offers none, or null when a
     * declared block is not the stock one.
     */
    public function prepare(LayoutInterface $layout, Quote $quote): ?array
    {
        $roles = [];
        foreach ($this->blocks as $name => $definition) {
            $block = $layout->getBlock($name);
            if (!$block) {
                continue;
            }
            $children = $definition['children'] ?? [];
            $valid = $this->stock($block, $definition) && $layout->getChildNames($name) === array_keys($children);
            foreach ($children as $child => $childDefinition) {
                $valid = $valid && $this->stock($layout->getBlock($child), $childDefinition);
            }
            if (!$valid) {
                $this->diagnostics->record('order-gift-block-unsupported', ['block' => (string) $name]);
                return null;
            }
            $roles[$definition['role']] = $block;
        }

        $wrapping = [];
        $info = $roles['order'] ?? null;
        if ($info && !$quote->isVirtual() && $info->canDisplayGiftWrappingForOrder()) {
            $prefix = 'giftwrapping[quote][' . (int) $quote->getId() . ']';
            $order = ['prefix' => $prefix, 'designs' => null, 'receipt' => null, 'card' => null];
            if ($info->isGiftWrappingForEntireOrder()) {
                $order['designs'] = $this->designs($info, (string) $info->getWrappingDesignValue());
                if ($order['designs'] === null) {
                    return null;
                }
            }
            if ($info->getAllowGiftReceipt()) {
                $order['receipt'] = (bool) $info->getWrappingGiftReceiptValue();
            }
            if ($info->getAllowPrintedCard()) {
                $order['card'] = [
                    'checked' => (bool) $info->getWrappingPrintedCardValue(),
                    'price' => $this->price($info->getCardInfo()->getData()),
                ];
            }
            $wrapping['order'] = $order;
        }

        $items = $roles['items'] ?? null;
        if ($items && $items->canDisplayGiftWrappingForItems()) {
            $prices = $items->getItemsInfo()->getData();
            foreach ($quote->getAllItems() as $item) {
                if ($item->getParentItem() || !$items->getDisplayGiftWrappingForItem($item)) {
                    continue;
                }
                $designs = $this->designs($items, (string) (int) $item->getGwId(), $prices[$item->getId()] ?? []);
                if ($designs === null) {
                    return null;
                }
                $wrapping['items'][(int) $item->getId()] = [
                    'label' => (string) $item->getName(),
                    'name' => 'giftwrapping[quote_item][' . (int) $item->getId() . '][design]',
                    'designs' => $designs,
                ];
            }
        }

        return $wrapping;
    }

    /**
     * The fields the original order form posts with the order: the saved order options.
     */
    public function submission(array $wrapping): array
    {
        $order = $wrapping['order'] ?? null;
        if (!$order) {
            return [];
        }
        $fields = [];
        if ($order['designs'] !== null) {
            $fields['design'] = $order['designs']['value'];
        }
        if ($order['receipt']) {
            $fields['allow_gift_receipt'] = '1';
        }
        if ($order['card']['checked'] ?? false) {
            $fields['add_printed_card'] = '1';
        }
        return $this->nest($order['prefix'], $fields);
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        $posted = $raw['giftwrapping'] ?? null;
        if (!$raw || ($raw['operation'] ?? null) !== self::OPERATION
            || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', 'giftwrapping'])
            || !is_array($posted) || count($posted) !== 1 || !($quote = $this->payment->getQuote())
        ) {
            return null;
        }
        $wrapping = $this->prepare($this->layout($this->design->getDesignTheme(), OrderReviewPage::HANDLE . '_gifts'), $quote);
        $type = (string) key($posted);
        $entities = reset($posted);
        if (!$wrapping || !is_array($entities) || count($entities) !== 1) {
            return null;
        }
        $id = (int) key($entities);
        $fields = reset($entities);
        if (!is_array($fields)) {
            return null;
        }

        if ($type === 'quote' && isset($wrapping['order']) && $id === (int) $quote->getId()) {
            $order = $wrapping['order'];
            $allowed = array_keys(array_filter([
                'design' => $order['designs'] !== null,
                'allow_gift_receipt' => $order['receipt'] !== null,
                'add_printed_card' => $order['card'] !== null,
            ]));
            if (array_diff(array_keys($fields), $allowed) || array_diff(array_keys($fields), self::ORDER_FIELDS)
                || ($order['designs'] !== null && !array_key_exists('design', $fields))
            ) {
                return null;
            }
            foreach ($fields as $name => $value) {
                if ($name === 'design' ? !$this->offers($order['designs'], $value) : $value !== '1') {
                    throw new InputException(__('Select an available gift wrapping design.'));
                }
            }
        } elseif ($type === 'quote_item' && isset($wrapping['items'][$id])) {
            if (array_keys($fields) !== ['design']) {
                return null;
            }
            if (!$this->offers($wrapping['items'][$id]['designs'], $fields['design'])) {
                throw new InputException(__('Select an available gift wrapping design.'));
            }
        } else {
            return null;
        }

        return ['form_key' => $raw['form_key'], 'giftwrapping' => [$type => [$id => $fields]]];
    }

    private function designs(mixed $block, string $value, array $itemPrices = []): ?array
    {
        $info = $block->getDesignsInfo()->getData();
        $options = [];
        foreach ($block->getDesignCollection()->toOptionArray() as $option) {
            $id = (string) $option['value'];
            if ($id !== '' && !isset($info[$id])) {
                return null;
            }
            $options[] = [
                'value' => $id,
                'label' => (string) $option['label'],
                // A product's own wrapping price replaces the design price, as on the original page.
                'price' => $id === '' ? '' : $this->price(array_intersect_key(
                    $itemPrices,
                    array_flip(['price', 'price_incl_tax', 'price_excl_tax'])
                ) ?: $info[$id]),
            ];
        }
        $value = $value === '0' ? '' : $value;
        return ['value' => in_array($value, array_column($options, 'value'), true) ? $value : '', 'options' => $options];
    }

    private function price(array $prices): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's formatted prices for plain text.
        $text = static fn (string $key): string => html_entity_decode((string) ($prices[$key] ?? ''), ENT_QUOTES | ENT_HTML5);
        if (isset($prices['price_excl_tax'], $prices['price_incl_tax'])) {
            return (string) __('%1 excl. tax, %2 incl. tax', $text('price_excl_tax'), $text('price_incl_tax'));
        }
        return $text('price');
    }

    private function offers(array $designs, mixed $value): bool
    {
        return is_string($value) && in_array($value, array_column($designs['options'], 'value'), true);
    }

    private function nest(string $prefix, array $fields): array
    {
        preg_match('/\Agiftwrapping\[quote\]\[(\d+)\]\z/', $prefix, $match);
        return $fields ? ['giftwrapping' => ['quote' => [(int) $match[1] => $fields]]] : [];
    }

    private function stock(mixed $block, array $definition): bool
    {
        $class = (string) ($definition['class'] ?? '');
        return is_object($block) && $class !== '' && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === (string) ($definition['template'] ?? '');
    }
}
