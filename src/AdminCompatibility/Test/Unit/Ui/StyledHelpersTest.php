<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\ColourField;
use Hyva\AdminCompatibility\Ui\DatePicker;
use Hyva\AdminCompatibility\Ui\FileField;
use Hyva\AdminCompatibility\Ui\FileTile;
use Hyva\AdminCompatibility\Ui\ImageRow;
use Hyva\AdminCompatibility\Ui\ImageUpload;
use Hyva\AdminCompatibility\Ui\PickerConfig;
use Hyva\AdminShell\Model\Styles\Catalog;
use Hyva\AdminShell\Test\Unit\Ui\Fixture\StylesFixture;
use Hyva\AdminShell\Ui\ControlClasses;
use Hyva\AdminShell\Ui\Styles;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

/**
 * The static class helpers take the Styles view model so a theme's layout overrides reach them, and without one
 * (a module that calls them the old way) they return exactly what they did before.
 */
#[AllowMockObjectsWithoutExpectations]
class StyledHelpersTest extends TestCase
{
    use StylesFixture;

    public function testWithoutOverridesTheHelpersMatchTheirDefaults(): void
    {
        $styles = $this->styles([]);
        $escaper = $this->escaper();

        $this->assertSame(PickerConfig::classes(), PickerConfig::classes($styles));
        $this->assertSame(ColourField::config(), ColourField::config($styles));
        $this->assertSame(DatePicker::config(), DatePicker::config($styles));
        $this->assertSame(ImageRow::removeButton(), ImageRow::removeButton($styles));
        $this->assertSame(ImageRow::replaceButton(), ImageRow::replaceButton($styles));
        $this->assertSame(
            FileField::attribute($escaper, ['image' => true]),
            FileField::attribute($escaper, ['image' => true], $styles)
        );
        $this->assertSame(
            FileField::current($escaper, 'a/b.pdf', '', 'Current file', '<x>'),
            FileField::current($escaper, 'a/b.pdf', '', 'Current file', '<x>', $styles)
        );
    }

    public function testAnOverrideReachesTheHelpers(): void
    {
        $styles = $this->styles([
            ['name' => 'picker.chip', 'set' => 'chip-x'],
            ['name' => 'image-row.remove', 'set' => 'remove-x'],
            ['name' => 'image-row.name', 'set' => 'name-x'],
            ['name' => 'control.button-frame', 'add' => ['frame-x']],
        ]);

        $this->assertSame('chip-x', PickerConfig::classes($styles)['chip']);
        $this->assertStringEndsWith(' remove-x', ImageRow::removeButton($styles));
        $this->assertStringContainsString('frame-x', ImageRow::replaceButton($styles));
        $this->assertStringContainsString('frame-x', ColourField::config($styles)['classes']['toggle']);
        $this->assertSame('name-x', ColourField::config($styles)['classes']['imageName']);
        $this->assertStringContainsString('class="name-x ', FileField::current($this->escaper(), 'b.pdf', '', 'c', '', $styles));
    }

    private function catalog(): Catalog
    {
        return $this->newCatalog([
            'control' => ControlClasses::class,
            'picker' => PickerConfig::class,
            'colour-field' => ColourField::class,
            'date-picker' => DatePicker::class,
            'image-row' => ImageRow::class,
            'image-upload' => ImageUpload::class,
            'file-tile' => FileTile::class,
        ]);
    }

    private function escaper(): Escaper
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($value) => (string) $value);
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($value) => (string) $value);
        $escaper->method('escapeUrl')->willReturnCallback(static fn ($value) => (string) $value);

        return $escaper;
    }
}
