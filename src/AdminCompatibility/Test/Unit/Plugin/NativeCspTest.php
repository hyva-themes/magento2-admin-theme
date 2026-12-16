<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Plugin;

use Hyva\AdminCompatibility\Model\Csp\NativeInlineScripts;
use Hyva\AdminCompatibility\Plugin\NativeCsp;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Csp\Model\Collector\ConfigCollector;
use Magento\Csp\Model\CompositePolicyCollector;
use Magento\Csp\Model\Mode\Data\ModeConfiguredFactory;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use PHPUnit\Framework\TestCase;

class NativeCspTest extends TestCase
{
    public function testNativePageDropsInlineFromTheConfigurationThatSecureRendererReads(): void
    {
        $plugin = $this->plugin(true);
        $policies = [
            new FetchPolicy('script-src', false, ['example.test'], [], true, true, true),
            new FetchPolicy('img-src', false, [], [], true, true),
            new FetchPolicy('style-src', false, [], [], true, true),
        ];

        foreach ([ConfigCollector::class, CompositePolicyCollector::class] as $collector) {
            $result = $plugin->afterCollect($this->createStub($collector), $policies);
            self::assertFalse($result[0]->isInlineAllowed(), $collector);
            self::assertTrue($result[0]->isSelfAllowed());
            self::assertSame(['example.test'], $result[0]->getHostSources());
            self::assertSame($policies[1], $result[1]);
            self::assertSame($policies[2], $result[2]);
        }
    }

    public function testOriginalPageKeepsMagentosPolicies(): void
    {
        $policies = [new FetchPolicy('script-src', false, [], [], true, true)];

        self::assertSame(
            $policies,
            $this->plugin(false)->afterCollect($this->createStub(ConfigCollector::class), $policies)
        );
    }

    public function testNativePageAllowsOnlyTheRegisteredInlineScriptsByHash(): void
    {
        $scripts = new NativeInlineScripts();
        $scripts->allow("go()\r\n");
        $hash = base64_encode(hash('sha256', "go()\n", true));
        $policies = [
            new FetchPolicy('default-src', false, [], [], true),
            new FetchPolicy('script-src', false, [], [], true, false, false, [], ['existing' => 'sha256']),
            new FetchPolicy('style-src', false, [], [], true),
        ];

        $result = $this->plugin(true, $scripts)->afterCollect($this->createStub(CompositePolicyCollector::class), $policies);

        self::assertSame([], $result[0]->getHashes());
        self::assertSame(['existing' => 'sha256', $hash => 'sha256'], $result[1]->getHashes());
        self::assertFalse($result[1]->isInlineAllowed());
        self::assertSame([], $result[2]->getHashes());
    }

    public function testNativePageWithoutScriptSourceAllowsTheScriptsInDefaultSource(): void
    {
        $scripts = new NativeInlineScripts();
        $scripts->allow('go()');

        $result = $this->plugin(true, $scripts)->afterCollect(
            $this->createStub(CompositePolicyCollector::class),
            [new FetchPolicy('default-src', false, [], [], true)]
        );

        self::assertSame([base64_encode(hash('sha256', 'go()', true)) => 'sha256'], $result[0]->getHashes());
    }

    public function testOriginalPageGetsNoHashEvenWhenScriptsWereRegistered(): void
    {
        $scripts = new NativeInlineScripts();
        $scripts->allow('go()');
        $policies = [new FetchPolicy('script-src', false, [], [], true, true)];

        self::assertSame(
            $policies,
            $this->plugin(false, $scripts)->afterCollect($this->createStub(CompositePolicyCollector::class), $policies)
        );
    }

    private function plugin(bool $native, ?NativeInlineScripts $scripts = null): NativeCsp
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $design = $this->createStub(DesignInterface::class);
        $design->method('getDesignTheme')->willReturn($this->createStub(ThemeInterface::class));
        $reset = $this->createStub(ResetTheme::class);
        $reset->method('matches')->willReturn($native);

        return new NativeCsp(
            $request,
            $design,
            $reset,
            $this->createStub(ModeConfiguredFactory::class),
            $scripts ?? new NativeInlineScripts()
        );
    }
}
