<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Filter;

use Hyva\AdminCompatibility\Model\Grid\ListingFilterAdapterInterface;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\MediaGalleryApi\Api\GetAssetsByIdsInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Asset\Search;
use Magento\MediaGalleryUi\Ui\Component\Listing\Filters\Asset;

/**
 * Every Magento UI listing builds the listing filter adapters, and the Media Gallery modules are often removed with a
 * composer replace, so their asset service is built only for a listing that has the gallery's asset filter.
 */
class AssetFilter implements ListingFilterAdapterInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects,
        private readonly UrlInterface $urls
    ) {
    }

    public function isAllowed(): bool
    {
        // Asked for every listing of the namespaces below, including the product grid, with or without the gallery.
        return class_exists(Search::class) && $this->authorization->isAllowed(Search::ADMIN_RESOURCE);
    }

    public function normalise(mixed $value): ?string
    {
        if (is_array($value)) {
            if (!array_is_list($value) || array_filter($value, static fn (mixed $item): bool =>
                (!is_int($item) && !is_string($item)) || !preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $item))
            ) {
                return null;
            }
            $value = $value ? '[' . implode(',', $value) . ']' : '';
        }
        if ($value === '') {
            return '';
        }
        if (!is_string($value) || !preg_match('/\A\[[1-9][0-9]{0,9}(?:,[1-9][0-9]{0,9}){0,99}\]\z/', $value)) {
            return null;
        }

        return '[' . implode(',', array_unique($this->ids($value))) . ']';
    }

    public function getFilter(UiComponentInterface $component, string $value): ?array
    {
        $config = $component->getData('config');
        $url = $this->urls->getUrl('media_gallery/asset/search');
        if (!StockClass::is($component, Asset::class)
            || $component->getName() !== 'asset_id' || ($config['searchUrl'] ?? null) !== $url
            || !$this->isAllowed()
        ) {
            return null;
        }
        $selected = $this->ids($value);
        $options = array_fill_keys($selected, '');
        foreach ($selected ? $this->objects->get(GetAssetsByIdsInterface::class)->execute($selected) : [] as $asset) {
            $options[$asset->getId()] = $asset->getTitle();
        }

        return [
            'key' => $component->getName(),
            'label' => (string) ($config['label'] ?? __('Asset')),
            'type' => 'remoteSelect',
            'searchUrl' => $url,
            'placeholder' => (string) ($config['filterPlaceholder'] ?? __('Asset Title')),
            'selected' => $selected,
            'options' => array_map(static fn ($id, $label): array => [
                'value' => (string) $id, 'label' => $label ?: (string) $id,
            ], array_keys($options), $options),
        ];
    }

    private function ids(string $value): array
    {
        return $value === '' ? [] : explode(',', substr($value, 1, -1));
    }
}
