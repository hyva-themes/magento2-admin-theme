<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\Shortcuts;

use Hyva\AdminShell\Model\Shortcuts\Grammar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class GrammarTest extends TestCase
{
    #[DataProvider('combos')]
    public function testCombosMustBeInTheirStoredForm(string $combo, bool $valid): void
    {
        self::assertSame($valid, Grammar::isCombo($combo));
    }

    public static function combos(): array
    {
        return [
            ['Mod+K', true],
            ['Shift+/', true],
            ['Mod+Ctrl+Alt+Shift+Meta+F24', true],
            ['Alt+ArrowUp', true],
            ['Mod+\\', true],
            ['Escape', true],
            ['Shift+Mod+K', false],
            ['Mod+k', false],
            ['Mod+Mod+K', false],
            ['Mod+', false],
            ['Mod+F25', false],
            ['Mod+?', false],
            ['Cmd+K', false],
            ['Mod+K ', false],
            ["Mod+K\n", false],
            ['', false],
        ];
    }

    public function testLooselyWrittenCombosAreNormalised(): void
    {
        self::assertSame('Mod+Shift+K', Grammar::normaliseCombo('shift+mod+k'));
        self::assertSame('Ctrl+Escape', Grammar::normaliseCombo('Control+Esc'));
        self::assertSame('Alt+ArrowUp', Grammar::normaliseCombo('option+up'));
        self::assertSame('F5', Grammar::normaliseCombo('f5'));
        self::assertSame('Shift+/', Grammar::normaliseCombo(' Shift+/ '));
        self::assertNull(Grammar::normaliseCombo('Mod+Mod+K'));
        self::assertNull(Grammar::normaliseCombo('Hyper+K'));
        self::assertNull(Grammar::normaliseCombo('Mod+Kk'));
        self::assertNull(Grammar::normaliseCombo(''));
    }

    public function testIds(): void
    {
        self::assertTrue(Grammar::isId('global.search'));
        self::assertTrue(Grammar::isId('vendor_module.export-orders'));
        self::assertFalse(Grammar::isId('Global.search'));
        self::assertFalse(Grammar::isId('@singleKeys'));
        self::assertFalse(Grammar::isId('global..search'));
        self::assertFalse(Grammar::isId('1st'));
        self::assertFalse(Grammar::isId(str_repeat('a', 65)));
    }
}
