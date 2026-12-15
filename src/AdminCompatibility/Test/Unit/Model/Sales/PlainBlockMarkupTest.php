<?php
declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales;

use Hyva\AdminCompatibility\Model\Sales\DocumentDraft;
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

    public function testInspectAcceptsMolliesWarningWithItsSelfContainedScriptOnTheShipmentForm(): void
    {
        $html = '<div class="mollie-manual-capture-warning message message-warning">Check the items.</div>' . "\n"
            . '<script>' . SelfContainedScriptTest::MOLLIE . '</script>';

        self::assertSame(
            ['blocker' => null, 'detail' => null, 'scripts' => [SelfContainedScriptTest::MOLLIE]],
            (new PlainBlockMarkup())->inspect($html, DocumentDraft::FORM_HOOKS['shipment'])
        );
        self::assertSame(
            ['blocker' => null, 'detail' => null, 'scripts' => ['go()']],
            (new PlainBlockMarkup())->inspect('<p id="x">Note</p><script type="text/javascript" nonce="abc">go()</script>')
        );
    }

    public function testInspectKeepsPlainMarkupWithoutScripts(): void
    {
        self::assertSame(
            ['blocker' => null, 'detail' => null, 'scripts' => []],
            (new PlainBlockMarkup())->inspect('<p class="message">Note</p>')
        );
    }

    public function testInspectRejectsScriptsItCannotAllowExactly(): void
    {
        $hooks = DocumentDraft::FORM_HOOKS['shipment'];
        $cases = [
            '<script src="https://example.test/x.js"></script>' => ['script', 'src'],
            '<script type="module">go()</script>' => ['script', 'type'],
            '<script type="text/x-magento-init">{"*": {}}</script>' => ['script', 'type'],
            '<script data-vendor="1">go()</script>' => ['script', 'data-vendor'],
            '<script nonce="a>b">go()</script>' => ['script', 'attributes'],
            '<script>  </script>' => ['script', 'script text'],
            '<script><!-- go() --></script>' => ['script', 'script text'],
            '<script>require(["jquery"], function () {});</script>' => ['script-runtime', 'require'],
            '<p>Note</p><script>document.querySelector(".order-shipment-table tr")</script>'
                => ['script-target', '.order-shipment-table tr'],
            '<div style="display:none">x</div><script>go()</script>' => ['inline-style', null],
            '<button type="button">Do</button><script>go()</script>' => ['form-control', null],
            '<div x-magento-init>x</div><script>go()</script>' => ['script', null],
        ];
        foreach ($cases as $html => [$blocker, $detail]) {
            self::assertSame(
                ['blocker' => $blocker, 'detail' => $detail, 'scripts' => []],
                (new PlainBlockMarkup())->inspect($html, $hooks),
                $html
            );
        }
    }

    public function testInlineScriptsOfADeclaredBlockLeaveOutExternalAndTypedScripts(): void
    {
        self::assertSame(['go()'], (new PlainBlockMarkup())->inlineScripts(
            '<script src="x.js"></script><script>go()</script><script type="text/x-magento-init">{}</script>'
        ));
    }

    public function testTheNativeFormsKeepTheirStockHooks(): void
    {
        $templates = dirname(__DIR__, 4) . '/view/adminhtml/templates/order/';
        $source = file_get_contents($templates . 'create.phtml') . file_get_contents($templates . 'create/items.phtml');
        foreach (DocumentDraft::FORM_HOOKS as $type => $hooks) {
            foreach ($hooks['classes'] as $class) {
                self::assertStringContainsString($class, $source, $type);
            }
            foreach ($hooks['ids'] as $id) {
                self::assertTrue(
                    str_contains($source, 'id="' . $id . '"')
                        || ($id === $type . '_comment_text' && str_contains($source, '$prefix ?>_comment_text')),
                    $type . ' ' . $id
                );
            }
        }
    }
}
