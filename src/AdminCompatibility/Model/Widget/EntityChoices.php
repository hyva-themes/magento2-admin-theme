<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Block\Adminhtml\Category\Widget\Chooser as CategoryChooser;
use Magento\Catalog\Block\Adminhtml\Product\Widget\Chooser as ProductChooser;
use Magento\Cms\Block\Adminhtml\Block\Widget\Chooser as BlockChooser;
use Magento\Cms\Block\Adminhtml\Page\Widget\Chooser as PageChooser;

class EntityChoices
{
    public const REQUEST_PARAM = 'hyva_admin_widget_chooser';

    private const CHOOSERS = [
        'block' => BlockChooser::class,
        'page' => PageChooser::class,
        'product' => ProductChooser::class,
        'category' => CategoryChooser::class,
    ];

    public function __construct(
        private readonly CmsWidgetChoices $cms,
        private readonly CatalogWidgetChoices $catalog,
        private readonly UrlInterface $urls,
        private readonly array $additionalChoosers = []
    ) {
    }

    public function kind(array $parameter): ?string
    {
        $helper = $parameter['helper_block'] ?? [];
        if (!is_array($helper) || !is_array($helper['data'] ?? null)) {
            return null;
        }
        $kind = array_search($helper['type'] ?? '', self::CHOOSERS + $this->additionalChoosers, true);
        $data = $helper['data'];
        if ($kind === false || ($parameter['type'] ?? '') !== 'label' || empty($parameter['visible'])
            || array_diff_key($helper, ['type' => true, 'data' => true]) || array_diff_key($data, ['button' => true])
            || !is_array($data['button'] ?? null) || !is_string($data['button']['open'] ?? null)
            || array_diff_key($data['button'], ['open' => true])
        ) {
            return null;
        }

        return $kind;
    }

    public function prepare(string $kind, string $value): ?array
    {
        $catalog = in_array($kind, ['product', 'category'], true);
        $selection = ($catalog ? $this->catalog : $this->cms)->selected($kind, $value);
        if ($selection === null) {
            return null;
        }
        $route = ($catalog ? 'catalog/' : 'cms/') . $kind . '_widget/chooser';
        $params = [self::REQUEST_PARAM => '1'];
        $data = [
            'url' => $this->urls->getUrl($route, $params),
            'selection' => $selection,
            'method' => $catalog ? 'post' : 'get',
            'titleLabel' => match ($kind) {
                'product' => __('Product Name'), 'category' => __('Category Name'), default => __('Title'),
            },
            'identifierLabel' => match ($kind) {
                'product' => __('SKU'), 'category' => null, default => __('Identifier'),
            },
            'statusFilter' => !$catalog,
            // Categories open the shared category selector (widget-entity.js); the field's own dialog is its fallback.
            'categorySelector' => $kind === 'category',
        ];
        if ($kind === 'product') {
            $data['categoryFilter'] = [
                'url' => $this->urls->getUrl($route, $params + ['category_choices' => '1']),
                'selection' => [],
                'method' => 'post',
                'titleLabel' => __('Category Name'),
                'identifierLabel' => null,
                'statusFilter' => false,
                'id' => 'hyva-admin-widget-category-filter',
                'label' => __('Category Filter'),
                'openLabel' => __('Select Category'),
                'noneLabel' => __('All Categories'),
                'filterName' => 'category',
                'notice' => '',
                'required' => false,
                'disabled' => false,
                // The shared product selector shows these as its category filter; null keeps the chooser dialog.
                'options' => $this->catalog->categoryOptions(),
            ];
        }

        return $data;
    }
}
