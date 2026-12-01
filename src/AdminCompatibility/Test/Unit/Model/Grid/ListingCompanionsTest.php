<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Hyva\AdminCompatibility\Model\Grid\PreparedAdminAction;
use Hyva\AdminCompatibility\Model\Grid\PreparedHtml;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\NativeModules;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ListingCompanionsTest extends TestCase
{
    public function testUsesLiveBlockInLayoutOrderAlongsideTranslatedMarkup(): void
    {
        $result = $this->prepare('Acme_Records', 'Acme_Records::intro.phtml', '<h2 class="intro">Records</h2>');

        self::assertSame(['intro' => 'companion.intro'], $result['native']);
        self::assertSame([['blockAlias' => 'companion.intro']], $result['before']);
        self::assertSame(['listing', 'summary'], $result['replaced']);
        self::assertSame('Summary', $result['after'][0]['label']);
    }

    public function testKeepsBrowserJavascriptAndInertJsonInNativeTemplate(): void
    {
        $html = '<h2 onclick="this.hidden = true">Records</h2>'
            . '<script type="application/json">{"example":"require([1])"}</script>'
            . '<script>document.querySelector("h2").classList.add("ready");</script>';
        $result = $this->prepare('Acme_Records', 'Acme_Records::intro.phtml', $html);

        self::assertSame(['intro' => 'companion.intro'], $result['native']);
    }

    public static function unsupported(): array
    {
        return [
            ['Other_Module', 'Acme_Records::intro.phtml', '<h2>Records</h2>'],
            ['Acme_Records', 'Other_Module::intro.phtml', '<h2>Records</h2>'],
            ['Acme_Records', 'Acme_Records::intro.phtml', '<div data-mage-init="{}"></div>'],
            ['Acme_Records', 'Acme_Records::intro.phtml', '<div data-bind="scope: listing"></div>'],
            ['Acme_Records', 'Acme_Records::intro.phtml', '<script>require(["jquery"])</script>'],
            ['Acme_Records', 'Acme_Records::intro.phtml', '<script type="text/x-magento-init">{}</script>'],
            ['Acme_Records', 'Acme_Records::intro.phtml', '<button onclick="require([1])">Open</button>'],
        ];
    }

    #[DataProvider('unsupported')]
    public function testUnsupportedCompanionsRetainFallback(string $owner, string $template, string $html): void
    {
        self::assertNull($this->prepare($owner, $template, $html));
    }

    private function prepare(string $owner, string $template, string $html): ?array
    {
        $intro = $this->createStub(Template::class);
        $intro->method('getTemplate')->willReturn($template);
        $summary = $this->createStub(Template::class);
        $summary->method('getTemplate')->willReturn('Other_Module::summary.phtml');

        $layout = $this->createStub(LegacyLayout::class);
        $layout->method('getChildNames')->willReturnMap([
            ['content', ['intro', 'listing', 'summary']], ['page.actions.toolbar', []],
        ]);
        $layout->method('getBlock')->willReturnMap([['intro', $intro], ['summary', $summary]]);
        $layout->method('renderElement')->willReturnMap([['intro', true, $html], ['summary', true, '<p>Summary</p>']]);
        $layouts = $this->createStub(LegacyLayoutFactory::class);
        $layouts->method('create')->willReturn($layout);
        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($this->createStub(ProcessorInterface::class));
        $modules = $this->createStub(NativeModules::class);
        $modules->method('contains')->willReturnCallback(static fn (string $name): bool => $name === 'Acme_Records');
        $companions = new ListingCompanions(
            $updates,
            $layouts,
            $this->createStub(PreparedAdminAction::class),
            $this->createStub(AuthorizationInterface::class),
            new PreparedHtml(),
            $this->createStub(FallbackDiagnostics::class),
            $modules
        );

        return $companions->prepare($this->createStub(ThemeInterface::class), 'listing', [
            'intro' => '<block name="intro"/>', 'listing' => '<block name="listing"/>',
            'summary' => '<block name="summary"/>',
        ], controllerModule: $owner);
    }
}
