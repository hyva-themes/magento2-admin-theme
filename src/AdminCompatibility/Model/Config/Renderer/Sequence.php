<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Catalog\Block\Adminhtml\Form\Renderer\Config\DateFieldsOrder;
use Magento\Catalog\Block\Adminhtml\Form\Renderer\Config\YearRange;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Reports\Block\Adminhtml\Config\Form\Field\MtdStart;
use Magento\Reports\Block\Adminhtml\Config\Form\Field\YtdStart;

class Sequence implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        $days = array_combine(range(1, 31), array_map(static fn ($day) => sprintf('%02d', $day), range(1, 31)));
        if ($renderer instanceof MtdStart) {
            $field['options'] = $days;
            return $field;
        }

        $parts = match (true) {
            $renderer instanceof DateFieldsOrder => array_map(
                static fn ($label) => ['label' => $label, 'options' => ['d' => __('Day'), 'm' => __('Month'), 'y' => __('Year')]],
                [__('First'), __('Second'), __('Third')]
            ),
            $renderer instanceof YearRange => [['label' => __('From')], ['label' => __('To')]],
            $renderer instanceof YtdStart => [
                ['label' => __('Month'), 'options' => array_map(static fn ($month) => sprintf('%02d', $month), range(1, 12))],
                ['label' => __('Day'), 'options' => $days],
            ],
            default => [],
        };
        if (!$parts) {
            return null;
        }

        if ($renderer instanceof YtdStart) {
            $parts[0]['options'] = array_combine($parts[0]['options'], $parts[0]['options']);
        }
        $field['parts'] = $parts;
        $field['value'] = explode(',', (string) $field['value']);
        $field['controlBlock'] = 'sequence';

        return $field;
    }
}
