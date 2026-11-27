<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Framework\App\Area;

class FilterAdminThemes
{
    public function afterGetOptions(Field $subject, mixed $options): mixed
    {
        if (!is_array($options)) {
            return $options;
        }

        foreach ($options as $key => $option) {
            if (!is_array($option) || !is_string($option['value'] ?? null)) {
                continue;
            }
            $path = Area::AREA_ADMINHTML . '/' . $option['value'];
            if ($path === ResetTheme::PATH) {
                unset($options[$key]);
            } elseif ($path === SelectTheme::SHELL_THEME) {
                $options[$key]['label'] = (string) __('Hyvä Admin');
            }
        }

        return $options;
    }
}
