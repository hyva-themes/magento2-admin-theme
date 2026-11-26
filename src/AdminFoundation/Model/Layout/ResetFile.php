<?php
declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\View\File;

final class ResetFile extends File
{
    public function __construct(string $filename, File $source)
    {
        parent::__construct($filename, $source->module, $source->theme, $source->isBase);
    }
}
