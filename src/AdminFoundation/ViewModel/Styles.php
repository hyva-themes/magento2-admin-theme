<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\ViewModel;

use Hyva\AdminFoundation\Model\Style\Aggregate;
use Hyva\AdminFoundation\Model\Style\Registry;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Styles implements ArgumentInterface
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly Repository $assets
    ) {
    }

    /** @return string[] */
    public function getUrls(?string $hostAsset = null): array
    {
        $aggregate = $hostAsset === null ? $this->aggregate->getValidPath() : null;
        if ($aggregate !== null) {
            return [$this->assets->createArbitrary(basename($aggregate), dirname($aggregate))->getUrl()];
        }

        $entries = $this->registry->getEntries();
        $host = ($entries[Registry::HOST] ?? null)?->getAssetIdentifier() ?? Registry::HOST_ASSET;
        unset($entries[Registry::HOST]);
        $fragments = [];
        foreach ($entries as $entry) {
            $fragments[] = $entry->getAssetIdentifier();
        }

        $identifiers = $hostAsset === null ? [$host, ...$fragments] : [...$fragments, $hostAsset];
        return array_map($this->assets->getUrl(...), $identifiers);
    }
}
