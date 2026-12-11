<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\RowDelete;

use Magento\Eav\Model\Config;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;

/**
 * An attribute set can be deleted unless it is its entity type's default set (eav_entity_type
 * default_attribute_set_id), which Magento's attribute set repository refuses to delete.
 */
class NotDefaultAttributeSet implements GuardInterface
{
    public function __construct(private readonly Config $eavConfig)
    {
    }

    public function allows(DataObject $row): bool
    {
        try {
            $default = $this->eavConfig->getEntityType((int) $row->getData('entity_type_id'))->getDefaultAttributeSetId();
        } catch (LocalizedException) {
            return false;
        }

        return (string) $default !== (string) $row->getData('attribute_set_id');
    }
}
