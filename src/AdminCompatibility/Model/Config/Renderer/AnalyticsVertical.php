<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Magento\Analytics\Block\Adminhtml\System\Config\Vertical;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Advanced Reporting industry: Magento shows the hint as a title above the comment and renders the select without
 * an inherit checkbox, so the value is always submitted for the current scope.
 */
class AnalyticsVertical implements FieldRendererInterface
{
    public function __construct(private readonly RendererRegistry $renderers)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $configuration = (array) $element->getFieldConfig();
        unset($configuration['frontend_model']);
        $standard = $element->getRenderer() instanceof Vertical ? $this->renderers->resolve($configuration) : null;
        if ($standard === null || $field['type'] !== 'select') {
            return null;
        }

        $title = trim($field['hint']);
        $field = array_replace($field, [
            'comment' => $title === '' ? $field['comment'] : trim('<strong>' . $title . '</strong><br>' . $field['comment']),
            'hint' => '',
            'canInherit' => false,
            'inherit' => false,
        ]);

        return $standard->translate($element, $form, $field);
    }
}
