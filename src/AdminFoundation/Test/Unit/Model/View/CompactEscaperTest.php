<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\View;

use Hyva\AdminFoundation\Model\View\CompactEscaper;
use Magento\Framework\Escaper;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\ZendEscaper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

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
