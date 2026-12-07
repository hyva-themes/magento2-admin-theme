<?php
declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Block\Shortcuts;

use Hyva\AdminShell\Block\Shortcuts\Shortcut;
use Magento\Framework\View\Element\Context;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ShortcutTest extends TestCase
{
    public function testADeclarationBecomesADefinition(): void
    {
        $shortcut = $this->shortcut([
            'id' => 'vendor.orders.export',
            'label' => 'Export orders',
            'keys' => 'mod+shift+e  Alt+E',
            'action' => 'click:[data-export]',
            'scope' => 'page',
            'when' => '[data-orders-grid]',
            'dialogs' => 'true',
        ]);

        self::assertSame('', $shortcut->getProblem());
        self::assertSame([
            'id' => 'vendor.orders.export',
            'label' => 'Export orders',
            'group' => 'lists',
            'keys' => ['Mod+Shift+E', 'Alt+E'],
            'rebindable' => true,
            'scope' => 'page',
            'action' => 'click:[data-export]',
            'when' => '[data-orders-grid]',
            'dialogs' => true,
        ], $shortcut->getDefinition('lists'));
    }

    public function testKeysMayBeAnArrayAndDisplayOnlyShortcutsNeedNoAction(): void
    {
        $shortcut = $this->shortcut([
            'id' => 'lists.columns.move',
            'label' => 'Move a column',
            'keys' => ['Alt+ArrowUp', 'Alt+ArrowDown'],
            'rebindable' => false,
        ]);

        self::assertSame('', $shortcut->getProblem());
        self::assertSame(['Alt+ArrowUp', 'Alt+ArrowDown'], $shortcut->getKeys());
        self::assertFalse($shortcut->getDefinition('lists')['rebindable']);
        self::assertArrayNotHasKey('action', $shortcut->getDefinition('lists'));
    }

    #[DataProvider('problems')]
    public function testDeclarationsThatCantWorkSayWhy(array $data, string $problem): void
    {
        $data += ['id' => 'vendor.thing', 'label' => 'Thing', 'keys' => 'Mod+E'];

        self::assertStringContainsString($problem, $this->shortcut($data)->getProblem());
    }

    public static function problems(): array
    {
        return [
            [['id' => 'Vendor Thing'], 'id'],
            [['label' => ' '], 'label'],
            [['keys' => 'Mod+E Hyper+X'], 'key combination'],
            [['scope' => 'everywhere'], 'scope'],
            [['action' => 'run:alert(1)'], 'action'],
            [['action' => 'event:'], 'action'],
            [['when' => '<script>'], 'selectors'],
        ];
    }

    private function shortcut(array $data): Shortcut
    {
        return new Shortcut($this->createStub(Context::class), $data);
    }
}
