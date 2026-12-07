<?php

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Observer;

use Hyva\AdminCompatibility\Observer\PageAlpineRuntime;
use Magento\Framework\DataObject;
use Magento\Framework\Event\Observer;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\TestCase;

class PageAlpineRuntimeTest extends TestCase
{
    public function testTheShellLeavesTheRuntimeToAPageThatLoadsHyvaThemesAlpine(): void
    {
        $shell = new DataObject();
        (new PageAlpineRuntime())->execute($this->observer($shell, 'Hyva_Theme::page/js/alpinejs.phtml'));

        self::assertTrue($shell->getData('alpine_runtime_on_page'));
    }

    public function testTheShellKeepsItsRuntimeOtherwise(): void
    {
        $shell = new DataObject();
        (new PageAlpineRuntime())->execute($this->observer($shell, 'Magento_Backend::page/js/require_js.phtml'));

        self::assertNull($shell->getData('alpine_runtime_on_page'));
    }

    private function observer(DataObject $shell, string $template): Observer
    {
        $block = $this->createStub(Template::class);
        $block->method('getTemplate')->willReturn($template);
        $layout = $this->createStub(LayoutInterface::class);
        $layout->method('getBlock')->willReturnCallback(
            static fn (string $name): DataObject|false => $name === 'hyva.admin.assets' ? $shell : false
        );
        $layout->method('getAllBlocks')->willReturn(['script' => $block]);

        return new Observer(['layout' => $layout]);
    }
}
