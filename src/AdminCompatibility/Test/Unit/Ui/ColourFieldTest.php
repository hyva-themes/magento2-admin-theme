<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\ColourField;
use PHPUnit\Framework\TestCase;

class ColourFieldTest extends TestCase
{
    public function testTheScriptGetsEveryClassAndWordItReads(): void
    {
        $config = ColourField::config();
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Reads the script under test.
        $script = (string) file_get_contents(__DIR__ . '/../../../view/adminhtml/web/js/ui-colour-field.js');

        preg_match_all('/\b(classes|texts)\.([a-zA-Z]+)/', $script, $used, PREG_SET_ORDER);
        self::assertNotEmpty($used);
        foreach ($used as [, $group, $key]) {
            self::assertArrayHasKey($key, $config[$group], $group . '.' . $key . ' is read by ui-colour-field.js');
            self::assertNotSame('', $config[$group][$key]);
        }
        self::assertStringContainsString('%1', $config['texts']['invalid']);
        self::assertStringContainsString('%2', $config['texts']['areaValue']);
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
