<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Dhl\Block\Adminhtml\Unitofmeasure;
use Magento\Framework\Data\Form\Element\AbstractElement;

class DhlUnits implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof Unitofmeasure || $field['type'] !== 'select') {
            return null;
        }

        $field['widget'] = [
            'kind' => 'dhlUnits',
            'dimensions' => [
                'carriers_dhl_height' => (string) $renderer->getHeight(),
                'carriers_dhl_depth' => (string) $renderer->getDepth(),
                'carriers_dhl_width' => (string) $renderer->getWidth(),
            ],
            'units' => ['K' => (string) $renderer->getCm(), 'L' => (string) $renderer->getInch()],
            'weightNoteId' => 'carriers_dhl_divide_order_weight-help',
            'weightNotes' => [
                'K' => (string) $renderer->getDivideOrderWeightNoteKg(),
                'L' => (string) $renderer->getDivideOrderWeightNoteLbp(),
            ],
        ];
        return $field;
    }
}
