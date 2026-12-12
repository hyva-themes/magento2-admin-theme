<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Staging;

use Hyva\AdminCompatibility\Model\Staging\RecordSchedule;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class RecordScheduleTest extends TestCase
{
    public function testAPageWithoutMagentosUpcomingBlockHasNoSchedule(): void
    {
        $other = $this->block('product_form', null);
        $layout = $this->layout([$other], ['hyva.admin.product.editor']);
        $other->method('getLayout')->willReturn($layout);

        self::assertNull($this->schedule()->forLayout($layout));
    }

    public function testTheBlockIsHostedOnlyWhenAHostEditorIsOnThePage(): void
    {
        $upcoming = $this->block('upcoming', null);
        $upcoming->method('getLayout')->willReturn($this->layout([$upcoming], ['hyva.admin.category.editor']));
        $elsewhere = $this->block('upcoming', null);
        $elsewhere->method('getLayout')->willReturn($this->layout([$elsewhere], ['cms_page_form']));

        self::assertTrue($this->schedule()->isHosted($upcoming));
        self::assertFalse($this->schedule()->isHosted($elsewhere));
    }

    public function testRememberedUpdatesAreKeptPerBlock(): void
    {
        $schedule = $this->schedule();
        $upcoming = $this->block('upcoming', null);
        $updates = [['id' => '7', 'name' => 'Sinterklaas', 'start' => 'x', 'end' => '',
            'startTime' => '2026-12-03 00:00:00',
            'endTime' => '', 'description' => '', 'preview' => '', 'campaign' => '']];

        self::assertFalse($schedule->isKnown($upcoming));
        $schedule->remember($upcoming, ['listing' => 'grid', 'updates' => $updates], 'https://admin.test/original');
        self::assertTrue($schedule->isKnown($upcoming));

        $unread = $this->block('other_upcoming', null);
        $schedule->remember($unread, null, 'https://admin.test/original');
        self::assertTrue($schedule->isKnown($unread));
    }

    public function testShortDatesReadTheDayOfTheGridsTimes(): void
    {
        $timezone = $this->createStub(TimezoneInterface::class);
        $timezone->method('date')->willReturn(new \DateTime('2026-06-01'));
        $timezone->method('formatDateTime')->willReturnCallback(
            static fn (\DateTimeInterface $day, $date, $time, $locale, $zone, string $pattern): string
                => $day->format($pattern === 'd MMM' ? 'j M' : 'j M Y')
        );
        $schedule = new RecordSchedule($timezone);

        self::assertSame(
            '3 Dec – 5 Dec',
            $schedule->shortDates(['startTime' => '2026-12-03 09:00:00', 'endTime' => '2026-12-05 18:00:00'])
        );
        self::assertSame(
            'From 11 Jan 2027',
            $schedule->shortDates(['startTime' => '2027-01-11 02:04:00', 'endTime' => ''])
        );
        self::assertSame('Jan 11, 2027', $schedule->shortDates(['startTime' => 'soon', 'start' => 'Jan 11, 2027']));
    }

    private function schedule(): RecordSchedule
    {
        return new RecordSchedule(
            $this->createStub(TimezoneInterface::class),
            ['hyva.admin.product.editor', 'hyva.admin.category.editor']
        );
    }

    /**
     * @param AbstractBlock[] $blocks
     * @param string[] $present names getBlock() finds
     */
    private function layout(array $blocks, array $present): LayoutInterface
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getAllBlocks')->willReturn($blocks);
        $layout->method('getBlock')->willReturnCallback(
            fn (string $name) => in_array($name, $present, true) ? $this->createStub(AbstractBlock::class) : false
        );

        return $layout;
    }

    private function block(string $name, ?LayoutInterface $layout): AbstractBlock
    {
        $block = $this->createStub(AbstractBlock::class);
        $block->method('getNameInLayout')->willReturn($name);
        if ($layout) {
            $block->method('getLayout')->willReturn($layout);
        }

        return $block;
    }
}
