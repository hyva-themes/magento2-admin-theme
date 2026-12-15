<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\View\DesignInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\Sales\Model\AdminOrder\Create;

class OrderQuoteProducts
{
    public const TOKEN = 'hyva_admin_order_quote';

    public function __construct(
        private readonly QuoteSession $session,
        private readonly ProductRepositoryInterface $products,
        private readonly AuthorizationInterface $authorization,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor,
        private readonly UrlInterface $urls,
        private readonly Create $order,
        private readonly OrderQuotePrice $prices,
        private readonly OrderProductConfiguration $configuration,
        private readonly DesignInterface $design,
        private readonly OrderDraftSource $sources,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    public function mode(): string
    {
        return $this->replacementId() ? 'replace' : ($this->session->getReordered() ? 'reorder' : 'new');
    }

    public function replacementId(): int
    {
        return (int) $this->session->getOrderId();
    }

    public function route(string $action = 'index'): string
    {
        return ($this->replacementId() ? 'sales/order_edit/' : 'sales/order_create/') . $action;
    }

    public function url(string $action = 'index', array $params = []): string
    {
        return $this->urls->getUrl($this->route($action), $params);
    }

    public function matchesAction(Http $request, string $action): bool
    {
        return strtolower($request->getFullActionName('/')) === strtolower($this->route($action));
    }

    public function canAccess(): bool
    {
        if ($this->replacementId()) {
            return !$this->session->getReordered() && $this->authorization->isAllowed('Magento_Sales::actions_edit');
        }
        $permission = $this->session->getReordered() ? 'Magento_Sales::reorder' : 'Magento_Sales::create';
        return $this->authorization->isAllowed($permission) && $this->authorization->isAllowed('Magento_Sales::actions');
    }

    public function available(): bool
    {
        return $this->session->getCustomerId() !== null && $this->storeId() > 0 && $this->canAccess();
    }

    public function storeId(): int
    {
        return (int) $this->session->getStoreId();
    }

    public function initializeRules(): void
    {
        $this->order->initRuleData();
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The grid column validates a product without constructing the order editor.
    public static function acceptsProduct(Product $product): bool
    {
        return in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)
            && !$product->getHasOptions() && !$product->canConfigure();
    }

    public function getQuote(bool $initializeRules = true): ?Quote
    {
        if (!$this->available() || ($this->mode() !== 'new' && !$this->sources->get())) {
            return null;
        }

        $quote = $this->order->getQuote();
        $currency = (string) $this->session->getCurrencyId();
        // Magento applies only a currency the store offers; the original page posts "false" when none is chosen.
        if (!in_array($currency, $quote->getStore()->getAvailableCurrencyCodes(true), true)) {
            $currency = '';
        }
        if (!$quote->getId() || $quote->getIsActive()
            || (int) $quote->getStoreId() !== (int) $this->session->getStoreId()
            || (int) $quote->getCustomerId() !== (int) $this->session->getCustomerId()
            || ($currency !== '' && $currency !== (string) $quote->getQuoteCurrencyCode())
        ) {
            return null;
        }
        $unsupported = array_filter($quote->getAllVisibleItems(), fn (Item $item): bool => !$this->acceptsItem($item));
        foreach ($unsupported as $item) {
            $this->diagnostics->record('order-item-unsupported', ['type' => (string) $item->getProductType()]);
        }
        if ($unsupported) {
            return null;
        }

        $this->restoreDraftAccount($quote, $initializeRules);
        return $quote;
    }

    public function token(): string
    {
        return $this->encryptor->hash(implode(':', [
            self::TOKEN, $this->formKey->getFormKey(), $this->session->getQuoteId(), $this->session->getCustomerId(),
            $this->session->getStoreId(), $this->session->getCurrencyId(),
            $this->replacementId(), $this->session->getReordered(),
        ]));
    }

    public function requestContext(Quote $quote): array
    {
        $mode = $this->mode();
        $order = $mode === 'new' ? null : $this->sources->get();
        $source = $order ? $this->sources->metadata($order) : null;

        return [
            'mode' => $mode,
            'source' => $source,
            'cancel' => match ($mode) {
                'replace' => $source['view'] ?? '',
                'reorder' => $this->url('cancel'),
                default => '',
            },
            // Magento's order entry page in the compatibility shell, for what the native steps hand over to it.
            'original' => $this->url('index', ['_query' => [SelectTheme::COMPATIBILITY_PARAM => 1]]),
            'action' => $this->url('loadBlock', [
                'store_id' => (int) $quote->getStoreId(), 'block' => 'message', 'json' => 1, '_query' => ['isAjax' => 'true'],
            ]),
            'token' => $this->token(),
            'formKey' => $this->formKey->getFormKey(),
        ];
    }

    public function checkedPost(Http $request): ?array
    {
        $raw = $request->getPostValue();
        $token = $raw[self::TOKEN] ?? null;
        $storeId = (int) $this->session->getStoreId();
        if (!$request->isPost() || !is_string($raw['form_key'] ?? null) || !is_string($token) || !$this->session->getQuoteId()
            || !$this->matchesAction($request, 'loadBlock') || !$this->available() || !hash_equals($this->token(), $token)
            || array_diff(
                array_keys((array) $request->getUserParams() + (array) $request->getQuery()),
                ['key', 'store_id', 'block', 'json', 'isAjax']
            )
            || (string) $request->getParam('store_id') !== (string) $storeId
            || $request->getParam('block') !== 'message' || $request->getParam('json') !== '1'
        ) {
            return null;
        }

        return $raw;
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->checkedPost($request);
        if (!$raw) {
            return null;
        }
        if (($raw['operation'] ?? null) === 'update_quantities') {
            return !$request->getFiles()->toArray() ? $this->prepareQuantities($raw) : null;
        }

        $submitted = array_diff_key($raw, array_fill_keys([
            self::TOKEN, 'form_key', 'operation', 'item_id', 'qty', 'custom_price', 'use_discount',
        ], true));
        $uploads = $request->getFiles()->toArray();
        $id = $raw['item_id'] ?? null;
        $qty = $raw['qty'] ?? null;
        $operation = $raw['operation'] ?? null;
        $price = $raw['custom_price'] ?? null;
        $discount = $raw['use_discount'] ?? null;
        $changingDiscount = $operation === 'set_discount';
        $configured = in_array($operation, ['configure_add', 'configure_update'], true);
        if (!is_string($id) || !preg_match('/^[1-9][0-9]{0,9}$/D', $id)
            || (in_array($operation, ['add', 'update', 'configure_add', 'configure_update'], true) ? !$this->validQty($qty) : $qty !== null)
            || ($operation !== 'set_price' && $price !== null)
            || ($changingDiscount ? !in_array($discount, ['0', '1'], true) : array_key_exists('use_discount', $raw))
            || (!$configured && ($submitted || $uploads))
            || !($quote = $this->getQuote())
        ) {
            return null;
        }

        $payload = ['form_key' => $raw['form_key'], 'reset_shipping' => '1'];
        if ($operation === 'add') {
            $fields = $this->addProductFields((int) $id, $quote, $qty);
            return $fields === null ? null : $payload + ['item' => [$id => $fields]];
        }
        if ($operation === 'configure_add') {
            $fields = $this->addProductFields((int) $id, $quote, $qty, $submitted, $uploads);
            if ($fields === null) {
                return null;
            }
            // The stock grid's bulk-add filter skips repeat required-file products without scalar choices.
            if ($uploads) {
                return ['add_product' => $id, 'reset_shipping' => '1'] + $fields;
            }
            return $payload + ['item' => [$id => $fields]];
        }
        $item = $quote->getItemById((int) $id);
        if (!$item instanceof Item || !$this->acceptsItem($item)) {
            return null;
        }
        if ($operation === 'remove') {
            return $payload + ['remove_item' => $id, 'from' => 'quote'];
        }
        if ($changingDiscount && !$this->prices->grid($this->design->getDesignTheme())) {
            return null;
        }

        $useDiscount = $changingDiscount ? $discount === '1' : !$item->getNoDiscount();
        $fields = $this->lineFields($item, $qty ?? (float) $item->getQty(), $useDiscount);

        if (in_array($operation, ['set_price', 'clear_price'], true)) {
            $grid = $this->prices->grid($this->design->getDesignTheme());
            if (!$grid || !$grid->canApplyCustomPrice($item)) {
                return null;
            }
            if ($operation === 'set_price') {
                if (!$this->prices->valid($price, $fields['qty'])) {
                    throw new InputException(__('Enter a nonnegative custom price with up to four decimal places.'));
                }
                $fields['custom_price'] = $price;
            }
        } elseif ($changingDiscount || in_array($operation, ['update', 'configure_update'], true)) {
            if ($operation === 'configure_update') {
                $data = $this->configurationPayload((int) $item->getProductId(), $quote, $submitted, $uploads, $item);
                if ($data === null) {
                    return null;
                }
                $fields += ['configured' => '1'] + $data;
            }
            $fields = $this->preserveCustomPrice($item, $fields);
        } else {
            return null;
        }
        return $payload + ['update_items' => '1', 'item' => [$id => $fields]];
    }

    public function quantityFields(Item $item, string $qty): array
    {
        return $this->preserveCustomPrice($item, $this->lineFields($item, $qty, !$item->getNoDiscount()));
    }

    public function addProductFields(int $id, Quote $quote, string $qty, ?array $configuration = null, array $uploads = []): ?array
    {
        if ($configuration !== null) {
            $data = $this->configurationPayload($id, $quote, $configuration, $uploads);
            return $data === null ? null : ['qty' => isset($data['super_group']) ? '1' : $qty] + $data;
        }
        try {
            $product = $this->products->getById($id, false, (int) $quote->getStoreId());
        } catch (NoSuchEntityException) {
            return null;
        }
        return $product instanceof Product && self::acceptsProduct($product)
            && in_array((int) $quote->getStore()->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)
            ? ['qty' => $qty] : null;
    }

    private function prepareQuantities(array $raw): ?array
    {
        $rows = $raw['quantities'] ?? null;
        if (array_diff(array_keys($raw), [self::TOKEN, 'form_key', 'operation', 'count', 'quantities'])
            || !is_array($rows) || !$rows || ($raw['count'] ?? null) !== (string) count($rows)
            || !($quote = $this->getQuote())
        ) {
            return null;
        }

        $items = [];
        foreach ($rows as $id => $fields) {
            if (!preg_match('/^[1-9][0-9]{0,9}$/D', (string) $id) || !is_array($fields)
                || array_diff(array_keys($fields), ['qty', 'previous'])
                || !($item = $quote->getItemById((int) $id)) instanceof Item || !$this->acceptsItem($item)
            ) {
                return null;
            }
            if (!$this->validQty($fields['qty'] ?? null) || !$this->validQty($fields['previous'] ?? null)) {
                throw new InputException(__('Enter positive quantities with up to four decimal places.'));
            }
            if ((float) $fields['previous'] !== (float) $item->getQty()) {
                throw new InputException(__('A quantity changed on the draft. Review the current quantities before trying again.'));
            }
            $items[$id] = $this->quantityFields($item, $fields['qty']);
        }

        return ['form_key' => $raw['form_key'], 'reset_shipping' => '1', 'update_items' => '1', 'item' => $items];
    }

    private function lineFields(Item $item, float|string $qty, bool $useDiscount): array
    {
        $giftMessage = in_array((int) $item->getId(), array_map('intval', (array) $this->session->getAllowQuoteItemsGiftMessage()), true);
        return ['qty' => $qty] + ($useDiscount ? ['use_discount' => '1'] : []) + ($giftMessage ? ['giftmessage' => '1'] : []);
    }

    private function preserveCustomPrice(Item $item, array $fields): array
    {
        if ($item->hasCustomPrice()) {
            $original = (float) ($item->getOriginalCustomPrice() ?? $item->getCustomPrice());
            if (!$this->prices->valid(number_format($original, 4, '.', ''), $fields['qty'])) {
                throw new InputException(__('The quantity and current custom price are too large to save.'));
            }
            $fields['custom_price'] = $original;
        }
        return $fields;
    }

    private function acceptsItem(Item $item): bool
    {
        return $item->getId() && !$item->getParentItemId() && !$item->getOptionByCode('additional_options')
            && $this->configuration->acceptsItem($item);
    }

    private function configurationPayload(
        int $id,
        Quote $quote,
        array $submitted,
        array $uploads,
        ?Item $item = null
    ): ?array {
        $product = $this->configuration->find($id, $quote);
        $configuration = $product ? $this->configuration->prepare(
            $product,
            $quote,
            $this->design->getDesignTheme(),
            $item?->getBuyRequest()
        ) : null;
        return $configuration === null ? null : $this->configuration->payload(
            $configuration,
            $submitted,
            $uploads,
            $item ? (int) $item->getId() : null
        );
    }

    private function restoreDraftAccount(Quote $quote, bool $initializeRules): void
    {
        if (!$quote->getCustomerId() || (int) $quote->getOrigData('customer_id') !== (int) $quote->getCustomerId()) {
            return;
        }
        // The order model reloads the account from the customer profile when opening a draft.
        $group = $quote->getOrigData('customer_group_id');
        $email = $quote->getOrigData('customer_email');
        $customer = $quote->getCustomer();
        if ($group !== null && (int) $group !== (int) $quote->getCustomerGroupId()) {
            $customer->setGroupId((int) $group);
            $quote->setCustomerGroupId((int) $group);
            if ($initializeRules) {
                $this->order->initRuleData();
            }
        }
        if ($email !== null && (string) $email !== (string) $quote->getCustomerEmail()) {
            $customer->setEmail((string) $email);
            $quote->setCustomerEmail((string) $email);
        }
    }

    public function validQty(mixed $qty): bool
    {
        return is_string($qty) && preg_match('/^[0-9]{1,8}(?:\.[0-9]{1,4})?$/D', $qty) && (float) $qty > 0;
    }
}
