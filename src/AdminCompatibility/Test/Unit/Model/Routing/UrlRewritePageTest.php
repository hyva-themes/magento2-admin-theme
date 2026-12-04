<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Routing\UrlRewritePage;
use Hyva\AdminCompatibility\Model\UrlRewrite\Editor;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\Layout;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Layout\ProcessorInterface;
use Magento\Framework\View\Result\Page;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class UrlRewritePageTest extends TestCase
{
    private const DRAFT = ['request_path' => 'unsaved-path', 'store_id' => '1'];

    public function testPreflightLeavesTheDraftForTheValidatedRequest(): void
    {
        $session = $this->session();
        $page = $this->page($session);

        $this->assertTrue($page->prepareForTheme($this->request(), $this->createStub(ThemeInterface::class)));
        $this->assertSame(self::DRAFT, $session->values['url_rewrite_data'] ?? null);
    }

    public function testRenderingTheNativePageConsumesTheDraft(): void
    {
        $session = $this->session();
        $page = $this->page($session);
        $page->prepareForTheme($this->request(), $this->createStub(ThemeInterface::class));

        $selector = $this->createStub(Template::class);
        $selector->method('getData')->willReturn($page);
        $legacy = $this->createStub(Template::class);
        $legacy->method('getNameInLayout')->willReturn('legacy');
        $layout = $this->createStub(Layout::class);
        $layout->method('getBlock')->willReturnMap([
            ['hyva.admin.url.rewrite.selection', $selector],
            ['legacy', $legacy],
            ['hyva.admin.grid', false],
        ]);
        $layout->method('getChildNames')->willReturn(['hyva.admin.url.rewrite.selection', 'legacy']);
        $layout->method('getAllBlocks')->willReturn([]);
        $result = $this->createStub(Page::class);
        $result->method('getLayout')->willReturn($layout);

        $page->aroundRenderResult($result, static fn () => $result, $this->createStub(Response::class));
        $this->assertArrayNotHasKey('url_rewrite_data', $session->values);
    }

    private function page(Session $session): UrlRewritePage
    {
        $updates = $this->createStub(ProcessorFactory::class);
        $updates->method('create')->willReturn($this->createStub(ProcessorInterface::class));
        $layout = $this->createStub(LegacyLayout::class);
        $layout->method('getChildNames')->willReturn([]);
        $layouts = $this->createStub(LegacyLayoutFactory::class);
        $layouts->method('create')->willReturn($layout);
        $authorization = $this->createStub(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);
        $editor = $this->createStub(Editor::class);
        // Magento's rewrite form reads the session draft once and clears it.
        $editor->method('prepare')->willReturnCallback(static function () use ($session): array {
            unset($session->values['url_rewrite_data']);
            return ['form' => [], 'class' => 'legacy', 'mode' => 'custom'];
        });
        $editor->method('supports')->willReturn(true);

        return new UrlRewritePage(
            $this->request(),
            $this->createStub(DesignInterface::class),
            $authorization,
            $session,
            $updates,
            $layouts,
            $editor,
            $this->createStub(OriginalPage::class),
            $this->createStub(LoggerInterface::class)
        );
    }

    private function session(): Session
    {
        return new class (self::DRAFT) extends Session {
            public array $values;

            public function __construct(array $draft)
            {
                $this->values = ['url_rewrite_data' => $draft];
            }

            public function __call($method, $args)
            {
                $key = 'url_rewrite_data';
                return match (substr($method, 0, 3)) {
                    'get' => $this->values[$key] ?? null,
                    'set' => $this->values[$key] = $args[0],
                    'uns' => (function () use ($key): void {
                        unset($this->values[$key]);
                    })(),
                    default => null,
                };
            }
        };
    }

    private function request(): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('isGet')->willReturn(true);
        $request->method('isAjax')->willReturn(false);
        $request->method('getFullActionName')->willReturn('adminhtml_url_rewrite_edit');

        return $request;
    }
}
