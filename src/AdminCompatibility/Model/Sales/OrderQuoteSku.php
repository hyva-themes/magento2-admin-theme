<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\InputException;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\LayoutInterface;

/**
 * Adobe Commerce "Add Products By SKU" on the order draft. Magento_AdvancedCheckout puts the SKU form and the
 * failed SKU grid in the order data area. The native products step offers the SKU rows and posts Magento's own
 * add_by_sku[sku][qty] fields to the signed quote action, where the AdvancedCheckout observer adds them. SKUs that
 * Magento could not add are listed in its error grid, which only the original page renders, so the products step
 * falls back while the draft has any.
 */
class OrderQuoteSku
{
    public const OPERATION = 'add_by_sku';
    public const FIELD = 'add_by_sku';
    public const ROWS = 'sku_rows';
    public const MAX_ROWS = 50;
    private const MAX_LENGTH = 64;
    private const AREA = 'additional_area';
    private const FORM = 'additional_area.sku_add';
    private const ERRORS = 'errors';
    private const AREA_CLASS = 'Magento\\AdvancedCheckout\\Block\\Adminhtml\\Sales\\Order\\Create\\Sku';
    private const FORM_CLASS = 'Magento\\AdvancedCheckout\\Block\\Adminhtml\\Sales\\Order\\Create\\Sku\\Add';
    private const ERRORS_CLASS = 'Magento\\AdvancedCheckout\\Block\\Adminhtml\\Sales\\Order\\Create\\Sku\\Errors';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly DesignInterface $design,
        private readonly FallbackDiagnostics $diagnostics
    ) {
    }

    /**
     * An empty array when the order data area has no SKU form, the form labels when it has the stock one, and null
     * when the area holds anything else or Magento has SKUs it could not add.
     */
    public function prepare(ThemeInterface $theme): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_sku']);
        $update->load(['admin-1column', 'default', 'sales_order_create_load_block_data']);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        return $this->inspect($layout);
    }

    public function inspect(LayoutInterface $layout): ?array
    {
        $area = $layout->getBlock(self::AREA);
        $errors = $layout->getBlock(self::ERRORS);
        if (!$area && !$errors) {
            return [];
        }

        $form = $layout->getBlock(self::FORM);
        if (!$this->stock($area, self::AREA_CLASS, 'Magento_Sales::order/create/abstract.phtml')
            || $layout->getChildNames(self::AREA) !== [self::FORM]
            || !$this->stock($form, self::FORM_CLASS, 'sku/add.phtml')
            // The form's own row buttons, which the native rows replace.
            || array_diff($layout->getChildNames(self::FORM), [self::FORM . '.addButton', self::FORM . '.deleteButton'])
            || !$this->stock($errors, self::ERRORS_CLASS, 'sku/errors.phtml')
            // Magento's failed SKU grid: it lists the failed items, and any failed item keeps the original page.
            || $layout->getChildNames(self::ERRORS) !== ['sku_error_grid']
        ) {
            return null;
        }
        if ($errors->getFailedItems()) {
            $this->diagnostics->record('order-sku-failed-items');
            return null;
        }

        return ['title' => (string) $area->getHeaderText(), 'maxRows' => self::MAX_ROWS, 'maxLength' => self::MAX_LENGTH];
    }

    public function prepareMutation(Http $request): ?array
    {
        $raw = $this->context->checkedPost($request);
        if (!$raw || array_diff(array_keys($raw), [OrderQuoteProducts::TOKEN, 'form_key', 'operation', self::ROWS])
            || ($raw['operation'] ?? null) !== self::OPERATION || $request->getFiles()->toArray()
            || !is_array($raw[self::ROWS] ?? null) || !$this->context->getQuote(false)
            || !$this->prepare($this->design->getDesignTheme())
        ) {
            return null;
        }

        $rows = $raw[self::ROWS];
        if (count($rows) > self::MAX_ROWS) {
            throw new InputException(__('Add up to %1 SKUs at a time.', self::MAX_ROWS));
        }
        $add = [];
        foreach ($rows as $row) {
            if (!is_array($row) || array_diff(array_keys($row), ['sku', 'qty'])
                || !is_string($row['sku'] ?? null) || !is_string($row['qty'] ?? null)
            ) {
                return null;
            }
            $sku = trim($row['sku']);
            $qty = trim($row['qty']);
            if ($sku === '' && $qty === '') {
                continue;
            }
            if ($sku === '' || strlen($sku) > self::MAX_LENGTH || !mb_check_encoding($sku, 'UTF-8') || str_contains($sku, "\0")) {
                throw new InputException(__('Enter a valid SKU.'));
            }
            if (!is_numeric($qty) || (float) $qty <= 0) {
                throw new InputException(__('Enter a quantity greater than 0 for SKU %1.', $sku));
            }
            // Magento's own form adds the quantities of repeated SKUs together.
            $add[$sku]['qty'] = (string) ((float) ($add[$sku]['qty'] ?? 0) + (float) $qty);
        }
        if (!$add) {
            throw new InputException(__('Enter at least one SKU.'));
        }

        return ['form_key' => $raw['form_key'], self::FIELD => $add];
    }

    private function stock(mixed $block, string $class, string $template): bool
    {
        return $block instanceof AbstractBlock && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === $template;
    }
}
