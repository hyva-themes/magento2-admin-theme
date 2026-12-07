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

/**
 * A label field whose frontend model prints only its title and comment, without a value or scope controls.
 */
class CommentRow implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'label' || $field['validation']) {
            return null;
        }

        return array_replace($field, [
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- The prepared label is trusted markup.
            'label' => trim(html_entity_decode(strip_tags($field['label']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')),
            'value' => '',
            'bold' => false,
            'scopeLabel' => '',
            'canInherit' => false,
            'inherit' => false,
        ]);
    }
}
