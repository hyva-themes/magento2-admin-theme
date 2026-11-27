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

class PageBuilderEnable implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): array
    {
        if ($field['id'] === 'cms_pagebuilder_enabled') {
            $field['widget'] = [
                'kind' => 'pageBuilderEnabled',
                'confirm' => (string) __(
                    'Are you sure you want to turn off Page Builder? This replaces advanced content tools with a basic text editor and may affect storefront display and content editing.'
                ),
            ];
        }

        return $field;
    }
}
