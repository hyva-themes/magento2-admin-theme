<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Rma;

use Hyva\AdminCompatibility\Model\Rma\ReturnButtons;
use Hyva\AdminCompatibility\Model\Rma\ReturnDetails;
use Hyva\AdminCompatibility\Model\Rma\ReturnItemCells;
use Hyva\AdminCompatibility\Model\Sales\OrderDate;
use Magento\Framework\DataObject;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

/**
 * The Return page prints its comments with the order page's history template, so each entry carries the same date
 * fields (date, dateTitle, dateIso) the order history gives it.
 */
class ReturnDetailsHistoryTest extends TestCase
{
    public function testCommentsCarryTheOrderHistoryDateFields(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('formatDateTime')->willReturnCallback(
            static fn (\DateTimeInterface $date, int $dateType, int $timeType): string
                => $timeType === \IntlDateFormatter::SHORT ? '7 Dec 2026, 20:56' : '7 Dec 2026, 20:56:28'
        );
        $block = new class extends AbstractBlock {
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedFunction -- A stand-in for Magento's block.
            public function __construct()
            {
            }

            public function getOrder(): DataObject
            {
                return new DataObject(['customer_name' => 'Luuk van der Berg']);
            }

            public function getComments(): array
            {
                return [new DataObject([
                    'is_admin' => 1, 'created_at' => '2026-12-07 20:56:28', 'comment' => '<b>Approved</b>',
                    'is_customer_notified' => 1, 'is_visible_on_front' => 0,
                ])];
            }

            public function getSubmitUrl(): string
            {
                return 'https://example.test/admin/rma/addComment/';
            }

            public function canSendCommentEmail(): bool
            {
                return true;
            }
        };
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturn($block);
        $details = new ReturnDetails(
            $this->createStub(ReturnButtons::class),
            $this->createStub(ReturnItemCells::class),
            $this->createStub(UrlInterface::class),
            new OrderDate($timezone)
        );

        $history = (new \ReflectionMethod($details, 'history'))->invoke($details, $layout)['history'];

        self::assertSame([[
            'status' => 'Customer Service',
            'date' => '7 Dec 2026, 20:56',
            'dateTitle' => '7 Dec 2026, 20:56:28',
            'dateIso' => '2026-12-07T20:56:28Z',
            'note' => 'Approved',
            'notified' => true,
            'visible' => false,
        ]], $history);
    }
}
