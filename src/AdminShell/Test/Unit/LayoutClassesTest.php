<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Magento validates layout XML against elements.xsd, whose htmlClass pattern allows fewer characters than utility
 * classes use. One bad value breaks every admin page, so check them here.
 */
class LayoutClassesTest extends TestCase
{
    // The htmlClassType pattern from Magento/Framework/View/Layout/etc/elements.xsd.
    private const PATTERN = '~^[a-zA-Z\d\-_/:.\[\]&@() ]*$~D';

    public function testLayoutHtmlClassesMatchTheSchemaPattern(): void
    {
        $src = dirname(__DIR__, 3);
        $checked = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->getExtension() !== 'xml' || !str_contains($file->getPathname(), '/view/adminhtml/layout/')) {
                continue;
            }
            $xml = simplexml_load_file($file->getPathname());
            self::assertNotFalse($xml, $file->getPathname());
            foreach ($xml->xpath('//*[@htmlClass]') as $element) {
                $class = (string) $element['htmlClass'];
                $checked++;
                self::assertMatchesRegularExpression(
                    self::PATTERN,
                    $class,
                    sprintf('%s: htmlClass of "%s"', substr($file->getPathname(), strlen($src) + 1), $element['name'])
                );
            }
        }
        self::assertGreaterThan(0, $checked);
    }
}
