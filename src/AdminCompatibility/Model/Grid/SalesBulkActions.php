<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Sales\Controller\Adminhtml as Sales;
use Magento\Shipping\Controller\Adminhtml as Shipping;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

class SalesBulkActions extends UiBulkActions
{
    private const MUTATIONS = [
        'cancel' => ['sales/order/massCancel', Sales\Order\MassCancel::ADMIN_RESOURCE],
        'hold_order' => ['sales/order/massHold', Sales\Order\MassHold::ADMIN_RESOURCE],
        'unhold_order' => ['sales/order/massUnhold', Sales\Order\MassUnhold::ADMIN_RESOURCE],
    ];
    private const DOWNLOADS = [
        'sales_order_grid' => [
            'pdfinvoices_order' => ['sales/order/pdfinvoices', Sales\Order\Pdfinvoices::ADMIN_RESOURCE],
            'pdfshipments_order' => ['sales/order/pdfshipments', Sales\Order\Pdfshipments::ADMIN_RESOURCE],
            'pdfcreditmemos_order' => ['sales/order/pdfcreditmemos', Sales\Order\Pdfcreditmemos::ADMIN_RESOURCE],
            'pdfdocs_order' => ['sales/order/pdfdocs', Sales\Order\Pdfdocs::ADMIN_RESOURCE],
            'print_shipping_label' => ['adminhtml/order_shipment/massPrintShippingLabel', Shipping\Order\Shipment\MassPrintShippingLabel::ADMIN_RESOURCE],
        ],
        'sales_order_invoice_grid' => [
            'pdfinvoices_order' => ['sales/invoice/pdfinvoices', Sales\Invoice\Pdfinvoices::ADMIN_RESOURCE],
        ],
        'sales_order_shipment_grid' => [
            'pdfshipments_order' => ['sales/shipment/pdfshipments', Sales\Shipment\Pdfshipments::ADMIN_RESOURCE],
            'print_shipping_label' => ['adminhtml/shipment/massPrintShippingLabel', Shipping\Shipment\MassPrintShippingLabel::ADMIN_RESOURCE],
        ],
        'sales_order_creditmemo_grid' => [
            'pdfcreditmemos_order' => ['sales/creditmemo/pdfcreditmemos', Sales\Creditmemo\Pdfcreditmemos::ADMIN_RESOURCE],
        ],
        'sales_order_view_invoice_grid' => [
            'pdfinvoices_order' => ['sales/invoice/pdfinvoices', Sales\Invoice\Pdfinvoices::ADMIN_RESOURCE],
        ],
        'sales_order_view_shipment_grid' => [
            'pdfshipments_order' => ['sales/shipment/pdfshipments', Sales\Shipment\Pdfshipments::ADMIN_RESOURCE],
        ],
        'sales_order_view_creditmemo_grid' => [
            'pdfcreditmemos_order' => ['sales/creditmemo/pdfcreditmemos', Sales\Creditmemo\Pdfcreditmemos::ADMIN_RESOURCE],
        ],
    ];

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        if (!$component instanceof MassAction || !$this->supports($component, $columns, $id)) {
            return [];
        }

        $downloads = self::DOWNLOADS[$namespace] ?? [];
        $mutations = $namespace === 'sales_order_grid' ? self::MUTATIONS : [];
        $definitions = $mutations + $downloads;
        $scope = $contract['scope'] ?? [];
        $fields = $scope + ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            $definition = $definitions[$name] ?? null;
            if ($definition === null || !empty($config['actionDisable']) || !$this->authorization->isAllowed($definition[1])
                || ($config['url'] ?? null) !== $this->urls->getUrl($definition[0], $scope)
                || ($scope && ($config['pdfAction'] ?? null) !== $definition[0])
                || ($config['component'] ?? null) !== 'uiComponent' || !$this->isText($config['label'] ?? null)
                || array_diff_key($config, array_flip([
                    'type', 'url', 'label', 'confirm', 'actionDisable', 'component', ...($scope ? ['pdfAction'] : []),
                ]))
            ) {
                continue;
            }
            $message = $config['confirm']['message'] ?? match ($name) {
                'cancel' => __('Cancel the selected orders?'),
                'hold_order' => __('Put the selected orders on hold?'),
                'unhold_order' => __('Release the selected orders from hold?'),
                default => __('Download documents for the selected records?'),
            };
            if (!$this->isText($message)) {
                continue;
            }
            $actions[$name] = [
                'url' => $config['url'], 'label' => $config['label'], 'message' => $message,
                'option' => [], 'fields' => $fields, 'download' => isset($downloads[$name]),
            ];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }
}
