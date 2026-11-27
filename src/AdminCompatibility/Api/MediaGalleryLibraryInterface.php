<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Api;

use Magento\Framework\View\Element\Block\ArgumentInterface;

interface MediaGalleryLibraryInterface extends ArgumentInterface
{
    public function getSettingsConfig(): array;

    public function getFolderSettingsConfig(): array;

    public function getReplaceConfig(): array;

    public function getLibraryConfig(): array;
}
