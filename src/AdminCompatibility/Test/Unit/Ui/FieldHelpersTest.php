<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\ChoiceCards;
use Hyva\AdminCompatibility\Ui\ColourField;
use Hyva\AdminCompatibility\Ui\DatePicker;
use Hyva\AdminCompatibility\Ui\EditorRow;
use Hyva\AdminCompatibility\Ui\FileField;
use Hyva\AdminCompatibility\Ui\FileTile;
use Hyva\AdminCompatibility\Ui\ImageRow;
use Hyva\AdminCompatibility\Ui\ImageUpload;
use Hyva\AdminCompatibility\Ui\SortableList;
use Magento\Framework\Escaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The static helpers of the shared fields: what they choose, post and escape, and what their scripts read.
 */
class FieldHelpersTest extends TestCase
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

    public function testChoiceCardsAcceptMagentoOptionArraysAndMarkTheChosenValue(): void
    {
        $cards = ChoiceCards::options([
            ['value' => 0, 'label' => 'Together', 'description' => 'In one parcel', 'icon' => 'catalog/package'],
            ['value' => 1, 'label' => 'Separately'],
            ['value' => [['value' => 2, 'label' => 'Nested']], 'label' => 'A group'],
        ], '1');

        self::assertSame(['0', '1'], array_column($cards, 'value'));
        self::assertSame([false, true], array_column($cards, 'checked'));
        self::assertSame('In one parcel', $cards[0]['description']);
        self::assertSame('catalog/package', $cards[0]['icon']);
        self::assertSame('', $cards[1]['description']);
    }

    public function testWithoutAMatchingValueChoiceCardsCheckTheFirstAvailableOptionLikeASelect(): void
    {
        $cards = ChoiceCards::options(['a' => 'Off', 'b' => 'On', 'c' => 'Auto'], null);
        self::assertSame([true, false, false], array_column($cards, 'checked'));

        $cards = ChoiceCards::options([
            ['value' => 'a', 'label' => 'Off', 'disabled' => true],
            ['value' => 'b', 'label' => 'On'],
        ], 'missing');
        self::assertSame([false, true], array_column($cards, 'checked'));
        self::assertSame([true, false], array_column($cards, 'disabled'));
    }

    public function testEditorRowDataAttributesKeepPlainNamesAndEscapeValues(): void
    {
        self::assertSame(
            ' data-catalog-cms-row="75" data-content-takeover data-note="&quot;x&quot;"',
            EditorRow::dataHtml($this->escaper, [
                'catalog-cms-row' => 75,
                'Content-Takeover' => null,
                'off' => false,
                'bad name' => 'x',
                'x" onclick="y' => 'z',
                'note' => '"x"',
            ])
        );
    }

    public function testFileFieldImagesTakeTheZoneAndOtherFilesTheRowUnlessTheTemplateChooses(): void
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

    public function testAStoredFileKeepsTheCallersControl(): void
    {
        $html = FileField::current($this->escaper, 'guides/assembly.guide.pdf', '', 'Current file', '<input name="delete">');

        self::assertStringContainsString('data-file-current', $html);
        self::assertStringContainsString('>assembly.guide.pdf</span>', $html);
        self::assertStringContainsString('<input name="delete">', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function testEveryFileTileTypeHasAnIconWithItsSvg(): void
    {
        $icons = FileTile::icons();
        self::assertSame([], array_diff(array_unique(array_values(FileTile::types())), $icons));
        self::assertContains(FileTile::LINK, $icons);
        self::assertContains(FileTile::FILE, $icons);

        $folder = dirname(__DIR__, 4) . '/AdminFoundation/view/adminhtml/web/svg/';
        foreach ($icons as $icon) {
            self::assertFileExists($folder . $icon . '.svg');
        }
    }

    public function testTheSortableListAttributeCarriesEveryAnnouncementAndKeepsReplacementsSafe(): void
    {
        $attribute = SortableList::attribute($this->escaper, ['moved' => '"%1" → %2 of %3']);

        self::assertMatchesRegularExpression('/^ data-sortable-list="[^"<>]*"$/', $attribute);
        $labels = json_decode(html_entity_decode(substr($attribute, 21, -1), ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
        self::assertEqualsCanonicalizing(['handle', 'lifted', 'position', 'dropped', 'moved', 'cancelled'], array_keys($labels));
        self::assertSame('"%1" → %2 of %3', $labels['moved']);
        self::assertSame('Move %1, position %2', $labels['handle']);
    }

    /**
     * @dataProvider scripts
     * @param class-string<ColourField|DatePicker> $class
     * @param array<string, string> $placeholders
     */
    #[DataProvider('scripts')]
    public function testTheScriptGetsEveryClassAndWordItReads(string $class, string $script, array $placeholders): void
    {
        $config = $class::config();
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Reads the script under test.
        $source = (string) file_get_contents(__DIR__ . '/../../../view/adminhtml/web/js/' . $script);

        preg_match_all('/\b(classes|texts)\.([a-zA-Z]+)/', $source, $used, PREG_SET_ORDER);
        self::assertNotEmpty($used);
        foreach ($used as [, $group, $key]) {
            self::assertArrayHasKey($key, $config[$group], $group . '.' . $key . ' is read by ' . $script);
            self::assertNotSame('', $config[$group][$key]);
        }
        foreach ($placeholders as $key => $placeholder) {
            self::assertStringContainsString($placeholder, $config['texts'][$key]);
        }
    }

    public static function scripts(): array
    {
        return [
            'colour field' => [ColourField::class, 'ui-colour-field.js', ['invalid' => '%1', 'areaValue' => '%2']],
            'date picker' => [DatePicker::class, 'ui-date-picker.js', ['noDate' => '%1']],
        ];
    }

    /**
     * @dataProvider colourFields
     */
    #[DataProvider('colourFields')]
    public function testAColourFieldPostsTheFormatItsBackendStores(array $field, ?string $format): void
    {
        self::assertSame($format, ColourField::configFormat($field));
    }

    public static function colourFields(): array
    {
        return [
            'single hex validator: with its hash' => [
                ['validation' => ['required-entry', 'single-hex-color-validator'], 'backendModel' => ''],
                'hash',
            ],
            'Google Ads conversion colour: without the hash' => [
                ['validation' => [], 'backendModel' => '\Magento\GoogleAdwords\Model\Config\Backend\Color'],
                'bare',
            ],
            'a list of colours is left alone' => [['validation' => ['validate-hex-colors'], 'backendModel' => ''], null],
            'another field is left alone' => [['validation' => ['required-entry']], null],
            'no settings' => [[], null],
        ];
    }
}
