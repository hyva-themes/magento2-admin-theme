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

class Heading implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): array
    {
        return array_replace($field, ['type' => 'heading', 'canInherit' => false]);
    }
}
