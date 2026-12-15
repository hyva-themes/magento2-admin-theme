<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\RowDelete;

use Hyva\AdminCompatibility\Model\Grid\RowMenu\RowGuardInterface;
use Magento\Eav\Model\Config;
use Magento\Framework\Exception\LocalizedException;

/**
 * An attribute set can be deleted unless it is its entity type's default set (eav_entity_type
 * default_attribute_set_id), which Magento's attribute set repository refuses to delete.
 */
class NotDefaultAttributeSet implements RowGuardInterface
{
    /**
     * Row guard that reads each entity type's default attribute set.
     *
     * @param Config $eavConfig
     */
    public function __construct(private readonly Config $eavConfig)
    {
    }

    /**
     * @inheritdoc
     */
    public function allows(array $row, array $rows): bool
    {
        try {
            $default = $this->eavConfig->getEntityType((int) ($row['entity_type_id'] ?? 0))->getDefaultAttributeSetId();
        } catch (LocalizedException) {
            return false;
        }

        return (string) $default !== (string) ($row['attribute_set_id'] ?? '');
    }
}
