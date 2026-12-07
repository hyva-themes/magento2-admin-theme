<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * The three ways to confirm Inherit in a field's Cue Card, so the team can compare them in a real admin.
 */
class InheritConfirm implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'a', 'label' => __('Inherit at once, then Undo in a toast')],
            ['value' => 'b1', 'label' => __('Confirm on the button')],
            ['value' => 'b2', 'label' => __('Confirm at the bottom of the card')],
        ];
    }
}
