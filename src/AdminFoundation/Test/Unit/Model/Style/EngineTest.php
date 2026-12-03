<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\Style;

use Hyva\AdminFoundation\Model\Style\Engine;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class EngineTest extends TestCase
{
    public function testCompilesTailwindWithoutNode(): void
    {
        $engine = new Engine();
        self::assertTrue($engine->isAvailable(), 'The bundled compiler is autoloaded by registration.php');

        $css = $engine->compile(
            '@import "tailwindcss" source(none); @source inline("text-red-500 animate-spin");'
            . ' @layer components { .vendor-card { @apply rounded-md p-4; } }',
            sys_get_temp_dir()
        );

        self::assertStringContainsString('--color-red-500', $css);
        self::assertStringContainsString('@keyframes spin', $css);
        self::assertStringContainsString('.vendor-card', $css);
        self::assertStringNotContainsString("\n\n", $css, 'Minified');
    }

    public function testLeavesOutColorMixFallbacks(): void
    {
        $css = (new Engine())->compile(
            '@import "tailwindcss" source(none); @source inline("bg-red-500/50");'
            . ' @layer components { .vendor-tint { color: color-mix(in oklab, var(--color-red-500) 40%, white); } }',
            sys_get_temp_dir()
        );

        self::assertStringContainsString('color-mix(', $css);
        self::assertStringNotContainsString('@supports (color: color-mix', $css);
    }

    public function testReportsCompileErrors(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessageMatches('/not-a-utility/');
        (new Engine())->compile('@import "tailwindcss"; .a { @apply not-a-utility; }', sys_get_temp_dir());
    }
}
