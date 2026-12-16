<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\CellTemplates;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminCompatibility\Model\Ui\LayoutPresentation;
use Hyva\AdminCompatibility\Model\Ui\StaticTemplate;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\View\Element\Template\File\Validator;
use Magento\Framework\View\FileSystem;
use PHPUnit\Framework\TestCase;

class ListingPresentationTest extends TestCase
{
    public function testOnlyTheStandalonePageTitleCanBeReplacedByTheShell(): void
    {
        $presentation = new LayoutPresentation();
        $title = '<block name="page.title" class="Vendor\Module\Block\Title" template="Vendor_Module::title.phtml"/>';
        $container = static fn (string $content) => simplexml_load_string(
            '<referenceContainer name="main.top">' . $content . '</referenceContainer>'
        );

        self::assertTrue($presentation->isPageTitle($container($title)));
        self::assertFalse($presentation->isPageTitle($container($title . '<block name="help"/>')));
        self::assertFalse($presentation->isPageTitle($container('<block name="page.title"><arguments/></block>')));
        self::assertFalse($presentation->isPageTitle($container('<block name="actions"/>')));
    }

    public function testOnlySimpleCellBindingsUseTheExistingTextAndPreparedHtmlRenderers(): void
    {
        $files = $this->createStub(FileSystem::class);
        $files->method('getStaticFileName')->willReturn('/cell.html');
        $reader = $this->createStub(File::class);
        $reader->method('fileGetContents')->willReturn(
            '<div class="label" data-bind="text: $col.getLabel($row())"/>',
            '<div class="cell" html="$row()[$col.index]"/>',
            '<span data-bind="html: $row()[$col.index]"/>',
            '<div html="$col.format($row())"/>',
            '<div html="$row()[$col.index]" click="open"/>',
            '<div html="$row()[$col.index]"><button/></div>'
        );
        $templates = new CellTemplates(
            $files,
            $this->createStub(Validator::class),
            $this->createStub(SelectTheme::class),
            new StaticTemplate($files, $reader)
        );
        $read = static fn () => $templates->simpleBinding('Vendor_Module/grid/cells/value');
        self::assertSame(['cell' => 'text', 'classes' => 'label'], $read());
        self::assertSame(['cell' => 'html', 'classes' => ''], $read());
        self::assertSame(['cell' => 'html', 'classes' => ''], $read());
        self::assertNull($read());
        self::assertNull($read());
        self::assertNull($read());
        self::assertNull((new PreparedHtml())->normalise('<span onclick="open()">Active</span>'));
    }
}
