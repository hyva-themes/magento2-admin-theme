<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * Grid date cells in the admin locale's short form ("Dec 2, 2026, 10:30 AM"), like the order page's "Placed …".
 *
 * Listing date columns (Magento\Ui\Component\Listing\Columns\Date) already move the stored UTC value into the
 * admin time zone, or leave it as it is when the column turns time zones off, so the value is shown as written.
 */
class GridDate implements ArgumentInterface
{
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    public function format(string $value, bool $withTime): ?string
    {
        $utc = new \DateTimeZone('UTC');
        $hasTime = strlen($value) > 10;
        $date = \DateTimeImmutable::createFromFormat($hasTime ? '!Y-m-d H:i:s' : '!Y-m-d', $value, $utc);
        if (!$date || $date->format($hasTime ? 'Y-m-d H:i:s' : 'Y-m-d') !== $value) {
            return null;
        }
        try {
            $text = $this->timezone->formatDateTime(
                $date,
                \IntlDateFormatter::MEDIUM,
                $withTime && $hasTime ? \IntlDateFormatter::SHORT : \IntlDateFormatter::NONE,
                null,
                'UTC'
            );
        } catch (\Throwable) {
            return null;
        }

        return is_string($text) && $text !== '' ? $text : null;
    }
}
