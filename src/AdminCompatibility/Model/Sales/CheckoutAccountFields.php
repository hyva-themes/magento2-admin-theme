<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Customer\Api\Data\AttributeMetadataInterface;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Date;
use Magento\Framework\Data\Form\Element\Multiline;
use Magento\Framework\Data\Form\Element\Text;
use Magento\Framework\Data\Form\Filter\Date as DateFilter;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

class CheckoutAccountFields extends LegacyFields
{
    private const DECIMAL = '(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)';
    private const TEXT_PATTERNS = [
        'validate-digits' => '[0-9]+',
        'validate-alpha' => '[a-zA-Z]+',
        'validate-alphanum' => '[a-zA-Z0-9]+',
        'validate-alphanum-with-spaces' => '[a-zA-Z0-9 ]+',
        'validate-number' => '[ \t]*-?' . self::DECIMAL . '[ \t]*',
    ];

    private array $supportedFormats = [];

    public function __construct(
        private readonly ResolverInterface $locale,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function field(AbstractElement $element): ?array
    {
        if ($element instanceof Multiline) {
            return $this->multiline($element);
        }
        if (!$element instanceof Date) {
            return $this->text($element);
        }
        $field = parent::field($element);
        $attribute = $element->getEntityAttribute();
        $format = $element->getDateFormat();
        $value = $element->getValueInstance()?->format('Y-m-d') ?? '';
        if ($field === null || !in_array($element::class, [Date::class, Date::class . '\\Interceptor'], true)
            || !$attribute instanceof AttributeMetadataInterface || $attribute->getFrontendInput() !== 'date'
            || ($attribute->getInputFilter() !== 'date' && ($attribute->getInputFilter() || !$attribute->isUserDefined()))
            || !is_string($format) || $format === '' || $format !== $this->timezone->getDateFormat(\IntlDateFormatter::SHORT)
            || $element->getTimeFormat() || $element->getMinDate() || $element->getMaxDate()
            || $element->getAfterElementJs() || $field['validation']
        ) {
            return null;
        }

        $date = array_replace($field, [
            'type' => 'date',
            'value' => $value,
            'dateFormat' => $format,
            'dateOutputFormat' => preg_replace('/(?<!y)y{1,3}(?!y)/', 'yyyy', $format),
            'dateLocale' => $this->locale->getLocale(),
        ]);
        $supported = $this->supportedFormats[$date['dateLocale']][$format] ??= $this->validDate($date, '1904-02-29');

        return $supported && ($value === '' || $this->validDate($date, $value)) ? $date : null;
    }

    private function text(AbstractElement $element): ?array
    {
        $classes = preg_split('/\s+/', trim((string) $element->getClass()), -1, PREG_SPLIT_NO_EMPTY);
        $patterns = array_intersect_key(self::TEXT_PATTERNS, array_flip($classes));
        if (!$patterns) {
            return parent::field($element);
        }

        $rule = array_key_first($patterns);
        $nonNegative = array_intersect($classes, ['validate-zero-or-greater', 'validate-not-negative-number']);
        $numeric = in_array($rule, ['validate-digits', 'validate-number'], true);
        if (count($patterns) !== 1 || ($nonNegative && !$numeric) || $element->getAfterElementJs()
            || !in_array($element::class, [Text::class, Text::class . '\\Interceptor'], true)
        ) {
            return null;
        }

        $copy = clone $element;
        $field = parent::field($copy->setClass(implode(' ', array_diff($classes, [$rule], $nonNegative))));
        if ($field === null || $field['type'] !== 'text') {
            return null;
        }

        $field['pattern'] = $nonNegative && $rule === 'validate-number'
            ? '[ \t]*(?:' . self::DECIMAL . '|-0+(?:\.0*)?|-\.0+)[ \t]*' : $patterns[$rule];
        if ($numeric) {
            $field['inputMode'] = $rule === 'validate-digits' ? 'numeric' : 'decimal';
        }
        return $field;
    }

    private function multiline(Multiline $element): ?array
    {
        $attribute = $element->getEntityAttribute();
        $size = (int) $element->getLineCount();
        if (!in_array($element::class, [Multiline::class, Multiline::class . '\\Interceptor'], true)
            || !$attribute instanceof AttributeMetadataInterface || $attribute->getFrontendInput() !== 'multiline'
            || $size < 1 || $size !== (int) $attribute->getMultilineCount() || $element->getAfterElementJs()
        ) {
            return null;
        }

        $copy = clone $element;
        $field = parent::field($copy->setValue(''));
        return $field ? [
            'type' => 'address_multiline',
            'value' => $element->getValue() ?? '',
            'lineCount' => $size,
        ] + $field : null;
    }

    public function validDate(array $field, string $value): bool
    {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            && (new DateFilter($field['dateFormat'], $this->locale))->inputFilter($this->submissionValue($field, $value)) === $value;
    }

    public function submissionValue(array $field, string|array $value): string|array
    {
        if ($field['type'] !== 'date' || $value === '') {
            return $value;
        }

        $date = new \DateTimeImmutable($value . 'T00:00:00Z');
        return $this->timezone->formatDateTime($date, null, null, $field['dateLocale'], 'UTC', $field['dateOutputFormat']);
    }
}
