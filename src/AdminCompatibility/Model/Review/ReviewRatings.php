<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Review\Block\Adminhtml\Rating\Detailed;

class ReviewRatings
{
    public function translate(Detailed $block): ?array
    {
        if (!StockClass::is($block, Detailed::class)
            || $block->getTemplate() !== 'Magento_Review::rating/detailed.phtml'
        ) {
            return null;
        }
        $ratings = [];
        foreach ($block->getRating() ?: [] as $rating) {
            $id = (int) ($rating->getVoteId() ?: $rating->getId());
            $options = [];
            $selected = null;
            foreach ($rating->getRatingOptions() ?: $rating->getOptions() as $option) {
                $value = (int) $option->getId();
                $options[] = ['value' => $value, 'label' => (string) $option->getValue()];
                if ($block->isSelected($option, $rating)) {
                    $selected = $value;
                }
            }
            if (!$options || $id < 1 || isset($ratings[$id])) {
                return null;
            }
            $ratings[$id] = [
                'id' => $id,
                'label' => (string) $rating->getRatingCode(),
                'options' => $options,
                'selected' => $selected,
            ];
        }

        return array_values($ratings);
    }
}
