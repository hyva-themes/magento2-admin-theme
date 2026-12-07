<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\LegacyFilterTypes;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter;
use PHPUnit\Framework\TestCase;

class LegacyFilterTypesTest extends TestCase
{
    public function testATextFilterThatOnlyChangesTheConditionIsAText(): void
    {
        self::assertSame(['text', null], (new LegacyFilterTypes())->resolve($this->filter(ConditionTextFilter::class)));
    }

    public function testASelectWithItsOwnChoicesOffersThoseChoices(): void
    {
        self::assertSame(
            ['select', [['label' => 'admin', 'value' => 'admin'], ['label' => 'editor', 'value' => 'editor']]],
            (new LegacyFilterTypes())->resolve($this->filter(UserSelectFilter::class))
        );
    }

    public function testAFilterWithItsOwnInputStaysOnTheOriginalGrid(): void
    {
        self::assertNull((new LegacyFilterTypes())->resolve($this->filter(MarkupTextFilter::class)));
        self::assertNull((new LegacyFilterTypes())->resolve($this->filter(LocalDatetimeFilter::class)));
    }

    public function testADateFilterWithItsOwnConversionKeepsTheStockInput(): void
    {
        $types = new LegacyFilterTypes();

        self::assertSame(['dateRange', null], $types->resolve($this->filter(LocalDateFilter::class)));
        self::assertTrue($types->convertsOwnDates($this->filter(LocalDateFilter::class)));
        self::assertFalse($types->convertsOwnDates($this->filter(Filter\Date::class)));
        self::assertFalse($types->convertsOwnDates($this->filter(LocalDatetimeFilter::class)));
    }

    public function testMagentosOwnConversionMustReadTheChosenDays(): void
    {
        $types = new LegacyFilterTypes();
        $submitted = ['from' => '12/1/2026', 'to' => '12/31/2026', 'locale' => 'en_US'];
        $days = ['from' => '2026-12-01', 'to' => '2026-12-31'];

        self::assertTrue($types->readsSameDates($this->filter(InternalDateFilter::class), $submitted, $days));
        self::assertFalse($types->readsSameDates($this->filter(LocalDateFilter::class), $submitted, $days));
        self::assertFalse(
            $types->readsSameDates($this->filter(InternalDateFilter::class), $submitted, ['from' => '2026-12-02'])
        );
    }

    public function testAPriceFilterIsARangeOnlyWhenItCanSubmitTheColumnCurrency(): void
    {
        self::assertSame(['textRange', null], (new LegacyFilterTypes())->resolve($this->price(['USD'], 'USD')));
        self::assertNull((new LegacyFilterTypes())->resolve($this->price(['USD', 'EUR'], 'USD')));
        self::assertNull((new LegacyFilterTypes())->resolve($this->price(['EUR'], 'USD')));
        self::assertSame(
            ['textRange', null],
            (new LegacyFilterTypes())->resolve($this->price(['USD', 'EUR'], 'USD', ['display_currency_select' => false]))
        );
    }

    private function filter(string $class): Filter\AbstractFilter
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function price(array $currencies, string $current, array $column = []): Filter\Price
    {
        $filter = $this->filter(Filter\Price::class);
        $columnBlock = (new \ReflectionClass(Column::class))->newInstanceWithoutConstructor();
        $columnBlock->setData(['currency_code' => $current] + $column);
        $filter->setColumn($columnBlock);
        (fn () => $this->_currencyList = $currencies)->call($filter);

        return $filter;
    }
}

// phpcs:disable PSR1.Classes.ClassDeclaration.MultipleClasses -- Filter fixtures for the test above.
class ConditionTextFilter extends Filter\Text
{
    public function getCondition()
    {
        return ['like' => '%x%'];
    }
}

class UserSelectFilter extends Filter\Select
{
    protected function _getOptions()
    {
        return [['value' => '', 'label' => 'All Users'], ['value' => 'admin', 'label' => 'admin'], ['value' => 'editor', 'label' => 'editor']];
    }

    public function getCondition()
    {
        return $this->getValue();
    }
}

class LocalDateFilter extends Filter\Date
{
    protected function _convertDate($date)
    {
        return $date;
    }
}

class InternalDateFilter extends Filter\Date
{
    protected function _convertDate($date)
    {
        return \DateTime::createFromFormat('!n/j/Y', $date)->format('Y-m-d');
    }
}

class LocalDatetimeFilter extends Filter\Datetime
{
    protected function _convertDate($date)
    {
        return $date;
    }
}

class MarkupTextFilter extends Filter\Text
{
    public function getHtml()
    {
        return '<input data-widget="x">';
    }
}
