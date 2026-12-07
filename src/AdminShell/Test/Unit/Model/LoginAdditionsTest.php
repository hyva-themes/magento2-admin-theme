<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Test\Unit\Model;

use Hyva\AdminShell\Model\LoginAdditions;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoginAdditionsTest extends TestCase
{
    public function testRendersOtherBlocksBeforeAndAfterTheFormInLayoutOrder(): void
    {
        $layout = $this->layout([
            'notice' => '<p>Before</p>',
            'messages' => '<div>Messages</div>',
            'admin.login' => '<form></form>',
            'project.credentials' => "  <div>After</div>\n",
            'empty' => '   ',
            'inline.script' => '<script>document.body.dataset.ready = "1";</script>',
        ]);

        self::assertSame([
            'before' => ['<p>Before</p>'],
            'after' => ['<div>After</div>', '<script>document.body.dataset.ready = "1";</script>'],
        ], (new LoginAdditions())->render($layout, 'admin.login', ['admin.login', 'messages']));
    }

    public function testNothingToAddWithOnlyTheKnownChildren(): void
    {
        $layout = $this->layout(['messages' => '<div></div>', 'admin.login' => '<form></form>']);

        self::assertSame(
            ['before' => [], 'after' => []],
            (new LoginAdditions())->render($layout, 'admin.login', ['admin.login', 'messages'])
        );
    }

    #[DataProvider('requireJsMarkup')]
    public function testKeepsTheOriginalPageForBlocksThatNeedRequireJs(string $html): void
    {
        $layout = $this->layout(['admin.login' => '<form></form>', 'sso' => $html]);

        self::assertNull((new LoginAdditions())->render($layout, 'admin.login', ['admin.login']));
    }

    public static function requireJsMarkup(): array
    {
        return [
            'magento-init' => ['<script type="text/x-magento-init">{"*": {}}</script>'],
            'mage-init' => ['<div data-mage-init=\'{"x": {}}\'></div>'],
            'require call' => ['<script>require(["jquery"], function ($) {});</script>'],
            'require config' => ['<script>require.config({map: {}});</script>'],
            'define call' => ['<script>define(\'x\', [], function () {});</script>'],
        ];
    }

    public function testPlainWordsAreNotMistakenForRequireJs(): void
    {
        $layout = $this->layout(['admin.login' => '<form></form>', 'note' => '<p>Some fields require (a) value.</p>']);

        self::assertSame(
            ['before' => [], 'after' => ['<p>Some fields require (a) value.</p>']],
            (new LoginAdditions())->render($layout, 'admin.login', ['admin.login'])
        );
    }

    /** @param array<string, string> $children */
    private function layout(array $children): LayoutInterface
    {
        $layout = $this->createMock(LayoutInterface::class);
        $layout->method('getChildNames')->with('login.content')->willReturn(array_keys($children));
        $layout->method('renderElement')->willReturnCallback(
            static fn (string $name): string => $children[$name]
        );

        return $layout;
    }
}
