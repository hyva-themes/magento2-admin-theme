<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Config\Block\System\Config\Form\Field\File;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * The configuration file control for every plain `type="file"` field (and PayPal's API certificate), not only private
 * files: Magento's Field\File markup, the file input with the stored file name, its Delete File checkbox
 * (`[value][delete]`) and the kept name (`[value][value]`), without a link to the file, as Magento shows none.
 *
 * A field with a validation class keeps the original form: the rules would check the file input, which is empty when
 * the stored file is kept, so a required file could not be saved unchanged.
 */
class PrivateFile implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element instanceof File || $field['validation']
            || ($field['value'] !== null && !is_string($field['value']))
        ) {
            return null;
        }

        return $field + ['controlBlock' => 'privateFile'];
    }
}
