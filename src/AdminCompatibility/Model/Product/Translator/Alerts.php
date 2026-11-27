<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product\Translator;

use Hyva\AdminCompatibility\Model\Product\SectionTranslatorInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Ui\Component\Form\Fieldset;

class Alerts implements SectionTranslatorInterface
{
    public const GRID = 'hyva_admin_product_alerts';

    private const LISTINGS = [
        'stock' => ['route' => 'catalog/product/alertsStockGrid', 'id' => 'alertStock'],
        'price' => ['route' => 'catalog/product/alertsPriceGrid', 'id' => 'alertPrice'],
    ];

    public function __construct(
        private readonly UrlInterface $url,
        private readonly Manager $modules,
        private readonly ScopeConfigInterface $config
    ) {
    }

    public function enabled(int $store): bool
    {
        return $this->modules->isEnabled('Magento_ProductAlert')
            && ($this->config->isSetFlag('catalog/productalert/allow_stock', ScopeInterface::SCOPE_STORE, $store)
                || $this->config->isSetFlag('catalog/productalert/allow_price', ScopeInterface::SCOPE_STORE, $store));
    }

    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array
    {
        if (!$section instanceof Fieldset || $section->getData('config/dataScope') !== 'data'
            || array_keys($section->getChildComponents()) !== array_keys(self::LISTINGS)
        ) {
            return null;
        }
        $store = (int) $product->getStoreId();
        if (!$product->getId() || !$this->enabled($store)) {
            return ['omit' => true];
        }

        $listings = [];
        foreach (self::LISTINGS as $name => $spec) {
            $child = $section->getComponent($name);
            $childConfig = (array) $child->getData('config');
            if (!($childConfig['visible'] ?? true) || !empty($childConfig['componentDisabled'])) {
                continue;
            }
            if ($child->getChildComponents() || ($childConfig['component'] ?? null) !== 'Magento_Ui/js/form/components/html'
                || !is_string($childConfig['content'] ?? null) || !str_contains($childConfig['content'], 'id="' . $spec['id'] . '"')
            ) {
                return null;
            }
            $listings[] = [
                'title' => (string) ($childConfig['label'] ?? ''),
                'url' => $this->url->getUrl($spec['route'], [
                    'id' => $product->getId(), 'store' => $store, '_query' => [self::GRID => 1],
                ]),
            ];
        }
        return $listings ? [
            'template' => 'Hyva_AdminCompatibility::product/widgets/alerts.phtml',
            'data' => ['listings' => $listings],
        ] : ['omit' => true];
    }
}
