<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Inventory\UiFormFields;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\InventoryShippingAdminUi\Controller\Adminhtml\SourceSelection\Index;
use Magento\InventoryShippingAdminUi\Model\IsOrderSourceManageable;
use Magento\InventoryShippingAdminUi\Model\IsWebsiteInMultiSourceMode;
use Magento\InventoryShippingAdminUi\Ui\Component\Control\SourceSelection\AlgorithmSelectionButton;
use Magento\InventoryShippingAdminUi\Ui\Component\Control\SourceSelection\BackButton;
use Magento\InventoryShippingAdminUi\Ui\DataProvider\SourceSelectionDataProvider;
use Magento\InventorySourceSelectionApi\Api\GetDefaultSourceSelectionAlgorithmCodeInterface;
use Magento\InventorySourceSelectionApi\Api\GetSourceSelectionAlgorithmListInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

class ShipmentSourcePage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    public const ROUTE = 'inventoryshipping/SourceSelection/index';
    private const ACTION = 'inventoryshipping_sourceselection_index';
    private const FORM = 'inventory_shipping_source_selection_form';
    private const SCHEMA = [
        self::FORM . '_data_source' => [],
        'source_selection' => ['sourceCode' => []],
        'items_ordered' => ['items' => ['record' => [
            'product' => [],
            'sku' => [],
            'qtyToShip' => [],
            'sources' => ['record' => ['sourceName' => [], 'qtyAvailable' => [], 'qtyToDeduct' => []]],
        ]]],
    ];

    private ?array $prepared = null;

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly UiFormFields $forms,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly OrderRepositoryInterface $orders,
        private readonly IsWebsiteInMultiSourceMode $multiSource,
        private readonly IsOrderSourceManageable $sourceManageable,
        private readonly GetSourceSelectionAlgorithmListInterface $algorithms,
        private readonly GetDefaultSourceSelectionAlgorithmCodeInterface $defaultAlgorithm,
        private readonly OrderDetails $details,
        private readonly LoggerInterface $logger,
        private readonly BundleShipmentSourceSelection $bundleSources,
        private readonly DocumentFormDraft $drafts
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $id = $request->getParam('order_id');
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || strtolower($request->getFullActionName()) !== self::ACTION || !$this->authorization->isAllowed(Index::ADMIN_RESOURCE)
            || (!is_int($id) && !is_string($id)) || !ctype_digit((string) $id) || (int) $id < 1
        ) {
            return false;
        }

        try {
            $this->prepared ??= $this->prepare((int) $id, $theme);
            if ($this->prepared !== null) {
                $this->prepared['retry'] = $this->drafts->forRequest($request, 'shipment')['token'] ?? '';
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate shipment source selection.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepare(int $id, ThemeInterface $theme): ?array
    {
        $order = $this->orders->get($id);
        if (!$order instanceof Order || !$order->canShip()
            || !$this->details->supports($order, [...StockSalesItem::GROUPED_AND_DOWNLOADABLE, 'bundle'])
            || !$this->multiSource->execute((int) $order->getStore()->getWebsiteId())
            || !$this->sourceManageable->execute($order)
        ) {
            return null;
        }
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_shipment_source']);
        $update->load([self::ACTION]);
        if (!$this->salesLayout->supports($update->asSimplexml(), [self::FORM])) {
            return null;
        }

        $form = $this->forms->create(self::FORM);
        $provider = $form?->getContext()->getDataProvider();
        $buttons = $this->forms->config(self::FORM)['arguments']['data']['buttons'] ?? [];
        if (!$provider instanceof SourceSelectionDataProvider || !$this->matches($form, self::SCHEMA)
            || ($buttons['back'] ?? null) !== BackButton::class
            || ($buttons['source_selection_algorithms'] ?? null) !== AlgorithmSelectionButton::class
            || array_diff(array_keys($buttons), ['back', 'save', 'source_selection_algorithms'])
        ) {
            return null;
        }
        $config = $provider->getConfigData();
        $data = $form->getDataSourceData()['data'] ?? [];
        if (array_diff(array_keys($data), ['items', 'websiteId', 'order_id', 'sourceCodes'])
            || (int) ($data['order_id'] ?? 0) !== $id || empty($data['items'])
            || empty($config['submit_url']) || empty($config['validate_url'])
        ) {
            return null;
        }

        $bundleAware = $this->bundleSources->hasTogetherBundles($order);
        if ($bundleAware) {
            $data = $this->bundleSources->project($order, $data);
            if ($data === null) {
                return null;
            }
        }

        $options = [];
        if ($this->authorization->isAllowed('Magento_InventoryApi::ship_source_selection')
            && (!$bundleAware || array_filter($data['items'], static fn (array $item): bool =>
                !isset($item['components']) || (bool) $item['components']))
        ) {
            foreach ($this->algorithms->execute() as $algorithm) {
                $options[$algorithm->getCode()] = ['label' => $algorithm->getTitle(), 'description' => $algorithm->getDescription()];
            }
        }
        $seen = [];
        foreach ($data['items'] as &$item) {
            $itemId = (int) ($item['orderItemId'] ?? 0);
            $orderItem = $order->getItemById($itemId);
            if (!$orderItem || isset($seen[$itemId]) || !is_array($item['sources'] ?? null)) {
                return null;
            }
            $seen[$itemId] = true;
            $item['decimal'] = (bool) $orderItem->getIsQtyDecimal();
            $item['product'] = $this->details->text(preg_replace('/<dd>/i', ' · ', $item['product']));
        }
        unset($item);

        return [
            'order' => (string) $order->getIncrementId(),
            'action' => $config['submit_url'],
            'validate' => $config['validate_url'],
            'bundleAware' => $bundleAware,
            'recommend' => $options ? $form->getData('config/sourceSelectionUrl') : '',
            'algorithms' => $options,
            'defaultAlgorithm' => $options ? $this->defaultAlgorithm->execute() : '',
            'back' => $this->authorization->isAllowed(View::ADMIN_RESOURCE)
                ? $this->urls->getUrl('sales/order/view', ['order_id' => $id]) : '',
            'data' => $data,
        ];
    }

    private function matches(UiComponentInterface $component, array $expected): bool
    {
        $children = $component->getChildComponents();
        if (array_diff_key($children, $expected) || array_diff_key($expected, $children)) {
            return false;
        }
        foreach ($expected as $name => $spec) {
            if (!$this->matches($children[$name], $spec)) {
                return false;
            }
        }

        return true;
    }
}
