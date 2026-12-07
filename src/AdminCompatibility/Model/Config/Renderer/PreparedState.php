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
use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Translates a field whose frontend model only adjusts the prepared element before Magento's standard row output.
 *
 * Such frontend models set the comment (for example a status or time zone), make the value read-only, or render
 * nothing to hide the field. The original frontend model renders a copy of the element; its output is discarded and
 * the adjusted comment, read-only state and visibility are applied to the field as translated without the frontend
 * model. Register a frontend model here only when its output adds nothing else.
 */
class PreparedState implements FieldRendererInterface
{
    public function __construct(private readonly RendererRegistry $renderers)
    {
    }

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        $configuration = (array) $element->getFieldConfig();
        unset($configuration['frontend_model']);
        if (!$renderer instanceof Field) {
            return null;
        }

        $prepared = clone $element;
        if (trim((string) $renderer->render($prepared)) === '') {
            return $field + ['visible' => false];
        }
        $standard = $this->renderers->resolve($configuration);
        if ($standard === null || $standard instanceof self) {
            return null;
        }

        $field['comment'] = (string) $prepared->getComment();
        if ($prepared->getReadonly()) {
            $field['readonly'] = true;
            $field['disabled'] = $field['disabled'] || (bool) $prepared->getData('readonly_disabled');
        }

        return $standard->translate($element, $form, $field);
    }
}
