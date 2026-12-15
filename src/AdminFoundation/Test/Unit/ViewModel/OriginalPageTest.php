<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\ViewModel;

use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Laminas\Stdlib\Parameters;
use PHPUnit\Framework\TestCase;

class OriginalPageTest extends TestCase
{
    public function testOpensTheSameRequestInTheOriginalThemeOrInTheCompatibilityShell(): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getUserParams')->willReturn(['block_id' => '4', 'key' => 'secret', '_forwarded' => true]);
        $request->method('getQuery')->willReturn(new Parameters([
            'store' => '1', SelectTheme::LEGACY_PARAM => '1', SelectTheme::COMPATIBILITY_PARAM => '1',
        ]));
        $request->method('getBeforeForwardInfo')->willReturn([]);
        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(
            static fn (string $route, array $params): string => $route . '?' . json_encode($params)
        );
        $page = new OriginalPage($request, $url);

        self::assertSame(
            '*/*/*?' . json_encode(['block_id' => '4', '_query' => [SelectTheme::LEGACY_PARAM => 1, 'store' => '1']]),
            $page->getUrl()
        );
        self::assertSame(
            '*/*/*?' . json_encode(['block_id' => '4', '_query' => [SelectTheme::COMPATIBILITY_PARAM => 1, 'store' => '1']]),
            $page->getCompatibilityUrl()
        );
    }
}
