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
use Magento\Framework\Data\Form\Element\Editor;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\PageBuilder\Block\Element\Editor as PageBuilderEditor;

class NewsletterQueueFields extends LegacyFields
{
    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function field(AbstractElement $element): ?array
    {
        $field = clone $element;
        if ($field instanceof Date) {
            return $this->date($field);
        }
        if ($field instanceof Editor) {
            if (!in_array($field::class, [Editor::class, PageBuilderEditor::class], true)
                || $field->getName() !== 'text' || $field->getStyle() !== 'height: 600px;'
                || $field->getData('state') !== 'html'
            ) {
                return null;
            }
            $field->setType('textarea')->setStyle(null);
        }
        if ($field->getName() === 'styles' && $field->getStyle() === 'height: 300px;') {
            $field->setStyle(null);
        }
        if ($field->getValue() instanceof Phrase) {
            $field->setValue((string) $field->getValue());
        }
        if ($field->getType() === 'hidden' && $field->getName() === 'stores[]') {
            $field->setName('stores');
            $data = parent::field($field);
            if ($data !== null) {
                $data['name'] = 'stores[]';
            }

            return $data;
        }

        return parent::field($field);
    }

    public function localDate(string $value): ?string
    {
        if ($value === '') {
            return '';
        }
        $zone = $this->timezone->getConfigTimezone();
        $format = new \IntlDateFormatter($this->locale->getLocale(), \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, $zone);
        $format->setLenient(false);
        $offset = 0;
        $timestamp = $format->parse($value, $offset);
        if ($timestamp === false || $offset * 2 !== strlen(mb_convert_encoding($value, 'UTF-16LE', 'UTF-8'))) {
            return null;
        }

        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone($zone))->format('Y-m-d\TH:i:s');
    }

    private function date(Date $field): ?array
    {
        if ($field::class !== Date::class || $field->getName() !== 'start_at'
            || $field->getDateFormat() !== $this->timezone->getDateFormat(\IntlDateFormatter::MEDIUM)
            || $field->getTimeFormat() !== $this->timezone->getTimeFormat(\IntlDateFormatter::MEDIUM)
            || $field->getMinDate() || $field->getMaxDate()
            || ($field->getStyle() && !($field->getDisabled() && $field->getStyle() === 'width:38%;'))
        ) {
            return null;
        }
        $data = parent::field($field->setStyle(null));
        if ($data === null) {
            return null;
        }

        $zone = $this->timezone->getConfigTimezone();
        $locale = $this->locale->getLocale();
        $format = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::MEDIUM, 'UTC');
        $samples = [];
        for ($month = 1; $month <= 12; $month++) {
            $sample = sprintf('2030-%02d-%02dT%02d:23:17', $month, $month + 3, $month * 7 % 24);
            $samples[$sample] = $format->format(new \DateTimeImmutable($sample . 'Z'));
        }
        $data['type'] = 'queue_datetime';
        $data['dateLocale'] = str_replace('_', '-', $locale);
        $data['dateSamples'] = $samples;
        $data['localValue'] = $field->getValueInstance()?->format('Y-m-d\TH:i:s') ?? '';
        $data['notice'] = (string) __('Date and time in %1.', $zone);

        return $data;
    }
}
