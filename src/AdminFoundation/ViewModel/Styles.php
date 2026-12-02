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
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Styles implements ArgumentInterface, ResetAfterRequestInterface
{
    private string|false|null $aggregatePath = null;

    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly Repository $assets,
        private readonly File $file,
        private readonly DesignInterface $design
    ) {
    }

    public function hasAggregate(): bool
    {
        return $this->getAggregatePath() !== false;
    }

    public function getThemeCode(): string
    {
        return (string) $this->design->getDesignTheme()->getThemePath();
    }

    public function _resetState(): void
    {
        $this->aggregatePath = null;
    }

    /** @return string[] */
    public function getUrls(?string $hostAsset = null, array $additionalAssets = []): array
    {
        $aggregate = $hostAsset === null ? $this->getAggregatePath() : false;
        if ($aggregate !== false) {
            $path = $this->file->getPathInfo($aggregate);
            return [
                $this->assets->createArbitrary($path['basename'], $path['dirname'])->getUrl(),
                ...array_map($this->assets->getUrl(...), array_values($additionalAssets)),
            ];
        }

        $entries = $this->registry->getEntries(false);
        $hostAsset ??= ($entries[Registry::HOST] ?? null)?->getAssetIdentifier() ?? Registry::HOST_ASSET;
        unset($entries[Registry::HOST]);
        $fragments = [];
        foreach ($entries as $entry) {
            if (($identifier = $entry->getAssetIdentifier()) !== null) {
                $fragments[] = $identifier;
            }
        }

        return array_map($this->assets->getUrl(...), [...$fragments, ...array_values($additionalAssets), $hostAsset]);
    }

    private function getAggregatePath(): string|false
    {
        return $this->aggregatePath ??= $this->aggregate->getValidPath($this->getThemeCode()) ?? false;
    }
}
