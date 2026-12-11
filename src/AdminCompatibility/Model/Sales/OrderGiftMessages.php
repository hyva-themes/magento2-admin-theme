<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Backend\Block\Template;
use Magento\Framework\Phrase;
use Magento\Framework\View\LayoutInterface;
use Magento\GiftMessage\Block\Adminhtml\Sales\Order\View\Form;
use Magento\GiftMessage\Block\Adminhtml\Sales\Order\View\Giftoptions;
use Magento\GiftMessage\Block\Adminhtml\Sales\Order\View\Items;
use Magento\Sales\Block\Adminhtml\Order\View\Giftmessage;
use Magento\Sales\Model\Order;

class OrderGiftMessages
{
    private const WRAPPING_INFO = \Magento\GiftWrapping\Block\Adminhtml\Order\View\Info::class;

    public function __construct(private readonly StockSalesLayout $salesLayout)
    {
    }

    /**
     * The order's own gift options from the Adobe Commerce gift wrapping block: design, gift receipt and printed
     * card, with the prices the block prints. Empty when the order has none.
     */
    public function wrapping(Order $order, LayoutInterface $layout): ?array
    {
        $lines = [];
        foreach ($layout->getChildNames('gift_options') as $name) {
            $block = $layout->getBlock($name);
            if (!$this->salesLayout->isOptionalBlock($block)
                || !in_array($block::class, [self::WRAPPING_INFO, self::WRAPPING_INFO . '\\Interceptor'], true)
            ) {
                continue;
            }
            if ((int) $block->getOrder()?->getId() !== (int) $order->getId()) {
                return null;
            }
            if (!$block->canDisplayGiftWrapping()) {
                continue;
            }
            $design = $block->getOrderInfo();
            if ($design->getDesign()) {
                $lines[] = ['label' => (string) __('Gift Wrapping Design'), 'value' => (string) $design->getDesign()];
                array_push($lines, ...$this->prices($design->getData(), __('Price'), __('Price Excl. Tax'), __('Price Incl. Tax')));
            }
            if ($block->getGiftReceipt()) {
                $lines[] = ['label' => (string) __('Send Gift Receipt'), 'value' => (string) __('Yes')];
            }
            if ($block->getPrintedCard()) {
                $lines[] = ['label' => (string) __('Add Printed Card'), 'value' => (string) __('Yes')];
                array_push($lines, ...$this->prices(
                    $block->getCardInfo()->getData(),
                    __('Printed Card Price'),
                    __('Printed Card Price Excl. Tax'),
                    __('Printed Card Price Incl. Tax')
                ));
            }
        }
        return $lines;
    }

    private function prices(array $data, Phrase $price, Phrase $excl, Phrase $incl): array
    {
        $lines = [];
        foreach (['price' => $price, 'price_excl_tax' => $excl, 'price_incl_tax' => $incl] as $key => $label) {
            if (isset($data[$key])) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's rendered prices for plain text.
                $text = trim(html_entity_decode(strip_tags((string) $data[$key]), ENT_QUOTES | ENT_HTML5));
                $lines[] = ['label' => (string) $label, 'value' => (string) preg_replace('/\\s+/u', ' ', $text)];
            }
        }
        return $lines;
    }

    public function prepare(Order $order, LayoutInterface $layout): ?array
    {
        $options = $layout->getBlock('gift_options');
        $whole = $layout->getBlock('order_giftmessage');
        if (!$this->stock($options, Template::class, 'Magento_Sales::order/giftoptions.phtml')
            || !$this->stock($whole, Giftmessage::class, 'Magento_Sales::order/view/giftmessage.phtml')
            || $this->children($layout, 'gift_options') !== ['order_giftmessage']
        ) {
            return null;
        }

        $gifts = [];
        $whole->setEntity($order);
        if ($whole->canDisplayGiftmessage()) {
            $gifts[] = $this->fields($whole, 'order', (int) $order->getId(), (int) $order->getGiftMessageId(), __('Entire order'));
        }

        $items = array_filter($order->getAllItems(), static fn (Order\Item $item): bool => (bool) $item->getGiftMessageId());
        if (!$items) {
            return $gifts;
        }

        $link = $layout->getBlock('gift_options_link');
        $form = $layout->getBlock('gift_options_form');
        $itemForm = $layout->getBlock('gift_options_item_data');
        if (!$this->stock($form, Form::class, 'Magento_GiftMessage::giftoptionsform.phtml')
            || !$form->canDisplayGiftmessageForm()
            || !$this->stock($link, Giftoptions::class, 'Magento_GiftMessage::sales/order/view/giftoptions.phtml')
            || !$this->stock($itemForm, Items::class, 'Magento_GiftMessage::sales/order/view/items.phtml')
            || $this->children($layout, 'gift_options_link') !== ['gift_options_item_data']
            || !$link->getParentBlock()
        ) {
            return null;
        }

        $parent = $link->getParentBlock();
        foreach ($items as $item) {
            if ($item->getParentItemId()) {
                return null;
            }
            $parent->setData('item', $item);
            try {
                if (!$itemForm->canDisplayGiftmessage()) {
                    return null;
                }
                $gifts[] = $this->fields(
                    $itemForm,
                    'order_item',
                    (int) $item->getId(),
                    (int) $item->getGiftMessageId(),
                    __('%1 (%2)', $item->getName(), $item->getSku())
                );
            } finally {
                $parent->unsetData('item');
            }
        }
        return $gifts;
    }

    private function fields(Giftmessage|Items $form, string $type, int $id, int $messageId, Phrase $label): array
    {
        $message = $form->getMessage();
        $body = (string) $message->getMessage();
        return [
            'id' => $id,
            'messageId' => $messageId,
            'type' => $type,
            'label' => $label,
            'url' => $form->getSaveUrl(),
            'sender' => $type === 'order' && $body === '' ? '' : (string) $message->getSender(),
            'recipient' => $type === 'order' && $body === '' ? '' : (string) $message->getRecipient(),
            'message' => $body,
        ];
    }

    /**
     * Child names without the optional feature blocks the order does not use (gift wrapping).
     */
    private function children(LayoutInterface $layout, string $parent): array
    {
        return array_values(array_filter(
            $layout->getChildNames($parent),
            fn (string $name): bool => !$this->salesLayout->isOptionalBlock($layout->getBlock($name))
        ));
    }

    private function stock(mixed $block, string $class, string $template): bool
    {
        return is_object($block) && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === $template;
    }
}
