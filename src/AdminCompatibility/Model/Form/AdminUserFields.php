<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Date;

class AdminUserFields extends LegacyFields
{
    public function field(AbstractElement $element): ?array
    {
        $field = clone $element;
        $classes = preg_split('/\s+/', trim((string) $field->getClass()), -1, PREG_SPLIT_NO_EMPTY);
        $classes = array_diff($classes, ['admin__control-text', 'admin__control-select', '_required']);
        if ($field instanceof Date) {
            if ($field->getName() !== 'expires_at' || !$field->getDateFormat() || !$field->getTimeFormat()
                || $field->getMinDate() || $field->getMaxDate()
            ) {
                return null;
            }
            $field->setClass(implode(' ', array_diff($classes, ['validate-date', 'input-date'])));
            $data = parent::field($field);
            if ($data === null) {
                return null;
            }
            $data['type'] = 'datetime-local';
            $data['value'] = $field->getValueInstance()?->format('Y-m-d\TH:i:s') ?? '';
            $data['notice'] = (string) __('Date and time in the admin timezone.');

            return $data;
        }
        $field->setClass(implode(' ', $classes));

        return parent::field($field);
    }
}
