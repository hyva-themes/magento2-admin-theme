<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;

class CategoryRewrites implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'select') {
            return null;
        }

        $field['widget'] = [
            'kind' => 'categoryRewrites',
            'confirm' => (string) __(
                'Turning off automatic generation permanently removes existing category/product URL rewrites. You may need to update URL keys manually to resolve conflicts. Turn it off?'
            ),
        ];

        return $field;
    }
}
