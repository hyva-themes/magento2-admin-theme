<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\View;

use Hyva\AdminFoundation\Model\View\CompactEscaper;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Escaper;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class CompactEscaperTest extends TestCase
{
    public static function values(): array
    {
        return [
            'quotes and markup' => ['"\'<>&', '&quot;&apos;&lt;&gt;&amp;'],
            'existing entities are encoded again' => ['&amp; &#x20;', '&amp;amp; &amp;#x20;'],
            'class list' => ['flex [&>*]:mt-2 hover:bg-(--x)/50', 'flex [&amp;&gt;*]:mt-2 hover:bg-(--x)/50'],
            'arbitrary content' => ["before:content-['a']", 'before:content-[&apos;a&apos;]'],
            'invalid UTF-8' => ["a\xC3\x28b", "a\u{FFFD}(b"],
            'control characters' => ["a\x00b\x1Fc\x7Fd\te\nf\rg", "a&#xFFFD;b&#xFFFD;c&#xFFFD;d\te\nf&#x0D;g"],
            'other characters' => ['é → ©', 'é → ©'],
            'null' => [null, ''],
            'integer' => [42, '42'],
            'float' => [1.5, '1.5'],
        ];
    }

    /** @dataProvider values */
    #[DataProvider('values')]
    public function testEncodesOnlyWhatAQuotedAttributeNeeds(mixed $value, string $expected): void
    {
        self::assertSame($expected, $this->escaper(false)->escapeHtmlAttr($value));
    }

    /** @dataProvider values */
    #[DataProvider('values')]
    public function testBrowserReadsTheSameValueAsFromMagentosEncoding(mixed $value, string $compact): void
    {
        if ($value === "a\xC3\x28b") {
            self::markTestSkipped('Magento refuses invalid UTF-8.');
        }
        $stock = (new ZendEscaper())->escapeHtmlAttr((string) $value);
        $decode = static fn (string $html): string => html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        self::assertSame($decode($stock), $decode($this->escaper(false)->escapeHtmlAttr($value)));
    }

    public function testKeepsMagentosEncodingWithoutSingleQuotesOrWithInlineTranslation(): void
    {
        self::assertSame('a &quot;b&quot; &#039;c&#039; &amp;', $this->escaper(false)->escapeHtmlAttr('a "b" \'c\' &amp;', false));
        self::assertStringContainsString('&#x20;', $this->escaper(true)->escapeHtmlAttr('a b'));
    }

    public function testInheritedMethodsWorkWithoutAParentConstructor(): void
    {
        // On framework versions where Magento's escaper has no constructor (2.4.6 among them), it looks its helpers
        // up through the object manager when first needed, which is how they reach an instance built with only the
        // InlineInterface.
        $inline = $this->createStub(InlineInterface::class);
        $inline->method('isAllowed')->willReturn(true);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [ZendEscaper::class, new ZendEscaper()],
            [LoggerInterface::class, $this->createStub(LoggerInterface::class)],
            [InlineInterface::class, $inline],
        ]);
        $instance = new \ReflectionProperty(ObjectManager::class, '_instance');
        $previous = $instance->getValue();
        ObjectManager::setInstance($objectManager);
        try {
            $compact = new CompactEscaper($inline);
            $stock = new Escaper();
            $calls = [
                'escapeHtml' => ['<b>a</b> & <i>b</i>', ['b']],
                'escapeHtmlAttr' => ['a "b" c'],
                'escapeUrl' => ['javascript:alert(1)//?a=b&c'],
                'encodeUrlParam' => ['a b/c'],
                'escapeJs' => ['a\'b</script>'],
                'escapeCss' => ['a{b}'],
                'escapeJsQuote' => ["a'b"],
                'escapeXssInUrl' => ['javascript:alert(1)'],
                'escapeQuote' => ["a'b\"c", true],
            ];
            foreach ($calls as $method => $arguments) {
                self::assertSame($stock->$method(...$arguments), $compact->$method(...$arguments), $method);
            }
        } finally {
            $instance->setValue(null, $previous);
        }
    }

    private function escaper(bool $inlineTranslation): CompactEscaper
    {
        $inline = $this->createStub(InlineInterface::class);
        $inline->method('isAllowed')->willReturn($inlineTranslation);
        $escaper = new CompactEscaper($inline);
        // Magento's escaper looks both up through the object manager.
        $parent = new \ReflectionClass(Escaper::class);
        $parent->getProperty('translateInline')->setValue($escaper, $inline);
        $parent->getProperty('escaper')->setValue($escaper, new ZendEscaper());

        return $escaper;
    }
}
