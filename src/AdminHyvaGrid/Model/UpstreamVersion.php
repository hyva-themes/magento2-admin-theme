<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Model;

use Composer\InstalledVersions;
use Magento\Framework\Module\Manager;

class UpstreamVersion
{
    private const PACKAGE = 'hyva-themes/module-magento2-admin';

    public function __construct(private readonly Manager $modules)
    {
    }

    /** Null means the Magento module is absent or disabled. Zero means an unversioned installation. */
    public function major(): ?int
    {
        if (!$this->modules->isEnabled('Hyva_Admin')) {
            return null;
        }
        $version = InstalledVersions::isInstalled(self::PACKAGE) ? InstalledVersions::getVersion(self::PACKAGE) : '';
        return (int) $version;
    }
}
