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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ColourFieldTest extends TestCase
{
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

    public function testAConfigFieldWithTheSingleHexValidatorHoldsAColourWithItsHash(): void
    {
        self::assertSame('hash', ColourField::configFormat([
            'validation' => ['required-entry', 'single-hex-color-validator'],
            'backendModel' => '',
        ]));
    }

    public function testGoogleAdsConversionColourIsWrittenWithoutTheHash(): void
    {
        self::assertSame('bare', ColourField::configFormat([
            'validation' => [],
            'backendModel' => '\Magento\GoogleAdwords\Model\Config\Backend\Color',
        ]));
    }

    public function testAListOfColoursOrAnyOtherFieldIsLeftAlone(): void
    {
        self::assertNull(ColourField::configFormat(['validation' => ['validate-hex-colors'], 'backendModel' => '']));
        self::assertNull(ColourField::configFormat(['validation' => ['required-entry']]));
        self::assertNull(ColourField::configFormat([]));
    }
}
