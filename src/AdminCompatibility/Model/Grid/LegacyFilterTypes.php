<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid\Column\Filter;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Phrase;

/**
 * Recognises legacy grid filters that submit exactly what a stock filter submits.
 *
 * - A module's subclass of a stock text, select, range or date filter keeps the stock input when it only changes how
 *   Magento applies the value (getCondition) or, for a select, which choices it offers (_getOptions).
 * - A subclass of the stock date filter may read the submitted date with its own `_convertDate`. The native grid
 *   submits the stock input (the localised date and the locale) and lets Magento's own filter convert it, so the
 *   override applies; `readsSameDates()` checks that the conversion still reads the day the administrator chose.
 * - Magento's price filter is a plain range when its currency choice can only submit the column's own currency.
 */
class LegacyFilterTypes
{
    private const INHERITED = [
        Filter\Text::class => 'text',
        Filter\Select::class => 'select',
        Filter\Range::class => 'textRange',
        Filter\Date::class => 'dateRange',
        Filter\Datetime::class => 'dateRange',
    ];

    /** Methods that shape a filter's input or read its submitted value. */
    private const INPUT_METHODS = [
        'getHtml', 'getValue', 'setValue', 'getEscapedValue', '_getHtmlName', '_getHtmlId', '_renderOption',
        '_convertDate', 'getLocale', 'getFromValue', 'getToValue',
    ];

    /**
     * @return array{0: string, 1: ?array}|null The native filter type and, for a select that offers its own choices,
     *     those choices; null when the filter's input differs from the stock input
     */
    public function resolve(Filter\AbstractFilter $filter): ?array
    {
        $class = $filter instanceof InterceptorInterface ? get_parent_class($filter) : $filter::class;
        if ($class === Filter\Price::class) {
            return $this->singleCurrency($filter) ? ['textRange', null] : null;
        }
        $type = new \ReflectionClass($class);
        foreach (self::INHERITED as $stock => $kind) {
            if (!$type->isSubclassOf($stock)) {
                continue;
            }
            foreach (self::INPUT_METHODS as $method) {
                if ($method === '_convertDate' && $this->convertsOwnDates($filter)) {
                    continue;
                }
                if ($type->hasMethod($method) && !is_a($stock, $type->getMethod($method)->getDeclaringClass()->getName(), true)) {
                    return null;
                }
            }
            if ($kind !== 'select' || $type->getMethod('_getOptions')->getDeclaringClass()->getName() === $stock) {
                return [$kind, null];
            }
            $options = $this->options((fn (): mixed => $this->_getOptions())->call($filter));

            return $options === null ? null : [$kind, $options];
        }

        return null;
    }

    /**
     * Whether the filter is a date filter (not a date-time filter) whose own `_convertDate` reads the submitted date.
     */
    public function convertsOwnDates(Filter\AbstractFilter $filter): bool
    {
        $class = $filter instanceof InterceptorInterface ? get_parent_class($filter) : $filter::class;
        if (!is_subclass_of($class, Filter\Date::class) || is_a($class, Filter\Datetime::class, true)) {
            return false;
        }

        return (new \ReflectionMethod($class, '_convertDate'))->getDeclaringClass()->getName() !== Filter\Date::class;
    }

    /**
     * Lets a copy of Magento's own filter convert the submitted range and checks it reads the chosen calendar days.
     *
     * @param array $submitted The stock input: localised `from`/`to` and `locale`
     * @param array<string, string> $days The chosen days (Y-m-d) by boundary
     */
    public function readsSameDates(Filter\AbstractFilter $filter, array $submitted, array $days): bool
    {
        $probe = clone $filter;
        $probe->setValue($submitted);
        $converted = $probe->getData('value');
        foreach ($days as $boundary => $day) {
            $value = is_array($converted) ? ($converted[$boundary] ?? null) : null;
            $read = match (true) {
                $value instanceof \DateTimeInterface => $value->format('Y-m-d'),
                is_string($value) && preg_match('/\A(\d{4}-\d{2}-\d{2})(?:[ T]00:00(?::00)?)?\z/', $value, $match) === 1 => $match[1],
                default => null,
            };
            if ($read !== $day) {
                return false;
            }
        }

        return true;
    }

    private function singleCurrency(Filter\Price $filter): bool
    {
        if (!$filter->getDisplayCurrencySelect()) {
            return true;
        }
        // The stock currency choice only offers the column's own currency, so a plain range submits the same value.
        [$currencies, $current] = (fn (): array => [$this->_getCurrencyList(), $this->_getColumnCurrencyCode()])->call($filter);

        return is_array($currencies) && array_values($currencies) === [$current];
    }

    private function options(mixed $options): ?array
    {
        if (!is_array($options)) {
            return null;
        }
        $prepared = [];
        foreach ($options as $option) {
            $value = is_array($option) ? ($option['value'] ?? null) : null;
            $label = is_array($option) ? ($option['label'] ?? null) : null;
            if (!is_scalar($value) || (!is_scalar($label) && !$label instanceof Phrase)) {
                return null;
            }
            // The stock select's empty choice is the native filter's "Any".
            if ((string) $value !== '') {
                $prepared[] = ['label' => (string) $label, 'value' => (string) $value];
            }
        }

        return $prepared;
    }
}
