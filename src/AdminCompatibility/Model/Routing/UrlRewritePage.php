<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Grid\SourceInterface;
use Hyva\AdminCompatibility\Model\UrlRewrite\Editor;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite;
use Psr\Log\LoggerInterface;

class UrlRewritePage implements SourceInterface, ThemeRouteCapabilityInterface
{
    private const ACTION = 'adminhtml_url_rewrite_edit';
    private const SELECTOR = 'hyva.admin.url.rewrite.selection';
    private const FORM = 'hyva.admin.url.rewrite.form';

    private ?array $prepared = null;
    private mixed $draft = null;

    public function __construct(
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly Session $session,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly Editor $editor,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeExecute(Rewrite\Edit $action): void
    {
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || $request->getFullActionName() !== self::ACTION || !$this->authorization->isAllowed(Rewrite::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $this->draft = $this->session->getUrlRewriteData();
        try {
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_url_rewrite_edit']);
            $update->load(['admin-1column', 'default', self::ACTION]);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            if (!$layout->getChildNames('content')) {
                $this->prepared = $this->editor->prepare($layout, $request);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the URL rewrite editor.', ['exception' => $error]);
        } finally {
            // The request is not validated yet, so the draft stays in the session until the native page renders.
            $this->restoreDraft();
        }

        return $this->prepared !== null;
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if ($this->request->getFullActionName() !== self::ACTION || $this->prepared === null
            || !$response instanceof HttpInterface
        ) {
            return $proceed($response);
        }
        $layout = $page->getLayout();
        $selector = $layout->getBlock(self::SELECTOR);
        if (!$selector || $selector->getData('view_model') !== $this) {
            $this->restoreDraft();
            return $proceed($response);
        }
        $native = [self::SELECTOR, self::FORM, 'hyva.admin.grid'];
        $children = array_values(array_diff($layout->getChildNames('content'), $native));
        $legacy = count($children) === 1 ? $layout->getBlock($children[0]) : null;
        if (!$this->editor->supports($legacy, $this->prepared['class'])) {
            $this->restoreDraft();
            $response->setRedirect($this->original->getUrl());
            return $page;
        }
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof ToolbarButton && $block->getContext() === $legacy) {
                $layout->unsetElement($block->getNameInLayout());
            }
        }
        $layout->unsetElement($legacy->getNameInLayout());
        if ($this->getGrid() && ($grid = $layout->getBlock('hyva.admin.grid'))) {
            $cms = $this->prepared['mode'] === 'cms_page';
            $grid->setData('listing_label', $cms ? 'Select a CMS Page' : 'Select a Product');
            $grid->setData('primary_column', $cms ? 'title' : 'name');
        }
        if ($this->draft !== null) {
            $this->session->unsUrlRewriteData();
        }

        return $proceed($response);
    }

    public function getPrepared(): ?array
    {
        return $this->prepared['form'] ?? null;
    }

    public function getSelection(): array
    {
        return $this->prepared ?? [];
    }

    public function getGrid(): array
    {
        return $this->prepared['grid'] ?? [];
    }

    private function restoreDraft(): void
    {
        if ($this->draft !== null) {
            $this->session->setUrlRewriteData($this->draft);
        }
    }
}
