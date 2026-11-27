<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Filter;

use Hyva\AdminCompatibility\Model\Grid\ListingFilterAdapterInterface;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\MediaGalleryApi\Api\GetAssetsByIdsInterface;
use Magento\MediaGalleryUi\Controller\Adminhtml\Asset\Search;
use Magento\MediaGalleryUi\Ui\Component\Listing\Filters\Asset;

class AssetFilter implements ListingFilterAdapterInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly GetAssetsByIdsInterface $assets,
        private readonly UrlInterface $urls
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(Search::ADMIN_RESOURCE);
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
        if (!$component instanceof Asset || !in_array($component::class, [Asset::class, Asset::class . '\\Interceptor'], true)
            || $component->getName() !== 'asset_id' || ($config['searchUrl'] ?? null) !== $url
            || !$this->isAllowed()
        ) {
            return null;
        }
        $selected = $this->ids($value);
        $options = array_fill_keys($selected, '');
        foreach ($selected ? $this->assets->execute($selected) : [] as $asset) {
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
