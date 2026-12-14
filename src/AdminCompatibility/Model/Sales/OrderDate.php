<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * A sales date as the order page shows it: the admin locale's medium date and short time in the admin's time zone
 * ("22 Nov 2026, 14:08"), with the full time (seconds included) for a title and the UTC instant for <time datetime>.
 */
class OrderDate
{
    /**
     * @param TimezoneInterface $timezone
     */
    public function __construct(
        private readonly TimezoneInterface $timezone
    ) {
    }

    /**
     * Format a stored UTC date as the order page's label, full title and ISO instant.
     *
     * @param mixed $utc A date as the database stores it (UTC), such as an entity's created_at.
     * @return array{label: string, title: string, iso: string}
     */
    public function stamp(mixed $utc): array
    {
        $value = trim((string) $utc);
        if ($value === '') {
            return ['label' => '', 'title' => '', 'iso' => ''];
        }
        try {
            $instant = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return ['label' => $value, 'title' => $value, 'iso' => ''];
        }

        return [
            'label' => $this->timezone->formatDateTime(
                $instant,
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::SHORT
            ),
            'title' => $this->timezone->formatDateTime(
                $instant,
                \IntlDateFormatter::MEDIUM,
                \IntlDateFormatter::MEDIUM
            ),
            'iso' => $instant->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * The day of a stored UTC date in the admin's locale and timezone, without the time ("Dec 9, 2026").
     *
     * @param mixed $utc A date as the database stores it (UTC)
     * @return string
     */
    public function day(mixed $utc): string
    {
        $value = trim((string) $utc);
        if ($value === '') {
            return '';
        }
        try {
            $instant = new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return $value;
        }

        return $this->timezone->formatDateTime($instant, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE);
    }

    /**
     * The stamp as fields of a row: date, dateTitle and dateIso.
     *
     * @param mixed $utc A date as the database stores it (UTC)
     * @return array{date: string, dateTitle: string, dateIso: string}
     */
    public function fields(mixed $utc): array
    {
        $stamp = $this->stamp($utc);

        return ['date' => $stamp['label'], 'dateTitle' => $stamp['title'], 'dateIso' => $stamp['iso']];
    }
}
