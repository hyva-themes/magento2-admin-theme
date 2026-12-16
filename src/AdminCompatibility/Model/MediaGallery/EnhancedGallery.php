<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\MediaContentApi\Model\Config;
use Magento\MediaGalleryApi\Api\IsPathExcludedInterface;
use Magento\MediaGalleryUi\Model\Directories\GetDirectoryTree;

class EnhancedGallery
{
    private ?bool $available = null;

    public function __construct(
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available ??= $this->modules->isEnabled('Magento_MediaGalleryUi')
            && class_exists(Config::class) && class_exists(GetDirectoryTree::class)
            && interface_exists(IsPathExcludedInterface::class);
    }

    public function isEnabled(): bool
    {
        return $this->isAvailable() && $this->objects->get(Config::class)->isEnabled();
    }

    public function directories(?string $path): array
    {
        return $this->isAvailable() ? $this->objects->get(GetDirectoryTree::class)->execute($path, false) : [];
    }

    public function isExcluded(string $path): bool
    {
        return !$this->isAvailable() || $this->objects->get(IsPathExcludedInterface::class)->execute($path);
    }
}
