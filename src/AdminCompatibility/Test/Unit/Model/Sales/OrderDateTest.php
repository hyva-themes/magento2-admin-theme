<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\OrderDate;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;

class OrderDateTest extends TestCase
{
    public function testShortTimeLabelWithFullTitleAndUtcInstant(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(
            static function (\DateTimeInterface $date, int $dateType, int $timeType): string {
                self::assertSame('UTC', $date->getTimezone()->getName());
                self::assertSame(\IntlDateFormatter::MEDIUM, $dateType);

                return $timeType === \IntlDateFormatter::SHORT ? '22 Nov 2026, 14:08' : '22 Nov 2026, 14:08:31';
            }
        );

        self::assertSame(
            [
                'date' => '22 Nov 2026, 14:08',
                'dateTitle' => '22 Nov 2026, 14:08:31',
                'dateIso' => '2026-11-22T14:08:31Z'
            ],
            (new OrderDate($timezone))->fields('2026-11-22 14:08:31')
        );
    }

    public function testEmptyAndUnreadableDates(): void
    {
        $timezone = $this->createMock(TimezoneInterface::class);
        $timezone->expects(self::never())->method('formatDateTime');
        $dates = new OrderDate($timezone);

        self::assertSame(['label' => '', 'title' => '', 'iso' => ''], $dates->stamp(null));
        self::assertSame(['label' => 'soon', 'title' => 'soon', 'iso' => ''], $dates->stamp('soon'));
    }
}
