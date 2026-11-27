<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\Filesystem\Driver\File;

class GalleryMediaDriver extends File
{
    public function __construct(private readonly GalleryRemoval $removals)
    {
        parent::__construct();
    }

    public function deleteFile($path)
    {
        if ($this->removals->defer($path)) {
            return true;
        }
        return parent::deleteFile($path);
    }
}
