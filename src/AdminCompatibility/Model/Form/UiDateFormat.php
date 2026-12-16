<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * The date format Magento's `Magento_Ui/js/form/element/date` posts, for a date without a time.
 *
 * The element posts its value in `options.pickerDateTimeFormat` or `options.dateFormat` (the admin locale's short
 * format, which Magento's PHP date type sets; `MM/dd/y` when neither is set), converted as
 * `mage/utils/misc::convertToMomentFormat()` does: any year as four digits,
 * any day as two, the month as written. It reads a value back in that format, or as `y-MM-dd`.
 */
class UiDateFormat
{
    private const DEFAULT_OUTPUT = 'MM/dd/y';

    /**
     * The format a date field posts, in moment tokens, from its UI component configuration.
     *
     * @param array $config The date field's UI component configuration.
     * @return string|null the posted format in moment tokens (`YYYY`, `MM`, `M`, `DD`), or null when it uses others
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function posted(array $config): ?string
    {
        $options = (array) ($config['options'] ?? []);
        $format = ($options['pickerDateTimeFormat'] ?? '') ?: ($options['dateFormat'] ?? '') ?: self::DEFAULT_OUTPUT;
        if (!is_string($format)) {
            return null;
        }
        $format = preg_replace('/yyyy|yy|y/', 'YYYY', $format, 1);
        $format = preg_replace('/dd|d/', 'DD', (string) $format);
        $tokens = preg_split('/(YYYY|DD|MM|M)/', (string) $format, -1, PREG_SPLIT_DELIM_CAPTURE);
        $seen = [];
        foreach ($tokens as $index => $token) {
            $literal = $index % 2 === 0;
            if ($literal ? preg_match('/[A-Za-z0-9]/', $token) : isset($seen[$token[0]])) {
                return null;
            }
            $seen[$literal ? '' : $token[0]] = true;
        }
        return isset($seen['Y'], $seen['M'], $seen['D']) ? (string) $format : null;
    }

    /**
     * A value in the posted format as `Y-m-d`, or null when it is not a date in that format.
     *
     * @param string $value
     * @param string $format The posted format, from posted().
     * @return string|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function toIso(string $value, string $format): ?string
    {
        $pattern = preg_replace_callback(
            '/YYYY|DD|MM|M|[^YDM]+/',
            static fn (array $token): string => match ($token[0]) {
                'YYYY' => '(?<y>\d{4})',
                'DD' => '(?<d>\d{1,2})',
                'MM', 'M' => '(?<m>\d{1,2})',
                default => preg_quote($token[0], '/'),
            },
            $format
        );
        if (!preg_match('/\A' . $pattern . '\z/', $value, $date)
            || !checkdate((int) $date['m'], (int) $date['d'], (int) $date['y'])
        ) {
            return null;
        }
        return sprintf('%04d-%02d-%02d', $date['y'], $date['m'], $date['d']);
    }

    /**
     * `Y-m-d` in the posted format, as the element writes it.
     *
     * @param string $iso
     * @param string $format The posted format, from posted().
     * @return string|null
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Shared stateless helper.
    public static function fromIso(string $iso, string $format): ?string
    {
        if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $iso, $date)) {
            return null;
        }
        return preg_replace_callback('/YYYY|DD|MM|M/', static fn (array $token): string => match ($token[0]) {
            'YYYY' => $date[1],
            'DD' => $date[3],
            'MM' => $date[2],
            default => (string) (int) $date[2],
        }, $format);
    }
}
