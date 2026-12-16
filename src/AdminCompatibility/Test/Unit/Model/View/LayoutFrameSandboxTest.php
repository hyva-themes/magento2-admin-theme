<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\View;

use PHPUnit\Framework\TestCase;

/**
 * A frame sandbox with both allow-scripts and allow-same-origin is no sandbox: script in the framed document runs as
 * the admin origin and can lift its own sandbox. Previews frame content an admin can author (email and newsletter
 * template bodies), so no layout may declare that pair, as stock Magento's preview frames do not.
 */
class LayoutFrameSandboxTest extends TestCase
{
    public function testNoLayoutLetsAFramedDocumentRunScriptInTheAdminOrigin(): void
    {
        $files = glob(dirname(__DIR__, 4) . '/view/adminhtml/layout/*.xml') ?: [];
        $problems = [];
        $count = 0;
        foreach ($files as $file) {
            $xml = simplexml_load_file($file);
            self::assertNotFalse($xml, basename($file) . ' is not valid XML.');
            foreach ($xml->xpath('//argument[@name="sandbox"]') ?: [] as $argument) {
                $count++;
                $tokens = preg_split('/\s+/', strtolower(trim((string) $argument)), -1, PREG_SPLIT_NO_EMPTY);
                if (in_array('allow-scripts', $tokens, true) && in_array('allow-same-origin', $tokens, true)) {
                    $problems[] = basename($file) . ': ' . trim((string) $argument);
                }
            }
        }

        self::assertGreaterThan(0, $count, 'The scan found no sandbox arguments.');
        self::assertSame([], $problems);
    }
}
