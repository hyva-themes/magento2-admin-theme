<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Ui;

use Hyva\AdminCompatibility\Ui\DatePicker;
use PHPUnit\Framework\TestCase;

class DatePickerTest extends TestCase
{
    public function testTheScriptGetsEveryClassAndWordItReads(): void
    {
        $config = DatePicker::config();
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Reads the script under test.
        $script = (string) file_get_contents(__DIR__ . '/../../../view/adminhtml/web/js/ui-date-picker.js');

        preg_match_all('/\b(classes|texts)\.([a-zA-Z]+)/', $script, $used, PREG_SET_ORDER);
        self::assertNotEmpty($used);
        foreach ($used as [, $group, $key]) {
            self::assertArrayHasKey($key, $config[$group], $group . '.' . $key . ' is read by ui-date-picker.js');
            self::assertNotSame('', $config[$group][$key]);
        }
        self::assertStringContainsString('%1', $config['texts']['noDate']);
    }
}
