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
use Magento\Framework\Serialize\Serializer\Json;

class JsonRows extends Rows
{
    public function __construct(private readonly Json $serializer)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (is_string($field['value']) && $field['value'] !== '') {
            try {
                $rows = $this->serializer->unserialize($field['value']);
            } catch (\InvalidArgumentException) {
                return null;
            }
            if (!is_array($rows)) {
                return null;
            }
            $field['value'] = $rows;
        }

        return parent::translate($element, $form, $field);
    }
}
