<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\PlainBlockMarkup;
use PHPUnit\Framework\TestCase;

class PlainBlockMarkupTest extends TestCase
{
    public function testAcceptsTextAndElementsOnly(): void
    {
        $markup = new PlainBlockMarkup();

        self::assertNull($markup->blocker(''));
        self::assertNull($markup->blocker("  \n "));
        self::assertNull($markup->blocker(
            '<div class="message message-notice notice"><strong>Note:</strong> a partial shipment cannot be'
            . ' captured. <a href="https://example.test/help">Help</a><img src="https://example.test/i.png" alt=""></div>'
        ));
    }

    public function testRejectsWhatNeedsMagentosScriptRuntime(): void
    {
        $markup = new PlainBlockMarkup();
        $cases = [
            'script' => [
                // Mollie's partial shipment warning: plain markup plus an inline script that hides it.
                '<div class="mollie-manual-capture-warning">Check the items.</div><script>(() => {})();</script>',
                '<script type="text/x-magento-init">{"*": {"Vendor_Module/js/x": {}}}</script>',
                '<div>x-magento-init</div><SCRIPT src="https://example.test/x.js"></SCRIPT>',
            ],
            'style' => ['<style>.x { display: none }</style><p>Text</p>'],
            'magento-widget' => [
                '<div data-mage-init=\'{"collapsible": {}}\'>Text</div>',
                '<span data-bind="text: label"></span>',
                '<div data-role="trigger">Open</div>',
                '<div x-data="{}">Alpine</div>',
            ],
            'event-handler' => ['<a href="#" onclick="go()">Go</a>', '<img src="x.png" onerror="go()">'],
            'inline-style' => ['<div style="display:none">Shown by a script</div>'],
            'form-control' => [
                '<input type="text" name="shipment[vendor]">',
                '<select name="x"><option>1</option></select>',
                '<button type="button">Do</button>',
                '<textarea name="x"></textarea>',
            ],
            'embedded-content' => ['<iframe src="https://example.test/"></iframe>', '<object data="x.swf"></object>'],
            'javascript-url' => ['<a href=" javascript:go()">Go</a>', '<a href="JaVa&#10;script:go()">Go</a>'],
        ];
        foreach ($cases as $expected => $htmls) {
            foreach ($htmls as $html) {
                self::assertSame($expected, $markup->blocker($html), $html);
            }
        }
    }
}
