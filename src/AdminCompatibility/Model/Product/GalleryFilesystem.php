<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\DriverPool;

class GalleryFilesystem extends Filesystem
{
    public function __construct(
        \Magento\Framework\Filesystem\DirectoryList $directoryList,
        ReadFactory $readFactory,
        WriteFactory $writeFactory,
        private readonly Filesystem $stock
    ) {
        parent::__construct($directoryList, $readFactory, $writeFactory);
    }

    public function getDirectoryWrite($directoryCode, $driverCode = DriverPool::FILE)
    {
        $directory = $this->stock->getDirectoryWrite($directoryCode, $driverCode);
        if ($directoryCode === DirectoryList::MEDIA && $driverCode === DriverPool::FILE && GalleryRemoval::isLocal($directory)) {
            return parent::getDirectoryWrite($directoryCode, $driverCode);
        }
        return $directory;
    }
}
