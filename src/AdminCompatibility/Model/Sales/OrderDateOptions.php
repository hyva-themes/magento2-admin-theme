<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Api\Data\ProductCustomOptionInterface as Option;
use Magento\Catalog\Model\Product\Option\Type\Date;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\Intl\DateFormatterFactory;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class OrderDateOptions
{
    private const TYPES = [Option::OPTION_TYPE_DATE, Option::OPTION_TYPE_DATE_TIME, Option::OPTION_TYPE_TIME];

    public function __construct(
        private readonly Date $stock,
        private readonly ResolverInterface $locale,
        private readonly DateFormatterFactory $formatters,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public static function supports(string $type): bool
    {
        return in_array($type, self::TYPES, true);
    }

    public function prepare(string $type, mixed $saved): ?array
    {
        if (!self::supports($type)) {
            return null;
        }
        $parts = [];
        $locale = (string) $this->locale->getLocale();
        if ($type !== Option::OPTION_TYPE_TIME) {
            $first = trim((string) $this->stock->getYearStart());
            $last = trim((string) $this->stock->getYearEnd());
            if (!preg_match('/\A[1-9][0-9]{3}\z/', $first) || !preg_match('/\A[1-9][0-9]{3}\z/', $last) || $first > $last) {
                return null;
            }
            $start = (int) $first;
            $end = (int) $last;
            if ($this->stock->useCalendar()) {
                $parts['date'] = ['label' => __('Date'), 'min' => $start . '-01-01', 'max' => $end . '-12-31'];
            } else {
                $date = [
                    'm' => ['month', ['label' => __('Month'), 'min' => 1, 'max' => 12]],
                    'd' => ['day', ['label' => __('Day'), 'min' => 1, 'max' => 31]],
                    'y' => ['year', ['label' => __('Year'), 'min' => $start, 'max' => $end]],
                ];
                $order = explode(',', (string) $this->stock->getConfigData('date_fields_order'));
                if (array_diff(array_keys($date), $order) || count($order) !== count($date)) {
                    return null;
                }
                foreach ($order as $key) {
                    [$name, $part] = $date[$key];
                    $parts[$name] = $part;
                }
            }
        }
        if ($type !== Option::OPTION_TYPE_DATE) {
            $twentyFour = $this->stock->is24hTimeFormat();
            $parts['hour'] = ['label' => __('Hour'), 'min' => $twentyFour ? 0 : 1, 'max' => $twentyFour ? 23 : 12];
            $parts['minute'] = ['label' => __('Minute'), 'min' => 0, 'max' => 59];
            if (!$twentyFour) {
                $parts['day_part'] = ['label' => __('AM or PM'), 'choices' => ['am' => __('AM'), 'pm' => __('PM')]];
            }
        }

        $date = ['parts' => $parts, 'locale' => $locale];
        $selected = $this->restore($date, $saved);
        return $selected === null ? null : $date + ['selected' => $selected];
    }

    public function payload(array $date, mixed $value, bool $required, string $label): ?array
    {
        $parts = $date['parts'];
        $value ??= [];
        if (!is_array($value) || array_diff_key($value, $parts)) {
            throw new InputException(__('Enter a valid value for %1.', $label));
        }
        $value = array_filter($value, static fn (mixed $part): bool => $part !== '');
        if (!$required && !$value) {
            return null;
        }
        if (array_diff_key($parts, $value)) {
            throw new InputException(__('Enter a complete date or time for %1.', $label));
        }

        foreach ($parts as $name => $part) {
            $entry = $value[$name];
            $valid = is_string($entry) && match ($name) {
                'date' => $this->validIso($entry) && $entry >= $part['min'] && $entry <= $part['max'],
                'day_part' => isset($part['choices'][$entry]),
                default => preg_match('/\A[0-9]{1,4}\z/', $entry) && (int) $entry >= $part['min'] && (int) $entry <= $part['max'],
            };
            if (!$valid) {
                throw new InputException(__('Enter a valid value for %1.', $label));
            }
        }
        if (isset($parts['year']) && !checkdate((int) $value['month'], (int) $value['day'], (int) $value['year'])) {
            throw new InputException(__('Enter a valid date for %1.', $label));
        }
        if (isset($parts['date'])) {
            $value['date'] = $this->calendarValue($value['date'], $date['locale'], $label);
        }
        return $value;
    }

    private function restore(array $date, mixed $saved): ?array
    {
        if ($saved === null || $saved === '' || $saved === []) {
            return [];
        }
        if (is_string($saved)) {
            $saved = ['date_internal' => $saved];
        }
        if (!is_array($saved)) {
            return null;
        }

        $parts = $date['parts'];
        $internal = $saved['date_internal'] ?? '';
        $selected = array_intersect_key($saved, $parts);
        if (is_string($internal) && preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2}) ([01][0-9]|2[0-3]):([0-5][0-9]):[0-5][0-9]\z/', $internal, $match)) {
            [, $year, $month, $day, $hour, $minute] = $match;
            $selected = array_intersect_key([
                'date' => "$year-$month-$day", 'year' => $year, 'month' => (string) (int) $month,
                'day' => (string) (int) $day, 'minute' => (string) (int) $minute,
                'hour' => (string) (isset($parts['day_part']) ? ((int) $hour % 12 ?: 12) : (int) $hour),
                'day_part' => (int) $hour >= 12 ? 'pm' : 'am',
            ], $parts);
        } elseif (isset($parts['date'], $selected['date']) && is_string($selected['date']) && $selected['date'] !== '') {
            try {
                $selected['date'] = $this->timezone->date($selected['date'], $date['locale'], false, false)->format('Y-m-d');
            } catch (\Exception) {
                return null;
            }
        } elseif ($internal !== '') {
            return null;
        }
        foreach ($selected as $name => $entry) {
            if (!is_string($entry) && !is_int($entry)) {
                return null;
            }
            if ($entry !== '' && isset($parts[$name]['min']) && $name !== 'date') {
                $selected[$name] = ctype_digit((string) $entry) ? (string) (int) $entry : $entry;
            }
        }
        if (!array_filter(array_diff_key($selected, ['day_part' => true]), static fn ($part): bool => $part !== '')) {
            unset($selected['day_part']);
        }
        try {
            $this->payload($date, $selected, false, '');
        } catch (InputException) {
            return null;
        }
        return $selected;
    }

    private function validIso(string $value): bool
    {
        return (bool) preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $value, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
    }

    private function calendarValue(string $date, string $locale, string $label): string
    {
        try {
            $formatter = $this->formatters->create(
                $locale,
                \IntlDateFormatter::SHORT,
                \IntlDateFormatter::NONE,
                date_default_timezone_get()
            );
            $local = $formatter->format(new \DateTimeImmutable($date));
            if (is_string($local)) {
                $local = preg_replace_callback('/\p{Nd}/u', static fn (array $digit): string => (string) \IntlChar::digit($digit[0]), $local);
                $local = preg_replace('/\A[^0-9]+|[^0-9]+\z/u', '', $local);
                if (preg_match('/\A[0-9]{1,4}\D+[0-9]{1,4}\D+[0-9]{1,4}\z/', $local)
                    && $this->timezone->date($local, $locale, false, false)->format('Y-m-d') === $date
                ) {
                    return $local;
                }
            }
        } catch (\Exception) {
            // The stock date parser also requires a date it can round-trip in the admin locale.
        }
        throw new InputException(__('Enter a valid date for %1.', $label));
    }
}
