<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\FileField;
use Hyva\AdminCompatibility\Ui\ImageRow;
use Hyva\AdminCompatibility\Ui\ImageUpload;
use Magento\Framework\Escaper;
use PHPUnit\Framework\TestCase;

class FileFieldTest extends TestCase
{
    private Escaper $escaper;

    protected function setUp(): void
    {
        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback($escape);
        $escaper->method('escapeHtml')->willReturnCallback($escape);
        $escaper->method('escapeUrl')->willReturnCallback($escape);
        $this->escaper = $escaper;
    }

    public function testImagesTakeTheZoneAndOtherFilesTheRowUnlessTheTemplateChooses(): void
    {
        $options = fn (array $given): array => json_decode(
            html_entity_decode(substr(FileField::attribute($this->escaper, $given), 18, -1), ENT_QUOTES),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertSame('zone', $options(['image' => true])['layout']);
        self::assertSame(FileField::MEDIA_DIALOG, $options(['image' => true])['mediaDialog']);
        self::assertSame('row', $options([])['layout']);
        self::assertSame('zone', $options(['layout' => 'zone'])['layout']);
        self::assertSame(ImageUpload::ZONE, $options([])['classes']['zone']);
        self::assertSame(ImageRow::ROW, $options([])['classes']['item']);
    }

    public function testAStoredFileWithoutAnImageShowsItsTypeAndKeepsTheCallersControl(): void
    {
        $html = FileField::current($this->escaper, 'guides/assembly.guide.pdf', '', 'Current file', '<input name="delete">');

        self::assertStringContainsString('data-file-current', $html);
        self::assertStringContainsString('>PDF</span>', $html);
        self::assertStringContainsString('>assembly.guide.pdf</span>', $html);
        self::assertStringContainsString('<input name="delete">', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testAStoredImageLinksToItself(): void
    {
        $html = FileField::current($this->escaper, '/s/o/logo.png', '/media/s/o/logo.png', 'Current image');

        self::assertStringContainsString('href="/media/s/o/logo.png"', $html);
        self::assertStringContainsString('alt="Current image: /s/o/logo.png"', $html);
    }
}
