<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\ViewModel\Icons;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\TemplateEngine\Php;

class AdminTemplateIcons
{
    public function __construct(private readonly Icons $icons)
    {
    }

    public function beforeRender(Php $subject, BlockInterface $block, $fileName, array $dictionary = []): array
    {
        return [$block, $fileName, $dictionary + ['hyvaAdminIcons' => $this->icons]];
    }
}
