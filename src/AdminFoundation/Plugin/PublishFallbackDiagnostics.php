<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Asset\Repository;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\View\Result\Page;

class PublishFallbackDiagnostics
{
    public function __construct(
        private readonly Http $request,
        private readonly SelectTheme $themeSelector,
        private readonly ResetTheme $resetTheme,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly Repository $assets,
        private readonly SecureHtmlRenderer $secureHtml
    ) {
    }

    public function afterRenderResult(Page $page, Page $result, ResponseInterface $response): Page
    {
        if (!$this->diagnostics->canReport() || !$response instanceof HttpResponse
            || $response->getHttpResponseCode() !== 200 || !$this->isDocumentRequest()
        ) {
            return $result;
        }

        $body = $response->getBody();
        $end = strripos($body, '</body>');
        if ($end === false || !$this->themeSelector->isEnabledRequest()) {
            return $result;
        }

        $update = $page->getLayout()->getUpdate();
        if ($update instanceof Merge && !$this->resetTheme->matches($update->getTheme(), SelectTheme::SHELL_THEME)) {
            $mode = match (true) {
                in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true) => 'original-page',
                in_array(HyvaHandles::COMPATIBILITY_SHELL, $update->getHandles(), true) => 'compatibility-shell',
                default => 'legacy-theme',
            };
            $this->diagnostics->useFallback($mode);
        }

        $report = $this->diagnostics->getReport();
        if ($report === null) {
            return $result;
        }

        $script = $this->secureHtml->renderTag('script', [
            'src' => $this->assets->getUrl('Hyva_AdminFoundation::js/fallback-diagnostics.js'),
            'defer' => 'defer',
            'data-hyva-admin-fallback' => json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
        $response->setBody(substr_replace($body, $script, $end, 0));

        return $result;
    }

    private function isDocumentRequest(): bool
    {
        $destination = $this->request->getHeader('Sec-Fetch-Dest');
        $action = strtolower($this->request->getFullActionName());
        return $action !== 'adminhtml_denied'
            && (!$destination || $destination === 'document')
            && !$this->request->isAjax()
            && !$this->request->getHeader('X-Hyva-Admin-Grid');
    }
}
