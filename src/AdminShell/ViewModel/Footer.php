<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Magento\Framework\App\DistributionMetadataInterface;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Block\ArgumentInterface;

final class Footer implements ArgumentInterface
{
    public function __construct(private readonly ProductMetadataInterface $product)
    {
    }

    public function getDistributionName(): string
    {
        return $this->product instanceof DistributionMetadataInterface
            ? (string) $this->product->getDistributionName()
            : (string) $this->product->getName();
    }

    public function getPlatform(): Phrase
    {
        if ($this->product instanceof DistributionMetadataInterface) {
            return __('%1 %2', $this->product->getDistributionName(), $this->product->getDistributionVersion());
        }

        return __('%1 %2', $this->product->getName(), $this->product->getVersion());
    }
}
