<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model\UserSettings\Sanitiser;

use Hyva\AdminShell\Model\UserSettings\Sanitiser\Shortcuts;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShortcutsTest extends TestCase
{
    public function testKeepsCombosTurnedOffShortcutsAndTheSingleKeySwitch(): void
    {
        $value = [
            'global.search' => 'Mod+E',
            'global.shortcuts' => null,
            'vendor_module.export' => 'Alt+Shift+F',
            Shortcuts::SINGLE_KEYS => false,
        ];

        self::assertSame($value, (new Shortcuts())->sanitise($value, 1));
        self::assertSame([], (new Shortcuts())->sanitise([], 1));
    }

    #[DataProvider('rejected')]
    public function testRejectsAnythingElse(array $value): void
    {
        $this->expectException(LocalizedException::class);
        (new Shortcuts())->sanitise($value, 1);
    }

    public static function rejected(): array
    {
        return [
            'a list' => [['Mod+K']],
            'a bad id' => [['Global.Search' => 'Mod+K']],
            'a loose combo' => [['global.search' => 'mod+k']],
            'modifiers out of order' => [['global.search' => 'Shift+Mod+K']],
            'a number' => [['global.search' => 75]],
            'a nested value' => [['global.search' => ['Mod+K']]],
            'two combos' => [['global.search' => 'Mod+K Mod+E']],
            'an empty combo' => [['global.search' => '']],
            'a switch that is not a boolean' => [[Shortcuts::SINGLE_KEYS => 'no']],
            'another reserved name' => [['@other' => true]],
            'too many' => [array_fill_keys(array_map(static fn (int $n): string => 'vendor.s' . $n, range(1, Shortcuts::MAX_ENTRIES + 1)), null)],
        ];
    }
}
