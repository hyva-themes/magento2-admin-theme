<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\RemScale;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RemScaleTest extends TestCase
{
    public static function stylesheets(): array
    {
        return [
            'declarations' => ['.p{padding:1rem .25rem;margin:-.5rem}', '.p{padding:1.6rem .4rem;margin:-.8rem}'],
            'custom properties and calc' => [':root{--spacing:.25rem}.w{width:calc(100% - 2rem)}', ':root{--spacing:.4rem}.w{width:calc(100% - 3.2rem)}'],
            'media and container preludes keep their values' => [
                '@media (width>=40rem){.a{gap:1rem}}@container x (width<32.5rem){.b{top:0}}',
                '@media (width>=40rem){.a{gap:1.6rem}}@container x (width<32.5rem){.b{top:0}}',
            ],
            'selectors keep their values' => ['.max-w-\[2rem\]{max-width:2rem}[data-x="1rem"]{top:1rem}', '.max-w-\[2rem\]{max-width:3.2rem}[data-x="1rem"]{top:1.6rem}'],
            'strings, urls and comments are untouched' => [
                '.a{content:"1rem";background:url(a-1rem.png);/* 1rem */top:1rem}',
                '.a{content:"1rem";background:url(a-1rem.png);/* 1rem */top:1.6rem}',
            ],
            'identifiers and other units are untouched' => ['.a{--x-2rem:2em;font-size:1em;line-height:1.5}', '.a{--x-2rem:2em;font-size:1em;line-height:1.5}'],
            'zero and the last declaration without a semicolon' => ['.a{top:0rem;left:.125rem}', '.a{top:0rem;left:.2rem}'],
            'escaped quotes in selectors open no string' => [
                ".before\\:content-\\[\\'\\'\\]::before{--tw-content:'';top:1rem}.b\\:content-\\[\\'·\\'\\]{--tw-content:'·'}.c{gap:.5rem}",
                ".before\\:content-\\[\\'\\'\\]::before{--tw-content:'';top:1.6rem}.b\\:content-\\[\\'·\\'\\]{--tw-content:'·'}.c{gap:.8rem}",
            ],
            'escaped braces and semicolons in selectors end no segment' => [
                '.\\[--x\\:1rem\\;\\}\\]{top:1rem}.d{gap:1rem}',
                '.\\[--x\\:1rem\\;\\}\\]{top:1.6rem}.d{gap:1.6rem}',
            ],
            'nested at-rules inside a rule' =>['.a{@media (width>=48rem){gap:1.5rem}}', '.a{@media (width>=48rem){gap:2.4rem}}'],
        ];
    }

    #[DataProvider('stylesheets')]
    public function testRescalesDeclarationsOnly(string $css, string $expected): void
    {
        self::assertSame($expected, (new RemScale())->apply($css));
    }
}
