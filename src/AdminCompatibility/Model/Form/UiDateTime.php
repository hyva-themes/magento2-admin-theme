<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

final class UiDateTime implements FieldValueAdapterInterface
{
    public function __construct(
        private readonly TimezoneInterface $timezone,
        private readonly ResolverInterface $locale
    ) {
    }

    public function prepare(array $configuration, mixed $value, bool $hasRecord): ?NativeFieldValue
    {
        if (($configuration['component'] ?? '') !== 'Magento_Ui/js/form/element/date'
            || ($configuration['formElement'] ?? '') !== 'date' || ($configuration['dataType'] ?? '') !== 'datetime'
            || ($configuration['elementTmpl'] ?? 'ui/form/element/date') !== 'ui/form/element/date'
            || array_diff(array_keys($configuration), ['dataScope', 'component', 'template', 'elementTmpl', 'label',
                'visible', 'disabled', 'dataType', 'formElement', 'source', 'validation', 'sortOrder', 'notice',
                'options', 'storeTimeZone'])
            || array_diff(array_keys(array_filter($configuration['validation'] ?? [])), ['required-entry'])
        ) {
            return null;
        }
        $options = $configuration['options'] ?? [];
        $zone = $configuration['storeTimeZone'] ?? null;
        if (!is_array($options) || ($options['showsTime'] ?? null) !== true
            || ($options['dateFormat'] ?? '') !== $this->timezone->getDateFormat()
            || ($options['storeLocale'] ?? '') !== $this->locale->getLocale()
            || array_diff(array_keys($options), ['showsTime', 'dateFormat', 'storeLocale'])
            || !is_string($zone) || !in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
        ) {
            return null;
        }
        $utc = '';
        $local = '';
        if ($hasRecord && $value !== null && $value !== '') {
            if (!is_string($value)) {
                return null;
            }
            $format = str_ends_with($value, '.000Z') ? 'Y-m-d\TH:i:s.v\Z' : 'Y-m-d H:i:s';
            $date = DateTimeImmutable::createFromFormat('!' . $format, $value, new DateTimeZone('UTC'));
            if (!$date || $date->format($format) !== $value) {
                return null;
            }
            $utc = $date->format('Y-m-d\\TH:i:s.000\\Z');
            $local = $date->setTimezone(new DateTimeZone($zone))->format('Y-m-d\\TH:i:s');
        }
        return new NativeFieldValue('Hyva_AdminCompatibility::form/field/datetime.phtml', $utc, [
            'local' => $local, 'zone' => $zone,
        ]);
    }
}
