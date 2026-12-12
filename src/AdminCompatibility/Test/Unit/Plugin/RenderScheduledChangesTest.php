<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Staging\RecordSchedule;
use Hyva\AdminCompatibility\Model\Staging\ScheduledChanges;
use Hyva\AdminCompatibility\Plugin\RenderScheduledChanges;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class RenderScheduledChangesTest extends TestCase
{
    public function testOnAHostEditorsPageTheUpdatesMoveToTheEditorAndNothingPrintsAboveTheHeader(): void
    {
        $updates = ['listing' => 'catalogstaging_upcoming_grid', 'updates' => []];
        $scheduledChanges = $this->createMock(ScheduledChanges::class);
        $scheduledChanges->expects(self::once())->method('prepare')->willReturn($updates);
        $schedule = new RecordSchedule($this->createStub(TimezoneInterface::class), ['hyva.admin.product.editor']);
        $plugin = $this->plugin($scheduledChanges, $schedule);
        $upcoming = $this->upcoming(['hyva.admin.product.editor']);
        $proceed = static fn (): string => 'Magento’s toolbar and upcoming form';

        self::assertSame('', $plugin->aroundGetChildHtml($upcoming, $proceed));
        self::assertTrue($schedule->isKnown($upcoming));
        // Rendered again in its own place: still nothing, and the updates are not read twice.
        self::assertSame('', $plugin->aroundGetChildHtml($upcoming, $proceed));
    }

    public function testANamedChildStillRendersAsMagentoRendersIt(): void
    {
        $scheduledChanges = $this->createMock(ScheduledChanges::class);
        $scheduledChanges->expects(self::never())->method('prepare');
        $schedule = new RecordSchedule($this->createStub(TimezoneInterface::class), ['hyva.admin.product.editor']);
        $plugin = $this->plugin($scheduledChanges, $schedule);

        self::assertSame('child', $plugin->aroundGetChildHtml(
            $this->upcoming(['hyva.admin.product.editor']),
            static fn (): string => 'child',
            'staging.schedule.title'
        ));
    }

    private function plugin(ScheduledChanges $scheduledChanges, RecordSchedule $schedule): RenderScheduledChanges
    {
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createStub(ThemeInterface::class));
        $resetTheme = $this->createStub(ResetTheme::class);
        $resetTheme->method('matches')->willReturn(true);
        $original = $this->createStub(OriginalPage::class);
        $original->method('getCompatibilityUrl')
            ->willReturn('https://admin.test/catalog/product/edit/id/1/?hyva_admin_legacy=1');

        return new RenderScheduledChanges($design, $resetTheme, $scheduledChanges, $original, $schedule);
    }

    /** @param string[] $present */
    private function upcoming(array $present): AbstractBlock
    {
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnCallback(
            fn (string $name) => in_array($name, $present, true) ? $this->createStub(AbstractBlock::class) : false
        );
        $block = $this->createStub(AbstractBlock::class);
        $block->method('getLayout')->willReturn($layout);
        $block->method('getNameInLayout')->willReturn('catalog.product.staging.update.grid.wrapper');

        return $block;
    }
}
